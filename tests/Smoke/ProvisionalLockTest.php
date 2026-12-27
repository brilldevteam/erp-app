<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use App\Support\ProvisionalFeatures;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;
use Workdo\DoubleEntry\Services\CashFlowForecast;
use Workdo\DoubleEntry\Services\CloseChecklist;
use Workdo\DoubleEntry\Services\CreditLimitPreview;
use Workdo\DoubleEntry\Services\CwipPreview;
use Workdo\DoubleEntry\Services\ExpectedCreditLoss;
use Workdo\DoubleEntry\Services\FinanceLoans;
use Workdo\DoubleEntry\Services\FxRevaluation;
use Workdo\DoubleEntry\Services\GratuityPreview;
use Workdo\DoubleEntry\Services\GroupReporting;
use Workdo\DoubleEntry\Services\IfrsMapping;
use Workdo\DoubleEntry\Services\PensionPreview;
use Workdo\DoubleEntry\Services\PeriodSchedules;
use Workdo\DoubleEntry\Services\ReportSchedules;
use Workdo\DoubleEntry\Services\WpsReconciliation;
use Workdo\ProductService\Models\StockCount;
use Workdo\ProductService\Services\StockCountPolicy;
use Workdo\PurchaseOrder\Services\GoodsReceiptPolicy;
use Workdo\PurchaseOrder\Services\GrniPosting;
use Workdo\PurchaseOrder\Services\ThreeWayMatch;

/**
 * Release safeguard: the server lock (config/provisional.php, FINANCE_PROVISIONAL_FEATURES) closes every
 * PROVISIONAL finance feature, even when a company setting says "on" (for example written straight into the
 * database). With the lock closed, direct requests post no journal, move no stock, send nothing and cannot switch
 * a feature on. Live keeps the lock closed until the accounts team approves the rules.
 */
class ProvisionalLockTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const PRODUCT = 1287;
    private const WAREHOUSE = 9;

    /** Every switch of the provisional features, with the check that reads it. */
    private function switches(): array
    {
        return [
            GoodsReceiptPolicy::ENABLED => fn () => GoodsReceiptPolicy::enabled(self::COMPANY),
            GrniPosting::POSTING => fn () => GrniPosting::enabled(self::COMPANY),
            ThreeWayMatch::BLOCK => fn () => ThreeWayMatch::blocking(self::COMPANY),
            StockCountPolicy::ENABLED => fn () => StockCountPolicy::enabled(self::COMPANY),
            StockCountPolicy::POSTING => fn () => StockCountPolicy::posting(self::COMPANY),
            IfrsMapping::ENABLED => fn () => IfrsMapping::enabled(self::COMPANY),
            PeriodSchedules::ENABLED => fn () => PeriodSchedules::enabled(self::COMPANY),
            FxRevaluation::ENABLED => fn () => FxRevaluation::enabled(self::COMPANY),
            ExpectedCreditLoss::ENABLED => fn () => ExpectedCreditLoss::enabled(self::COMPANY),
            GratuityPreview::ENABLED => fn () => GratuityPreview::enabled(self::COMPANY),
            PensionPreview::ENABLED => fn () => PensionPreview::enabled(self::COMPANY),
            WpsReconciliation::ENABLED => fn () => WpsReconciliation::enabled(self::COMPANY),
            CreditLimitPreview::ENABLED => fn () => CreditLimitPreview::enabled(self::COMPANY),
            FinanceLoans::ENABLED => fn () => FinanceLoans::enabled(self::COMPANY),
            CwipPreview::ENABLED => fn () => CwipPreview::enabled(self::COMPANY),
            GroupReporting::ENABLED => fn () => GroupReporting::enabled(self::COMPANY),
            CloseChecklist::ENABLED => fn () => CloseChecklist::enabled(self::COMPANY),
            CashFlowForecast::ENABLED => fn () => CashFlowForecast::enabled(self::COMPANY),
            ReportSchedules::ENABLED => fn () => ReportSchedules::enabled(self::COMPANY),
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::findOrFail(self::COMPANY);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))])->from('/dashboard');
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
    }

    protected function tearDown(): void
    {
        Cache::forget('company_settings_'.self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY.'_public');
        parent::tearDown();
    }

    private function lock(bool $open): void
    {
        // The finance emails have their own server lock (G1); this test closes or opens both together.
        config(['provisional.finance' => $open, 'provisional.email' => $open]);
    }

    private function setAll(string $value): void
    {
        foreach (array_keys($this->switches()) as $key) {
            setSetting($key, $value, self::COMPANY);
        }
        Cache::forget('company_settings_'.self::COMPANY);
    }

    private function setting(string $key): ?string
    {
        return DB::table('settings')->where('created_by', self::COMPANY)->where('key', $key)->value('value');
    }

    public function test_the_lock_is_closed_unless_the_server_opens_it(): void
    {
        // The smoke config opens the lock for the feature tests; the shipped default without the variable is closed.
        $this->assertStringContainsString("env('FINANCE_PROVISIONAL_FEATURES', false)", file_get_contents(base_path('config/provisional.php')));
        $this->lock(false);
        $this->assertFalse(ProvisionalFeatures::allowed());
    }

    public function test_every_switch_reads_off_while_locked_even_if_the_setting_is_on(): void
    {
        $this->setAll('on');
        $this->lock(true);
        foreach ($this->switches() as $key => $check) {
            $this->assertTrue($check(), "$key works when the lock is open (control)");
        }
        $this->lock(false);
        foreach ($this->switches() as $key => $check) {
            $this->assertFalse($check(), "$key must read off while the server lock is closed");
        }
    }

    public function test_direct_requests_post_nothing_and_move_no_stock_while_locked(): void
    {
        Mail::fake();
        Queue::fake();
        $this->setAll('on');
        $this->lock(true);
        $inventory = DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('account_code', '1200')->value('id');
        foreach ([StockCountPolicy::VALUATION => 'purchase_price', StockCountPolicy::INVENTORY_ACCOUNT => (string) $inventory,
            StockCountPolicy::GAIN_ACCOUNT => (string) DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('account_code', '4300')->value('id'),
            StockCountPolicy::LOSS_ACCOUNT => (string) DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('account_code', '5100')->value('id')] as $key => $value) {
            setSetting($key, $value, self::COMPANY);
        }
        Cache::forget('company_settings_'.self::COMPANY);
        DB::table('product_service_items')->where('id', self::PRODUCT)->update(['purchase_price' => 5]);
        DB::table('warehouse_stocks')->updateOrInsert(['warehouse_id' => self::WAREHOUSE, 'product_id' => self::PRODUCT], ['quantity' => 11]);

        // A count prepared while the lock was open, and a purchase order to receive against.
        $this->post(route('product-service.stock-counts.store'), ['warehouse_id' => self::WAREHOUSE, 'count_date' => '2026-12-20', 'product_ids' => [self::PRODUCT]])->assertSessionHasNoErrors();
        $count = StockCount::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
        $this->put(route('product-service.stock-counts.counts', $count), ['counts' => [$count->lines()->value('id') => 8]])->assertSessionHasNoErrors();
        $this->post(route('product-service.stock-counts.submit', $count))->assertSessionHasNoErrors();
        $vendor = (int) DB::table('purchase_invoices')->where('created_by', self::COMPANY)->value('vendor_id');
        $order = DB::table('purchase_orders')->insertGetId(['purchase_order_number' => 'PO-LOCK-'.uniqid(), 'order_date' => '2026-12-01', 'vendor_id' => $vendor,
            'currency_code' => 'QAR', 'order_status' => 'issued', 'billing_status' => 'unbilled', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $line = DB::table('purchase_order_items')->insertGetId(['purchase_order_id' => $order, 'item_name' => 'Lock item', 'quantity' => 10, 'unit_price' => 5, 'line_order' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->lock(false);
        $journals = DB::table('journal_entries')->count();
        $stock = DB::table('warehouse_stocks')->sum('quantity');
        $movements = DB::table('stock_movements')->count();

        $this->post(route('product-service.stock-counts.approve', $count))->assertForbidden();
        $this->get(route('product-service.stock-counts.create'))->assertForbidden();
        $this->get(route('goods-receipts.create', $order))->assertForbidden();
        $this->post(route('goods-receipts.store', $order), ['receipt_date' => '2026-12-10', 'quantities' => [$line => 2], 'receive' => 1])->assertForbidden();
        $this->assertSame(0, DB::table('goods_receipts')->where('purchase_order_id', $order)->count());
        $this->assertSame('submitted', $count->fresh()->status);

        // Reports of the preview features stay in their off state; scheduled emails have no recipient.
        foreach (['cash-flow-forecast', 'ecl-provision-preview', 'fx-revaluation-preview', 'gratuity-preview', 'wps-reconciliation', 'group-report-preview'] as $report) {
            $json = $this->getJson(route('double-entry.reports.finance.show', ['report' => $report, 'as_of' => '2026-12-23', 'from_date' => '2026-12-01', 'to_date' => '2026-12-31']))->assertOk()->json();
            $this->assertSame([], $json['rows'], "$report shows no rows while locked");
        }
        $schedule = \Workdo\DoubleEntry\Models\ReportSchedule::create(['name' => 'Lock', 'report' => 'cash-flow-forecast', 'period' => 'run_date', 'frequency' => 'daily', 'run_day' => 1,
            'recipient_ids' => [self::COMPANY], 'is_active' => true, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $this->assertSame([], app(ReportSchedules::class)->deliverable($schedule));

        $this->assertSame($journals, DB::table('journal_entries')->count(), 'no journal while locked');
        $this->assertEquals($stock, DB::table('warehouse_stocks')->sum('quantity'), 'no stock change while locked');
        $this->assertSame($movements, DB::table('stock_movements')->count());
        Mail::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_no_request_can_switch_a_feature_on_while_locked(): void
    {
        $this->lock(false);
        $this->setAll('off');
        $toggles = [
            'double-entry.close-checklist.switch' => CloseChecklist::ENABLED, 'double-entry.credit-limits.switch' => CreditLimitPreview::ENABLED,
            'double-entry.cwip.switch' => CwipPreview::ENABLED, 'double-entry.ecl.switch' => ExpectedCreditLoss::ENABLED,
            'double-entry.fx-revaluation.switch' => FxRevaluation::ENABLED, 'double-entry.gratuity.switch' => GratuityPreview::ENABLED,
            'double-entry.group-reporting.switch' => GroupReporting::ENABLED, 'double-entry.ifrs-mapping.switch' => IfrsMapping::ENABLED,
            'double-entry.loans.switch' => FinanceLoans::ENABLED, 'double-entry.pension.switch' => PensionPreview::ENABLED,
            'double-entry.period-schedules.switch' => PeriodSchedules::ENABLED, 'double-entry.report-schedules.forecast-switch' => CashFlowForecast::ENABLED,
            'double-entry.wps.switch' => WpsReconciliation::ENABLED,
        ];
        $this->put(route('double-entry.report-schedules.switch'), ['enabled' => true])->assertRedirect()->assertSessionHas('error', ProvisionalFeatures::emailLockedMessage());
        $this->assertSame('off', $this->setting(ReportSchedules::ENABLED), 'scheduled report emails stay off while the email lock is closed');
        foreach ($toggles as $route => $key) {
            $this->put(route($route), ['enabled' => true])->assertRedirect()->assertSessionHas('error', ProvisionalFeatures::lockedMessage());
            $this->assertSame('off', $this->setting($key), "$route must not switch $key on while locked");
            $this->put(route($route), ['enabled' => false])->assertRedirect()->assertSessionMissing('error');
            $this->assertSame('off', $this->setting($key));
        }

        $this->put(route('goods-receipts.settings.update'), ['enabled' => true, 'posting' => false, 'block' => false])
            ->assertSessionHas('error', ProvisionalFeatures::lockedMessage());
        $this->put(route('product-service.stock-counts.settings.update'), ['enabled' => true, 'posting' => false, 'valuation' => 'purchase_price'])
            ->assertSessionHas('error', ProvisionalFeatures::lockedMessage());
        foreach ([GoodsReceiptPolicy::ENABLED, GrniPosting::POSTING, ThreeWayMatch::BLOCK, StockCountPolicy::ENABLED, StockCountPolicy::POSTING] as $key) {
            $this->assertSame('off', $this->setting($key), "$key stays off");
        }
    }
}
