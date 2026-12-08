<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;
use Workdo\PettyCashManagement\Models\PettyCash;
use Workdo\PettyCashManagement\Models\PettyCashCategory;
use Workdo\PettyCashManagement\Models\PettyCashReimbursement;
use Workdo\PettyCashManagement\Models\PettyCashRequest;

/** Petty cash: people with "manage own" reach only their own records, and nothing of another company is accepted. */
class PettyCashAccessTest extends TestCase
{
    use DatabaseTransactions;

    private User $company;
    private User $staff;
    private PettyCashCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company  = User::findOrFail(950);
        $this->staff    = $this->person(950);
        $this->category = PettyCashCategory::create(['name' => 'Access ' . uniqid(), 'creator_id' => 950, 'created_by' => 950]);
    }

    private function person(int $companyId): User
    {
        $user = User::factory()->make(['name' => 'Petty Cash Tester', 'email' => uniqid('pc') . '@example.test']);
        $user->forceFill(['type' => 'staff', 'created_by' => $companyId, 'creator_id' => $companyId, 'email_verified_at' => now(), 'is_enable_login' => 1])->save();

        return $user->fresh();
    }

    private function as(User $user): static
    {
        return $this->actingAs($user)->withSession([
            AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1)),
        ])->from('/petty-cash-management/petty-cash-requests');
    }

    /** The staff member with exactly the permissions of the standard staff role, plus the given ones. */
    private function asStaff(array $extra = []): static
    {
        $granted = array_merge([
            'manage-petty-cash-requests', 'manage-own-petty-cash-requests', 'view-petty-cash-requests', 'create-petty-cash-requests',
            'edit-petty-cash-requests', 'delete-petty-cash-requests', 'manage-reimbursements', 'manage-own-reimbursements',
            'view-reimbursements', 'create-reimbursements', 'edit-reimbursements', 'delete-reimbursements',
        ], $extra);
        Gate::before(fn ($user, $ability) => (int) $user->id === (int) $this->staff->id ? in_array($ability, $granted, true) : null);

        return $this->as($this->staff);
    }

    private function request(array $values = []): PettyCashRequest
    {
        return PettyCashRequest::create(array_merge([
            'request_number' => 'T-' . uniqid(), 'user_id' => 950, 'categorie_id' => $this->category->id, 'requested_amount' => 40,
            'request_date' => '2026-12-01', 'status' => '0', 'creator_id' => 950, 'created_by' => 950,
        ], $values))->fresh();
    }

    private function reimbursement(array $values = []): PettyCashReimbursement
    {
        return PettyCashReimbursement::create(array_merge([
            'reimbursement_number' => 'T-' . uniqid(), 'user_id' => 950, 'category_id' => $this->category->id, 'amount' => 25,
            'request_date' => '2026-12-01', 'status' => '0', 'creator_id' => 950, 'created_by' => 950,
        ], $values))->fresh();
    }

    private function input(array $values = []): array
    {
        return array_merge(['user_id' => $this->staff->id, 'categorie_id' => $this->category->id, 'category_id' => $this->category->id,
            'requested_amount' => 77, 'amount' => 77, 'request_date' => '2026-12-02'], $values);
    }

    public function test_staff_cannot_change_or_delete_somebody_elses_records(): void
    {
        $request = $this->request();
        $reimbursement = $this->reimbursement();

        $this->asStaff(['approve-petty-cash-requests', 'approve-reimbursements']);
        $this->put(route('petty-cash-management.petty-cash-requests.update', $request->id), $this->input())->assertSessionHas('error');
        $this->delete(route('petty-cash-management.petty-cash-requests.destroy', $request->id))->assertSessionHas('error');
        $this->put(route('petty-cash-management.petty-cash-requests.update-status', $request->id), ['status' => 2])->assertSessionHas('error');
        $this->put(route('petty-cash-management.reimbursements.update', $reimbursement->id), $this->input())->assertSessionHas('error');
        $this->delete(route('petty-cash-management.reimbursements.destroy', $reimbursement->id))->assertSessionHas('error');

        $this->assertSame('40.00', $request->fresh()->requested_amount);
        $this->assertSame('0', (string) $request->fresh()->status);
        $this->assertSame('25.00', $reimbursement->fresh()->amount);
    }

    public function test_staff_can_change_and_delete_their_own_pending_request(): void
    {
        $request = $this->request(['user_id' => $this->staff->id]);

        $this->asStaff()->put(route('petty-cash-management.petty-cash-requests.update', $request->id), $this->input())->assertSessionHas('success');
        $this->assertSame('77.00', $request->fresh()->requested_amount);
        $this->delete(route('petty-cash-management.petty-cash-requests.destroy', $request->id))->assertSessionHas('success');
        $this->assertNull($request->fresh());
    }

    public function test_staff_cannot_ask_in_the_name_of_somebody_else(): void
    {
        $this->asStaff()->post(route('petty-cash-management.petty-cash-requests.store'), $this->input(['user_id' => 950]))->assertSessionHasErrors('user_id');
        $this->post(route('petty-cash-management.petty-cash-requests.store'), $this->input(['remarks' => 'mine']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('petty_cash_requests', ['user_id' => $this->staff->id, 'remarks' => 'mine']);
    }

    public function test_staff_cannot_undo_their_approved_spending(): void
    {
        $request = $this->request(['user_id' => $this->staff->id, 'status' => '1', 'approved_amount' => 40]);
        $reimbursement = $this->reimbursement(['user_id' => $this->staff->id, 'status' => '1', 'approved_amount' => 25]);

        $this->asStaff()->delete(route('petty-cash-management.petty-cash-requests.destroy', $request->id))->assertSessionHas('error');
        $this->delete(route('petty-cash-management.reimbursements.destroy', $reimbursement->id))->assertSessionHas('error');
        $this->assertNotNull($request->fresh());
        $this->assertNotNull($reimbursement->fresh());
    }

    public function test_an_approved_reimbursement_cannot_go_back_to_pending(): void
    {
        $reimbursement = $this->reimbursement(['status' => '1', 'approved_amount' => 25]);

        $this->as($this->company)->put(route('petty-cash-management.reimbursements.update', $reimbursement->id), $this->input(['user_id' => 950]))->assertSessionHas('error');
        $this->assertSame('1', (string) $reimbursement->fresh()->status);
        $this->assertSame('25.00', $reimbursement->fresh()->amount);
    }

    public function test_another_companys_people_and_categories_and_bad_amounts_are_refused(): void
    {
        $foreignCategory = PettyCashCategory::create(['name' => 'Other', 'creator_id' => 4, 'created_by' => 4]);
        $foreignUser = $this->person(4);

        $this->as($this->company);
        foreach (['petty-cash-requests', 'reimbursements'] as $kind) {
            $category = $kind === 'reimbursements' ? 'category_id' : 'categorie_id';
            $amount   = $kind === 'reimbursements' ? 'amount' : 'requested_amount';
            $this->post(route("petty-cash-management.{$kind}.store"), $this->input(['user_id' => $foreignUser->id, $category => $foreignCategory->id, $amount => -5]))
                ->assertSessionHasErrors(['user_id', $category, $amount]);
        }
        $this->post(route('petty-cash-management.petty-cashes.store'), ['date' => '2031-01-01', 'added_amount' => -100])->assertSessionHasErrors('added_amount');
    }

    public function test_a_used_category_cannot_be_deleted(): void
    {
        $this->request();

        $this->as($this->company)->delete(route('petty-cash-management.petty-cash-categories.destroy', $this->category->id))->assertSessionHas('error');
        $this->assertNotNull($this->category->fresh());
    }

    public function test_lists_open_send_only_names_and_survive_a_bad_sort(): void
    {
        $this->request();
        $this->reimbursement();
        PettyCash::create(['pettycash_number' => 'T-' . uniqid(), 'date' => '2031-01-01', 'opening_balance' => 0, 'added_amount' => 5, 'total_balance' => 5,
            'total_expense' => 0, 'closing_balance' => 5, 'status' => 0, 'creator_id' => 950, 'created_by' => 950]);

        $this->as($this->company);
        $this->get(route('petty-cash-management.petty-cash-requests.index', ['sort' => 'no_such_column', 'direction' => 'x']))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('PettyCashManagement/PettyCashRequests/Index', false)
                ->missing('pettycashrequests.data.0.user.email')->has('pettycashrequests.data.0.user.name'));
        $this->get(route('petty-cash-management.reimbursements.index', ['sort' => 'no_such_column']))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->missing('reimbursements.data.0.user.email')->has('reimbursements.data.0.user.name'));
        $this->get(route('petty-cash-management.petty-cashes.index', ['sort' => 'no_such_column']))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('pettycashes.data.0.date', '2031-01-01'));
        $this->get(route('petty-cash-management.petty-cash-expenses.index', ['sort' => 'no_such_column']))->assertOk();
        $this->get(route('petty-cash-management.petty-cash-categories.index', ['sort' => 'no_such_column']))->assertOk();
        $this->getJson(route('pettycashmanagement.users.categories', 950))->assertOk();
    }
}
