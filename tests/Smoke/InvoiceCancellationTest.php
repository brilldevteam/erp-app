<?php

namespace Tests\Smoke;

use App\Models\SalesInvoice;
use App\Models\SalesInvoiceReturn;
use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\CreditNote;
use Workdo\Account\Models\CustomerPayment;
use Workdo\Account\Models\JournalEntry;

/** An unpaid invoice of a closed month is cancelled with a credit note in an open month, and the closed month stays as it is. */
class InvoiceCancellationTest extends TestCase
{
    use AuditAssertions;
    use ClosedMonthReports;
    use DatabaseTransactions;

    private const COMPANY = 4;

    private int $customer;

    private object $stock;

    private string $from;

    private string $to;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signInAsCompany();
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
        $this->customer = DB::table('sales_invoices')->where('created_by', self::COMPANY)->orderBy('id')->value('customer_id');
        $this->stock = DB::table('warehouse_stocks')->join('warehouses', 'warehouses.id', '=', 'warehouse_stocks.warehouse_id')
            ->where('warehouses.created_by', self::COMPANY)->where('quantity', '>', 5)->first(['product_id', 'warehouse_id']);
        DB::table('product_service_items')->where('id', $this->stock->product_id)->update(['purchase_price' => 30]);
        $this->from = now()->subMonthNoOverflow()->startOfMonth()->toDateString();
        $this->to = now()->subMonthNoOverflow()->endOfMonth()->toDateString();
    }

    /** Made and posted on the real pages, in last month. */
    private function postedInvoice(array $values = []): SalesInvoice
    {
        $this->checkFailure = false;
        $this->ok($this->post(route('sales-invoices.store'), $values + [
            'customer_id' => $this->customer, 'type' => 'product', 'warehouse_id' => $this->stock->warehouse_id, 'invoice_date' => $this->from, 'due_date' => $this->to,
            'currency_code' => app(\Workdo\Account\Services\CurrencyConversionService::class)->baseCurrency(self::COMPANY), 'exchange_rate' => 1,
            'items' => [
                ['product_id' => $this->stock->product_id, 'quantity' => 3, 'unit_price' => 100, 'discount_type' => 'percentage', 'discount_value' => 10, 'discount_percentage' => 10,
                    'tax_percentage' => 5, 'taxes' => [['tax_name' => 'VAT', 'tax_rate' => 5]]],
                ['product_id' => $this->stock->product_id, 'description' => 'Second line', 'quantity' => 1, 'unit_price' => 40, 'discount_type' => 'fixed', 'discount_value' => 5, 'tax_percentage' => 0],
                // Typed without a product: it has no stock, and once kept the invoice from being posted.
                ['product_id' => null, 'item_name' => 'Delivery', 'description' => 'By truck', 'quantity' => 1, 'unit_price' => 25, 'tax_percentage' => 0],
            ],
        ]));
        $invoice = SalesInvoice::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
        $response = $this->post(route('sales-invoices.post', $invoice));
        $this->assertNull(session('error'));
        $this->ok($response);
        $this->checkFailure = true;
        $this->mark();

        return $invoice->fresh();
    }

    private function cancel(SalesInvoice $invoice, array $data = [])
    {
        $this->forgetMessages();

        return $this->post(route('sales-invoices.cancel', $invoice), $data + ['reason' => 'Wrong customer']);
    }

    private function balance(string $code): float
    {
        return round((float) DB::table('journal_entry_items as i')->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')->join('chart_of_accounts as a', 'a.id', '=', 'i.account_id')
            ->where('j.created_by', self::COMPANY)->where('j.status', 'posted')->where('a.account_code', $code)->sum(DB::raw('i.debit_amount - i.credit_amount')), 2);
    }

    private function inStock(): float
    {
        return (float) DB::table('warehouse_stocks')->where((array) $this->stock)->sum('quantity');
    }

    /** The receivables by customer less the control account in the books. */
    private function receivableDifference(): float
    {
        $report = $this->getJson(route('double-entry.reports.finance.show', ['report' => 'ar-reconciliation']))->assertOk()->json();

        return (float) collect(data_get($report, 'summary') ?? data_get($report, 'data.summary'))->last()['value'];
    }

    /** The sales register shows what is paid today, also for an old invoice that is paid later; everything else must stay. */
    private function closedMonth(): array
    {
        $reports = $this->reportsOf($this->from, $this->to);
        $register = json_decode($reports['sales-register'], true);
        array_walk_recursive($register, function (&$value, $key) {
            $value = in_array($key, ['paid', 'balance', 'balance_base', 'status'], true) ? null : $value;
        });
        $reports['sales-register'] = json_encode(collect($register)->except('summary'));
        // DSO by customer group uses today's unpaid balances (as its note says), so it moves when an old invoice is settled.
        unset($reports['dso-by-customer-group']);

        return $reports;
    }

    /** Every account of the invoice is back where it was, and the closed month did not move. */
    private function assertCancelled(SalesInvoice $invoice, array $reports, string $day): CreditNote
    {
        $note = CreditNote::where('invoice_id', $invoice->id)->with('items.taxes')->sole();
        foreach (['subtotal', 'tax_amount', 'discount_amount', 'total_amount', 'currency_code', 'exchange_rate', 'base_amount', 'customer_id'] as $field) {
            $this->assertEquals($invoice->{$field}, $note->{$field}, $field);
        }
        $this->assertSame(['applied', $day, 0.0], [$note->status, $note->credit_note_date->toDateString(), (float) $note->balance_amount]);
        $fresh = $invoice->fresh();
        $this->assertSame(['paid', 0.0, $invoice->invoice_date->toDateString()], [$fresh->status, (float) $fresh->balance_amount, $fresh->invoice_date->toDateString()]);

        $originals = JournalEntry::where('created_by', self::COMPANY)->where('reference_id', $invoice->id)->whereIn('reference_type', ['sales_invoice', 'service_invoice', 'sales_invoice_cogs'])->get();
        $reversals = JournalEntry::whereIn('reversal_of_id', $originals->pluck('id'))->get();
        $this->assertNotEmpty($originals);
        $this->assertSame($originals->count(), $reversals->count());
        $this->assertSame(['posted'], $originals->concat($reversals)->pluck('status')->unique()->all());
        $this->assertSame([$day], $reversals->map(fn ($journal) => $journal->journal_date->toDateString())->unique()->all());
        $this->assertSame([], DB::table('journal_entry_items')->whereIn('journal_entry_id', $originals->concat($reversals)->pluck('id'))->groupBy('account_id')
            ->havingRaw('ABS(SUM(debit_amount - credit_amount)) > 0.004')->pluck('account_id')->all());

        $payment = CustomerPayment::whereHas('allocations', fn ($query) => $query->where('invoice_id', $invoice->id))->sole();
        $this->assertSame([0.0, 'cleared', $day], [(float) $payment->payment_amount, $payment->status, $payment->payment_date->toDateString()]);
        $this->assertSame(0, DB::table('bank_transactions')->where('reference_number', $payment->payment_number)->count());
        $this->assertSame([], array_keys(array_diff_assoc($this->closedMonth(), $reports)), 'A report of the closed month changed.');

        return $note;
    }

    public function test_an_invoice_with_tax_discount_stock_and_a_typed_line_is_cancelled(): void
    {
        $stock = $this->inStock();
        $before = [$this->balance('1100'), $this->balance('1200'), $this->balance('5100'), $this->balance('2210'), $this->balance('4100')];
        $difference = $this->receivableDifference();
        $balances = fn () => DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->orderBy('id')->pluck('current_balance', 'id')->all();
        $current = $balances();
        $invoice = $this->postedInvoice();
        $this->assertGreaterThan(0, (float) $invoice->tax_amount);
        $this->assertGreaterThan(0, (float) $invoice->discount_amount);
        $this->assertEquals($stock - 4, $this->inStock());
        $this->assertEquals($before[2] + 120, $this->balance('5100'));
        // The cost that comes back is the cost of the sale, not the price of today.
        DB::table('product_service_items')->where('id', $this->stock->product_id)->update(['purchase_price' => 77]);

        $journalsBefore = DB::table('journal_entries')->count();
        $stockBefore = $this->inStock();
        $this->cancel($invoice)->assertSessionHas('error', 'The month of this document is open. Use Revert to Draft instead.');
        // A direct request in an open month changes nothing: no note, no journal, no stock, still posted (release check S3).
        $this->assertSame(0, CreditNote::where('invoice_id', $invoice->id)->count());
        $this->assertSame($journalsBefore, DB::table('journal_entries')->count());
        $this->assertEquals($stockBefore, $this->inStock());
        $this->assertSame('posted', $invoice->fresh()->status);
        $this->assertFalse($this->get(route('sales-invoices.show', $invoice))->viewData('page')['props']['monthClosed']);
        $this->closeThrough(self::COMPANY, $this->to);
        $this->mark();
        $reports = $this->closedMonth();
        $page = $this->get(route('sales-invoices.show', $invoice))->viewData('page')['props'];
        $this->assertSame([true, $this->to], [$page['monthClosed'], $page['closedThrough']]);

        foreach ([$this->to => 'is closed', now()->addDay()->toDateString() => 'Choose a date'] as $date => $message) {
            $this->cancel($invoice, ['date' => $date])->assertSessionHas('error', fn ($text) => str_contains($text, $message));
        }
        $this->cancel($invoice, ['reason' => ''])->assertSessionHasErrors('reason');
        $this->assertSame(0, CreditNote::where('invoice_id', $invoice->id)->count());

        $this->ok($this->cancel($invoice));
        $this->assertSame(['credit_note created', 'customer_payment created', 'sales_invoice cancelled'], $this->recorded());
        $note = $this->assertCancelled($invoice, $reports, now()->toDateString());
        $this->assertSame([[3, 'VAT', 10.0, 30.0, null], [1, null, 0.0, 5.0, null], [1, null, 0.0, 0.0, 'Delivery']], $note->items->map(fn ($line) => [(int) $line->quantity, $line->taxes->first()?->tax_name, (float) $line->discount_percentage, (float) $line->discount_amount, $line->item_name])->all());
        $this->assertEquals($stock, $this->inStock());
        $this->assertSame($before, [$this->balance('1100'), $this->balance('1200'), $this->balance('5100'), $this->balance('2210'), $this->balance('4100')]);
        $this->assertSame($difference, $this->receivableDifference());
        $this->assertEquals($current, $balances());

        // The pages show the link both ways.
        $history = $this->get(route('sales-invoices.show', $invoice))->viewData('page')['props']['invoice']['status_history'];
        $this->assertSame($note->credit_note_number, collect($history)->firstWhere('action', 'cancelled')['metadata']['credit_note_number']);
        $this->assertSame($invoice->invoice_number, $this->get(route('account.credit-notes.show', $note))->viewData('page')['props']['creditNote']['invoice']['invoice_number']);

        // Nothing more can be done with it, and the repair finds nothing to add.
        $this->cancel($invoice)->assertSessionHas('error', 'This invoice is already cancelled.');
        $this->post(route('sales-returns.store'), ['return_date' => now()->toDateString(), 'customer_id' => $this->customer, 'warehouse_id' => $this->stock->warehouse_id, 'original_invoice_id' => $invoice->id,
            'reason' => 'other', 'items' => [['product_id' => $this->stock->product_id, 'original_invoice_item_id' => $invoice->items()->first()->id, 'return_quantity' => 1, 'unit_price' => 100]]])
            ->assertSessionHasErrors(['original_invoice_id' => 'This invoice is already cancelled.']);
        $this->assertSame(0, SalesInvoiceReturn::where('original_invoice_id', $invoice->id)->count());
        $this->assertNotContains($invoice->id, collect($this->get(route('sales-returns.create'))->viewData('page')['props']['invoices'])->pluck('id')->all());
    }

    public function test_a_service_invoice_in_another_currency_with_its_own_revenue_account_on_a_chosen_day(): void
    {
        $day = now()->startOfMonth()->toDateString();
        $revenue = ChartOfAccount::salesRevenueOptions(self::COMPANY)->whereNotIn('account_code', ['4100', '4200'])->firstOrFail();
        $base = app(\Workdo\Account\Services\CurrencyConversionService::class)->baseCurrency(self::COMPANY);
        $before = [$this->balance('1100'), $this->balance($revenue->account_code)];
        $invoice = $this->postedInvoice(['type' => 'service', 'warehouse_id' => null, 'currency_code' => $base === 'USD' ? 'EUR' : 'USD', 'exchange_rate' => 3.6415, 'revenue_account_id' => $revenue->id,
            'items' => [['product_id' => null, 'item_name' => 'Advice', 'description' => 'By phone', 'quantity' => 3, 'unit_price' => 33.33, 'tax_percentage' => 5, 'taxes' => [['tax_name' => 'VAT', 'tax_rate' => 5]]]]]);
        $this->assertNotEquals($before[1], $this->balance($revenue->account_code));
        $this->closeThrough(self::COMPANY, $this->to);
        $reports = $this->closedMonth();

        $this->ok($this->cancel($invoice, ['date' => $day]));
        $line = $this->assertCancelled($invoice, $reports, $day)->items->sole();
        $this->assertSame([null, 'Advice', 'By phone', 'VAT'], [$line->product_id, $line->item_name, $line->description, $line->taxes->sole()->tax_name]);
        $this->assertSame($before, [$this->balance('1100'), $this->balance($revenue->account_code)]);
        $this->assertSame(0.0, (float) DB::table('customer_payment_allocations')->where('invoice_id', $invoice->id)->value('exchange_difference'));
    }

    public function test_the_repair_command_adds_nothing_to_a_cancelled_invoice(): void
    {
        $invoice = $this->postedInvoice();
        $count = fn () => [JournalEntry::where('created_by', self::COMPANY)->count(), DB::table('bank_transactions')->where('created_by', self::COMPANY)->count()];
        $this->closeThrough(self::COMPANY, $this->to);
        $dry = function () {
            Artisan::call('double-entry:repair-reports', ['--company' => self::COMPANY, '--dry-run' => true]);

            return preg_replace('/^Skipped: \d+$/m', '', Artisan::output());
        };
        $output = $dry();
        $this->ok($this->cancel($invoice));
        $after = $count();
        $this->assertSame($output, $dry());
        $this->assertSame($after, $count());
    }

    public function test_an_invoice_with_anything_linked_to_it_and_imported_ones_are_refused(): void
    {
        $paid = $this->postedInvoice();
        $paid->forceFill(['paid_amount' => 10, 'balance_amount' => $paid->total_amount - 10])->save();
        $noted = $this->postedInvoice();
        $this->make(CreditNote::class, ['customer_id' => $this->customer, 'invoice_id' => $noted->id, 'reason' => 'x', 'status' => 'draft', 'total_amount' => 1]);
        $partial = $this->postedInvoice();
        $partial->forceFill(['status' => 'partial'])->save();
        $imported = $this->postedInvoice();
        DB::table('journal_entries')->where('reference_id', $imported->id)->whereIn('reference_type', ['sales_invoice', 'sales_invoice_cogs'])
            ->update(['entry_type' => 'manual', 'reference_type' => 'Zoho Invoice INV-1', 'reference_id' => null]);
        $this->closeThrough(self::COMPANY, $this->to);

        foreach ([[$paid, 'without a payment'], [$noted, 'without a payment'], [$partial, 'without a payment'], [$imported, 'no journal of its own']] as [$invoice, $message]) {
            $books = $this->books();
            $this->cancel($invoice)->assertSessionHas('error', fn ($text) => str_contains($text, $message));
            $this->assertSame($books, $this->books());
        }
    }

    public function test_the_right_and_the_company_are_checked(): void
    {
        $invoice = $this->postedInvoice();
        $this->closeThrough(self::COMPANY, $this->to);
        $this->checkFailure = false;
        $staff = User::forceCreate(['name' => 'Invoice staff', 'email' => 'invoice-'.uniqid().'@example.test', 'password' => bcrypt('x'), 'type' => 'staff',
            'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'is_enable_login' => 1, 'email_verified_at' => now()]);
        $staff->givePermissionTo(Permission::whereIn('name', ['manage-sales-invoices', 'manage-any-sales-invoices', 'view-sales-invoices'])->get());
        foreach ([$staff, User::findOrFail(664)] as $user) {
            $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
            $this->cancel($invoice);
            $this->assertSame(['posted', 0], [$invoice->fresh()->status, CreditNote::where('invoice_id', $invoice->id)->count()]);
        }
    }
}
