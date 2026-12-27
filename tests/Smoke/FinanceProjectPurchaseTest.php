<?php

namespace Tests\Smoke;

use App\Models\PurchaseInvoice;
use App\Models\PurchaseReturn;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\DebitNote;
use Workdo\Account\Models\FinanceProject;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Services\CostCentres;

/** Shakir #51 (C1a 8c): bill and debit-note lines carry a project; an untagged document posts as before. */
class FinanceProjectPurchaseTest extends TestCase
{
    use AuditAssertions;
    use ClosedMonthReports;
    use DatabaseTransactions;

    private const COMPANY = 4;

    private int $vendor;

    private object $stock;

    private ChartOfAccount $expense;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signInAsCompany();
        $this->checkFailure = false;
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
        $this->vendor = (int) DB::table('purchase_invoices')->where('created_by', self::COMPANY)->orderBy('id')->value('vendor_id');
        $this->stock = DB::table('warehouse_stocks')->join('warehouses', 'warehouses.id', '=', 'warehouse_stocks.warehouse_id')
            ->join('product_service_items as p', 'p.id', '=', 'warehouse_stocks.product_id')->where('p.type', 'product')
            ->where('warehouses.created_by', self::COMPANY)->where('quantity', '>', 5)->first(['product_id', 'warehouse_id']);
        $this->expense = ChartOfAccount::billAccountOptions(self::COMPANY)
            ->first(fn ($account) => str_starts_with($account->account_code, '5') && $account->account_code !== '5100' && CostCentres::carries($account));
        $this->base = app(\Workdo\Account\Services\CurrencyConversionService::class)->baseCurrency(self::COMPANY);
    }

    private function project(string $code, int $company = self::COMPANY, string $status = 'active'): FinanceProject
    {
        return FinanceProject::forceCreate(['code' => $code, 'name' => $code, 'status' => $status, 'creator_id' => $company, 'created_by' => $company]);
    }

    private function store(array $items, array $values = [])
    {
        return $this->post(route('purchase-invoices.store'), $values + [
            'vendor_id' => $this->vendor, 'warehouse_id' => $this->stock->warehouse_id,
            'invoice_date' => now()->toDateString(), 'due_date' => now()->addWeek()->toDateString(),
            'currency_code' => $this->base, 'exchange_rate' => 1, 'items' => $items,
        ]);
    }

    private function bill(array $items, array $values = []): PurchaseInvoice
    {
        $this->store($items, $values)->assertSessionHasNoErrors();

        return PurchaseInvoice::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
    }

    private function postBill(PurchaseInvoice $bill): void
    {
        $this->forgetMessages();
        $this->post(route('purchase-invoices.post', $bill));
        $this->assertNull(session('error'), (string) session('error'));
    }

    /** [account code, project code or null, debit, credit] per line, in posting order. */
    private function lines(string $type, int $id): array
    {
        $journal = JournalEntry::where('created_by', self::COMPANY)->where('reference_type', $type)->where('reference_id', $id)->where('status', 'posted')->firstOrFail();

        return $journal->items()->orderBy('id')->get()->map(fn ($line) => [
            DB::table('chart_of_accounts')->where('id', $line->account_id)->value('account_code'),
            $line->project_id ? FinanceProject::find($line->project_id)->code : null,
            (float) $line->debit_amount, (float) $line->credit_amount,
        ])->all();
    }

    private function stockLine(array $extra = []): array
    {
        return $extra + ['product_id' => $this->stock->product_id, 'quantity' => 2.5, 'unit_price' => 80, 'discount_type' => 'percentage', 'discount_value' => 10,
            'discount_percentage' => 10, 'tax_percentage' => 5, 'taxes' => [['tax_name' => 'VAT', 'tax_rate' => 5]]];
    }

    private function expenseLine(string $name, float $price, array $extra = []): array
    {
        return $extra + ['product_id' => null, 'item_name' => $name, 'account_id' => $this->expense->id, 'quantity' => 1, 'unit_price' => $price, 'tax_percentage' => 0];
    }

    public function test_an_untagged_bill_posts_the_same_lines_as_before(): void
    {
        $bill = $this->bill([$this->stockLine(), $this->expenseLine('Freight', 30, ['discount_type' => 'fixed', 'discount_value' => 5])]);
        $this->postBill($bill);
        // 2.5 x 80 less 10% = 180 to Inventory, freight 25 to its expense, tax 9, A/P 214.
        $this->assertSame([
            ['1200', null, 180.0, 0.0], [$this->expense->account_code, null, 25.0, 0.0], ['1500', null, 9.0, 0.0], ['2000', null, 0.0, 214.0],
        ], $this->lines('purchase_invoice', $bill->id));
    }

    public function test_bill_expense_lines_split_per_project_and_inventory_stays_unassigned(): void
    {
        $a = $this->project('PRJ-BILL-A');
        $b = $this->project('PRJ-BILL-B');
        $bill = $this->bill([
            $this->stockLine(),
            $this->expenseLine('Labour A', 30, ['project_id' => $a->id]),
            $this->expenseLine('Labour B', 20, ['project_id' => $b->id]),
            $this->expenseLine('Office', 10),
        ]);
        $this->postBill($bill);
        $code = $this->expense->account_code;
        $this->assertSame([
            ['1200', null, 180.0, 0.0], [$code, 'PRJ-BILL-A', 30.0, 0.0], [$code, 'PRJ-BILL-B', 20.0, 0.0], [$code, null, 10.0, 0.0],
            ['1500', null, 9.0, 0.0], ['2000', null, 0.0, 249.0],
        ], $this->lines('purchase_invoice', $bill->id));
    }

    /** Stage 9 review fix: a project on a bill line that posts to a balance-sheet account is refused, not dropped. */
    public function test_a_project_on_a_bill_line_posting_to_inventory_or_a_balance_sheet_account_is_refused(): void
    {
        $a = $this->project('PRJ-BILL-BS');
        $inventory = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '1200')->firstOrFail();
        $this->store([$this->stockLine(['project_id' => $a->id])])->assertSessionHasErrors('items.0.project_id');
        $this->store([$this->expenseLine('Wrong account', 10, ['account_id' => $inventory->id, 'project_id' => $a->id])])->assertSessionHasErrors('items.0.project_id');

        // A project placed on a stock line behind the form's back is refused at posting; nothing is posted.
        $bill = $this->bill([$this->stockLine()]);
        DB::table('purchase_invoice_items')->where('invoice_id', $bill->id)->update(['project_id' => $a->id]);
        $this->forgetMessages();
        $this->post(route('purchase-invoices.post', $bill));
        $this->assertStringContainsString('cannot carry one', (string) session('error'));
        $this->assertSame('draft', $bill->fresh()->status);
        $this->assertSame(0, JournalEntry::where('reference_type', 'purchase_invoice')->where('reference_id', $bill->id)->count());
    }

    public function test_a_foreign_currency_rounding_difference_goes_to_the_largest_group_and_totals_match(): void
    {
        $a = $this->project('PRJ-FX-A');
        $b = $this->project('PRJ-FX-B');
        // Three equal lines of 10.01 at 3.333: each group rounds to 33.36 (100.08), but the target is 30.03 x 3.333 = 100.09.
        $bill = $this->bill([
            $this->expenseLine('One', 10.01, ['project_id' => $a->id]),
            $this->expenseLine('Two', 10.01, ['project_id' => $b->id]),
            $this->expenseLine('Three', 10.01),
        ], ['currency_code' => 'USD', 'exchange_rate' => 3.333]);
        $this->postBill($bill);
        $lines = $this->lines('purchase_invoice', $bill->id);
        $debits = array_values(array_filter($lines, fn ($l) => $l[0] === $this->expense->account_code));
        $this->assertSame(['PRJ-FX-A', 'PRJ-FX-B', null], array_column($debits, 1));
        $this->assertEquals(round(30.03 * 3.333, 2), round(array_sum(array_column($debits, 2)), 2));
        // Tie between equal groups: the first largest (project A) takes the difference, as for untagged bills.
        $this->assertSame([33.37, 33.36, 33.36], array_column($debits, 2));
    }

    public function test_a_manual_debit_note_credits_its_project_and_refuses_bad_choices(): void
    {
        $a = $this->project('PRJ-DN');
        $foreign = $this->project('PRJ-DN-664', 664);
        $inventory = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '1200')->firstOrFail();
        $note = fn (int $account, ?int $project) => $this->post(route('account.debit-notes.store'), [
            'vendor_id' => $this->vendor, 'debit_note_date' => now()->toDateString(), 'currency_code' => $this->base, 'exchange_rate' => 1, 'reason' => 'Overcharge',
            'items' => [['product_id' => $this->stock->product_id, 'account_id' => $account, 'project_id' => $project, 'quantity' => 1, 'unit_price' => 12]],
        ]);
        $note($this->expense->id, $foreign->id)->assertSessionHasErrors('items.0.project_id');
        $note($inventory->id, $a->id)->assertSessionHasErrors('items.0.project_id');

        $note($this->expense->id, $a->id)->assertSessionHasNoErrors();
        $debitNote = DebitNote::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
        $this->assertSame([$a->id], $debitNote->items()->pluck('project_id')->all());
        $this->post(route('account.debit-notes.approve', $debitNote));
        $this->assertSame('approved', $debitNote->fresh()->status);
        $lines = $this->lines('debit_note', $debitNote->id);
        $this->assertContains([$this->expense->account_code, 'PRJ-DN', 0.0, 12.0], $lines);
        $this->assertSame(1, count(array_filter($lines, fn ($l) => $l[1] !== null)));
    }

    public function test_a_tagged_debit_note_line_cannot_move_to_inventory_in_the_account_repair(): void
    {
        $a = $this->project('PRJ-REPAIR');
        $inventory = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '1200')->firstOrFail();
        $note = $this->make(DebitNote::class, ['debit_note_date' => now(), 'vendor_id' => $this->vendor, 'reason' => 'Test', 'status' => 'draft',
            'subtotal' => 12, 'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => 12, 'balance_amount' => 12, 'exchange_rate' => 1]);
        $line = $note->items()->create(['product_id' => $this->stock->product_id, 'account_id' => $this->expense->id, 'project_id' => $a->id, 'quantity' => 1, 'unit_price' => 12,
            'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => 12, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);

        $this->forgetMessages();
        $this->put(route('account.debit-notes.accounts', $note), ['accounts' => [$line->id => $inventory->id]]);
        $this->assertSame('This line has a project, so its account must be an income or expense account. Remove the project first.', session('error'));
        $this->assertSame($this->expense->id, (int) $line->fresh()->account_id);
    }

    public function test_a_return_debit_note_copies_the_original_line_project(): void
    {
        $a = $this->project('PRJ-RET');
        $bill = $this->bill([$this->stockLine(['account_id' => $this->expense->id, 'project_id' => $a->id]), $this->stockLine(['account_id' => $this->expense->id])]);
        $this->postBill($bill);
        [$tagged, $plain] = $bill->items()->orderBy('id')->get()->all();

        $return = $this->make(PurchaseReturn::class, ['return_date' => now(), 'vendor_id' => $this->vendor, 'warehouse_id' => $this->stock->warehouse_id,
            'original_invoice_id' => $bill->id, 'reason' => 'defective', 'status' => 'draft', 'subtotal' => 160, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 160]);
        foreach ([$tagged, $plain] as $line) {
            $return->items()->create(['product_id' => $this->stock->product_id, 'original_invoice_item_id' => $line->id, 'original_quantity' => 2.5, 'return_quantity' => 1,
                'unit_price' => 80, 'discount_amount' => 0, 'tax_percentage' => 0, 'tax_amount' => 0, 'total_amount' => 80]);
        }
        $this->post(route('purchase-returns.approve', $return));
        $this->assertSame('approved', $return->fresh()->status);
        $note = DebitNote::where('return_id', $return->id)->firstOrFail();
        $this->assertSame([$a->id, null], $note->items()->orderBy('id')->pluck('project_id')->all());
    }

    public function test_cancelling_a_bill_in_a_closed_month_reverses_each_project_line_and_the_note_keeps_them(): void
    {
        $a = $this->project('PRJ-BILL-CANCEL');
        $from = now()->subMonthNoOverflow()->startOfMonth()->toDateString();
        $to = now()->subMonthNoOverflow()->endOfMonth()->toDateString();
        $bill = $this->bill([$this->expenseLine('Labour', 30, ['project_id' => $a->id]), $this->expenseLine('Office', 10)], ['invoice_date' => $from, 'due_date' => $to]);
        $this->postBill($bill);
        $this->closeThrough(self::COMPANY, $to);

        $this->forgetMessages();
        $this->post(route('purchase-invoices.cancel', $bill), ['reason' => 'Wrong vendor']);
        $this->assertNull(session('error'), (string) session('error'));
        $original = JournalEntry::where('reference_type', 'purchase_invoice')->where('reference_id', $bill->id)->firstOrFail();
        $reversal = JournalEntry::where('reversal_of_id', $original->id)->firstOrFail();
        $this->assertEquals(30, (float) $reversal->items()->where('project_id', $a->id)->sum('credit_amount'));
        $note = DebitNote::where('invoice_id', $bill->id)->firstOrFail();
        $this->assertSame([$a->id, null], $note->items()->orderBy('id')->pluck('project_id')->all());
    }

    public function test_a_closed_project_stays_on_its_own_bill_line_but_cannot_move_and_line_ids_are_checked(): void
    {
        $closed = $this->project('PRJ-BILL-SHUT');
        $other = $this->project('PRJ-BILL-OTHER');
        $bill = $this->bill([$this->expenseLine('Kept', 30, ['project_id' => $closed->id]), $this->expenseLine('Plain', 10)]);
        $closed->forceFill(['status' => 'closed'])->save();
        [$kept, $plain] = $bill->items()->orderBy('id')->get()->all();
        $update = fn (array $items) => $this->put(route('purchase-invoices.update', $bill), [
            'vendor_id' => $this->vendor, 'warehouse_id' => $this->stock->warehouse_id, 'invoice_date' => now()->toDateString(), 'due_date' => now()->addWeek()->toDateString(),
            'currency_code' => $this->base, 'exchange_rate' => 1, 'items' => $items,
        ]);

        // Same line id: the closed project stays.
        $update([$this->expenseLine('Kept', 31, ['id' => $kept->id, 'project_id' => $closed->id]), $this->expenseLine('Plain', 10, ['id' => $plain->id])])->assertSessionHasNoErrors();
        [$kept, $plain] = $bill->fresh()->items()->orderBy('id')->get()->all();
        $this->assertSame([$closed->id, null], [$kept->project_id, $plain->project_id]);

        // Moved to the other line, or sent with no id: refused.
        $update([$this->expenseLine('Kept', 31, ['id' => $kept->id]), $this->expenseLine('Plain', 10, ['id' => $plain->id, 'project_id' => $closed->id])])
            ->assertSessionHasErrors('items.1.project_id');
        $update([$this->expenseLine('New', 5, ['project_id' => $closed->id])])->assertSessionHasErrors('items.0.project_id');
        // A line id twice, or one from another bill: refused.
        $update([$this->expenseLine('A', 1, ['id' => $kept->id]), $this->expenseLine('B', 1, ['id' => $kept->id])])->assertSessionHasErrors('items');
        $foreignLine = DB::table('purchase_invoice_items')->where('invoice_id', '!=', $bill->id)->value('id');
        $update([$this->expenseLine('A', 1, ['id' => $foreignLine])])->assertSessionHasErrors('items');
        // An active project can still be chosen anew.
        $update([$this->expenseLine('Kept', 31, ['id' => $kept->id, 'project_id' => $closed->id]), $this->expenseLine('Plain', 10, ['id' => $plain->id, 'project_id' => $other->id])])
            ->assertSessionHasNoErrors();
    }

    public function test_another_company_s_project_is_refused_on_the_form_and_at_posting(): void
    {
        $foreign = $this->project('PRJ-BILL-664', 664);
        $this->store([$this->expenseLine('Labour', 30, ['project_id' => $foreign->id])])->assertSessionHasErrors('items.0.project_id');

        $bill = $this->bill([$this->expenseLine('Labour', 30)]);
        $bill->items()->update(['project_id' => $foreign->id]);
        $this->forgetMessages();
        $this->post(route('purchase-invoices.post', $bill));
        $this->assertNotSame('posted', $bill->fresh()->status);
        $this->assertSame(0, JournalEntry::where('reference_type', 'purchase_invoice')->where('reference_id', $bill->id)->count());
    }

    public function test_a_recurring_bill_copy_keeps_an_active_project_and_drops_a_closed_one(): void
    {
        $open = $this->project('PRJ-BILL-RECUR-OPEN');
        $closed = $this->project('PRJ-BILL-RECUR-SHUT');
        $bill = $this->bill([$this->expenseLine('Rent A', 10, ['project_id' => $open->id]), $this->expenseLine('Rent B', 20, ['project_id' => $closed->id])],
            ['invoice_date' => '2026-01-31', 'due_date' => '2026-02-15']);
        $closed->forceFill(['status' => 'closed'])->save();
        \Workdo\RecurringInvoiceBill\Models\RecurringSalesPurchaseInvoice::where('invoice_id', $bill->id)->delete();
        $service = app(\Workdo\RecurringInvoiceBill\Services\RecurringScheduleService::class);
        $service->save(new \Illuminate\Http\Request(['recurring_duration' => '1 month', 'cycles' => 1]), $bill, 'purchase');
        $schedule = \Workdo\RecurringInvoiceBill\Models\RecurringSalesPurchaseInvoice::where('invoice_id', $bill->id)->where('invoice_type', 'purchase')->firstOrFail();

        $service->generate($schedule->id);
        $copy = PurchaseInvoice::findOrFail($schedule->fresh()->duplicateIds()[0]);
        $this->assertSame([$open->id, null], $copy->items()->orderBy('id')->pluck('project_id')->all());
    }

    public function test_bulk_and_zoho_imports_write_no_project(): void
    {
        foreach ([
            'app/Services/BulkImport/Definitions/PurchaseInvoiceDefinition.php', 'app/Services/BulkImport/Definitions/DebitNoteDefinition.php',
            'app/Services/ZohoMigration/ZohoBillService.php', 'app/Services/ZohoMigration/ZohoVendorCreditService.php',
        ] as $file) {
            $this->assertStringNotContainsString('project_id', file_get_contents(base_path($file)), $file);
        }
    }
    /** Debit-note currency fix (2026-12-26): a note in another currency posts in the company currency at its rate. */
    public function test_a_foreign_currency_debit_note_posts_in_the_company_currency(): void
    {
        $this->post(route('account.debit-notes.store'), [
            'vendor_id' => $this->vendor, 'debit_note_date' => now()->toDateString(), 'currency_code' => 'USD', 'exchange_rate' => 3.64, 'reason' => 'Overcharge',
            'items' => [
                ['product_id' => $this->stock->product_id, 'account_id' => $this->expense->id, 'quantity' => 1, 'unit_price' => 10.01],
                ['product_id' => $this->stock->product_id, 'account_id' => $this->expense->id, 'quantity' => 2, 'unit_price' => 5],
            ],
        ])->assertSessionHasNoErrors();
        $note = DebitNote::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
        $this->post(route('account.debit-notes.approve', $note));
        $this->assertSame('approved', $note->fresh()->status);

        $journal = JournalEntry::where('reference_type', 'debit_note')->where('reference_id', $note->id)->firstOrFail();
        $total = round((float) $note->total_amount * 3.64, 2);
        $tax = round((float) $note->tax_amount * 3.64, 2);
        $lines = $this->lines('debit_note', $note->id);
        $this->assertSame(['2000', null, $total, 0.0], $lines[0]);
        $this->assertEquals(round($total - $tax, 2), round(array_sum(array_map(fn ($l) => $l[0] === $this->expense->account_code ? $l[3] : 0, $lines)), 2));
        $this->assertEquals(round(array_sum(array_column($lines, 2)), 2), round(array_sum(array_column($lines, 3)), 2), 'balanced');
        $this->assertSame(['USD', 3.64, $total], [$journal->currency_code, (float) $journal->exchange_rate, (float) $journal->base_amount]);
    }

    public function test_a_debit_note_in_the_company_currency_posts_the_same_amounts_as_before(): void
    {
        $this->post(route('account.debit-notes.store'), [
            'vendor_id' => $this->vendor, 'debit_note_date' => now()->toDateString(), 'currency_code' => $this->base, 'exchange_rate' => 1, 'reason' => 'Overcharge',
            'items' => [['product_id' => $this->stock->product_id, 'account_id' => $this->expense->id, 'quantity' => 3, 'unit_price' => 10.01]],
        ])->assertSessionHasNoErrors();
        $note = DebitNote::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
        $this->post(route('account.debit-notes.approve', $note));
        $net = round((float) $note->subtotal - (float) $note->discount_amount, 2);
        $lines = $this->lines('debit_note', $note->id);
        $this->assertSame(['2000', null, (float) $note->total_amount, 0.0], $lines[0]);
        $this->assertSame([$this->expense->account_code, null, 0.0, $net], $lines[1]);
    }

    public function test_a_return_debit_note_from_a_foreign_bill_keeps_the_bill_currency_and_rate(): void
    {
        $bill = $this->bill([$this->stockLine(['account_id' => $this->expense->id, 'tax_percentage' => 0, 'taxes' => []])], ['currency_code' => 'USD', 'exchange_rate' => 3.64]);
        $this->postBill($bill);
        $line = $bill->items()->firstOrFail();
        $return = $this->make(PurchaseReturn::class, ['return_date' => now(), 'vendor_id' => $this->vendor, 'warehouse_id' => $this->stock->warehouse_id,
            'original_invoice_id' => $bill->id, 'reason' => 'defective', 'status' => 'draft', 'subtotal' => 80, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 80]);
        $return->items()->create(['product_id' => $this->stock->product_id, 'original_invoice_item_id' => $line->id, 'original_quantity' => 2.5, 'return_quantity' => 1,
            'unit_price' => 80, 'discount_amount' => 0, 'tax_percentage' => 0, 'tax_amount' => 0, 'total_amount' => 80]);
        $this->post(route('purchase-returns.approve', $return));
        $note = DebitNote::where('return_id', $return->id)->firstOrFail();
        $this->assertSame(['USD', 3.64], [$note->currency_code, (float) $note->exchange_rate]);
        $this->post(route('account.debit-notes.approve', $note));
        $this->assertSame(['2000', null, 291.2, 0.0], $this->lines('debit_note', $note->id)[0]);
    }
}
