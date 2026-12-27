<?php

namespace Tests\Smoke;

use App\Models\SalesInvoice;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\Account\Models\CreditNote;
use Workdo\Account\Models\FinanceProject;
use Workdo\Account\Models\JournalEntry;

/** Shakir #51 (C1a 8b): sales invoice lines carry a project; revenue and COGS are split per project, and an untagged invoice posts as before. */
class FinanceProjectSalesTest extends TestCase
{
    use AuditAssertions;
    use ClosedMonthReports;
    use DatabaseTransactions;

    private const COMPANY = 4;

    private int $customer;

    private object $stock;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signInAsCompany();
        $this->checkFailure = false;
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
        $this->customer = DB::table('sales_invoices')->where('created_by', self::COMPANY)->orderBy('id')->value('customer_id');
        $this->stock = DB::table('warehouse_stocks')->join('warehouses', 'warehouses.id', '=', 'warehouse_stocks.warehouse_id')
            ->where('warehouses.created_by', self::COMPANY)->where('quantity', '>', 10)->first(['product_id', 'warehouse_id']);
        DB::table('product_service_items')->where('id', $this->stock->product_id)->update(['purchase_price' => 10.01]);
        $this->base = app(\Workdo\Account\Services\CurrencyConversionService::class)->baseCurrency(self::COMPANY);
    }

    private function project(string $code, int $company = self::COMPANY, string $status = 'active'): FinanceProject
    {
        return FinanceProject::forceCreate(['code' => $code, 'name' => $code, 'status' => $status, 'creator_id' => $company, 'created_by' => $company]);
    }

    private function store(array $items, array $values = [])
    {
        return $this->post(route('sales-invoices.store'), $values + [
            'customer_id' => $this->customer, 'type' => 'product', 'warehouse_id' => $this->stock->warehouse_id,
            'invoice_date' => now()->toDateString(), 'due_date' => now()->addWeek()->toDateString(),
            'currency_code' => $this->base, 'exchange_rate' => 1, 'items' => $items,
        ]);
    }

    private function invoice(array $items, array $values = []): SalesInvoice
    {
        $this->store($items, $values)->assertSessionHasNoErrors();

        return SalesInvoice::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
    }

    private function postInvoice(SalesInvoice $invoice): void
    {
        $this->forgetMessages();
        $this->post(route('sales-invoices.post', $invoice));
        $this->assertNull(session('error'), (string) session('error'));
    }

    /** [account code, project code or null, debit, credit] per line, in posting order. */
    private function lines(string $type, int $id): array
    {
        $journal = JournalEntry::where('created_by', self::COMPANY)->where('reference_type', $type)->where('reference_id', $id)->firstOrFail();

        return $journal->items()->orderBy('id')->get()->map(fn ($line) => [
            DB::table('chart_of_accounts')->where('id', $line->account_id)->value('account_code'),
            $line->project_id ? FinanceProject::find($line->project_id)->code : null,
            (float) $line->debit_amount, (float) $line->credit_amount,
        ])->all();
    }

    private function threeLines(?int $a = null, ?int $b = null): array
    {
        return [
            ['product_id' => $this->stock->product_id, 'quantity' => 3, 'unit_price' => 100, 'discount_type' => 'percentage', 'discount_value' => 10, 'discount_percentage' => 10,
                'tax_percentage' => 5, 'taxes' => [['tax_name' => 'VAT', 'tax_rate' => 5]], 'project_id' => $a],
            ['product_id' => $this->stock->product_id, 'quantity' => 1, 'unit_price' => 40, 'discount_type' => 'fixed', 'discount_value' => 5, 'tax_percentage' => 0, 'project_id' => $b],
            ['product_id' => null, 'item_name' => 'Delivery', 'quantity' => 1, 'unit_price' => 25, 'tax_percentage' => 0],
        ];
    }

    public function test_an_invoice_without_projects_posts_the_same_journal_as_before(): void
    {
        $invoice = $this->invoice($this->threeLines());
        $this->postInvoice($invoice);
        // 3 x 100 - 10% = 270, tax 13.50; 40 - 5 = 35; 25. Revenue 330, AR 343.50.
        $revenueCode = DB::table('chart_of_accounts')->where('id', JournalEntry::where('reference_type', 'sales_invoice')->where('reference_id', $invoice->id)->firstOrFail()->items()->orderBy('id')->skip(1)->value('account_id'))->value('account_code');
        $this->assertSame([['1100', null, 343.5, 0.0], [$revenueCode, null, 0.0, 330.0], ['2210', null, 0.0, 13.5]], $this->lines('sales_invoice', $invoice->id));
        // COGS: 4 x 10.01 = 40.04, one debit and one credit as before.
        $this->assertSame([['5100', null, 40.04, 0.0], ['1200', null, 0.0, 40.04]], $this->lines('sales_invoice_cogs', $invoice->id));
    }

    public function test_revenue_and_cogs_are_split_per_project_and_add_up_to_the_cent(): void
    {
        $a = $this->project('PRJ-A');
        $b = $this->project('PRJ-B');
        $invoice = $this->invoice($this->threeLines($a->id, $b->id));
        $this->assertSame([$a->id, $b->id, null], $invoice->items()->orderBy('id')->pluck('project_id')->all());
        $this->postInvoice($invoice);

        $lines = $this->lines('sales_invoice', $invoice->id);
        $this->assertSame(['1100', null, 343.5, 0.0], $lines[0]);
        $this->assertSame([[null, 270.0], [null, 35.0], [null, 25.0]], [[null, $lines[1][3]], [null, $lines[2][3]], [null, $lines[3][3]]]);
        $this->assertSame(['PRJ-A', 'PRJ-B', null], [$lines[1][1], $lines[2][1], $lines[3][1]]);
        $this->assertSame(['2210', null, 0.0, 13.5], $lines[4]);

        // COGS 3 x 10.01 = 30.03 for A and 1 x 10.01 for B; inventory stays one unassigned credit of 40.04.
        $cogs = $this->lines('sales_invoice_cogs', $invoice->id);
        $this->assertSame([['5100', 'PRJ-A', 30.03, 0.0], ['5100', 'PRJ-B', 10.01, 0.0], ['1200', null, 0.0, 40.04]], $cogs);
    }

    public function test_a_foreign_currency_rounding_difference_goes_to_the_last_group(): void
    {
        $a = $this->project('PRJ-FX-A');
        $b = $this->project('PRJ-FX-B');
        $line = fn ($project) => ['product_id' => null, 'item_name' => 'Advice', 'quantity' => 1, 'unit_price' => 10.01, 'tax_percentage' => 0, 'project_id' => $project];
        $invoice = $this->invoice([$line($a->id), $line($b->id), $line(null)], ['type' => 'service', 'warehouse_id' => null,
            'currency_code' => $this->base === 'USD' ? 'EUR' : 'USD', 'exchange_rate' => 3.333]);
        $this->postInvoice($invoice);

        $lines = $this->lines('service_invoice', $invoice->id);
        $credits = array_map(fn ($line) => [$line[1], $line[3]], array_slice($lines, 1));
        // 30.03 x 3.333 = 100.09; 100.09 / 3 = 33.36, 33.36, and the unassigned group takes 33.37.
        $this->assertSame([['PRJ-FX-A', 33.36], ['PRJ-FX-B', 33.36], [null, 33.37]], $credits);
        $this->assertSame($lines[0][2], round(array_sum(array_column($credits, 1)), 2));
    }

    public function test_a_tagged_invoice_whose_header_does_not_match_its_lines_is_refused(): void
    {
        $a = $this->project('PRJ-MISMATCH');
        $invoice = $this->invoice($this->threeLines($a->id));
        // The imported shape: a header discount that is not the sum of the line discounts.
        $invoice->forceFill(['discount_amount' => 40, 'total_amount' => (float) $invoice->total_amount - 5, 'balance_amount' => (float) $invoice->total_amount - 5])->save();
        $this->forgetMessages();
        $this->post(route('sales-invoices.post', $invoice));
        $this->assertStringContainsString('does not match its lines', (string) session('error'));
        $this->assertFalse(JournalEntry::where('reference_type', 'sales_invoice')->where('reference_id', $invoice->id)->exists());
        $this->assertSame('draft', $invoice->fresh()->status);
    }

    public function test_a_project_line_worth_nothing_is_left_out(): void
    {
        $a = $this->project('PRJ-ZERO');
        $invoice = $this->invoice([
            ['product_id' => null, 'item_name' => 'Free item', 'quantity' => 1, 'unit_price' => 0, 'tax_percentage' => 0, 'project_id' => $a->id],
            ['product_id' => null, 'item_name' => 'Paid item', 'quantity' => 1, 'unit_price' => 50, 'tax_percentage' => 0],
        ], ['type' => 'service', 'warehouse_id' => null]);
        $this->postInvoice($invoice);
        $lines = $this->lines('service_invoice', $invoice->id);
        $this->assertCount(2, $lines);
        $this->assertSame([null, 0.0, 50.0], array_slice($lines[1], 1));
    }

    public function test_the_form_refuses_another_company_s_project_and_a_closed_one_as_a_new_choice(): void
    {
        $foreign = $this->project('PRJ-ELSE', 664);
        $closed = $this->project('PRJ-SHUT', self::COMPANY, 'closed');
        $line = fn ($project) => [['product_id' => null, 'item_name' => 'Advice', 'quantity' => 1, 'unit_price' => 10, 'tax_percentage' => 0, 'project_id' => $project]];
        $count = SalesInvoice::where('created_by', self::COMPANY)->count();

        $this->store($line($foreign->id), ['type' => 'service', 'warehouse_id' => null])->assertSessionHasErrors('items.0.project_id');
        $this->store($line($closed->id), ['type' => 'service', 'warehouse_id' => null])->assertSessionHasErrors('items.0.project_id');
        $this->assertSame($count, SalesInvoice::where('created_by', self::COMPANY)->count());
    }

    public function test_a_closed_project_stays_on_its_own_line_when_a_draft_is_edited_but_cannot_move(): void
    {
        $project = $this->project('PRJ-KEEP');
        $invoice = $this->invoice([
            ['product_id' => null, 'item_name' => 'First', 'quantity' => 1, 'unit_price' => 10, 'tax_percentage' => 0, 'project_id' => $project->id],
            ['product_id' => null, 'item_name' => 'Second', 'quantity' => 1, 'unit_price' => 20, 'tax_percentage' => 0],
        ], ['type' => 'service', 'warehouse_id' => null]);
        $project->forceFill(['status' => 'closed'])->save();
        [$first, $second] = $invoice->items()->orderBy('id')->get()->all();
        $payload = fn (array $items) => [
            'customer_id' => $this->customer, 'invoice_date' => now()->toDateString(), 'due_date' => now()->addWeek()->toDateString(),
            'currency_code' => $this->base, 'exchange_rate' => 1, 'items' => $items,
        ];
        $row = fn ($line, $projectId, $price) => ['id' => $line->id, 'product_id' => null, 'item_name' => $line->item_name, 'quantity' => 1, 'unit_price' => $price, 'tax_percentage' => 0, 'project_id' => $projectId];

        // Kept on the same line while other values change.
        $this->put(route('sales-invoices.update', $invoice), $payload([$row($first, $project->id, 15), $row($second, null, 20)]))->assertSessionHasNoErrors();
        $this->assertSame([$project->id, null], $invoice->items()->orderBy('id')->pluck('project_id')->all());

        // Moving it to the other line is refused, and nothing changes.
        [$first, $second] = $invoice->items()->orderBy('id')->get()->all();
        $this->put(route('sales-invoices.update', $invoice), $payload([$row($first, null, 15), $row($second, $project->id, 20)]))->assertSessionHasErrors('items.1.project_id');
        $this->assertSame([$project->id, null], $invoice->items()->orderBy('id')->pluck('project_id')->all());

        // A copy may not take the closed project.
        $before = SalesInvoice::where('created_by', self::COMPANY)->count();
        $this->forgetMessages();
        $this->post(route('sales-invoices.duplicate', $invoice));
        $this->assertStringContainsString('PRJ-KEEP', (string) session('error'));
        $this->assertSame($before, SalesInvoice::where('created_by', self::COMPANY)->count());
    }

    public function test_posting_refuses_a_project_of_another_company_placed_on_a_line(): void
    {
        $foreign = $this->project('PRJ-SNEAK', 664);
        $invoice = $this->invoice([['product_id' => null, 'item_name' => 'Advice', 'quantity' => 1, 'unit_price' => 10, 'tax_percentage' => 0]], ['type' => 'service', 'warehouse_id' => null]);
        DB::table('sales_invoice_items')->where('invoice_id', $invoice->id)->update(['project_id' => $foreign->id]);
        $this->forgetMessages();
        $this->post(route('sales-invoices.post', $invoice));
        $this->assertNotNull(session('error') ?? session('errors'));
        $this->assertFalse(JournalEntry::where('reference_type', 'service_invoice')->where('reference_id', $invoice->id)->exists());
    }

    public function test_cancelling_reverses_each_project_line_and_the_credit_note_keeps_the_projects(): void
    {
        $a = $this->project('PRJ-CANCEL');
        $from = now()->subMonthNoOverflow()->startOfMonth()->toDateString();
        $to = now()->subMonthNoOverflow()->endOfMonth()->toDateString();
        $invoice = $this->invoice($this->threeLines($a->id), ['invoice_date' => $from, 'due_date' => $to]);
        $this->postInvoice($invoice);
        $this->closeThrough(self::COMPANY, $to);

        $this->forgetMessages();
        $this->post(route('sales-invoices.cancel', $invoice), ['reason' => 'Wrong customer']);
        $this->assertNull(session('error'), (string) session('error'));

        $original = JournalEntry::where('reference_type', 'sales_invoice')->where('reference_id', $invoice->id)->firstOrFail();
        $reversal = JournalEntry::where('reversal_of_id', $original->id)->firstOrFail();
        $this->assertEquals(270, (float) $reversal->items()->where('project_id', $a->id)->sum('debit_amount'));
        $cogs = JournalEntry::where('reference_type', 'sales_invoice_cogs')->where('reference_id', $invoice->id)->firstOrFail();
        $this->assertEquals(30.03, (float) JournalEntry::where('reversal_of_id', $cogs->id)->firstOrFail()->items()->where('project_id', $a->id)->sum('credit_amount'));
        $note = CreditNote::where('invoice_id', $invoice->id)->firstOrFail();
        $this->assertSame([$a->id, null, null], $note->items()->orderBy('id')->pluck('project_id')->all());
    }

    public function test_an_untagged_foreign_currency_invoice_keeps_one_revenue_line(): void
    {
        $line = ['product_id' => null, 'item_name' => 'Advice', 'quantity' => 3, 'unit_price' => 33.33, 'tax_percentage' => 5, 'taxes' => [['tax_name' => 'VAT', 'tax_rate' => 5]]];
        $invoice = $this->invoice([$line], ['type' => 'service', 'warehouse_id' => null, 'currency_code' => $this->base === 'USD' ? 'EUR' : 'USD', 'exchange_rate' => 3.6415]);
        $this->postInvoice($invoice);
        $lines = $this->lines('service_invoice', $invoice->id);
        // 99.99 x 3.6415 = 364.11; tax 5.00 x 3.6415 = 18.21; AR 104.99 x 3.6415 = 382.32.
        $this->assertSame([[null, 382.32, 0.0], [null, 0.0, 364.11], [null, 0.0, 18.21]], array_map(fn ($line) => array_slice($line, 1), $lines));
    }

    public function test_the_repair_command_recreates_a_missing_tagged_revenue_journal_with_the_split(): void
    {
        $a = $this->project('PRJ-REPAIR');
        $invoice = $this->invoice($this->threeLines($a->id));
        $this->postInvoice($invoice);
        $journal = JournalEntry::where('reference_type', 'sales_invoice')->where('reference_id', $invoice->id)->firstOrFail();
        $before = $this->lines('sales_invoice', $invoice->id);
        $cogs = JournalEntry::where('reference_type', 'sales_invoice_cogs')->where('reference_id', $invoice->id)->count();
        $journal->items()->delete();
        $journal->delete();

        \Illuminate\Support\Facades\Artisan::call('double-entry:repair-reports', ['--company' => self::COMPANY]);
        $this->assertSame($before, $this->lines('sales_invoice', $invoice->id));
        $this->assertSame($cogs, JournalEntry::where('reference_type', 'sales_invoice_cogs')->where('reference_id', $invoice->id)->count());
    }

    public function test_a_recurring_copy_keeps_an_active_project_and_drops_a_closed_one(): void
    {
        $open = $this->project('PRJ-RECUR-OPEN');
        $closed = $this->project('PRJ-RECUR-SHUT');
        $invoice = $this->invoice([
            ['product_id' => null, 'item_name' => 'Monthly A', 'quantity' => 1, 'unit_price' => 10, 'tax_percentage' => 0, 'project_id' => $open->id],
            ['product_id' => null, 'item_name' => 'Monthly B', 'quantity' => 1, 'unit_price' => 20, 'tax_percentage' => 0, 'project_id' => $closed->id],
        ], ['type' => 'service', 'warehouse_id' => null, 'invoice_date' => '2026-01-31', 'due_date' => '2026-02-15']);
        $closed->forceFill(['status' => 'closed'])->save();
        \Workdo\RecurringInvoiceBill\Models\RecurringSalesPurchaseInvoice::where('invoice_id', $invoice->id)->delete();
        $service = app(\Workdo\RecurringInvoiceBill\Services\RecurringScheduleService::class);
        $service->save(new \Illuminate\Http\Request(['recurring_duration' => '1 month', 'cycles' => 1]), $invoice, 'sales');
        $schedule = \Workdo\RecurringInvoiceBill\Models\RecurringSalesPurchaseInvoice::where('invoice_id', $invoice->id)->where('invoice_type', 'sales')->firstOrFail();

        $service->generate($schedule->id);
        $copy = SalesInvoice::findOrFail($schedule->fresh()->duplicateIds()[0]);
        $this->assertSame([$open->id, null], $copy->items()->orderBy('id')->pluck('project_id')->all());
    }

    public function test_invoices_converted_from_a_proposal_and_a_retainer_start_with_no_project(): void
    {
        $proposal = $this->make(\App\Models\SalesProposal::class, ['subtotal' => 100, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 100, 'status' => 'accepted',
            'proposal_date' => now(), 'due_date' => now()->addDays(5), 'customer_id' => $this->customer, 'warehouse_id' => $this->stock->warehouse_id, 'type' => 'product']);
        $proposal->items()->create(['product_id' => $this->stock->product_id, 'quantity' => 2, 'unit_price' => 50, 'tax_percentage' => 0, 'tax_amount' => 0, 'total_amount' => 100]);
        $this->forgetMessages();
        $this->post(route('sales-proposals.convert-to-invoice', $proposal));
        $this->assertNull(session('error'), (string) session('error'));
        $fromProposal = SalesInvoice::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
        $this->assertSame([null], $fromProposal->items()->pluck('project_id')->all());

        $retainer = $this->make(\Workdo\Retainer\Models\SalesRetainer::class, ['subtotal' => 100, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 100, 'status' => 'accepted',
            'retainer_date' => now(), 'due_date' => now()->addDays(5), 'customer_id' => $this->customer, 'warehouse_id' => $this->stock->warehouse_id, 'paid_amount' => 0, 'balance_amount' => 100]);
        $retainer->items()->create(['product_id' => $this->stock->product_id, 'quantity' => 2, 'unit_price' => 50, 'tax_percentage' => 0, 'tax_amount' => 0, 'total_amount' => 100]);
        $bank = DB::table('bank_accounts')->where('created_by', self::COMPANY)->whereNotNull('gl_account_id')->value('id');
        $this->post(route('retainer-payments.store'), ['payment_date' => now()->toDateString(), 'customer_id' => $this->customer, 'bank_account_id' => $bank,
            'payment_amount' => 10, 'allocations' => [['retainer_id' => $retainer->id, 'amount' => 10]]])->assertSessionHasNoErrors();
        $payment = \Workdo\Retainer\Models\SalesRetainerPayment::whereHas('allocations', fn ($query) => $query->where('retainer_id', $retainer->id))->firstOrFail();
        $this->patch(route('retainer-payments.update-status', $payment), ['status' => 'cleared']);
        $this->forgetMessages();
        $this->post(route('retainers.convert-to-invoice', $retainer));
        $this->assertNull(session('error'), (string) session('error'));
        $fromRetainer = SalesInvoice::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
        $this->assertNotSame($fromProposal->id, $fromRetainer->id);
        $this->assertSame([null], $fromRetainer->items()->pluck('project_id')->all());
    }

    public function test_an_ordinary_return_credit_note_copies_the_original_line_project(): void
    {
        $a = $this->project('PRJ-RETURN');
        $invoice = $this->invoice($this->threeLines($a->id));
        $this->postInvoice($invoice);
        $tagged = $invoice->items()->orderBy('id')->firstOrFail();

        $this->forgetMessages();
        $this->post(route('sales-returns.store'), ['return_date' => now()->toDateString(), 'customer_id' => $this->customer, 'warehouse_id' => $this->stock->warehouse_id,
            'original_invoice_id' => $invoice->id, 'reason' => 'other',
            'items' => [['product_id' => $this->stock->product_id, 'original_invoice_item_id' => $tagged->id, 'return_quantity' => 1, 'unit_price' => 100]]])->assertSessionHasNoErrors();
        $return = \App\Models\SalesInvoiceReturn::where('original_invoice_id', $invoice->id)->latest('id')->firstOrFail();
        // Approval may report a mail failure in tests; the statuses below are what matter.
        $this->post(route('sales-returns.approve', $return));
        $this->assertSame('approved', $return->fresh()->status);
        $note = CreditNote::where('return_id', $return->id)->firstOrFail();
        $this->post(route('account.credit-notes.approve', $note));
        $this->assertSame('approved', $note->fresh()->status);

        // 8d: the return note copies the project of the original invoice line, and its revenue debit carries it.
        $this->assertSame([$a->id], $note->items()->pluck('project_id')->all());
        $journal = JournalEntry::where('created_by', self::COMPANY)->where('reference_type', 'credit_note')->where('reference_id', $note->id)->firstOrFail();
        $tagged = $journal->items()->whereNotNull('project_id')->get();
        $this->assertNotEmpty($tagged);
        $this->assertSame([$a->id], $tagged->pluck('project_id')->unique()->values()->all());
    }

    /** Stage 9 review fix: an original line id may be sent once and must belong to the invoice. */
    public function test_invoice_edit_refuses_a_line_id_sent_twice_or_from_another_invoice(): void
    {
        $a = $this->project('PRJ-EDIT-IDS');
        $invoice = $this->invoice($this->threeLines($a->id));
        $other = $this->invoice($this->threeLines());
        $a->forceFill(['status' => 'closed'])->save();
        $lines = $invoice->items()->orderBy('id')->get();
        $payload = fn (array $items) => ['customer_id' => $this->customer, 'type' => 'product', 'warehouse_id' => $this->stock->warehouse_id,
            'invoice_date' => now()->toDateString(), 'due_date' => now()->addWeek()->toDateString(), 'currency_code' => $this->base, 'exchange_rate' => 1, 'items' => $items];
        $line = fn ($row, array $extra = []) => $extra + ['id' => $row->id, 'product_id' => $row->product_id, 'item_name' => $row->item_name, 'quantity' => $row->quantity,
            'unit_price' => (float) $row->unit_price, 'tax_percentage' => 0, 'project_id' => $row->project_id];

        $this->put(route('sales-invoices.update', $invoice), $payload([$line($lines[0]), $line($lines[0], ['project_id' => $a->id])]))->assertSessionHasErrors('items');
        $this->put(route('sales-invoices.update', $invoice), $payload([$line($lines[0]), $line($other->items()->firstOrFail(), ['project_id' => $a->id])]))->assertSessionHasErrors('items');
        $this->assertSame(3, $invoice->items()->count(), 'nothing replaced');
        $this->assertSame([$a->id], $invoice->items()->whereNotNull('project_id')->pluck('project_id')->all());

        $this->put(route('sales-invoices.update', $invoice), $payload([$line($lines[0]), $line($lines[1])]))->assertSessionHasNoErrors();
        $this->assertSame([$a->id, null], $invoice->items()->orderBy('id')->pluck('project_id')->all());
    }
}
