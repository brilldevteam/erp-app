<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Workdo\Assets\Models\Asset;
use Workdo\Assets\Models\AssetAssignment;
use Workdo\Assets\Models\AssetDepreciation;
use Workdo\Assets\Models\AssetLocation;
use Workdo\Assets\Models\AssetMaintenance;
use Workdo\Assets\Models\AssetsCategory;

/** Assets 5.2: lists open with every filter and sort, and one company never sees or uses another company's records. */
class AssetsTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;
    private const OTHER_COMPANY = 664;

    private User $company;
    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = User::findOrFail(self::COMPANY);
        $this->staff = $this->makeStaff(self::COMPANY);
        $this->signIn($this->company);
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([
            AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1)),
        ]);
    }

    private function makeStaff(int $companyId): User
    {
        return User::forceCreate(['name' => 'Asset Test Staff', 'email' => 'asset-test-' . uniqid() . '@example.test', 'password' => bcrypt('x'),
            'type' => 'staff', 'created_by' => $companyId, 'is_enable_login' => 1, 'email_verified_at' => now()]);
    }

    private function location(int $companyId, string $name, ?int $parent = null): AssetLocation
    {
        return AssetLocation::forceCreate(['name' => $name, 'code' => uniqid('L'), 'type' => 'room', 'parent_id' => $parent,
            'is_active' => 1, 'creator_id' => $companyId, 'created_by' => $companyId]);
    }

    private function asset(int $companyId): Asset
    {
        $category = AssetsCategory::forceCreate(['name' => 'Asset Test Category', 'creator_id' => $companyId, 'created_by' => $companyId]);

        return Asset::forceCreate(['name' => 'Asset Test Item', 'purchase_date' => '2026-01-01', 'serial_code' => uniqid('S'), 'quantity' => 1,
            'unit_price' => 1200, 'purchase_cost' => 1200, 'category_id' => $category->id, 'creator_id' => $companyId, 'created_by' => $companyId]);
    }

    private function assignment(array $over = []): array
    {
        return $over + ['user_id' => $this->staff->id, 'assigned_date' => '2026-12-01', 'expected_return_date' => '2026-12-31',
            'condition_on_assignment' => 'good', 'assignment_notes' => ''];
    }

    public function test_lists_open_with_filters_and_bad_input_does_not_crash(): void
    {
        $routes = ['assets.assets.index', 'assets.asset-assignments.index', 'assets.asset-locations.index',
            'assets.asset-maintenance.index', 'assets.asset-depreciation.index', 'assets.categories.index'];
        foreach ($routes as $route) {
            foreach ([
                [],
                ['sort' => 'created_at', 'direction' => 'desc'],
                ['sort' => 'asset.name', 'direction' => 'sideways'],
                ['sort' => 'no_such_column'],
                ['date_range' => '2026-01-01 - 2026-12-31', 'status' => 'all', 'name' => 'a', 'asset_name' => 'a', 'title' => 'a'],
                ['date_range' => 'bad - 2026-99-99'],
            ] as $query) {
                $this->get(route($route, $query))->assertOk();
            }
        }
        $this->get(route('assets.assets.index', ['sort' => 'category.name']))->assertOk();
    }

    public function test_location_search_never_shows_another_companys_locations(): void
    {
        $name = 'Leak Check ' . uniqid();
        $foreignParent = $this->location(self::OTHER_COMPANY, $name);
        $this->location(self::OTHER_COMPANY, 'Foreign child', $foreignParent->id);
        $ownParent = $this->location(self::COMPANY, $name);
        $ownChild = $this->location(self::COMPANY, 'Own child', $ownParent->id);

        $rows = collect($this->get(route('assets.asset-locations.index', ['name' => $name]))->assertOk()->inertiaProps('assetLocations.data'));

        $this->assertEqualsCanonicalizing([$ownParent->id, $ownChild->id], $rows->pluck('id')->all());
    }

    public function test_records_of_another_company_cannot_be_used(): void
    {
        $foreign = $this->asset(self::OTHER_COMPANY);
        $own = $this->asset(self::COMPANY);
        $outsider = $this->makeStaff(self::OTHER_COMPANY);

        $this->post(route('assets.asset-assignments.store'), $this->assignment(['asset_id' => $foreign->id]))->assertSessionHasErrors('asset_id');
        $this->post(route('assets.asset-assignments.store'), $this->assignment(['asset_id' => $own->id, 'user_id' => $outsider->id]))->assertSessionHasErrors('user_id');
        $this->post(route('assets.asset-maintenance.store'), ['asset_id' => $foreign->id, 'maintenance_type' => 'preventive', 'title' => 'x',
            'scheduled_date' => '2026-12-01', 'status' => 'scheduled', 'priority' => 'low'])->assertSessionHasErrors('asset_id');
        $this->post(route('assets.asset-depreciation.store'), ['asset_id' => $foreign->id, 'depreciation_method' => 'straight_line',
            'useful_life_years' => 5, 'salvage_value' => 0, 'depreciation_start_date' => '2026-01-01'])->assertSessionHasErrors('asset_id');
        $this->put(route('assets.assets.update', $foreign->id), ['name' => 'Taken'])->assertNotFound();
        $this->delete(route('assets.assets.destroy', $foreign->id))->assertNotFound();
    }

    public function test_asset_create_assign_and_return(): void
    {
        $category = $this->asset(self::COMPANY)->category_id;
        $this->post(route('assets.assets.store'), ['name' => 'Asset Test New', 'purchase_date' => '2026-12-01', 'supported_date' => null, 'serial_code' => 'NEW-1',
            'quantity' => 2, 'unit_price' => 50, 'purchase_cost' => 100, 'warranty_period' => '', 'description' => '', 'image' => '',
            'location_id' => null, 'category_id' => $category])->assertSessionHasNoErrors()->assertSessionHas('success');
        $asset = Asset::where('created_by', self::COMPANY)->where('name', 'Asset Test New')->firstOrFail();

        $this->post(route('assets.asset-assignments.store'), $this->assignment(['asset_id' => $asset->id]))->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->post(route('assets.asset-assignments.store'), $this->assignment(['asset_id' => $asset->id]))->assertSessionHasErrors('asset_id');

        $assignment = AssetAssignment::where('asset_id', $asset->id)->firstOrFail();
        $return = ['returned_date' => '2026-12-05', 'condition_on_return' => 'fair', 'return_notes' => ''];
        $this->put(route('assets.asset-assignments.return', $assignment->id), $return)->assertSessionHas('success');
        $this->assertSame('returned', $assignment->fresh()->status);
        $this->put(route('assets.asset-assignments.return', $assignment->id), $return)->assertSessionHas('error');

        $rows = collect($this->get(route('assets.asset-assignments.index', ['status' => 'returned']))->assertOk()->inertiaProps('assetAssignments.data'));
        $this->assertEqualsCanonicalizing(['id', 'name', 'email'], array_keys($rows->firstWhere('id', $assignment->id)['user']));
    }

    public function test_maintenance_and_depreciation_figures(): void
    {
        $asset = $this->asset(self::COMPANY);
        $before = $this->get(route('assets.assets.index'))->inertiaProps('summary.underMaintenance');
        $this->post(route('assets.asset-maintenance.store'), ['asset_id' => $asset->id, 'maintenance_type' => 'preventive', 'title' => 'Service', 'description' => '',
            'scheduled_date' => '2026-12-01', 'completed_date' => null, 'cost' => 10, 'technician_name' => '', 'status' => 'scheduled', 'priority' => 'low',
            'notes' => '', 'next_maintenance_date' => null])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame($before + 1, $this->get(route('assets.assets.index'))->inertiaProps('summary.underMaintenance'));
        $this->assertTrue(AssetMaintenance::where('asset_id', $asset->id)->where('created_by', self::COMPANY)->exists());

        AssetDepreciation::where('created_by', self::COMPANY)->delete();
        $this->travelTo('2026-07-01 12:00:00');
        $this->post(route('assets.asset-depreciation.store'), ['asset_id' => $asset->id, 'depreciation_method' => 'straight_line', 'useful_life_years' => 5,
            'salvage_value' => 0, 'depreciation_start_date' => '2025-07-01', 'notes' => ''])->assertSessionHasNoErrors()->assertSessionHas('success');

        $trend = collect($this->get(route('assets.asset-depreciation.index'))->assertOk()->inertiaProps('trendData'))->keyBy('month');
        // 240 a year: about 20 a month, and 240 in total after one year. Months to come are empty.
        $this->assertEqualsWithDelta(20, $trend['Mar']['monthly'], 1);
        $this->assertEqualsWithDelta(240, $trend['Jul']['accumulated'], 1);
        $this->assertNull($trend['Aug']['accumulated']);
    }

    public function test_user_list_is_closed_to_people_without_asset_access(): void
    {
        $this->signIn($this->staff);
        $this->getJson(route('assets.asset-assignments.users'))->assertOk()->assertExactJson([]);
        $this->getJson(route('assets.asset-assignments.available-assets'))->assertOk()->assertExactJson([]);
    }
}
