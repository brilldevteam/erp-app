<?php

namespace Tests\Smoke;

use App\Models\SalesInvoice;
use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\CreditNote;
use Workdo\Account\Models\Expense;
use Workdo\Account\Models\FinanceProject;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\Revenue;

/**
 * Shakir #51 (C1a 8d): credit notes, expenses, revenues and manual journals carry a project; untagged
 * documents post as before. Also the credit-note currency fix. See section 13 of
 * docs/plans/finance-phase-2-planning-plan.md.
 */
class FinanceProjectOtherTest extends TestCase
{
    use AuditAssertions;
    use DatabaseTransactions;

    private const COMPANY = 4;

    private int $customer;

    private object $product;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signInAsCompany();
        $this->checkFailure = false;
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
        DB::table('settings')->where('created_by', self::COMPANY)->where('key', 'journal_approval_enabled')->delete();
        $this->customer = (int) DB::table('sales_invoices')->where('created_by', self::COMPANY)->orderBy('id')->value('customer_id');
        $this->product = DB::table('warehouse_stocks')->join('warehouses', 'warehouses.id', '=', 'warehouse_stocks.warehouse_id')
            ->join('product_service_items as p', 'p.id', '=', 'warehouse_stocks.product_id')->where('p.type', 'product')
            ->where('warehouses.created_by', self::COMPANY)->where('quantity', '>', 10)->first(['product_id', 'warehouse_id']);
        DB::table('product_service_items')->where('id', $this->product->product_id)->update(['purchase_price' => 10.01]);
        $this->base = app(\Workdo\Account\Services\CurrencyConversionService::class)->baseCurrency(self::COMPANY);
    }

    private function project(string $code, int $company = self::COMPANY, string $status = 'active'): FinanceProject
    {
        return FinanceProject::forceCreate(['code' => $code, 'name' => $code, 'status' => $status, 'creator_id' => $company, 'created_by' => $company]);
    }

    private function account(string $code): int
    {
        return (int) ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', $code)->value('id');
    }

    /** [account code, project code or null, debit, credit] per line, in posting order. */
    private function lines(string $type, int $id): array
    {
        $journal = JournalEntry::where('created_by', self::COMPANY)->where('reference_type', $type)->where('reference_id', $id)->latest('id')->firstOrFail();

        return $journal->items()->orderBy('id')->get()->map(fn ($line) => [
            DB::table('chart_of_accounts')->where('id', $line->account_id)->value('account_code'),
            $line->project_id ? FinanceProject::find($line->project_id)->code : null,
            (float) $line->debit_amount, (float) $line->credit_amount,
        ])->all();
    }

    private function noteRequest(array $items, array $values = [])
    {
        return $this->post(route('account.credit-notes.store'), $values + [
            'customer_id' => $this->customer, 'credit_note_date' => now()->toDateString(), 'currency_code' => $this->base,
            'exchange_rate' => 1, 'reason' => 'Project test', 'items' => $items,
        ]);
    }

    private function approvedNote(array $items, array $values = []): CreditNote
    {
        $this->noteRequest($items, $values)->assertSessionHasNoErrors();
        $note = CreditNote::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
        $this->forgetMessages();
        $this->post(route('account.credit-notes.approve', $note));
        $this->assertSame('approved', $note->fresh()->status, (string) session('error'));

        return $note->fresh();
    }

    private function noteLine(float $quantity, float $price, ?int $project = null): array
    {
        return ['product_id' => $this->product->product_id, 'quantity' => $quantity, 'unit_price' => $price, 'project_id' => $project];
    }

    private function moneyRequest(string $type, array $values = []): array
    {
        $common = [
            'bank_account_id' => DB::table('bank_accounts')->where('created_by', self::COMPANY)->whereNotNull('gl_account_id')->value('id'),
            'amount' => 40, 'currency_code' => $this->base, 'exchange_rate' => 1, 'description' => '8d test', 'reference_number' => null,
        ];

        return $values + ($type === 'expense'
            ? $common + ['expense_date' => now()->toDateString(), 'category_id' => DB::table('expense_categories')->where('created_by', self::COMPANY)->value('id'),
                'chart_of_account_id' => $this->account('5200')]
            : $common + ['revenue_date' => now()->toDateString(), 'category_id' => DB::table('revenue_categories')->where('created_by', self::COMPANY)->value('id'),
                'chart_of_account_id' => $this->account('4100')]);
    }

    private function journalRequest(float $amount, array $debit = [], array $credit = []): array
    {
        return ['journal_date' => now()->toDateString(), 'description' => '8d journal', 'reference_type' => null, 'items' => [
            $debit + ['account_id' => $this->account('5200'), 'description' => 'Debit', 'debit_amount' => $amount, 'credit_amount' => 0],
            $credit + ['account_id' => $this->account('1000'), 'description' => 'Credit', 'debit_amount' => 0, 'credit_amount' => $amount],
        ]];
    }

    private function latestManual(): JournalEntry
    {
        return JournalEntry::where('created_by', self::COMPANY)->where('entry_type', 'manual')->latest('id')->firstOrFail();
    }

    // ----- Credit notes -----

    public function test_an_untagged_credit_note_posts_the_same_lines_as_before(): void
    {
        $note = $this->approvedNote([$this->noteLine(3, 10.01)]);
        $net = round((float) $note->subtotal - (float) $note->discount_amount, 2);
        $tax = (float) $note->tax_amount;
        $expected = [['4100', null, $net, 0.0]];
        if ($tax > 0) {
            $expected[] = ['2210', null, $tax, 0.0];
        }
        $expected[] = ['1100', null, 0.0, (float) $note->total_amount];
        $this->assertSame($expected, $this->lines('credit_note', $note->id));
        // COGS: 3 x 10.01 = 30.03 back to Inventory, one line each.
        $this->assertSame([['1200', null, 30.03, 0.0], ['5100', null, 0.0, 30.03]], $this->lines('credit_note_cogs', $note->id));
    }

    public function test_a_tagged_credit_note_splits_revenue_and_cogs_per_project_to_the_cent(): void
    {
        $a = $this->project('PRJ-CN-A');
        $b = $this->project('PRJ-CN-B');
        $note = $this->approvedNote([$this->noteLine(1, 33.33, $b->id), $this->noteLine(2, 0.33, $a->id), $this->noteLine(1, 5)]);

        $revenue = array_values(array_filter($this->lines('credit_note', $note->id), fn ($l) => $l[0] === '4100'));
        $this->assertSame(['PRJ-CN-A', 'PRJ-CN-B', null], array_column($revenue, 1), 'sorted by project id, unassigned last');
        $this->assertEquals(round((float) $note->subtotal - (float) $note->discount_amount, 2), round(array_sum(array_column($revenue, 2)), 2));
        $this->assertSame([33.33, 5.0], [$revenue[1][2], $revenue[2][2]]);

        // COGS 4 x 10.01 = 40.04: A 20.02, B 10.01, rest 10.01; Inventory stays one unassigned debit.
        $cogs = $this->lines('credit_note_cogs', $note->id);
        $this->assertSame(['1200', null, 40.04, 0.0], $cogs[0]);
        $this->assertSame([['5100', 'PRJ-CN-A', 0.0, 20.02], ['5100', 'PRJ-CN-B', 0.0, 10.01], ['5100', null, 0.0, 10.01]], array_slice($cogs, 1));
    }

    public function test_credit_note_cogs_refuses_a_cut_fractional_quantity_and_splits_on_the_rounded_total(): void
    {
        $a = $this->project('PRJ-CN-FRAC');
        // Line quantities are stored as whole numbers (existing schema), so 0.25 is saved as 0 while the header keeps
        // the fraction. A tagged note in that state is refused rather than split on wrong lines.
        $this->noteRequest([$this->noteLine(0.25, 4, $a->id), $this->noteLine(1, 4)])->assertSessionHasNoErrors();
        $broken = CreditNote::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
        $this->forgetMessages();
        $this->post(route('account.credit-notes.approve', $broken));
        $this->assertSame('draft', $broken->fresh()->status);
        $this->assertStringContainsString('does not match its lines', (string) session('error'));

        // Three lines of 10.01 at cost 10.01: A 10.01, B 10.01, rest 10.01 on the rounded total 30.03.
        $b = $this->project('PRJ-CN-FRAC-B');
        $note = $this->approvedNote([$this->noteLine(1, 4, $a->id), $this->noteLine(1, 4, $b->id), $this->noteLine(1, 4)]);
        $this->assertSame([['1200', null, 30.03, 0.0], ['5100', 'PRJ-CN-FRAC', 0.0, 10.01], ['5100', 'PRJ-CN-FRAC-B', 0.0, 10.01], ['5100', null, 0.0, 10.01]],
            $this->lines('credit_note_cogs', $note->id));

        DB::table('product_service_items')->where('id', $this->product->product_id)->update(['purchase_price' => 0]);
        $zero = $this->approvedNote([$this->noteLine(1, 4, $a->id)]);
        $this->assertSame(0, JournalEntry::where('reference_type', 'credit_note_cogs')->where('reference_id', $zero->id)->count() > 0
            ? JournalEntry::where('reference_type', 'credit_note_cogs')->where('reference_id', $zero->id)->firstOrFail()->items()->where('credit_amount', '>', 0)->count()
            : 0, 'a zero cost writes no COGS line');
    }

    public function test_a_tagged_credit_note_whose_lines_do_not_match_its_header_is_refused(): void
    {
        $a = $this->project('PRJ-CN-MISMATCH');
        $this->noteRequest([$this->noteLine(1, 20, $a->id)])->assertSessionHasNoErrors();
        $note = CreditNote::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
        DB::table('credit_notes')->where('id', $note->id)->update(['subtotal' => 25, 'total_amount' => 25 + (float) $note->tax_amount]);
        $this->forgetMessages();
        $this->post(route('account.credit-notes.approve', $note));
        $this->assertSame('draft', $note->fresh()->status);
        $this->assertStringContainsString('does not match its lines', (string) session('error'));
        $this->assertSame(0, JournalEntry::where('reference_type', 'credit_note')->where('reference_id', $note->id)->count());
    }

    public function test_the_credit_note_form_refuses_another_company_s_project_and_a_closed_one(): void
    {
        $foreign = $this->project('PRJ-CN-664', 664);
        $closed = $this->project('PRJ-CN-CLOSED', self::COMPANY, 'closed');
        $this->noteRequest([$this->noteLine(1, 5, $foreign->id)])->assertSessionHasErrors('items.0.project_id');
        $this->noteRequest([$this->noteLine(1, 5, $closed->id)])->assertSessionHasErrors('items.0.project_id');
    }

    public function test_a_foreign_currency_credit_note_posts_in_the_company_currency(): void
    {
        $note = $this->approvedNote([$this->noteLine(1, 10.01), $this->noteLine(2, 5)], ['currency_code' => 'USD', 'exchange_rate' => 3.64]);
        $total = round((float) $note->total_amount * 3.64, 2);
        $tax = round((float) $note->tax_amount * 3.64, 2);
        $lines = $this->lines('credit_note', $note->id);
        $this->assertSame(['1100', null, 0.0, $total], end($lines));
        $this->assertEquals(round($total - $tax, 2), round(array_sum(array_map(fn ($l) => $l[0] === '4100' ? $l[2] : 0, $lines)), 2));
        $this->assertEquals(round(array_sum(array_column($lines, 2)), 2), round(array_sum(array_column($lines, 3)), 2), 'balanced');
        $journal = JournalEntry::where('reference_type', 'credit_note')->where('reference_id', $note->id)->firstOrFail();
        $this->assertSame(['USD', 3.64, $total], [$journal->currency_code, (float) $journal->exchange_rate, (float) $journal->base_amount]);
        // The note itself stays in its own currency.
        $this->assertSame(['USD', (float) $note->total_amount], [$note->currency_code, (float) $note->balance_amount]);
    }

    public function test_a_foreign_note_applied_to_a_payment_leaves_receivables_matching_the_invoice(): void
    {
        $this->post(route('sales-invoices.store'), [
            'customer_id' => $this->customer, 'type' => 'service', 'invoice_date' => now()->toDateString(), 'due_date' => now()->addWeek()->toDateString(),
            'currency_code' => 'USD', 'exchange_rate' => 3.64, 'items' => [['item_name' => '8d service', 'quantity' => 1, 'unit_price' => 100, 'tax_percentage' => 0]],
        ])->assertSessionHasNoErrors();
        $invoice = SalesInvoice::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
        $this->forgetMessages();
        $this->post(route('sales-invoices.post', $invoice));
        $this->assertNull(session('error'), (string) session('error'));

        $note = $this->approvedNote([$this->noteLine(1, 10)], ['currency_code' => 'USD', 'exchange_rate' => 3.64]);
        $noteTotal = (float) $note->total_amount;
        $this->forgetMessages();
        $this->post(route('account.customer-payments.store'), [
            'payment_date' => now()->toDateString(), 'customer_id' => $this->customer, 'payment_mode' => 'cash',
            'bank_account_id' => DB::table('bank_accounts')->where('created_by', self::COMPANY)->where('is_active', true)->whereNotNull('gl_account_id')->value('id'),
            'payment_amount' => round(100 - $noteTotal, 2), 'currency_code' => 'USD', 'exchange_rate' => 3.64,
            'allocations' => [['invoice_id' => $invoice->id, 'amount' => 100]], 'credit_notes' => [['credit_note_id' => $note->id, 'amount' => $noteTotal]],
        ])->assertSessionHasNoErrors();
        $payment = \Workdo\Account\Models\CustomerPayment::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
        $this->patch(route('account.customer-payments.update-status', $payment), ['status' => 'cleared']);
        $this->assertSame('cleared', $payment->fresh()->status, (string) session('error'));

        // Subledger: the invoice is settled. Ledger: A/R across invoice, note and payment nets to zero.
        $this->assertEquals(0.0, (float) $invoice->fresh()->balance_amount);
        $ar = 0.0;
        foreach ([['service_invoice', $invoice->id], ['credit_note', $note->id], ['customer_payment', $payment->id]] as [$type, $id]) {
            foreach ($this->lines($type, $id) as $line) {
                $ar += $line[0] === '1100' ? $line[2] - $line[3] : 0;
            }
        }
        $this->assertEqualsWithDelta(0.0, $ar, 0.011);
    }

    public function test_a_return_note_on_an_invoice_with_another_revenue_account_still_debits_4100(): void
    {
        $other = ChartOfAccount::salesRevenueOptions(self::COMPANY)->get()->first(fn ($account) => $account->account_code !== '4100');
        if (! $other) {
            $this->markTestSkipped('Company 4 has no second sales revenue account.');
        }
        $a = $this->project('PRJ-CN-4100');
        $this->post(route('sales-invoices.store'), [
            'customer_id' => $this->customer, 'type' => 'product', 'warehouse_id' => $this->product->warehouse_id, 'revenue_account_id' => $other->id,
            'invoice_date' => now()->toDateString(), 'due_date' => now()->addWeek()->toDateString(), 'currency_code' => $this->base, 'exchange_rate' => 1,
            'items' => [['product_id' => $this->product->product_id, 'quantity' => 2, 'unit_price' => 50, 'tax_percentage' => 0, 'project_id' => $a->id]],
        ])->assertSessionHasNoErrors();
        $invoice = SalesInvoice::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
        $this->forgetMessages();
        $this->post(route('sales-invoices.post', $invoice));
        $this->assertNull(session('error'), (string) session('error'));
        $this->assertContains([$other->account_code, 'PRJ-CN-4100', 0.0, 100.0], $this->lines('sales_invoice', $invoice->id));

        $line = $invoice->items()->firstOrFail();
        $this->post(route('sales-returns.store'), ['return_date' => now()->toDateString(), 'customer_id' => $this->customer, 'warehouse_id' => $this->product->warehouse_id,
            'original_invoice_id' => $invoice->id, 'reason' => 'other',
            'items' => [['product_id' => $this->product->product_id, 'original_invoice_item_id' => $line->id, 'return_quantity' => 1, 'unit_price' => 50]]])->assertSessionHasNoErrors();
        $return = \App\Models\SalesInvoiceReturn::where('original_invoice_id', $invoice->id)->latest('id')->firstOrFail();
        $this->post(route('sales-returns.approve', $return));
        $note = CreditNote::where('return_id', $return->id)->firstOrFail();
        $this->post(route('account.credit-notes.approve', $note));
        $this->assertSame('approved', $note->fresh()->status);
        // Existing rule kept, not repaired here: the note debits 4100 with the copied project (C1b flags the difference).
        $this->assertContains(['4100', 'PRJ-CN-4100', 50.0, 0.0], $this->lines('credit_note', $note->id));
    }

    public function test_a_return_from_a_foreign_invoice_keeps_its_currency_and_project(): void
    {
        $a = $this->project('PRJ-CN-USD');
        $this->post(route('sales-invoices.store'), [
            'customer_id' => $this->customer, 'type' => 'product', 'warehouse_id' => $this->product->warehouse_id,
            'invoice_date' => now()->toDateString(), 'due_date' => now()->addWeek()->toDateString(), 'currency_code' => 'USD', 'exchange_rate' => 3.64,
            'items' => [['product_id' => $this->product->product_id, 'quantity' => 2, 'unit_price' => 40, 'tax_percentage' => 0, 'project_id' => $a->id]],
        ])->assertSessionHasNoErrors();
        $invoice = SalesInvoice::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
        $this->post(route('sales-invoices.post', $invoice));
        $line = $invoice->items()->firstOrFail();
        $this->post(route('sales-returns.store'), ['return_date' => now()->toDateString(), 'customer_id' => $this->customer, 'warehouse_id' => $this->product->warehouse_id,
            'original_invoice_id' => $invoice->id, 'reason' => 'other',
            'items' => [['product_id' => $this->product->product_id, 'original_invoice_item_id' => $line->id, 'return_quantity' => 1, 'unit_price' => 40]]])->assertSessionHasNoErrors();
        $return = \App\Models\SalesInvoiceReturn::where('original_invoice_id', $invoice->id)->latest('id')->firstOrFail();
        $this->post(route('sales-returns.approve', $return));
        $note = CreditNote::where('return_id', $return->id)->firstOrFail();
        $this->assertSame(['USD', 3.64, [$a->id]], [$note->currency_code, (float) $note->exchange_rate, $note->items()->pluck('project_id')->all()]);
        $this->post(route('account.credit-notes.approve', $note));
        $this->assertSame(['1100', null, 0.0, round((float) $note->total_amount * 3.64, 2)], array_values(array_filter($this->lines('credit_note', $note->id), fn ($l) => $l[0] === '1100'))[0]);
        $this->assertContains(['4100', 'PRJ-CN-USD', round(40 * 3.64, 2), 0.0], $this->lines('credit_note', $note->id));
    }

    // ----- Expenses and revenues -----

    public function test_an_untagged_expense_and_revenue_post_the_same_lines_as_before(): void
    {
        $this->post(route('account.expenses.store'), $this->moneyRequest('expense'))->assertSessionHasNoErrors();
        $expense = Expense::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
        $this->post(route('account.expenses.approve', $expense))->assertSessionHasNoErrors();
        $this->post(route('account.expenses.post', $expense))->assertSessionHasNoErrors();
        $lines = $this->lines('expense', $expense->id);
        $this->assertSame(['5200', null, 40.0, 0.0], $lines[0]);
        $this->assertSame([null, 0.0, 40.0], array_slice($lines[1], 1));

        $this->post(route('account.revenues.store'), $this->moneyRequest('revenue'))->assertSessionHasNoErrors();
        $revenue = Revenue::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
        $this->post(route('account.revenues.approve', $revenue))->assertSessionHasNoErrors();
        $this->post(route('account.revenues.post', $revenue))->assertSessionHasNoErrors();
        $this->assertSame([[null, 40.0, 0.0], ['4100', null, 0.0, 40.0]], [array_slice($this->lines('revenue', $revenue->id)[0], 1), $this->lines('revenue', $revenue->id)[1]]);
    }

    public function test_expense_and_revenue_projects_tag_only_the_p_and_l_line(): void
    {
        $a = $this->project('PRJ-EXP');
        $this->post(route('account.expenses.store'), $this->moneyRequest('expense', ['project_id' => $a->id]))->assertSessionHasNoErrors();
        $expense = Expense::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
        $this->assertSame($a->id, (int) $expense->project_id);
        $this->post(route('account.expenses.approve', $expense));
        $this->post(route('account.expenses.post', $expense))->assertSessionHasNoErrors();
        $lines = $this->lines('expense', $expense->id);
        $this->assertSame(['5200', 'PRJ-EXP', 40.0, 0.0], $lines[0]);
        $this->assertNull($lines[1][1], 'bank line has no project');

        $this->post(route('account.revenues.store'), $this->moneyRequest('revenue', ['project_id' => $a->id]))->assertSessionHasNoErrors();
        $revenue = Revenue::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
        $this->post(route('account.revenues.approve', $revenue));
        $this->post(route('account.revenues.post', $revenue))->assertSessionHasNoErrors();
        $lines = $this->lines('revenue', $revenue->id);
        $this->assertNull($lines[0][1], 'bank line has no project');
        $this->assertSame(['4100', 'PRJ-EXP', 0.0, 40.0], $lines[1]);
    }

    public function test_expense_projects_are_checked_on_create_edit_and_posting(): void
    {
        $a = $this->project('PRJ-EXP-A');
        $foreign = $this->project('PRJ-EXP-664', 664);
        $closed = $this->project('PRJ-EXP-CLOSED', self::COMPANY, 'closed');
        $this->post(route('account.expenses.store'), $this->moneyRequest('expense', ['project_id' => $foreign->id]))->assertSessionHasErrors('project_id');
        $this->post(route('account.expenses.store'), $this->moneyRequest('expense', ['project_id' => $closed->id]))->assertSessionHasErrors('project_id');
        $this->post(route('account.expenses.store'), $this->moneyRequest('expense', ['project_id' => $a->id, 'chart_of_account_id' => $this->account('1200')]))
            ->assertSessionHasErrors('project_id');

        // A closed project stays on the record that already had it, but cannot be chosen for another.
        $this->post(route('account.expenses.store'), $this->moneyRequest('expense', ['project_id' => $a->id]))->assertSessionHasNoErrors();
        $expense = Expense::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
        $a->forceFill(['status' => 'closed'])->save();
        $this->put(route('account.expenses.update', $expense), $this->moneyRequest('expense', ['project_id' => $a->id, 'amount' => 45]))->assertSessionHasNoErrors();
        $this->assertSame([$a->id, 45.0], [(int) $expense->fresh()->project_id, (float) $expense->fresh()->amount]);
        $this->post(route('account.expenses.store'), $this->moneyRequest('expense', ['project_id' => $a->id]))->assertSessionHasErrors('project_id');

        // Account moved to a balance-sheet account behind the form's back: posting refuses it.
        DB::table('expenses')->where('id', $expense->id)->update(['chart_of_account_id' => $this->account('1200')]);
        $this->post(route('account.expenses.approve', $expense));
        $this->forgetMessages();
        $this->post(route('account.expenses.post', $expense));
        $this->assertSame(0, JournalEntry::where('reference_type', 'expense')->where('reference_id', $expense->id)->count());
    }

    // ----- Manual journals -----

    public function test_an_untagged_manual_journal_posts_as_before_and_a_tagged_one_keeps_its_project(): void
    {
        $this->post(route('double-entry.manual-journal-entries.store'), $this->journalRequest(15))->assertSessionHasNoErrors();
        $plain = $this->latestManual();
        $this->assertSame([null, null], $plain->items()->orderBy('id')->pluck('project_id')->all());

        $a = $this->project('PRJ-MJ');
        $this->post(route('double-entry.manual-journal-entries.store'), $this->journalRequest(15, ['project_id' => $a->id]))->assertSessionHasNoErrors();
        $journal = $this->latestManual();
        $this->assertSame([$a->id, null], $journal->items()->orderBy('id')->pluck('project_id')->all());
        $this->post(route('double-entry.manual-journal-entries.post', $journal->id))->assertSessionHas('success');
        $this->assertSame([$a->id, null], $journal->fresh()->items()->orderBy('id')->pluck('project_id')->all());

        // The Account journal form (second writer) also saves it, and refuses it on a bank line.
        $this->post(route('account.journal-entries.store'), $this->journalRequest(9, [], ['project_id' => $a->id]) + ['currency_code' => $this->base, 'exchange_rate' => 1])
            ->assertSessionHasErrors('items.1.project_id');
        $this->post(route('account.journal-entries.store'), $this->journalRequest(9, ['project_id' => $a->id]) + ['currency_code' => $this->base, 'exchange_rate' => 1])
            ->assertSessionHasNoErrors();
        $this->assertSame([$a->id, null], $this->latestManual()->items()->orderBy('id')->pluck('project_id')->all());
    }

    public function test_manual_journal_edit_keeps_a_closed_project_on_the_same_line_only(): void
    {
        $a = $this->project('PRJ-MJ-EDIT');
        $foreign = $this->project('PRJ-MJ-664', 664);
        $this->post(route('double-entry.manual-journal-entries.store'), $this->journalRequest(15, [], ['project_id' => $a->id]))->assertSessionHasErrors('items.1.project_id');
        $this->post(route('double-entry.manual-journal-entries.store'), $this->journalRequest(15, ['project_id' => $foreign->id]))->assertSessionHasErrors('items.0.project_id');
        $this->post(route('double-entry.manual-journal-entries.store'), $this->journalRequest(15, ['project_id' => $a->id]))->assertSessionHasNoErrors();
        $journal = $this->latestManual();
        [$debit, $credit] = $journal->items()->orderBy('id')->pluck('id')->all();
        $a->forceFill(['status' => 'closed'])->save();

        $this->put(route('double-entry.manual-journal-entries.update', $journal->id), $this->journalRequest(18, ['id' => $debit, 'project_id' => $a->id], ['id' => $credit]))
            ->assertSessionHasNoErrors();
        $this->assertSame([$a->id, null], $journal->fresh()->items()->orderBy('id')->pluck('project_id')->all());

        [$debit, $credit] = $journal->fresh()->items()->orderBy('id')->pluck('id')->all();
        $moved = $this->journalRequest(18, ['id' => $debit], ['id' => $credit]);
        $moved['items'][] = ['account_id' => $this->account('5200'), 'description' => 'New', 'debit_amount' => 1, 'credit_amount' => 0, 'project_id' => $a->id];
        $moved['items'][1]['credit_amount'] = 19;
        $this->put(route('double-entry.manual-journal-entries.update', $journal->id), $moved)->assertSessionHasErrors('items.2.project_id');

        $twice = $this->journalRequest(18, ['id' => $debit, 'project_id' => $a->id], ['id' => $debit]);
        $this->put(route('double-entry.manual-journal-entries.update', $journal->id), $twice)->assertSessionHasErrors();
        $this->assertSame([$a->id, null], $journal->fresh()->items()->orderBy('id')->pluck('project_id')->all());
    }

    public function test_journal_approval_then_posting_keeps_the_saved_project(): void
    {
        $a = $this->project('PRJ-MJ-C3');
        $owner = User::findOrFail(self::COMPANY);
        // The approver exists before approval is switched on: switching on needs a second approver.
        $id = DB::table('users')->insertGetId([
            'name' => '8d approver '.uniqid(), 'email' => '8d-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()),
            'type' => 'staff', 'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $approver = User::findOrFail($id);
        $approver->givePermissionTo(['approve-journal-entries', 'manage-journal-entries']);
        $this->put(route('account.journal-entries.approval-setting'), ['enabled' => true])->assertSessionHasNoErrors();
        $this->post(route('double-entry.manual-journal-entries.store'), $this->journalRequest(21, ['project_id' => $a->id]))->assertSessionHasNoErrors();
        $journal = $this->latestManual();
        $this->assertSame('draft', $journal->status);

        $this->actingAs($approver->fresh())->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($approver->security_version ?? 1))]);
        $this->post(route('account.journal-entries.approve', $journal))->assertSessionHas('success');

        $this->actingAs($owner)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($owner->security_version ?? 1))]);
        $this->post(route('double-entry.manual-journal-entries.post', $journal->id))->assertSessionHas('success');
        $this->assertSame(['posted', [$a->id, null]], [$journal->fresh()->status, $journal->fresh()->items()->orderBy('id')->pluck('project_id')->all()]);
    }

    // ----- Imports -----

    public function test_imports_write_no_project(): void
    {
        // The bulk journal import takes an explicit project_code since C1b (tested below); Zoho history never gets one.
        foreach ([
            'app/Services/ZohoMigration/ZohoJournalWriter.php',
        ] as $file) {
            $this->assertStringNotContainsString('project_id', file_get_contents(base_path($file)), $file);
        }
        foreach (glob(base_path('app/Services/BulkImport/Definitions/*{CreditNote,Expense,Revenue}*.php'), GLOB_BRACE) ?: [] as $file) {
            $this->assertStringNotContainsString('project_id', file_get_contents($file), $file);
        }
        foreach (glob(base_path('app/Services/ZohoMigration/*{CreditNote,Expense}*.php'), GLOB_BRACE) ?: [] as $file) {
            $this->assertStringNotContainsString('project_id', file_get_contents($file), $file);
        }
    }

    /** C1b (#63): bulk journal project_code: debit side if it can carry one, else credit, else refused; update keeps or clears it. */
    public function test_bulk_journal_import_project_code_side_rule_and_update(): void
    {
        $definition = app(\App\Services\BulkImport\Definitions\JournalEntryDefinition::class);
        $project = FinanceProject::forceCreate(['code' => 'PRJ-IMP', 'name' => 'Import project', 'status' => 'active', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $closed = FinanceProject::forceCreate(['code' => 'PRJ-IMP-X', 'name' => 'Closed import project', 'status' => 'closed', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        FinanceProject::forceCreate(['code' => 'PRJ-FOREIGN', 'name' => 'Other company', 'status' => 'active', 'creator_id' => 664, 'created_by' => 664]);
        $row = fn (array $values) => $definition->prepare($values + ['journal_number' => 'C1B-IMP-1', 'journal_date' => now()->toDateString(), 'description' => 'C1b import',
            'debit_account' => '5200', 'credit_account' => '1000', 'amount' => '12', 'status' => 'draft', 'project_code' => 'prj-imp']);
        $lines = fn () => JournalEntry::where('created_by', self::COMPANY)->where('journal_number', 'C1B-IMP-1')->firstOrFail()->items()->orderBy('id')->pluck('project_id')->all();

        $this->assertSame([], $definition->validate($row([]), self::COMPANY));
        $this->assertSame('imported', $definition->import($row([]), 'update', self::COMPANY, self::COMPANY));
        $this->assertSame([$project->id, null], $lines(), 'debit expense line carries it');

        $this->assertSame('updated', $definition->import($row(['debit_account' => '1000', 'credit_account' => '4100']), 'update', self::COMPANY, self::COMPANY));
        $this->assertSame([null, $project->id], $lines(), 'credit income line when the debit side cannot');
        $this->assertSame('updated', $definition->import($row(['project_code' => '']), 'update', self::COMPANY, self::COMPANY));
        $this->assertSame([null, null], $lines(), 'a blank code clears it');

        $this->assertContains('A project can only be set on an income or expense account, and neither account is one.',
            $definition->validate($row(['debit_account' => '1000', 'credit_account' => '2000']), self::COMPANY));
        $this->assertContains('Project code was not found.', $definition->validate($row(['project_code' => 'PRJ-FOREIGN']), self::COMPANY));
        $this->assertContains('Project code was not found.', $definition->validate($row(['project_code' => 'NOPE']), self::COMPANY));
        $this->assertContains('Project PRJ-IMP-X is closed.', $definition->validate($row(['project_code' => 'PRJ-IMP-X']), self::COMPANY));

        JournalEntry::where('created_by', self::COMPANY)->where('journal_number', 'C1B-IMP-1')->firstOrFail()->items()->where('debit_amount', '>', 0)->update(['project_id' => $closed->id]);
        $this->assertSame([], $definition->validate($row(['project_code' => 'PRJ-IMP-X']), self::COMPANY), 'a closed project already on the journal may stay');
    }
}
