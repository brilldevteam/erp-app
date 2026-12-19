<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use Workdo\Account\Models\CostCentre;

/** The company's list of cost centres: adding, changing, making inactive and deleting, kept apart per company and recorded in the audit trail. */
class CostCentreListTest extends TestCase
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
        return $this->post(route('account.cost-centres.store'), $values + ['code' => 'CC-TEST', 'name' => 'Test Branch', 'description' => 'Branch in Doha', 'is_active' => true]);
    }

    private function ofCompany(int $company, string $code = 'CC-OTHER'): CostCentre
    {
        return CostCentre::forceCreate(['code' => $code, 'name' => 'Other company centre', 'is_active' => true, 'creator_id' => $company, 'created_by' => $company]);
    }

    private function staffWith(array $permissions): User
    {
        $staff = User::forceCreate(['name' => 'Cost centre staff', 'email' => 'cc-staff-'.uniqid().'@example.test', 'password' => bcrypt(str()->random(32)),
            'type' => 'staff', 'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'email_verified_at' => now()]);
        $staff->givePermissionTo($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $staff;
    }

    private function actAs(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    public function test_a_cost_centre_is_created_changed_made_inactive_and_deleted_with_an_audit_record_each_time(): void
    {
        $this->ok($this->create());
        $centre = CostCentre::where('created_by', self::COMPANY)->where('code', 'CC-TEST')->firstOrFail();
        $this->assertTrue($centre->is_active);
        $this->assertSame(self::COMPANY, (int) $centre->creator_id);
        $this->assertSame(['cost_centre created'], $this->recorded());
        $this->assertSame('CC-TEST', $this->last('cost_centre')->new_values['code'] ?? null);

        $this->ok($this->put(route('account.cost-centres.update', $centre->id), ['code' => 'CC-TEST', 'name' => 'Doha Branch', 'description' => '', 'is_active' => false]));
        $centre->refresh();
        $this->assertSame('Doha Branch', $centre->name);
        $this->assertFalse($centre->is_active);
        $this->assertSame(['cost_centre changed'], $this->recorded());
        $changed = $this->last('cost_centre');
        $this->assertSame('Test Branch', $changed->old_values['name'] ?? null);
        $this->assertSame('Doha Branch', $changed->new_values['name'] ?? null);

        $this->ok($this->delete(route('account.cost-centres.destroy', $centre->id)));
        $this->assertNull(CostCentre::find($centre->id));
        $this->assertSame(['cost_centre deleted'], $this->recorded());
    }

    public function test_the_list_shows_only_the_company_s_own_cost_centres_and_searches_them(): void
    {
        $this->checkFailure = false;
        $other = $this->ofCompany(self::OTHER);
        $this->create(['code' => 'CC-A', 'name' => 'Alpha']);
        $this->create(['code' => 'CC-B', 'name' => 'Beta']);

        $page = $this->get(route('account.cost-centres.index'))->assertOk()->viewData('page');
        $codes = array_column($page['props']['costCentres'], 'code');
        $this->assertContains('CC-A', $codes);
        $this->assertContains('CC-B', $codes);
        $this->assertNotContains($other->code, $codes);

        $page = $this->get(route('account.cost-centres.index', ['search' => 'bet']))->assertOk()->viewData('page');
        $this->assertSame(['CC-B'], array_column($page['props']['costCentres'], 'code'));
    }

    public function test_a_code_is_unique_within_the_company_only(): void
    {
        $this->checkFailure = false;
        $this->ok($this->create());
        $this->create(['name' => 'Another'])->assertSessionHasErrors('code');
        $this->assertSame(1, CostCentre::where('created_by', self::COMPANY)->where('code', 'CC-TEST')->count());

        // Another company may use the same code.
        $this->ofCompany(self::OTHER, 'CC-TEST');
        $this->assertSame(2, CostCentre::where('code', 'CC-TEST')->count());

        // A code is checked after spaces are removed, and a centre may keep its own code when edited.
        $this->create(['code' => '  CC-TEST  ', 'name' => 'Spaces'])->assertSessionHasErrors('code');
        $own = CostCentre::where('created_by', self::COMPANY)->where('code', 'CC-TEST')->firstOrFail();
        $this->ok($this->put(route('account.cost-centres.update', $own->id), ['code' => 'CC-TEST', 'name' => 'Renamed', 'is_active' => true]));
    }

    public function test_code_and_name_are_required_and_limited(): void
    {
        $this->checkFailure = false;
        $this->create(['code' => '', 'name' => ''])->assertSessionHasErrors(['code', 'name']);
        $this->create(['code' => str_repeat('A', 21), 'name' => str_repeat('B', 101)])->assertSessionHasErrors(['code', 'name']);
        $this->assertSame(0, CostCentre::where('created_by', self::COMPANY)->count());
    }

    public function test_a_cost_centre_of_another_company_cannot_be_changed_or_deleted(): void
    {
        $this->checkFailure = false;
        $other = $this->ofCompany(self::OTHER);
        $before = $other->fresh()->toArray();

        $this->put(route('account.cost-centres.update', $other->id), ['code' => 'HACK', 'name' => 'Hacked', 'is_active' => false])->assertNotFound();
        $this->delete(route('account.cost-centres.destroy', $other->id))->assertNotFound();

        $this->assertSame($before, $other->fresh()->toArray());
        $this->assertSame([], $this->recorded());
    }

    public function test_each_action_needs_its_permission(): void
    {
        $this->checkFailure = false;
        $centre = $this->ofCompany(self::COMPANY, 'CC-PERM');

        $this->actAs($this->staffWith(['manage-cost-centres']));
        $this->get(route('account.cost-centres.index'))->assertOk();
        $this->create(['code' => 'CC-NO'])->assertSessionHas('error');
        $this->put(route('account.cost-centres.update', $centre->id), ['code' => 'CC-PERM', 'name' => 'Changed', 'is_active' => true])->assertSessionHas('error');
        $this->delete(route('account.cost-centres.destroy', $centre->id))->assertSessionHas('error');

        $this->assertNull(CostCentre::where('code', 'CC-NO')->first());
        $this->assertSame('Other company centre', $centre->fresh()->name);
        $this->assertNotNull($centre->fresh());

        $this->actAs($this->staffWith([]));
        $this->from('/dashboard')->get(route('account.cost-centres.index'))->assertRedirect();
    }

    public function test_the_company_role_has_the_new_permissions(): void
    {
        $owner = User::findOrFail(self::COMPANY);
        foreach (['manage-cost-centres', 'create-cost-centres', 'edit-cost-centres', 'delete-cost-centres'] as $permission) {
            $this->assertTrue($owner->can($permission), $permission);
        }
    }
}
