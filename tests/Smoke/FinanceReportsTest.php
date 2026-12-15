<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;
use Workdo\DoubleEntry\Services\FinanceReports\FinanceReportRegistry;
use Workdo\DoubleEntry\Services\FinanceReports\LedgerHelper;
use Workdo\DoubleEntry\Services\ProfitLossService;

/**
 * Finance reports (phase 1): every report opens, downloads and prints; the statements tie to the
 * books; each company sees only its own figures; only report managers can open them.
 */
class FinanceReportsTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER_COMPANY = 4;
    private const FILTERS = ['from_date' => '2025-01-01', 'to_date' => '2025-12-31', 'as_of_date' => '2025-12-31'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn(User::findOrFail(self::COMPANY));
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function report(string $key, array $filters = self::FILTERS): array
    {
        return $this->getJson(route('double-entry.reports.finance.show', ['report' => $key] + $filters))->assertOk()->json();
    }

    public function test_every_report_opens_downloads_and_prints(): void
    {
        $catalogue = $this->getJson(route('double-entry.reports.finance.catalogue'))->assertOk()->json('reports');
        $this->assertCount(count(FinanceReportRegistry::definitions()), $catalogue);

        foreach ($catalogue as $item) {
            $data = $this->report($item['key']);
            $this->assertSame($item['title'], $data['title'], $item['key']);
            $this->assertNotEmpty($data['columns'], $item['key']);
            $keys = array_column($data['columns'], 'key');
            foreach ($data['rows'] as $row) {
                $this->assertEmpty(array_diff(array_keys($row), $keys, ['_style', 'level', '_type', '_link', '_drill']), $item['key'].' has a value without a column');
            }

            $excel = $this->get(route('double-entry.reports.finance.excel', ['report' => $item['key']] + self::FILTERS))->assertOk();
            $this->assertStringContainsString('spreadsheetml', $excel->headers->get('Content-Type'));

            $this->get(route('double-entry.reports.finance.print', ['report' => $item['key']] + self::FILTERS))->assertOk()
                ->assertInertia(fn ($page) => $page->component('DoubleEntry/Reports/Print/FinanceReport', false)->where('report.key', $item['key']));
        }
    }

    public function test_comparative_income_statement_matches_the_profit_and_loss(): void
    {
        $data = $this->report('income-statement-comparative');
        $net = collect($data['rows'])->firstWhere('_style', 'total');
        $pl = app(ProfitLossService::class)->generateProfitLoss('2025-01-01', '2025-12-31');
        $plPrior = app(ProfitLossService::class)->generateProfitLoss('2024-01-01', '2024-12-31');

        $this->assertEqualsWithDelta($pl['net_profit'], $net['current'], 0.01);
        $this->assertEqualsWithDelta($plPrior['net_profit'], $net['prior_year'], 0.01);
        $this->assertEqualsWithDelta($plPrior['net_profit'], $net['prior_period'], 0.01, 'a full year compares with the full year before');
    }

    public function test_equity_and_cash_flow_tie_to_the_balance_sheet(): void
    {
        $ledger = app(LedgerHelper::class);
        $balances = $ledger->balancesAsOf('2025-12-31');
        $netAssets = 0.0;
        foreach ($ledger->accounts() as $id => $account) {
            if (in_array($account['category'], ['assets', 'liabilities'], true)) {
                $netAssets += $balances[$id];
            }
        }

        $equity = $this->report('changes-in-equity');
        $this->assertEqualsWithDelta($netAssets, collect($equity['rows'])->firstWhere('_style', 'total')['closing'], 0.01);

        $cash = $this->report('cash-flow-indirect');
        $this->assertNull(collect($cash['rows'])->firstWhere('_style', 'warning'), 'cash flow must tie to the cash accounts');
        $rows = collect($cash['rows'])->keyBy('item');
        $this->assertEqualsWithDelta(
            $rows[__('Cash and bank at end')]['amount'] - $rows[__('Cash and bank at start')]['amount'],
            $rows[__('Net change in cash')]['amount'],
            0.01
        );
    }

    public function test_depreciation_schedule_agrees_with_the_fixed_asset_register(): void
    {
        $schedule = collect($this->report('depreciation-schedule', ['from_date' => '2026-01-01', 'to_date' => '2026-09-15'])['rows'])->firstWhere('_style', 'total');
        $register = app(\Workdo\Assets\Services\FixedAssetRegisterService::class)->build('2026-09-15')['totals'];

        $this->assertGreaterThan(0, $schedule['closing']);
        $this->assertEqualsWithDelta($register['accumulated_depreciation'], $schedule['closing'], 0.01);
    }

    public function test_each_company_sees_only_its_own_figures(): void
    {
        $own = collect($this->report('sales-register')['rows'])->pluck('number')->filter()->all();
        $this->assertNotEmpty($own);

        $this->signIn(User::findOrFail(self::OTHER_COMPANY));
        $shown = collect($this->report('sales-register')['rows'])->pluck('number')->filter()->unique()->values()->all();
        $belongs = DB::table('sales_invoices')->where('created_by', self::OTHER_COMPANY)->whereIn('invoice_number', $shown)->distinct()->count('invoice_number');
        $this->assertSame(count($shown), $belongs, 'every invoice shown belongs to the signed-in company');

        $emails = collect($this->report('user-access')['rows'])->pluck('email')->filter()->all();
        $foreign = DB::table('users')->whereIn('email', $emails)->where('created_by', self::COMPANY)->count();
        $this->assertSame(0, $foreign, 'no user of another company is listed');
    }

    public function test_only_report_managers_can_open_them_and_input_is_checked(): void
    {
        $this->getJson(route('double-entry.reports.finance.show', ['report' => 'no-such-report']))->assertNotFound();
        $this->getJson(route('double-entry.reports.finance.show', ['report' => 'payments-made', 'from_date' => '2025-12-31', 'to_date' => '2025-01-01']))->assertStatus(422);
        $this->getJson(route('double-entry.reports.finance.show', ['report' => 'dso', 'as_of_date' => 'not-a-date']))->assertStatus(422);

        $staffId = DB::table('users')->insertGetId([
            'name' => 'Report Test Staff', 'email' => 'report-test-'.uniqid().'@import.local', 'password' => Hash::make(uniqid()),
            'type' => 'staff', 'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->signIn(User::findOrFail($staffId));

        $this->getJson(route('double-entry.reports.finance.catalogue'))->assertForbidden();
        $this->getJson(route('double-entry.reports.finance.show', ['report' => 'user-access']))->assertForbidden();
        $this->get(route('double-entry.reports.finance.excel', ['report' => 'sales-register'] + self::FILTERS))->assertForbidden();
    }
}
