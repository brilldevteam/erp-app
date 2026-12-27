<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use Workdo\DoubleEntry\Services\CashFlowForecast;

/**
 * Finance phase 2 D3c (PROVISIONAL): cash forecast estimates. Checks: starting cash is the GL cash balance at the end of
 * the day before the as-of date (first-day activity not counted twice); recurring drafts and ungenerated cycles by due
 * date, a posted copy not counted again; assumptions added and removed with audit; projected cash adds only known
 * dated amounts; permission, switch and company isolation of assumptions.
 */
class CashForecastEstimatesTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 5928;
    private const OTHER = 664;
    private const AS_OF = '2031-01-01';

    protected function setUp(): void
    {
        parent::setUp();
        $this->login(User::findOrFail(self::COMPANY));
        setSetting(CashFlowForecast::ENABLED, 'on', self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
    }

    protected function tearDown(): void
    {
        foreach ([self::COMPANY, self::OTHER] as $company) {
            Cache::forget('company_settings_'.$company);
        }
        parent::tearDown();
    }

    private function login(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function account(string $code): int
    {
        return (int) DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('account_code', $code)->value('id');
    }

    private function cashJournal(string $date, float $amount): void
    {
        $id = DB::table('journal_entries')->insertGetId(['journal_number' => 'QA-CF-'.uniqid(), 'journal_date' => $date, 'entry_type' => 'manual', 'reference_type' => 'manual', 'reference_id' => 0,
            'description' => 'QA', 'total_debit' => $amount, 'total_credit' => $amount, 'status' => 'posted', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([[$this->account('1010'), $amount, 0], [$this->account('2010'), 0, $amount]] as [$account, $dr, $cr]) {
            DB::table('journal_entry_items')->insert(['journal_entry_id' => $id, 'description' => 'QA', 'account_id' => $account, 'debit_amount' => $dr, 'credit_amount' => $cr, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function invoice(string $status, string $due, float $total): int
    {
        $row = (array) DB::table('sales_invoices')->where('created_by', self::OTHER)->orderBy('id')->first();
        unset($row['id']);

        return DB::table('sales_invoices')->insertGetId(array_merge($row, ['invoice_number' => 'QA-CFI-'.uniqid(), 'invoice_date' => '2030-12-01', 'due_date' => $due, 'status' => $status, 'quotation_id' => null,
            'total_amount' => $total, 'paid_amount' => 0, 'balance_amount' => $total, 'currency_code' => 'QAR', 'base_currency_code' => 'QAR', 'exchange_rate' => 1,
            'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]));
    }

    private function report(): array
    {
        return $this->getJson(route('double-entry.reports.finance.show', ['report' => 'cash-flow-forecast', 'as_of_date' => self::AS_OF]))->assertOk()->json();
    }

    private function summary(array $report, string $startsWith)
    {
        return collect($report['summary'])->first(fn ($s) => str_starts_with($s['label'], $startsWith))['value'] ?? null;
    }

    public function test_starting_cash_excludes_the_first_forecast_day(): void
    {
        $before = $this->summary($this->report(), 'Starting cash and bank');
        $this->cashJournal('2030-12-15', 1000);
        $this->cashJournal(self::AS_OF, 500);            // on the first forecast day: not in the starting balance
        $report = $this->report();
        $this->assertEquals(round($before + 1000, 2), $this->summary($report, 'Starting cash and bank (GL, end of 2030-12-31)'));
    }

    public function test_recurring_drafts_and_cycles_assumptions_and_projection(): void
    {
        setSetting('recurring_sales_purchase_invoices', 'on', self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
        $base = $this->report();
        $original = $this->invoice('paid', '2030-12-20', 400);            // paid: not an open item
        DB::table('sales_invoices')->where('id', $original)->update(['balance_amount' => 0, 'paid_amount' => 400]);
        $draft = $this->invoice('draft', '2031-01-15', 400);
        $posted = $this->invoice('posted', '2031-01-12', 400);            // a copy already posted: an open item, not an estimate
        DB::table('recurring_sales_purchase_invoices')->insert(['invoice_id' => $original, 'invoice_type' => 'sales', 'recurring_duration' => '1 month', 'cycles' => 4, 'day_type' => 'month', 'count' => 1,
            'pending_cycle' => 2, 'modify_date' => '2031-01-10', 'modify_due_date' => '2031-01-20', 'duplicate_invoices' => $draft.','.$posted,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);

        $this->post(route('double-entry.report-schedules.assumptions.store'), ['expected_date' => '2031-02-01', 'direction' => 'out', 'amount' => '300', 'label' => 'QA tax payment'])->assertSessionHasNoErrors();
        $this->post(route('double-entry.report-schedules.assumptions.store'), ['expected_date' => '2031-02-01', 'direction' => 'sideways', 'amount' => '1', 'label' => 'x'])->assertSessionHasErrors('direction');

        $estimates = app(CashFlowForecast::class)->estimates(self::COMPANY, self::AS_OF);
        $this->assertEquals([['2031-01-15', 400.0, 'in'], ['2031-01-20', 400.0, 'in'], ['2031-02-01', 300.0, 'out'], ['2031-02-20', 400.0, 'in']],
            array_map(fn ($e) => [$e['due'], $e['value'], $e['direction']], $estimates));

        $report = $this->report();
        $this->assertEquals(900.00, $this->summary($report, 'Recurring documents and assumptions, net'));     // 3 x 400 in - 300 out
        $datedNet = $this->summary($report, 'Net of dated items');
        $this->assertEquals(round($this->summary($base, 'Net of dated items') + 400, 2), $datedNet);      // the posted copy only
        $this->assertEquals(round($this->summary($report, 'Starting cash and bank') + $datedNet + 900, 2), $this->summary($report, 'Projected cash after dated items'));

        // Audit and removal.
        $assumption = DB::table('cash_forecast_assumptions')->where('company_id', self::COMPANY)->where('label', 'QA tax payment')->first();
        $this->assertTrue(DB::table('audit_logs')->where('company_id', self::COMPANY)->where('document_type', 'cash_forecast_assumption')->where('document_id', $assumption->id)->where('action', 'created')->exists());
        $this->delete(route('double-entry.report-schedules.assumptions.destroy', $assumption->id))->assertSessionHasNoErrors();
        $this->assertNull(DB::table('cash_forecast_assumptions')->find($assumption->id));
    }

    public function test_assumptions_need_permission_switch_and_own_company(): void
    {
        $this->post(route('double-entry.report-schedules.assumptions.store'), ['expected_date' => '2031-02-01', 'direction' => 'in', 'amount' => '50', 'label' => 'QA mine'])->assertSessionHasNoErrors();
        $mine = DB::table('cash_forecast_assumptions')->where('company_id', self::COMPANY)->where('label', 'QA mine')->value('id');

        $this->login(User::findOrFail(self::OTHER));
        setSetting(CashFlowForecast::ENABLED, 'on', self::OTHER);
        Cache::forget('company_settings_'.self::OTHER);
        $this->delete(route('double-entry.report-schedules.assumptions.destroy', $mine))->assertNotFound();
        $this->assertSame([], array_filter(app(CashFlowForecast::class)->estimates(self::OTHER, self::AS_OF), fn ($e) => str_contains($e['label'], 'QA mine')));

        $id = DB::table('users')->insertGetId(['name' => 'CF Viewer', 'email' => 'd3c-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'staff', 'is_enable_login' => 1,
            'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $staff = User::findOrFail($id);
        $staff->givePermissionTo(['manage-cash-forecast']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->login($staff->fresh());
        $this->post(route('double-entry.report-schedules.assumptions.store'), ['expected_date' => '2031-02-01', 'direction' => 'in', 'amount' => '50', 'label' => 'QA staff'])->assertForbidden();

        $this->login(User::findOrFail(self::COMPANY));
        setSetting(CashFlowForecast::ENABLED, 'off', self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
        $this->post(route('double-entry.report-schedules.assumptions.store'), ['expected_date' => '2031-02-01', 'direction' => 'in', 'amount' => '50', 'label' => 'QA off'])->assertForbidden();
    }
}
