<?php

namespace Tests\Smoke;

use App\Models\PurchaseInvoice;
use App\Models\SalesInvoice;
use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use Workdo\Account\Models\JournalEntry;
use Workdo\DoubleEntry\Models\PeriodSchedule;
use Workdo\DoubleEntry\Services\PeriodSchedulePosting;
use Workdo\DoubleEntry\Services\PeriodSchedules;

/** Finance phase 2, D2c: posting deferred revenue and prepayment schedules without changing the source journal. */
class PeriodSchedulePostingTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->login(User::findOrFail(self::COMPANY));
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
        $this->base = app(\Workdo\Account\Services\CurrencyConversionService::class)->baseCurrency(self::COMPANY);
    }

    protected function tearDown(): void
    {
        Cache::forget('company_settings_'.self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY.'_public');
        parent::tearDown();
    }

    private function login(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function switchOn(): void
    {
        setSetting(PeriodSchedules::ENABLED, 'on', self::COMPANY);
        setSetting(PeriodSchedulePosting::ENABLED, 'on', self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
    }

    private function account(string $category, string $prefix = ''): int
    {
        return (int) DB::table('chart_of_accounts')->where('chart_of_accounts.created_by', self::COMPANY)->where('chart_of_accounts.is_active', true)
            ->join('account_types', 'account_types.id', '=', 'chart_of_accounts.account_type_id')
            ->join('account_categories', 'account_categories.id', '=', 'account_types.category_id')
            ->where('account_categories.type', $category)->where('chart_of_accounts.account_code', 'like', $prefix.'%')
            ->whereNotIn('chart_of_accounts.account_code', ['1100', '1200', '2000', '2210'])
            ->orderBy('chart_of_accounts.account_code')->value('chart_of_accounts.id');
    }

    /** A posted service invoice (credits the default service revenue account) of the given amount. */
    private function invoice(float $amount): SalesInvoice
    {
        $customer = (int) DB::table('customers')->where('created_by', self::COMPANY)->value('user_id');
        $this->post(route('sales-invoices.store'), [
            'customer_id' => $customer, 'type' => 'service', 'invoice_date' => now()->startOfMonth()->toDateString(), 'due_date' => now()->addWeek()->toDateString(),
            'currency_code' => $this->base, 'exchange_rate' => 1,
            'items' => [['product_id' => null, 'item_name' => 'Annual support', 'quantity' => 1, 'unit_price' => $amount, 'tax_percentage' => 0]],
        ])->assertSessionHasNoErrors();
        $invoice = SalesInvoice::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
        session()->forget(['success', 'error']);
        $this->post(route('sales-invoices.post', $invoice));
        $this->assertNull(session('error'), (string) session('error'));

        return $invoice->fresh();
    }

    private function creditedRevenue(SalesInvoice $invoice): int
    {
        $journal = JournalEntry::where('created_by', self::COMPANY)->where('reference_id', $invoice->id)->whereIn('reference_type', ['sales_invoice', 'service_invoice'])->firstOrFail();

        return (int) $journal->items()->where('credit_amount', '>', 0)->orderByDesc('credit_amount')->value('account_id');
    }

    private function schedule(string $type, int $lineId, int $balance, int $pl, float $amount, string $start, string $end): PeriodSchedule
    {
        $this->post(route('double-entry.period-schedules.store'), [
            'type' => $type, 'source_line_id' => $lineId, 'amount' => $amount, 'start_date' => $start, 'end_date' => $end,
            'method' => 'equal_months', 'balance_account_id' => $balance, 'pl_account_id' => $pl,
        ])->assertSessionHasNoErrors();

        return PeriodSchedule::where('created_by', self::COMPANY)->where('source_line_id', $lineId)->latest('id')->firstOrFail();
    }

    private function journalLines(int $journalId): array
    {
        return DB::table('journal_entry_items')->where('journal_entry_id', $journalId)->get()
            ->mapWithKeys(fn ($l) => [$l->account_id => [(float) $l->debit_amount, (float) $l->credit_amount]])->all();
    }

    private function postings(PeriodSchedule $schedule): \Illuminate\Support\Collection
    {
        return DB::table('period_schedule_postings')->where('period_schedule_id', $schedule->id)->orderBy('id')->get()->keyBy('period');
    }

    public function test_deferred_revenue_deferral_then_months_post_once_and_source_journal_is_unchanged(): void
    {
        $this->switchOn();
        $invoice = $this->invoice(1200);
        $sourceJournal = JournalEntry::where('created_by', self::COMPANY)->where('reference_id', $invoice->id)->whereIn('reference_type', ['sales_invoice', 'service_invoice'])->firstOrFail();
        $before = $this->journalLines($sourceJournal->id);
        $revenue = $this->creditedRevenue($invoice);
        $deferred = $this->account('liabilities');
        $line = (int) DB::table('sales_invoice_items')->where('invoice_id', $invoice->id)->value('id');
        $start = now()->subMonths(2)->startOfMonth()->toDateString();
        $schedule = $this->schedule('deferred_revenue', $line, $deferred, $revenue, 1200, $start, now()->addMonths(9)->endOfMonth()->toDateString());

        $this->post(route('double-entry.period-schedules.activate', $schedule))->assertSessionHasNoErrors();
        $this->post(route('double-entry.period-schedules.activate', $schedule))->assertSessionHasErrors('schedule');
        $deferral = $this->postings($schedule)['deferral'];
        $this->assertEquals([$revenue => [1200.0, 0.0], $deferred => [0.0, 1200.0]], $this->journalLines($deferral->journal_id));
        $this->assertSame($invoice->invoice_date->toDateString(), substr((string) $deferral->journal_date, 0, 10));

        // Months up to this month: 3 of 12, 100 each, Dr deferred / Cr revenue, dated the month end.
        $this->post(route('double-entry.period-schedules.run'), ['month' => now()->format('Y-m')])->assertSessionHasNoErrors();
        $this->post(route('double-entry.period-schedules.run'), ['month' => now()->format('Y-m')])->assertSessionHasNoErrors();
        $rows = $this->postings($schedule);
        $this->assertCount(4, $rows, 'deferral + 3 months, the second run posts nothing');
        $month = $rows[now()->format('Y-m')];
        $this->assertSame(now()->endOfMonth()->toDateString(), substr((string) $month->journal_date, 0, 10));
        $this->assertEquals([$deferred => [100.0, 0.0], $revenue => [0.0, 100.0]], $this->journalLines($month->journal_id));
        $this->assertEquals($before, $this->journalLines($sourceJournal->id), 'the invoice journal is not changed');

        // Activated schedules are locked; the invoice cannot be reverted or cancelled until the schedule is settled.
        $this->put(route('double-entry.period-schedules.update', $schedule), ['amount' => 600, 'start_date' => $start, 'end_date' => now()->addMonths(9)->endOfMonth()->toDateString(), 'method' => 'equal_months', 'balance_account_id' => $deferred, 'pl_account_id' => $revenue])
            ->assertSessionHasErrors('schedule');
        $this->assertThrows(fn () => app(\App\Services\InvoiceCancellationService::class)->sales($invoice->fresh(), 'QA'), \RuntimeException::class);

        $this->post(route('double-entry.period-schedules.settle', $schedule), ['reason' => 'Contract ended'])->assertSessionHasNoErrors();
        $settle = $this->postings($schedule)['settle'];
        $this->assertEquals(900.0, (float) $settle->amount);
        $this->assertEquals([$deferred => [900.0, 0.0], $revenue => [0.0, 900.0]], $this->journalLines($settle->journal_id));
        $this->assertNotNull($schedule->fresh()->settled_at);
        $this->post(route('double-entry.period-schedules.run'), ['month' => now()->format('Y-m')]);
        $this->assertCount(5, $this->postings($schedule));
        $this->assertFalse(PeriodSchedulePosting::blocksSource('sales_invoice', $invoice->id));
    }

    public function test_prepayment_on_an_expense_line_is_moved_to_prepaid_then_expensed_monthly(): void
    {
        $this->switchOn();
        $prepaid = $this->account('assets', '1');
        $expense = (int) \Workdo\Account\Models\ChartOfAccount::billAccountOptions(self::COMPANY)->first(fn ($a) => str_starts_with($a->account_code, '5'))->id;
        $vendor = (int) DB::table('purchase_invoices')->where('created_by', self::COMPANY)->orderBy('id')->value('vendor_id');
        $warehouse = (int) DB::table('warehouses')->where('created_by', self::COMPANY)->value('id');
        $this->post(route('purchase-invoices.store'), [
            'vendor_id' => $vendor, 'warehouse_id' => $warehouse, 'invoice_date' => now()->toDateString(), 'due_date' => now()->addWeek()->toDateString(),
            'currency_code' => $this->base, 'exchange_rate' => 1,
            'items' => [['product_id' => null, 'item_name' => 'Insurance 6 months', 'account_id' => $expense, 'quantity' => 1, 'unit_price' => 600, 'tax_percentage' => 0]],
        ])->assertSessionHasNoErrors();
        $bill = PurchaseInvoice::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
        session()->forget(['success', 'error']);
        $this->post(route('purchase-invoices.post', $bill));
        $this->assertNull(session('error'), (string) session('error'));
        $line = (int) DB::table('purchase_invoice_items')->where('invoice_id', $bill->id)->value('id');
        $schedule = $this->schedule('prepayment', $line, $prepaid, $expense, 600, now()->startOfMonth()->toDateString(), now()->addMonths(5)->endOfMonth()->toDateString());

        $this->post(route('double-entry.period-schedules.activate', $schedule))->assertSessionHasNoErrors();
        $this->assertEquals([$prepaid => [600.0, 0.0], $expense => [0.0, 600.0]], $this->journalLines($this->postings($schedule)['deferral']->journal_id));
        $this->post(route('double-entry.period-schedules.run'), ['month' => now()->format('Y-m')])->assertSessionHasNoErrors();
        $month = $this->postings($schedule)[now()->format('Y-m')];
        $this->assertEquals([$expense => [100.0, 0.0], $prepaid => [0.0, 100.0]], $this->journalLines($month->journal_id));
    }

    public function test_refusals_permission_isolation_and_switch(): void
    {
        $invoice = $this->invoice(300);
        $revenue = $this->creditedRevenue($invoice);
        $line = (int) DB::table('sales_invoice_items')->where('invoice_id', $invoice->id)->value('id');
        setSetting(PeriodSchedules::ENABLED, 'on', self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
        $schedule = $this->schedule('deferred_revenue', $line, $this->account('liabilities'), $revenue, 300, now()->startOfMonth()->toDateString(), now()->addMonths(2)->endOfMonth()->toDateString());

        // Posting switch off: refused.
        $this->post(route('double-entry.period-schedules.activate', $schedule))->assertSessionHasErrors('schedule');
        $this->switchOn();

        // P&L account the invoice did not post to: refused.
        $other = (int) DB::table('chart_of_accounts')->where('chart_of_accounts.created_by', self::COMPANY)
            ->join('account_types', 'account_types.id', '=', 'chart_of_accounts.account_type_id')
            ->join('account_categories', 'account_categories.id', '=', 'account_types.category_id')
            ->where('account_categories.type', 'revenue')->where('chart_of_accounts.id', '!=', $revenue)->value('chart_of_accounts.id');
        $schedule->update(['pl_account_id' => $other]);
        $this->post(route('double-entry.period-schedules.activate', $schedule))->assertSessionHasErrors('schedule');
        $schedule->update(['pl_account_id' => $revenue]);

        // Another company: not found. Without the permission: forbidden.
        $this->login(User::where('type', 'company')->where('id', '!=', self::COMPANY)->orderBy('id')->firstOrFail());
        $this->post(route('double-entry.period-schedules.activate', $schedule))->assertNotFound();
        $this->login(User::findOrFail(self::COMPANY));
        $role = DB::table('roles')->where('name', 'company')->value('id');
        $perm = DB::table('permissions')->where('name', PeriodSchedulePosting::PERMISSION)->value('id');
        DB::table('role_has_permissions')->where('role_id', $role)->where('permission_id', $perm)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->post(route('double-entry.period-schedules.activate', $schedule))->assertForbidden();
        DB::table('role_has_permissions')->insert(['role_id' => $role, 'permission_id' => $perm]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Closed month: the deferral date is closed, so activation is refused and nothing is posted.
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => '2000-01-01', 'closed_through' => now()->endOfMonth()->toDateString()]);
        session()->forget(['success', 'error', 'errors']);
        $this->post(route('double-entry.period-schedules.activate', $schedule));
        $this->assertTrue(session()->has('errors') || session('error') !== null);
        $this->assertNull($schedule->fresh()->activated_at);
        $this->assertCount(0, $this->postings($schedule));
    }
}
