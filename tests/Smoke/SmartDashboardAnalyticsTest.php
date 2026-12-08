<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use Workdo\SmartDashboardAnalytics\Services\CompanyFigures;

/** Smart Dashboard: only with its permissions, only the own company, and the same money as Profit & Loss. */
class SmartDashboardAnalyticsTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;
    private const OTHER_COMPANY = 664;
    private const PAGES = ['dashboard' => 'manage-smart-dashboard', 'financial' => 'manage-smart-financial', 'sales' => 'manage-smart-sales', 'operations' => 'manage-smart-operations'];

    protected function setUp(): void
    {
        parent::setUp();
        if (!Module_is_active('SmartDashboardAnalytics', self::COMPANY)) {
            $this->markTestSkipped('Needs SmartDashboardAnalytics active for company 4.');
        }
        $this->signIn(User::findOrFail(self::COMPANY));
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function staff(array $permissions): User
    {
        $user = User::forceCreate(['name' => 'Smart staff', 'email' => 'smart-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'type' => 'staff',
            'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'is_enable_login' => 1, 'email_verified_at' => now()]);
        $user->givePermissionTo(Permission::whereIn('name', $permissions)->get());

        return $user;
    }

    private function journal(string $code, float $debit, float $credit, string $date, string $type = 'sales_invoice', string $entry = 'automatic', string $status = 'posted'): int
    {
        $account = DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('account_code', $code)->value('id')
            ?? DB::table('chart_of_accounts')->insertGetId(['account_code' => $code, 'account_name' => 'T' . $code, 'account_type_id' => DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->value('account_type_id'),
                'normal_balance' => 'credit', 'is_active' => 1, 'created_by' => self::COMPANY, 'creator_id' => self::COMPANY]);
        $id = DB::table('journal_entries')->insertGetId(['journal_number' => 'T' . uniqid(), 'journal_date' => $date, 'entry_type' => $entry, 'reference_type' => $type, 'description' => 'test',
            'total_debit' => $debit + $credit, 'total_credit' => $debit + $credit, 'status' => $status, 'created_by' => self::COMPANY, 'creator_id' => self::COMPANY]);
        DB::table('journal_entry_items')->insert(['journal_entry_id' => $id, 'account_id' => $account, 'description' => 'test', 'debit_amount' => $debit, 'credit_amount' => $credit, 'created_by' => self::COMPANY, 'creator_id' => self::COMPANY]);

        return $id;
    }

    public function test_pages_open_for_the_company(): void
    {
        foreach (array_keys(self::PAGES) as $page) {
            $this->get(route('smart-analytics.' . $page))->assertOk();
        }
        $this->assertFalse(Route::has('smart-analytics.team'));
    }

    public function test_each_page_needs_its_own_permission(): void
    {
        $this->signIn($this->staff([]));
        foreach (array_keys(self::PAGES) as $page) {
            $this->from('/dashboard')->get(route('smart-analytics.' . $page))->assertRedirect();
        }
        foreach (['revenue-txns', 'expense-txns', 'journal-txns'] as $list) {
            $this->getJson(route('smart-analytics.financial.' . $list))->assertForbidden();
        }
        $this->getJson(route('smart-analytics.operations.pos-detail', 1))->assertForbidden();

        $this->signIn($this->staff(['manage-smart-sales']));
        $this->get(route('smart-analytics.sales'))->assertOk();
        $this->from('/dashboard')->get(route('smart-analytics.financial'))->assertRedirect();
    }

    public function test_money_follows_profit_and_loss(): void
    {
        $before = CompanyFigures::month(self::COMPANY, now());
        $today = now()->toDateString();
        $this->journal('4000', 0, 1000, $today);
        $this->journal('4000', 0, 300, $today, 'Zoho Invoice INV-1', 'manual');   // imported history counts
        $this->journal('4000', 100, 0, $today, 'credit_note');                    // money given back lowers it
        $this->journal('5000', 400, 0, $today, 'petty_cash');                     // every expense, not only "expense" journals
        $this->journal('4000', 0, 5000, $today, status: 'draft');
        $this->journal('4000', 0, 7000, now()->subYear()->toDateString());        // same month, last year
        $after = CompanyFigures::month(self::COMPANY, now());

        $this->assertEqualsWithDelta(1200, $after->income - $before->income, 0.01);
        $this->assertEqualsWithDelta(400, $after->expenses - $before->expenses, 0.01);

        $financial = $this->get(route('smart-analytics.financial'))->assertOk()->viewData('page')['props'];
        $executive = $this->get(route('smart-analytics.dashboard'))->assertOk()->viewData('page')['props'];
        $this->assertEqualsWithDelta($after->income, $financial['revenue_analysis']['kpi']['total_revenue'], 0.01);
        $this->assertEqualsWithDelta($after->profit, $financial['profitability']['summary']['net_profit'], 0.01);
        $this->assertEqualsWithDelta($after->profit, $executive['kpi_cards']['profit']['net'], 0.01);
        $this->assertContains('manual_journal', array_column($financial['revenue_analysis']['by_source'], 'reference_type'));
    }

    public function test_lists_are_filtered_and_bad_input_is_refused(): void
    {
        $id = $this->journal('4000', 0, 55, now()->toDateString());
        $rows = $this->getJson(route('smart-analytics.financial.revenue-txns', ['date_from' => now()->toDateString(), 'sort' => 'amount', 'direction' => 'asc', 'expense_category' => 'x']))->assertOk()->json('data');
        $this->assertContains($id, array_column($rows, 'id'));
        foreach (['revenue-txns', 'expense-txns', 'journal-txns'] as $list) {
            foreach (['amount', 'debit', 'account_name', 'reference_type', 'password'] as $sort) {
                $this->getJson(route('smart-analytics.financial.' . $list, ['sort' => $sort]))->assertOk();
            }
            $this->getJson(route('smart-analytics.financial.' . $list, ['direction' => 'sideways']))->assertUnprocessable();
            $this->getJson(route('smart-analytics.financial.' . $list, ['date_from' => ['x']]))->assertUnprocessable();
        }
        $this->getJson(route('smart-analytics.financial.expense-txns', ['expense_category' => 'x', 'reference_type' => 'expense']))->assertOk();
    }

    public function test_another_companys_data_stays_hidden(): void
    {
        $sale = DB::table('pos')->insertGetId(['sale_number' => 'T' . uniqid(), 'warehouse_id' => DB::table('warehouses')->value('id'), 'pos_date' => now()->toDateString(), 'status' => 'completed', 'created_by' => self::OTHER_COMPANY, 'creator_id' => self::OTHER_COMPANY, 'created_at' => now()]);
        $this->getJson(route('smart-analytics.operations.pos-detail', $sale))->assertNotFound();

        $foreign = DB::table('journal_entries')->where('created_by', self::OTHER_COMPANY)->latest('id')->value('id');
        $rows = $this->getJson(route('smart-analytics.financial.journal-txns'))->assertOk()->json('data');
        $this->assertNotEmpty($rows);
        $this->assertNotContains($foreign, array_column($rows, 'id'));
    }

    public function test_overdue_and_deals(): void
    {
        $client = User::where('created_by', self::COMPANY)->where('type', 'client')->value('id');
        $row = ['invoice_number' => 'T' . uniqid(), 'customer_id' => $client, 'invoice_date' => now()->subDays(50)->toDateString(), 'due_date' => now()->subDays(40)->toDateString(), 'subtotal' => 100, 'total_amount' => 100, 'balance_amount' => 100,
            'status' => 'posted', 'type' => 'service', 'currency_code' => 'USD', 'exchange_rate' => 3.65, 'created_by' => self::COMPANY, 'creator_id' => self::COMPANY];
        $before = CompanyFigures::total(CompanyFigures::overdue('sales_invoices', self::COMPANY), 'sales_invoices', 'balance_amount');
        DB::table('sales_invoices')->insert($row);
        DB::table('sales_invoices')->insert(['status' => 'draft', 'invoice_number' => 'T' . uniqid()] + $row);
        DB::table('sales_invoices')->insert(['due_date' => now()->toDateString(), 'invoice_number' => 'T' . uniqid()] + $row);
        $after = CompanyFigures::total(CompanyFigures::overdue('sales_invoices', self::COMPANY), 'sales_invoices', 'balance_amount');
        $this->assertEqualsWithDelta(365, $after - $before, 0.01);

        $aging = $this->get(route('smart-analytics.financial'))->viewData('page')['props']['cash_flow']['ar_aging'];
        $this->assertGreaterThanOrEqual(40, collect($aging)->firstWhere('customer_id', $client)['days_overdue']);

        $stage = DB::table('deal_stages')->where('created_by', self::COMPANY)->first();
        if ($stage) {
            $value = fn () => $this->get(route('smart-analytics.sales'))->viewData('page')['props']['deal_pipeline']['kpi']['pipeline_value'];
            $old = $value();
            foreach (['Active' => 500, 'Won' => 900, 'Loss' => 800] as $status => $price) {
                DB::table('deals')->insert(['name' => 'T', 'price' => $price, 'pipeline_id' => $stage->pipeline_id, 'stage_id' => $stage->id, 'status' => $status, 'is_active' => 1, 'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'created_at' => now()]);
            }
            $this->assertEqualsWithDelta(500, $value() - $old, 0.01);
        }
    }
}
