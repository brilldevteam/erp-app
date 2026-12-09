<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use Workdo\Workflow\Models\Workflow;

/** Workflow 5.2: form lists only for workflow editors, own workflows only without "manage any", checked input. */
class WorkflowTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;

    protected function setUp(): void
    {
        parent::setUp();
        if (!Module_is_active('Workflow', self::COMPANY)) {
            $this->markTestSkipped('Needs Workflow active for company 4.');
        }
        $this->signIn(User::findOrFail(self::COMPANY));
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function staff(array $permissions): User
    {
        $user = User::forceCreate(['name' => 'Flow staff', 'email' => 'flow-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'type' => 'staff',
            'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'is_enable_login' => 1, 'email_verified_at' => now()]);
        $user->givePermissionTo(Permission::whereIn('name', $permissions)->get());

        return $user;
    }

    private function form(array $more = []): array
    {
        return $more + ['name' => 'Big invoice', 'module' => 'General', 'submodule' => 'Sales Invoice', 'is_active' => true,
            'conditions' => [['field' => 'Total amount', 'operator' => '>', 'value' => '1000']],
            'actions' => ['types' => ['Email'], 'configs' => ['Email' => ['message' => 'Hi']]]];
    }

    public function test_list_and_form_open_with_odd_sorting(): void
    {
        $this->get(route('workflow.index', ['sort' => 'no_such_column', 'direction' => 'x', 'per_page' => 'x']))->assertOk();
        $this->get(route('workflow.create'))->assertOk();
        $this->getJson(route('workflow.staff-list'))->assertOk();
    }

    public function test_form_lists_need_a_workflow_permission(): void
    {
        $this->signIn($this->staff([]));
        $this->getJson(route('workflow.staff-list'))->assertForbidden();
        $this->getJson(route('workflow.field-values', ['model' => 'User', 'field' => 'Team Member']))->assertForbidden();
    }

    public function test_create_checks_input(): void
    {
        $this->post(route('workflow.store'), $this->form())->assertSessionHasNoErrors();
        $this->assertTrue(Workflow::where('created_by', self::COMPANY)->where('name', 'Big invoice')->exists());

        $this->post(route('workflow.store'), $this->form(['conditions' => [['field' => 'x', 'operator' => 'like', 'value' => '1']]]))->assertSessionHasErrors('conditions.0.operator');
        $this->post(route('workflow.store'), $this->form(['actions' => ['types' => ['Webhook'], 'configs' => []]]))->assertSessionHasErrors('actions.types.0');
    }

    public function test_own_only_staff_cannot_change_others(): void
    {
        $this->post(route('workflow.store'), $this->form());
        $workflow = Workflow::where('created_by', self::COMPANY)->latest('id')->firstOrFail();

        $this->signIn($this->staff(['manage-workflow', 'manage-own-workflow', 'edit-workflow', 'delete-workflow']));
        $this->get(route('workflow.edit', $workflow))->assertRedirect();
        $this->put(route('workflow.update', $workflow), $this->form(['name' => 'Changed']));
        $this->delete(route('workflow.destroy', $workflow));
        $this->assertSame('Big invoice', $workflow->refresh()->name);
    }
}
