<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use Workdo\Account\Models\FinanceProject;
use Workdo\Account\Services\FinanceProjects;
use Workdo\Account\Services\Projects;

/** Shakir #51 (C1a stage 7): the company's list of finance projects, kept apart per company, with an optional Taskly link and an audit record for each change. */
class FinanceProjectListTest extends TestCase
{
    use AuditAssertions;
    use DatabaseTransactions;

    private const COMPANY = 4;

    private const OTHER = 664;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signInAsCompany();
    }

    private function create(array $values = [])
    {
        return $this->post(route('account.finance-projects.store'), $values + ['code' => 'PRJ-TEST', 'name' => 'Test project', 'description' => 'Fit-out', 'status' => 'active']);
    }

    private function ofCompany(int $company, string $code = 'PRJ-OTHER', string $status = 'active'): FinanceProject
    {
        return FinanceProject::forceCreate(['code' => $code, 'name' => 'Other company project', 'status' => $status, 'creator_id' => $company, 'created_by' => $company]);
    }

    private function staffWith(array $permissions): User
    {
        $staff = User::forceCreate(['name' => 'Project staff', 'email' => 'fp-staff-'.uniqid().'@example.test', 'password' => bcrypt(str()->random(32)),
            'type' => 'staff', 'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'email_verified_at' => now()]);
        $staff->givePermissionTo($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $staff;
    }

    private function actAs(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    public function test_a_project_is_created_changed_closed_and_deleted_with_an_audit_record_each_time(): void
    {
        $this->ok($this->create());
        $project = FinanceProject::where('created_by', self::COMPANY)->where('code', 'PRJ-TEST')->firstOrFail();
        $this->assertSame('active', $project->status);
        $this->assertSame(['finance_project created'], $this->recorded());

        $this->ok($this->put(route('account.finance-projects.update', $project->id), ['code' => 'PRJ-TEST', 'name' => 'Renamed', 'status' => 'closed']));
        $project->refresh();
        $this->assertSame('Renamed', $project->name);
        $this->assertSame('closed', $project->status);
        $this->assertSame(['finance_project changed'], $this->recorded());
        $this->assertSame('active', $this->last('finance_project')->old_values['status'] ?? null);

        $this->ok($this->delete(route('account.finance-projects.destroy', $project->id)));
        $this->assertNull(FinanceProject::find($project->id));
        $this->assertSame(['finance_project deleted'], $this->recorded());
    }

    public function test_the_list_shows_only_the_company_s_own_projects_and_searches_them(): void
    {
        $this->checkFailure = false;
        $other = $this->ofCompany(self::OTHER);
        $this->create(['code' => 'PRJ-A', 'name' => 'Alpha']);
        $this->create(['code' => 'PRJ-B', 'name' => 'Beta']);

        $page = $this->get(route('account.finance-projects.index'))->assertOk()->viewData('page');
        $codes = array_column($page['props']['projects'], 'code');
        $this->assertContains('PRJ-A', $codes);
        $this->assertContains('PRJ-B', $codes);
        $this->assertNotContains($other->code, $codes);

        $page = $this->get(route('account.finance-projects.index', ['search' => 'bet']))->assertOk()->viewData('page');
        $this->assertSame(['PRJ-B'], array_column($page['props']['projects'], 'code'));
    }

    public function test_code_is_unique_within_the_company_and_fields_are_checked(): void
    {
        $this->checkFailure = false;
        $this->ok($this->create());
        $this->create(['name' => 'Again'])->assertSessionHasErrors('code');
        $this->create(['code' => '  PRJ-TEST ', 'name' => 'Spaces'])->assertSessionHasErrors('code');
        $this->ofCompany(self::OTHER, 'PRJ-TEST');
        $this->assertSame(2, FinanceProject::where('code', 'PRJ-TEST')->count());

        $this->create(['code' => '', 'name' => '', 'status' => 'open'])->assertSessionHasErrors(['code', 'name', 'status']);
        $this->create(['code' => str_repeat('A', 21), 'name' => str_repeat('B', 121)])->assertSessionHasErrors(['code', 'name']);
    }

    public function test_a_project_of_another_company_cannot_be_changed_or_deleted(): void
    {
        $this->checkFailure = false;
        $other = $this->ofCompany(self::OTHER);
        $before = $other->fresh()->toArray();

        $this->put(route('account.finance-projects.update', $other->id), ['code' => 'HACK', 'name' => 'Hacked', 'status' => 'closed'])->assertNotFound();
        $this->delete(route('account.finance-projects.destroy', $other->id))->assertNotFound();

        $this->assertSame($before, $other->fresh()->toArray());
        $this->assertSame([], $this->recorded());
    }

    public function test_a_taskly_project_of_another_company_cannot_be_linked_and_one_link_per_taskly_project(): void
    {
        $this->checkFailure = false;
        $otherTaskly = DB::table('projects')->insertGetId(['name' => 'Other company Taskly', 'status' => 'Ongoing', 'creator_id' => self::OTHER, 'created_by' => self::OTHER, 'created_at' => now(), 'updated_at' => now()]);
        $this->create(['taskly_project_id' => $otherTaskly])->assertSessionHasErrors('taskly_project_id');
        $this->assertSame(0, FinanceProject::where('created_by', self::COMPANY)->count());

        $own = DB::table('projects')->insertGetId(['name' => 'Own Taskly', 'status' => 'Ongoing', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        if (!array_key_exists($own, app(FinanceProjects::class)->tasklyOptions(self::COMPANY))) {
            // Taskly is not available to this company: no Taskly id can be linked at all.
            $this->create(['taskly_project_id' => $own])->assertSessionHasErrors('taskly_project_id');

            return;
        }
        $this->ok($this->create(['code' => 'PRJ-L1', 'taskly_project_id' => $own]));
        $this->create(['code' => 'PRJ-L2', 'taskly_project_id' => $own])->assertSessionHasErrors('taskly_project_id');
        $page = $this->get(route('account.finance-projects.index'))->assertOk()->viewData('page');
        $this->assertSame('Own Taskly', collect($page['props']['projects'])->firstWhere('code', 'PRJ-L1')['taskly_name']);
    }

    public function test_pickers_offer_only_active_projects_of_the_company(): void
    {
        $this->ofCompany(self::COMPANY, 'PRJ-OPEN');
        $this->ofCompany(self::COMPANY, 'PRJ-SHUT', 'closed');
        $this->ofCompany(self::OTHER, 'PRJ-ELSE');

        $codes = array_column(Projects::options(), 'code');
        $this->assertContains('PRJ-OPEN', $codes);
        $this->assertNotContains('PRJ-SHUT', $codes);
        $this->assertNotContains('PRJ-ELSE', $codes);
    }

    public function test_each_action_needs_its_permission_and_the_company_role_has_them(): void
    {
        $this->checkFailure = false;
        $owner = User::findOrFail(self::COMPANY);
        foreach (['manage-finance-projects', 'create-finance-projects', 'edit-finance-projects', 'delete-finance-projects'] as $permission) {
            $this->assertTrue($owner->can($permission), $permission);
        }
        $project = $this->ofCompany(self::COMPANY, 'PRJ-PERM');

        $this->actAs($this->staffWith(['manage-finance-projects']));
        $this->get(route('account.finance-projects.index'))->assertOk();
        $this->create(['code' => 'PRJ-NO'])->assertSessionHas('error');
        $this->put(route('account.finance-projects.update', $project->id), ['code' => 'PRJ-PERM', 'name' => 'Changed', 'status' => 'active'])->assertSessionHas('error');
        $this->delete(route('account.finance-projects.destroy', $project->id))->assertSessionHas('error');
        $this->assertNull(FinanceProject::where('code', 'PRJ-NO')->first());
        $this->assertNotNull($project->fresh());

        $this->actAs($this->staffWith([]));
        $this->from('/dashboard')->get(route('account.finance-projects.index'))->assertRedirect();
    }

    /** C1b (#51): Taskly import creates unlinked projects only, never links by name, and lists what it skipped. */
    public function test_taskly_import_creates_unlinked_projects_and_reports_skipped_ones(): void
    {
        $this->checkFailure = false;
        $taskly = fn (string $name, int $company = self::COMPANY) => DB::table('projects')->insertGetId(['name' => $name, 'status' => 'Ongoing', 'creator_id' => $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now()]);
        $a = $taskly('Import A');
        $b = $taskly('Import B');
        $c = $taskly('Import C');
        $other = $taskly('Other company import', self::OTHER);
        if (!array_key_exists($a, app(FinanceProjects::class)->tasklyOptions(self::COMPANY))) {
            $this->post(route('account.finance-projects.import-taskly'))->assertSessionHas('error');
            $this->assertSame(0, FinanceProject::where('created_by', self::COMPANY)->count());

            return;
        }
        FinanceProject::forceCreate(['code' => 'PRJ-B', 'name' => 'Import B', 'status' => 'active', 'taskly_project_id' => $b, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        FinanceProject::forceCreate(['code' => 'TSK-'.$c, 'name' => 'Different project', 'status' => 'active', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $this->forgetMessages();

        $response = $this->post(route('account.finance-projects.import-taskly'))->assertSessionHas('success');
        $message = session('success');
        $imported = FinanceProject::where('created_by', self::COMPANY)->where('code', 'TSK-'.$a)->firstOrFail();
        $this->assertSame($a, (int) $imported->taskly_project_id);
        $this->assertSame('Import A', $imported->name);
        $this->assertNull(FinanceProject::where('created_by', self::COMPANY)->where('taskly_project_id', $other)->first());
        $this->assertNull(FinanceProject::where('created_by', self::COMPANY)->where('taskly_project_id', $c)->first(), 'never linked by name or code');
        $this->assertSame(1, FinanceProject::where('created_by', self::COMPANY)->where('taskly_project_id', $b)->count());
        $this->assertStringContainsString('Import B (already linked to PRJ-B)', $message);
        $this->assertStringContainsString('Import C (the code TSK-'.$c.' is already used)', $message);
        $this->assertContains('finance_project created', $this->recorded());

        $count = FinanceProject::where('created_by', self::COMPANY)->count();
        $this->post(route('account.finance-projects.import-taskly'))->assertSessionHas('error');
        $this->assertSame($count, FinanceProject::where('created_by', self::COMPANY)->count(), 'a second import creates nothing');

        $this->actAs($this->staffWith(['manage-finance-projects']));
        $this->post(route('account.finance-projects.import-taskly'))->assertSessionHas('error', __('Permission denied'));
        $this->assertSame($count, FinanceProject::where('created_by', self::COMPANY)->count());
    }
}
