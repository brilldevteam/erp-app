<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Goal\Models\Goal;
use Workdo\Goal\Models\GoalCategory;
use Workdo\Goal\Models\GoalContribution;
use Workdo\Goal\Models\GoalMilestone;
use Workdo\Goal\Models\GoalTracking;
use Workdo\Goal\Services\GoalService;

/** Goal 5.3: amounts stay right, records stay inside the company, and "own" permissions cover only own records. */
class GoalTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;
    private const OTHER_COMPANY = 664;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn(User::findOrFail(self::COMPANY));
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function category(int $company = self::COMPANY): GoalCategory
    {
        return GoalCategory::create(['category_name' => 'C', 'category_code' => uniqid(), 'is_active' => true, 'creator_id' => $company, 'created_by' => $company]);
    }

    private function goal(array $extra = [], int $company = self::COMPANY): Goal
    {
        return Goal::create($extra + ['goal_name' => 'G ' . uniqid(), 'category_id' => $this->category($company)->id, 'goal_type' => 'savings', 'target_amount' => 100, 'current_amount' => 0,
            'start_date' => '2026-01-01', 'target_date' => '2027-01-01', 'priority' => 'low', 'status' => 'active', 'creator_id' => $company, 'created_by' => $company]);
    }

    private function form(Goal $goal, array $extra = []): array
    {
        return $extra + $goal->only(['goal_name', 'category_id', 'goal_type', 'target_amount', 'priority', 'status']) + ['start_date' => '2026-01-01', 'target_date' => '2027-01-01'];
    }

    private function contribute(Goal $goal, $amount)
    {
        return $this->post(route('goal.contributions.store'), $this->contribution($goal, $amount))->assertSessionHasNoErrors();
    }

    private function contribution(Goal $goal, $amount): array
    {
        return ['goal_id' => $goal->id, 'contribution_date' => '2026-02-03', 'contribution_amount' => $amount, 'contribution_type' => 'manual'];
    }

    public function test_contributions_keep_the_goal_amount_right(): void
    {
        $goal = $this->goal();
        $other = $this->goal();
        GoalMilestone::create(['goal_id' => $goal->id, 'milestone_name' => 'M', 'target_amount' => 50, 'target_date' => '2026-06-01', 'achieved_amount' => 0, 'status' => 'pending', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);

        $this->contribute($goal, 60)->assertSessionHas('success');
        $row = GoalContribution::where('goal_id', $goal->id)->firstOrFail();
        $this->assertSame('achieved', GoalMilestone::where('goal_id', $goal->id)->value('status'));

        // Editing the goal, with the account set to None, keeps the saved amount.
        $this->put(route('goal.goals.update', $goal->id), $this->form($goal))->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertEquals(60, $goal->fresh()->current_amount);

        $this->put(route('goal.contributions.update', $row->id), $this->contribution($goal, 101))->assertSessionHasErrors('contribution_amount');
        $this->put(route('goal.contributions.update', $row->id), $this->contribution($goal, 100))->assertSessionHasNoErrors();
        $this->assertSame('completed', $goal->fresh()->status);
        $this->contribute($goal, 5)->assertSessionHas('error');

        // Moved to another goal: taken from the first, added to the second.
        $this->put(route('goal.contributions.update', $row->id), $this->contribution($other, 70))->assertSessionHasNoErrors();
        $this->assertEquals([0, 70, 'active'], [$goal->fresh()->current_amount, $other->fresh()->current_amount, $goal->fresh()->status]);
        $this->assertSame('pending', GoalMilestone::where('goal_id', $goal->id)->value('status'));

        $this->delete(route('goal.contributions.destroy', $row->id))->assertSessionHas('success');
        $this->assertEquals(0, $other->fresh()->current_amount);
        $this->assertEquals([0, -70], [GoalTracking::where('goal_id', $other->id)->latest('id')->value('current_amount'), GoalTracking::where('goal_id', $other->id)->latest('id')->value('contribution_amount')]);
    }

    public function test_a_milestone_edit_keeps_its_achieved_amount(): void
    {
        $goal = $this->goal();
        $milestone = GoalMilestone::create(['goal_id' => $goal->id, 'milestone_name' => 'M', 'target_amount' => 50, 'target_date' => '2026-06-01', 'achieved_amount' => 20, 'status' => 'pending', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $this->put(route('goal.milestones.update', $milestone->id), ['goal_id' => $goal->id, 'milestone_name' => 'N', 'target_amount' => 50, 'target_date' => '2026-06-01', 'status' => 'pending'])->assertSessionHasNoErrors();
        $this->assertEquals(['N', 20, '2026-06-01'], [$milestone->fresh()->milestone_name, $milestone->fresh()->achieved_amount, $milestone->fresh()->toArray()['target_date']]);
    }

    public function test_other_companies_stay_out(): void
    {
        $mine = $this->goal();
        $foreign = $this->goal(['target_amount' => 98765], self::OTHER_COMPANY);
        $account = ChartOfAccount::where('created_by', self::OTHER_COMPANY)->value('id');

        $this->post(route('goal.goals.store'), $this->form($mine, ['category_id' => $foreign->category_id]))->assertSessionHasErrors('category_id');
        $this->post(route('goal.goals.store'), $this->form($mine, ['account_id' => $account]))->assertSessionHasErrors('account_id');
        $this->post(route('goal.contributions.store'), $this->contribution($foreign, 5))->assertSessionHasErrors('goal_id');
        $this->get(route('goal.goals.show', $foreign->id))->assertNotFound();

        // The error must not tell the other company's target.
        $this->post(route('goal.milestones.store'), ['goal_id' => $foreign->id, 'milestone_name' => 'x', 'target_amount' => 999999, 'target_date' => '2026-06-01', 'status' => 'pending'])->assertSessionHasErrors('goal_id');
        $this->assertStringNotContainsString('98765', json_encode(session('errors')->all()));

        // A journal of one company never adds to another company's goal.
        $foreign->update(['account_id' => $own = ChartOfAccount::where('created_by', self::COMPANY)->where('normal_balance', 'credit')->value('id')]);
        $mine->update(['account_id' => $own]);
        (new GoalService())->autoContributeFromJournalEntry((object) ['id' => 1, 'created_by' => self::COMPANY, 'journal_date' => Carbon::parse('2026-02-03'),
            'items' => collect([(object) ['account_id' => $own, 'debit_amount' => 0, 'credit_amount' => 10]])]);
        $this->assertEquals([10, 0], [$mine->fresh()->current_amount, $foreign->fresh()->current_amount]);
    }

    public function test_own_permissions_cover_only_own_records(): void
    {
        $goal = $this->goal();
        $this->contribute($goal, 10);
        $row = GoalContribution::where('goal_id', $goal->id)->firstOrFail();
        $staff = User::forceCreate(['name' => 'Goal Staff', 'email' => 'goal-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'type' => 'staff',
            'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'is_enable_login' => 1, 'email_verified_at' => now()]);
        $staff->givePermissionTo(Permission::whereIn('name', ['manage-goals', 'manage-own-goals', 'view-goals', 'edit-goals', 'delete-goals', 'active-goals', 'manage-own-goal-contributions', 'edit-goal-contributions', 'delete-goal-contributions'])->get());
        $this->signIn($staff);

        $this->get(route('goal.goals.show', $goal->id))->assertRedirect();
        $this->put(route('goal.goals.update', $goal->id), $this->form($goal, ['goal_name' => 'Taken']))->assertSessionHas('error');
        $this->post(route('goal.goals.active', $goal->id))->assertSessionHas('error');
        $this->delete(route('goal.goals.destroy', $goal->id))->assertSessionHas('error');
        $this->put(route('goal.contributions.update', $row->id), $this->contribution($goal, 1))->assertSessionHas('error');
        $this->delete(route('goal.contributions.destroy', $row->id))->assertSessionHas('error');
        $this->assertEquals([$goal->goal_name, 10], [$goal->fresh()->goal_name, $row->fresh()->contribution_amount]);

        $goal->forceFill(['creator_id' => $staff->id])->save();
        $this->put(route('goal.goals.update', $goal->id), $this->form($goal, ['goal_name' => 'Mine']))->assertSessionHas('success');
    }

    public function test_pages_open_ignore_unknown_sorting_and_protect_used_categories(): void
    {
        $goal = $this->goal();
        foreach (['categories', 'goals', 'milestones', 'contributions', 'tracking'] as $name) {
            $this->get(route("goal.$name.index", ['sort' => 'no_such_column', 'direction' => 'sideways']))->assertOk();
        }
        $this->get(route('goal.goals.show', $goal->id))->assertOk();
        $this->delete(route('goal.categories.destroy', $goal->category_id))->assertSessionHas('error');
        $this->assertNotNull($goal->fresh());
    }
}
