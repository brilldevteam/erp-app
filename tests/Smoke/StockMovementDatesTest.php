<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/**
 * The Stock Movements page shows each movement on the date it was stored, for every movement type.
 * Before the fix a date cast was sent as a UTC time and the page showed the day before (UTC+ zones).
 */
class StockMovementDatesTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const TYPES = ['pos_sale', 'pos_void', 'adjustment', 'goods_receipt', 'goods_return'];

    public function test_every_movement_type_shows_its_stored_date(): void
    {
        $user = User::findOrFail(self::COMPANY);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
        $ids = [];
        foreach (self::TYPES as $i => $type) {
            $ids[$type] = DB::table('stock_movements')->insertGetId(['product_id' => 1287, 'warehouse_id' => 9, 'quantity' => $i + 1, 'unit_cost' => 0, 'total_cost' => 0,
                'movement_type' => $type, 'reason' => 'QA date '.$type, 'movement_date' => '2031-03-01', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY,
                'created_at' => '2031-03-01 00:30:00', 'updated_at' => '2031-03-01 00:30:00']);
        }
        // The last day of the month too, where a one-day shift would also change the month.
        $ids['month_end'] = DB::table('stock_movements')->insertGetId(['product_id' => 1287, 'warehouse_id' => 9, 'quantity' => 1, 'unit_cost' => 0, 'total_cost' => 0,
            'movement_type' => 'adjustment', 'reason' => 'QA date month end', 'movement_date' => '2031-03-31', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY,
            'created_at' => '2031-03-31 00:30:00', 'updated_at' => '2031-03-31 00:30:00']);

        $this->get(route('product-service.stock.movements', ['date_from' => '2031-03-01', 'date_to' => '2031-03-31', 'per_page' => 100]))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('movements.data', function ($rows) use ($ids) {
                $dates = collect($rows)->pluck('movement_date', 'id');
                foreach (self::TYPES as $type) {
                    $this->assertSame('2031-03-01', $dates[$ids[$type]], $type.' shows its stored date');
                }
                $this->assertSame('2031-03-31', $dates[$ids['month_end']]);

                return true;
            }));

        // Only the display changed: the stored dates are as written.
        $this->assertSame(['2031-03-01'], DB::table('stock_movements')->whereIn('id', array_values(array_slice($ids, 0, 5)))->distinct()->pluck('movement_date')->map(fn ($d) => substr((string) $d, 0, 10))->all());
    }
}
