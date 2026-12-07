<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\BudgetPlanner\Models\Budget;
use Workdo\BudgetPlanner\Models\BudgetAllocation;
use Workdo\BudgetPlanner\Models\BudgetMonitoring;
use Workdo\BudgetPlanner\Models\BudgetPeriod;

/** Budget Planner 5.2: the full budget flow works, and one company never sees or uses another company's budgets. */
class BudgetPlannerTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;
    private const OTHER_COMPANY = 664;

    protected function setUp(): void
    {
        parent::setUp();
        $company = User::findOrFail(self::COMPANY);
        $this->actingAs($company)->withSession([
            AuthSessionService::SESSION_KEY => max(1, (int) ($company->security_version ?? 1)),
        ]);
    }

    private function account(int $companyId): ChartOfAccount
    {
        return ChartOfAccount::where('created_by', $companyId)->where('is_active', true)->whereBetween('account_code', ['5000', '5999'])->firstOrFail();
    }

    private function budget(int $companyId, string $name): Budget
    {
        $period = BudgetPeriod::forceCreate(['period_name' => 'Budget Test', 'financial_year' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31',
            'status' => 'active', 'creator_id' => $companyId, 'created_by' => $companyId]);

        return Budget::forceCreate(['budget_name' => $name, 'period_id' => $period->id, 'budget_type' => 'operational', 'total_budget_amount' => 0,
            'status' => 'active', 'creator_id' => $companyId, 'created_by' => $companyId]);
    }

    private function allocation(Budget $budget, int $companyId): BudgetAllocation
    {
        return BudgetAllocation::forceCreate(['budget_id' => $budget->id, 'account_id' => $this->account($companyId)->id, 'allocated_amount' => 100,
            'spent_amount' => 0, 'remaining_amount' => 100, 'creator_id' => $companyId, 'created_by' => $companyId]);
    }

    private function monitoring(Budget $budget, int $companyId, ?int $creator = null): BudgetMonitoring
    {
        return BudgetMonitoring::forceCreate(['budget_id' => $budget->id, 'monitoring_date' => '2026-12-01', 'total_allocated' => 100, 'total_spent' => 0,
            'total_remaining' => 100, 'variance_amount' => 100, 'variance_percentage' => 100, 'creator_id' => $creator ?? $companyId, 'created_by' => $companyId]);
    }

    private function rows(string $route, string $prop, array $query = [])
    {
        return collect($this->get(route($route, $query + ['per_page' => 500]))->assertOk()->inertiaProps($prop . '.data'));
    }

    public function test_lists_open_and_bad_sorting_does_not_crash(): void
    {
        foreach (['budget-periods', 'budgets', 'budget-allocations', 'budget-monitorings'] as $page) {
            foreach ([[], ['sort' => 'created_at', 'direction' => 'desc'], ['sort' => 'budget', 'direction' => 'sideways'], ['sort' => 'budget_id']] as $query) {
                $this->get(route("budget-planner.$page.index", $query))->assertOk();
            }
        }
    }

    public function test_search_and_monitoring_never_show_another_companys_budgets(): void
    {
        $name = 'Budget Leak ' . uniqid();
        $own = $this->budget(self::COMPANY, $name);
        $foreign = $this->budget(self::OTHER_COMPANY, $name);
        $ownAllocation = $this->allocation($own, self::COMPANY);
        $foreignAllocation = $this->allocation($foreign, self::OTHER_COMPANY);
        $ownMonitoring = $this->monitoring($own, self::COMPANY);
        $foreignMonitoring = $this->monitoring($foreign, self::OTHER_COMPANY);

        $this->assertSame([$ownAllocation->id], $this->rows('budget-planner.budget-allocations.index', 'budgetAllocations', ['search' => $name])->pluck('id')->all());
        // The account name search was the leak: search by the other company's account name.
        $byAccount = $this->rows('budget-planner.budget-allocations.index', 'budgetAllocations', ['search' => $this->account(self::OTHER_COMPANY)->account_name]);
        $this->assertNotContains($foreignAllocation->id, $byAccount->pluck('id')->all());

        $monitoring = $this->rows('budget-planner.budget-monitorings.index', 'budgetMonitorings')->pluck('id')->all();
        $this->assertContains($ownMonitoring->id, $monitoring);
        $this->assertNotContains($foreignMonitoring->id, $monitoring);
    }

    public function test_staff_with_only_monitoring_access_sees_only_their_company(): void
    {
        $own = $this->monitoring($this->budget(self::COMPANY, 'Own'), self::COMPANY);
        $foreign = $this->monitoring($this->budget(self::OTHER_COMPANY, 'Foreign'), self::OTHER_COMPANY);
        $staff = User::forceCreate(['name' => 'Budget Test Staff', 'email' => 'budget-test-' . uniqid() . '@example.test', 'password' => bcrypt('x'),
            'type' => 'staff', 'created_by' => self::COMPANY, 'is_enable_login' => 1, 'email_verified_at' => now()]);
        $staff->givePermissionTo('manage-budget-monitoring');
        $this->actingAs($staff)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($staff->security_version ?? 1))]);

        $ids = $this->rows('budget-planner.budget-monitorings.index', 'budgetMonitorings')->pluck('id')->all();
        $this->assertContains($own->id, $ids);
        $this->assertNotContains($foreign->id, $ids);
    }

    public function test_records_of_another_company_cannot_be_used(): void
    {
        $own = $this->budget(self::COMPANY, 'Own');
        $foreign = $this->budget(self::OTHER_COMPANY, 'Foreign');

        $this->post(route('budget-planner.budget-allocations.store'), ['budget_id' => $foreign->id, 'account_id' => $this->account(self::COMPANY)->id, 'allocated_amount' => 5])
            ->assertSessionHasErrors('budget_id');
        $this->post(route('budget-planner.budget-allocations.store'), ['budget_id' => $own->id, 'account_id' => $this->account(self::OTHER_COMPANY)->id, 'allocated_amount' => 5])
            ->assertSessionHasErrors('account_id');
        $this->post(route('budget-planner.budgets.store'), ['budget_name' => 'x', 'period_id' => $foreign->period_id, 'budget_type' => 'capital'])
            ->assertSessionHasErrors('period_id');
        $this->post(route('budget-planner.budgets.close', $foreign->id))->assertNotFound();
        $this->assertSame('active', $foreign->fresh()->status);
    }

    public function test_full_budget_flow(): void
    {
        $ok = fn ($response) => $response->assertSessionHasNoErrors()->assertSessionHas('success');
        $ok($this->post(route('budget-planner.budget-periods.store'), ['period_name' => 'Flow Test', 'financial_year' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31']));
        $period = BudgetPeriod::where('created_by', self::COMPANY)->where('period_name', 'Flow Test')->firstOrFail();
        $ok($this->post(route('budget-planner.budget-periods.approve', $period->id)));
        $ok($this->post(route('budget-planner.budget-periods.active', $period->id)));

        $ok($this->post(route('budget-planner.budgets.store'), ['budget_name' => 'Flow Budget', 'period_id' => $period->id, 'budget_type' => 'operational']));
        $budget = Budget::where('created_by', self::COMPANY)->where('budget_name', 'Flow Budget')->firstOrFail();
        $ok($this->post(route('budget-planner.budgets.approve', $budget->id)));

        $account = $this->account(self::COMPANY);
        $ok($this->post(route('budget-planner.budget-allocations.store'), ['budget_id' => $budget->id, 'account_id' => $account->id, 'allocated_amount' => 250]));
        $this->assertEquals(250, $budget->fresh()->total_budget_amount);

        // Moving an allocation also corrects the budget it left.
        $second = $this->budget(self::COMPANY, 'Second');
        $allocation = BudgetAllocation::where('budget_id', $budget->id)->firstOrFail();
        $ok($this->put(route('budget-planner.budget-allocations.update', $allocation->id), ['budget_id' => $second->id, 'account_id' => $account->id, 'allocated_amount' => 250]));
        $this->assertEquals(0, $budget->fresh()->total_budget_amount);
        $this->assertEquals(250, $second->fresh()->total_budget_amount);

        $ok($this->post(route('budget-planner.budgets.active', $budget->id)));
        $this->assertTrue(BudgetMonitoring::where('budget_id', $budget->id)->exists());
        $ok($this->post(route('budget-planner.budget-periods.close', $period->id)));
        $this->assertSame('closed', $budget->fresh()->status);
    }

    public function test_a_far_overspent_budget_does_not_crash(): void
    {
        $budget = $this->budget(self::COMPANY, 'Overspent');
        $this->allocation($budget, self::COMPANY)->update(['allocated_amount' => 1, 'spent_amount' => 5000, 'remaining_amount' => -4999]);

        $id = app(\Workdo\BudgetPlanner\Services\BudgetService::class)->createBudgetMonitoring($budget->id);

        $this->assertEquals(-999.99, BudgetMonitoring::findOrFail($id)->variance_percentage);
    }
}
