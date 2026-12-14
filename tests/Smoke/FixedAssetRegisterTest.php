<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Workdo\Account\Models\Vendor;
use Workdo\Assets\Models\Asset;
use Workdo\Assets\Models\AssetDepreciation;
use Workdo\Assets\Models\AssetsCategory;
use Workdo\Assets\Services\FixedAssetRegisterService;

/** Sithari's review #6: asset supplier + voucher, and the Fixed Asset Register with NBV as at a date. */
class FixedAssetRegisterTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::findOrFail(self::COMPANY);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function payload(array $extra = []): array
    {
        return array_merge([
            'name' => 'Register test laptop', 'purchase_date' => '2026-11-01', 'supported_date' => null,
            'serial_code' => 'FAR-'.uniqid(), 'quantity' => 1, 'unit_price' => 1200, 'purchase_cost' => 1200,
            'warranty_period' => null, 'description' => null, 'image' => null, 'location_id' => null,
            'category_id' => AssetsCategory::where('created_by', self::COMPANY)->value('id'),
        ], $extra);
    }

    public function test_supplier_and_voucher_are_saved_and_another_companys_vendor_is_refused(): void
    {
        $vendor = Vendor::where('created_by', self::COMPANY)->firstOrFail();
        $foreign = Vendor::where('created_by', '!=', self::COMPANY)->firstOrFail();

        $this->post(route('assets.assets.store'), $this->payload(['vendor_id' => $vendor->id, 'purchase_voucher_no' => 'PV-2026-001']))
            ->assertSessionHasNoErrors();
        $asset = Asset::where('created_by', self::COMPANY)->where('purchase_voucher_no', 'PV-2026-001')->firstOrFail();
        $this->assertSame($vendor->id, (int) $asset->vendor_id);

        $this->post(route('assets.assets.store'), $this->payload(['vendor_id' => $foreign->id]))
            ->assertSessionHasErrors('vendor_id');

        // Older assets without a supplier stay valid.
        $this->post(route('assets.assets.store'), $this->payload(['serial_code' => 'FAR-'.uniqid()]))->assertSessionHasNoErrors();
    }

    public function test_net_book_value_rolls_monthly_from_the_saved_record_and_stays_within_cost(): void
    {
        $register = app(FixedAssetRegisterService::class);
        // Asset 7: cost 695, 5 years straight line (139 a year), 660.31 accumulated at 31 Jul 2026.
        $find = fn (array $report) => collect($report['rows'])->firstWhere('id', 7);

        $this->assertEqualsWithDelta(660.31, $find($register->build('2026-07-31'))['accumulated_depreciation'], 0.001);
        $this->assertEqualsWithDelta(660.31, $find($register->build('2026-08-15'))['accumulated_depreciation'], 0.001, 'Mid-month adds nothing.');
        $this->assertEqualsWithDelta(683.48, $find($register->build('2026-09-30'))['accumulated_depreciation'], 0.001);
        $this->assertEqualsWithDelta(648.73, $find($register->build('2026-06-30'))['accumulated_depreciation'], 0.001);
        $this->assertEqualsWithDelta(695.00, $find($register->build('2027-12-31'))['accumulated_depreciation'], 0.001, 'Never above cost.');
        $this->assertEqualsWithDelta(0.0, $find($register->build('2027-12-31'))['net_book_value'], 0.001);
        $this->assertNull($find($register->build('2021-09-01')), 'Not bought yet on that date.');
    }

    public function test_declining_balance_and_sum_of_years_follow_their_yearly_schedule(): void
    {
        $register = app(FixedAssetRegisterService::class);
        $make = function (string $method, int $life) {
            $this->post(route('assets.assets.store'), $this->payload(['purchase_date' => '2026-01-01', 'purchase_voucher_no' => 'PV-'.$method]))->assertSessionHasNoErrors();
            $asset = Asset::where('created_by', self::COMPANY)->where('purchase_voucher_no', 'PV-'.$method)->firstOrFail();
            // Saved the WorkDo way: first-year charge and a "now" date, which must not be rolled forward.
            AssetDepreciation::forceCreate([
                'asset_id' => $asset->id, 'depreciation_method' => $method, 'useful_life_years' => $life, 'salvage_value' => 0,
                'depreciation_start_date' => '2026-01-01', 'annual_depreciation' => 600, 'accumulated_depreciation' => 0,
                'book_value' => 1200, 'is_fully_depreciated' => false, 'last_calculated_date' => '2026-12-14',
                'creator_id' => self::COMPANY, 'created_by' => self::COMPANY,
            ]);

            return $asset->id;
        };
        $declining = $make('declining_balance', 4);   // 50% a year: 600, then 300
        $sumOfYears = $make('sum_of_years', 3);       // 3/6, 2/6, 1/6 of 1200: 600, 400, 200
        $value = fn (string $asAt, int $id) => collect($register->build($asAt)['rows'])->firstWhere('id', $id)['accumulated_depreciation'];

        $this->assertEqualsWithDelta(600.0, $value('2026-12-31', $declining), 0.01);
        $this->assertEqualsWithDelta(750.0, $value('2027-06-30', $declining), 0.01);
        $this->assertEqualsWithDelta(600.0, $value('2026-12-31', $sumOfYears), 0.01);
        $this->assertEqualsWithDelta(700.0, $value('2027-03-31', $sumOfYears), 0.01);
        $this->assertEqualsWithDelta(1200.0, $value('2030-12-31', $sumOfYears), 0.01);
    }

    public function test_asset_without_depreciation_shows_full_cost_and_totals_add_up_with_a_ledger_check(): void
    {
        $this->post(route('assets.assets.store'), $this->payload(['purchase_voucher_no' => 'PV-NODEP']))->assertSessionHasNoErrors();

        $report = app(FixedAssetRegisterService::class)->build('2026-12-31');
        $row = collect($report['rows'])->firstWhere('purchase_voucher_no', 'PV-NODEP');
        $this->assertFalse($row['has_depreciation']);
        $this->assertEqualsWithDelta(1200.0, $row['net_book_value'], 0.001);

        $rows = collect($report['rows']);
        $this->assertEqualsWithDelta($rows->sum('net_book_value'), $report['totals']['net_book_value'], 0.01);
        $this->assertEqualsWithDelta($report['totals']['cost'] - $report['totals']['accumulated_depreciation'], $report['totals']['net_book_value'], 0.01);
        $this->assertNotNull($report['ledger']);
        $this->assertNotEmpty($report['ledger']['accounts']);
    }

    public function test_pages_open_and_excel_downloads(): void
    {
        $this->get(route('assets.fixed-asset-register.index', ['as_at' => '2026-07-31']))->assertOk();
        $this->get(route('assets.fixed-asset-register.print', ['as_at' => '2026-07-31']))->assertOk();
        $this->get(route('assets.fixed-asset-register.excel', ['as_at' => '2026-07-31']))->assertOk();
    }
}
