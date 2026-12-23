<?php

namespace Tests\Smoke;

use App\Models\PurchaseInvoice;
use App\Models\PurchaseReturn;
use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\DebitNote;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\VendorPayment;
use Workdo\PurchaseOrder\Models\PurchaseOrder;
use Workdo\PurchaseOrder\Services\PurchaseOrderToInvoiceService;

/** An unpaid bill of a closed month is cancelled with a debit note in an open month, and the closed month stays as it is. */
class BillCancellationTest extends TestCase
{
    use AuditAssertions;
    use ClosedMonthReports;
    use DatabaseTransactions;

    private const COMPANY = 4;

    private int $vendor;

    private object $stock;

    private ChartOfAccount $expense;

    private string $from;

    private string $to;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signInAsCompany();
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
        $this->vendor = DB::table('purchase_invoices')->where('created_by', self::COMPANY)->orderBy('id')->value('vendor_id');
        $this->stock = DB::table('warehouse_stocks')->join('warehouses', 'warehouses.id', '=', 'warehouse_stocks.warehouse_id')
            ->join('product_service_items as p', 'p.id', '=', 'warehouse_stocks.product_id')->where('p.type', 'product')
            ->where('warehouses.created_by', self::COMPANY)->where('quantity', '>', 5)->first(['product_id', 'warehouse_id']);
        $this->expense = ChartOfAccount::billAccountOptions(self::COMPANY)->first(fn ($account) => str_starts_with($account->account_code, '5') && $account->account_code !== '5100');
        $this->from = now()->subMonthNoOverflow()->startOfMonth()->toDateString();
        $this->to = now()->subMonthNoOverflow()->endOfMonth()->toDateString();
    }

    /** Made and posted on the real pages, in last month: stock with tax and discount, an expense line and a line typed without a product. */
    private function postedBill(array $values = []): PurchaseInvoice
    {
        $this->checkFailure = false;
        $this->ok($this->post(route('purchase-invoices.store'), $values + [
            'vendor_id' => $this->vendor, 'warehouse_id' => $this->stock->warehouse_id, 'invoice_date' => $this->from, 'due_date' => $this->to,
            'currency_code' => app(\Workdo\Account\Services\CurrencyConversionService::class)->baseCurrency(self::COMPANY), 'exchange_rate' => 1,
            'items' => [
                ['product_id' => $this->stock->product_id, 'quantity' => 2.5, 'unit_price' => 80, 'discount_type' => 'percentage', 'discount_value' => 10, 'discount_percentage' => 10,
                    'tax_percentage' => 5, 'taxes' => [['tax_name' => 'VAT', 'tax_rate' => 5]]],
                ['product_id' => null, 'item_name' => 'Freight', 'description' => 'By truck', 'account_id' => $this->expense->id, 'quantity' => 1, 'unit_price' => 30,
                    'discount_type' => 'fixed', 'discount_value' => 5, 'tax_percentage' => 0],
            ],
        ]));
        $bill = PurchaseInvoice::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
        $response = $this->post(route('purchase-invoices.post', $bill));
        $this->assertNull(session('error'));
        $this->ok($response);
        $this->checkFailure = true;
        $this->mark();

        return $bill->fresh();
    }

    private function cancel(PurchaseInvoice $bill, array $data = [])
    {
        $this->forgetMessages();

        return $this->post(route('purchase-invoices.cancel', $bill), $data + ['reason' => 'Wrong vendor']);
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

    private function payableDifference(): float
    {
        $report = $this->getJson(route('double-entry.reports.finance.show', ['report' => 'ap-reconciliation']))->assertOk()->json();

        return (float) collect($report['summary'])->last()['value'];
    }

    /**
     * The purchase register and the AP aging show what is unpaid today (the aging says so in its notes), also for an old
     * bill that is paid later; everything else must stay.
     */
    private function closedMonth(): array
    {
        $reports = $this->reportsOf($this->from, $this->to, ['ap-aging']);
        foreach (['purchase-register', 'sales-register'] as $key) {
            if (isset($reports[$key])) {
                $register = json_decode($reports[$key], true);
                array_walk_recursive($register, function (&$value, $field) {
                    $value = in_array($field, ['paid', 'balance', 'status'], true) ? null : $value;
                });
                $reports[$key] = json_encode(collect($register)->except('summary'));
            }
        }

        return $reports;
    }

    public function test_a_bill_with_stock_tax_discount_an_expense_and_a_typed_line_is_cancelled(): void
    {
        $stock = $this->inStock();
        $codes = ['2000', '1200', '1500', $this->expense->account_code];
        $before = array_map(fn ($code) => $this->balance($code), $codes);
        $difference = $this->payableDifference();
        $balances = fn () => DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->orderBy('id')->pluck('current_balance', 'id')->all();
        $current = $balances();
        $bill = $this->postedBill();
        $this->assertEquals($stock + 2.5, $this->inStock());
        $this->assertGreaterThan(0, (float) $bill->tax_amount);

        $journalsBefore = DB::table('journal_entries')->count();
        $stockBefore = $this->inStock();
        $this->cancel($bill)->assertSessionHas('error', 'The month of this document is open. Use Revert to Draft instead.');
        // A direct request in an open month changes nothing: no note, no journal, no stock, still posted (release check S3).
        $this->assertSame(0, DebitNote::where('invoice_id', $bill->id)->count());
        $this->assertSame($journalsBefore, DB::table('journal_entries')->count());
        $this->assertEquals($stockBefore, $this->inStock());
        $this->assertSame('posted', $bill->fresh()->status);
        $this->closeThrough(self::COMPANY, $this->to);
        $this->mark();
        $reports = $this->closedMonth();
        $page = $this->get(route('purchase-invoices.show', $bill))->viewData('page')['props'];
        $this->assertSame([true, $this->to], [$page['monthClosed'], $page['closedThrough']]);
        $this->cancel($bill, ['date' => $this->to])->assertSessionHas('error', fn ($text) => str_contains($text, 'is closed'));
        $this->cancel($bill, ['reason' => ''])->assertSessionHasErrors('reason');

        $this->ok($this->cancel($bill));
        $this->assertSame(['debit_note created', 'purchase_invoice cancelled', 'vendor_payment created'], $this->recorded());

        $note = DebitNote::where('invoice_id', $bill->id)->with('items.taxes')->sole();
        foreach (['subtotal', 'tax_amount', 'discount_amount', 'total_amount', 'currency_code', 'exchange_rate', 'base_amount', 'vendor_id'] as $field) {
            $this->assertEquals($bill->{$field}, $note->{$field}, $field);
        }
        $this->assertSame(['applied', now()->toDateString(), 0.0], [$note->status, $note->debit_note_date->toDateString(), (float) $note->balance_amount]);
        $this->assertSame([[2.5, 'VAT', null, null], [1.0, null, 'Freight', $this->expense->id]],
            $note->items->map(fn ($line) => [(float) $line->quantity, $line->taxes->first()?->tax_name, $line->item_name, $line->account_id])->all());
        $fresh = $bill->fresh();
        $this->assertSame(['paid', 0.0], [$fresh->status, (float) $fresh->balance_amount]);

        $original = JournalEntry::where('created_by', self::COMPANY)->where('reference_type', 'purchase_invoice')->where('reference_id', $bill->id)->sole();
        $reversal = JournalEntry::where('reversal_of_id', $original->id)->sole();
        $this->assertSame(['posted', 'posted', 'debit_note', $note->id, now()->toDateString()],
            [$original->status, $reversal->status, $reversal->reference_type, $reversal->reference_id, $reversal->journal_date->toDateString()]);
        $payment = VendorPayment::whereHas('allocations', fn ($query) => $query->where('invoice_id', $bill->id))->sole();
        $this->assertSame([0.0, 'cleared'], [(float) $payment->payment_amount, $payment->status]);
        $this->assertSame(0, DB::table('bank_transactions')->where('reference_number', $payment->payment_number)->count());

        $this->assertEquals($stock, $this->inStock());
        $this->assertSame($before, array_map(fn ($code) => $this->balance($code), $codes));
        $this->assertSame($difference, $this->payableDifference());
        $this->assertEquals($current, $balances());
        $this->assertSame([], array_keys(array_diff_assoc($this->closedMonth(), $reports)), 'A report of the closed month changed.');

        $history = $this->get(route('purchase-invoices.show', $bill))->viewData('page')['props']['invoice']['status_history'];
        $this->assertSame($note->debit_note_number, collect($history)->firstWhere('action', 'cancelled')['metadata']['debit_note_number']);
        $this->assertSame($bill->invoice_number, $this->get(route('account.debit-notes.show', $note))->viewData('page')['props']['debitNote']['invoice']['invoice_number']);

        $this->cancel($bill)->assertSessionHas('error', 'This bill is already cancelled.');
        $this->assertNotContains($bill->id, collect($this->get(route('purchase-returns.create'))->viewData('page')['props']['invoices'])->pluck('id')->all());
        $this->assertSame(0, PurchaseReturn::where('original_invoice_id', $bill->id)->count());
    }

    public function test_a_bill_in_another_currency_on_a_chosen_day_and_the_repair_command(): void
    {
        $day = now()->startOfMonth()->toDateString();
        $base = app(\Workdo\Account\Services\CurrencyConversionService::class)->baseCurrency(self::COMPANY);
        $before = [$this->balance('2000'), $this->balance($this->expense->account_code)];
        $bill = $this->postedBill(['warehouse_id' => null, 'currency_code' => $base === 'USD' ? 'EUR' : 'USD', 'exchange_rate' => 3.6415,
            'items' => [['product_id' => null, 'item_name' => 'Advice', 'account_id' => $this->expense->id, 'quantity' => 3, 'unit_price' => 33.33, 'tax_percentage' => 5, 'taxes' => [['tax_name' => 'VAT', 'tax_rate' => 5]]]]]);
        $this->closeThrough(self::COMPANY, $this->to);
        $reports = $this->closedMonth();
        $dry = function () {
            Artisan::call('double-entry:repair-reports', ['--company' => self::COMPANY, '--dry-run' => true]);

            return preg_replace('/^Skipped: \d+$/m', '', Artisan::output());
        };
        $output = $dry();

        $this->ok($this->cancel($bill, ['date' => $day]));
        $this->assertSame($day, DebitNote::where('invoice_id', $bill->id)->sole()->debit_note_date->toDateString());
        $this->assertSame($before, [$this->balance('2000'), $this->balance($this->expense->account_code)]);
        $this->assertSame([], array_keys(array_diff_assoc($this->closedMonth(), $reports)), 'A report of the closed month changed.');
        $this->assertSame($output, $dry());
    }

    /** Like Odoo and Zoho: the cancelled quantity can be billed again from the order, and the order still shows the bill. */
    public function test_a_cancelled_bill_frees_its_purchase_order(): void
    {
        $this->checkFailure = false;
        $order = $this->make(PurchaseOrder::class, ['purchase_order_number' => 'PO-CANCEL-1', 'vendor_id' => $this->vendor, 'warehouse_id' => $this->stock->warehouse_id,
            'order_date' => $this->from, 'currency_code' => app(\Workdo\Account\Services\CurrencyConversionService::class)->baseCurrency(self::COMPANY), 'exchange_rate' => 1,
            'order_status' => 'issued', 'subtotal' => 100, 'total_amount' => 100]);
        $item = $order->items()->make()->forceFill(['product_id' => $this->stock->product_id, 'item_name' => 'Order line', 'quantity' => 2, 'unit_price' => 50, 'subtotal' => 100,
            'discount_type' => 'percentage', 'discount_value' => 0, 'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => 100]);
        $item->save();
        $bill = app(PurchaseOrderToInvoiceService::class)->convert($order, [$item->id => 2], self::COMPANY);
        $bill->forceFill(['invoice_date' => $this->from, 'due_date' => $this->to])->save();
        $this->ok($this->post(route('purchase-invoices.post', $bill)));
        $this->assertSame(['posted', 'billed', 0.0], [$bill->fresh()->status, $order->fresh()->billing_status, $item->fresh()->remaining_quantity]);
        $this->closeThrough(self::COMPANY, $this->to);
        $this->checkFailure = true;
        $this->mark();

        $this->ok($this->cancel($bill));
        $this->assertSame(['debit_note created', 'purchase_invoice cancelled', 'purchase_order changed', 'vendor_payment created'], $this->recorded());
        $this->assertSame(['unbilled', 2.0], [$order->fresh()->billing_status, $item->fresh()->remaining_quantity]);
        $this->assertSame([$bill->id], $order->bills()->pluck('purchase_invoices.id')->all());
        $history = $order->histories()->where('action', 'bill_cancelled')->sole();
        $this->assertSame([$bill->id, $bill->invoice_number.': Wrong vendor'], [$history->metadata['purchase_invoice_id'], $history->comment]);

        $this->checkFailure = false;
        $again = app(PurchaseOrderToInvoiceService::class)->convert($order->fresh(), [$item->id => 2], self::COMPANY);
        $this->assertSame(['billed', 2], [$order->fresh()->billing_status, $order->bills()->count()]);
        $this->assertNotSame($bill->id, $again->id);
    }

    public function test_used_stock_anything_linked_and_imported_bills_are_refused(): void
    {
        $used = $this->postedBill();
        $paid = $this->postedBill();
        $paid->forceFill(['paid_amount' => 10, 'balance_amount' => $paid->total_amount - 10, 'status' => 'partial'])->save();
        $noted = $this->postedBill();
        $this->make(DebitNote::class, ['vendor_id' => $this->vendor, 'invoice_id' => $noted->id, 'reason' => 'x', 'status' => 'draft', 'total_amount' => 1]);
        $imported = $this->postedBill();
        DB::table('journal_entries')->where('reference_id', $imported->id)->where('reference_type', 'purchase_invoice')
            ->update(['entry_type' => 'manual', 'reference_type' => 'Zoho Bill B-1', 'reference_id' => null]);
        // The received stock was sold since.
        DB::table('warehouse_stocks')->where((array) $this->stock)->update(['quantity' => 1]);
        $this->closeThrough(self::COMPANY, $this->to);

        foreach ([[$used, 'already been consumed'], [$paid, 'without a payment'], [$noted, 'without a payment'], [$imported, 'no journal of its own']] as [$bill, $message]) {
            $books = $this->books();
            $this->cancel($bill)->assertSessionHas('error', fn ($text) => str_contains($text, $message));
            $this->assertSame($books, $this->books());
        }
    }

    public function test_the_right_and_the_company_are_checked(): void
    {
        $bill = $this->postedBill();
        $this->closeThrough(self::COMPANY, $this->to);
        $this->checkFailure = false;
        $staff = User::forceCreate(['name' => 'Bill staff', 'email' => 'bill-'.uniqid().'@example.test', 'password' => bcrypt('x'), 'type' => 'staff',
            'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'is_enable_login' => 1, 'email_verified_at' => now()]);
        $staff->givePermissionTo(Permission::whereIn('name', ['manage-purchase-invoices', 'manage-any-purchase-invoices', 'view-purchase-invoices'])->get());
        foreach ([$staff, User::findOrFail(664)] as $user) {
            $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
            $this->cancel($bill);
            $this->assertSame(['posted', 0], [$bill->fresh()->status, DebitNote::where('invoice_id', $bill->id)->count()]);
        }
    }
}
