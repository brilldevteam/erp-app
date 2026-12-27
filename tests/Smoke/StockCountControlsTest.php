<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\ProductService\Models\StockCount;
use Workdo\ProductService\Services\StockCountPolicy;

/**
 * Finance phase 2 D4b (PROVISIONAL): stock count controls. Checks: Yet to start -> Counting on the first saved
 * quantity, submit and cancel from Counting, recount back to Counting with quantities kept; a submitter cannot approve
 * (default when count journals post), also after a recount submitted by someone else; account types validated at
 * approval; reversal dates the stock movement and the compensating journal on the count date while the month is
 * open, and both on today once it is closed; the original journal stays posted.
 */
class StockCountControlsTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const PRODUCT = 1287;
    private const SECOND = 1297;
    private const WAREHOUSE = 9;

    private ChartOfAccount $inventory;
    private ChartOfAccount $gain;
    private ChartOfAccount $loss;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn(User::findOrFail(self::COMPANY));
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
        $this->inventory = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '1200')->firstOrFail();
        $this->gain = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '4300')->firstOrFail()->replicate(['current_balance'])->fill(['account_code' => '4398', 'account_name' => 'QA D4b Gain', 'current_balance' => 0]);
        $this->gain->save();
        $this->loss = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '5100')->firstOrFail()->replicate(['current_balance'])->fill(['account_code' => '5197', 'account_name' => 'QA D4b Loss', 'current_balance' => 0]);
        $this->loss->save();
        DB::table('product_service_items')->where('id', self::PRODUCT)->update(['purchase_price' => 5]);
        DB::table('product_service_items')->where('id', self::SECOND)->update(['purchase_price' => 20]);
        DB::table('warehouse_stocks')->updateOrInsert(['warehouse_id' => self::WAREHOUSE, 'product_id' => self::PRODUCT], ['quantity' => 11]);
        DB::table('warehouse_stocks')->updateOrInsert(['warehouse_id' => self::WAREHOUSE, 'product_id' => self::SECOND], ['quantity' => 0]);
        foreach ([StockCountPolicy::ENABLED => 'on', StockCountPolicy::POSTING => 'on', StockCountPolicy::VALUATION => 'purchase_price',
            StockCountPolicy::INVENTORY_ACCOUNT => (string) $this->inventory->id, StockCountPolicy::GAIN_ACCOUNT => (string) $this->gain->id,
            StockCountPolicy::LOSS_ACCOUNT => (string) $this->loss->id] as $key => $value) {
            setSetting($key, $value, self::COMPANY);
        }
        DB::table('settings')->where('created_by', self::COMPANY)->where('key', StockCountPolicy::SEPARATE_APPROVER)->delete();
        Cache::forget('company_settings_'.self::COMPANY);
    }

    protected function tearDown(): void
    {
        Cache::forget('company_settings_'.self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY.'_public');
        parent::tearDown();
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function staff(string $name): User
    {
        $id = DB::table('users')->insertGetId(['name' => $name, 'email' => 'd4b-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'staff', 'is_enable_login' => 1,
            'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $user = User::findOrFail($id);
        $user->givePermissionTo(['manage-stock-counts', 'create-stock-counts', 'approve-stock-counts', 'reverse-stock-counts']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function create(string $date = '2026-12-20'): StockCount
    {
        $this->post(route('product-service.stock-counts.store'), ['warehouse_id' => self::WAREHOUSE, 'count_date' => $date, 'product_ids' => [self::PRODUCT, self::SECOND]])->assertSessionHasNoErrors();

        return StockCount::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
    }

    private function enter(StockCount $count, ?float $first, ?float $second)
    {
        $lines = $count->lines()->pluck('id', 'product_id');

        return $this->put(route('product-service.stock-counts.counts', $count), ['counts' => [$lines[self::PRODUCT] => $first, $lines[self::SECOND] => $second]]);
    }

    public function test_counting_state_transitions(): void
    {
        $count = $this->create();
        $this->assertSame('draft', $count->status);
        $this->enter($count, null, null)->assertSessionHasNoErrors();
        $this->assertSame('draft', $count->fresh()->status, 'nothing counted yet');
        $this->enter($count, 8, null)->assertSessionHasNoErrors();
        $this->assertSame('counting', $count->fresh()->status);
        $this->post(route('product-service.stock-counts.submit', $count))->assertSessionHasErrors('counts');
        $this->enter($count, 8, 2)->assertSessionHasNoErrors();
        $this->post(route('product-service.stock-counts.submit', $count))->assertSessionHasNoErrors();
        $this->assertSame('submitted', $count->fresh()->status);

        $this->post(route('product-service.stock-counts.recount', $count))->assertSessionHasNoErrors();
        $this->assertSame('counting', $count->fresh()->status);
        $this->assertEquals([8.0, 2.0], $count->lines()->orderBy('product_id')->pluck('counted_quantity')->map(fn ($q) => (float) $q)->all(), 'quantities kept for the recount');
        $this->post(route('product-service.stock-counts.cancel', $count), ['reason' => 'Not needed'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $count->fresh()->status);
    }

    public function test_submitter_cannot_approve_also_after_a_recount(): void
    {
        $counter = $this->staff('Counter');
        $second = $this->staff('Second counter');
        $approver = $this->staff('Approver');

        $this->signIn($counter);
        $count = $this->create();
        $this->enter($count, 8, 2)->assertSessionHasNoErrors();
        $this->post(route('product-service.stock-counts.submit', $count))->assertSessionHasNoErrors();
        $this->post(route('product-service.stock-counts.approve', $count))->assertSessionHasErrors('approve');

        $this->signIn($second);
        $this->post(route('product-service.stock-counts.recount', $count))->assertSessionHasNoErrors();
        $this->post(route('product-service.stock-counts.submit', $count))->assertSessionHasNoErrors();
        $this->post(route('product-service.stock-counts.approve', $count))->assertSessionHasErrors('approve');
        $this->signIn($counter);
        $this->post(route('product-service.stock-counts.approve', $count))->assertSessionHasErrors('approve');
        $this->assertSame('submitted', $count->fresh()->status);
        $this->assertEqualsCanonicalizing([$counter->id, $second->id], $count->fresh()->submitters);

        $this->signIn($approver);
        $this->post(route('product-service.stock-counts.approve', $count))->assertSessionHasNoErrors();
        $this->assertSame('approved', $count->fresh()->status);
    }

    public function test_account_types_are_checked_at_approval(): void
    {
        setSetting(StockCountPolicy::SEPARATE_APPROVER, 'off', self::COMPANY);
        setSetting(StockCountPolicy::LOSS_ACCOUNT, (string) $this->inventory->id, self::COMPANY);   // an asset as the loss account
        Cache::forget('company_settings_'.self::COMPANY);
        $count = $this->create();
        $this->enter($count, 8, 2)->assertSessionHasNoErrors();
        $this->post(route('product-service.stock-counts.submit', $count))->assertSessionHasNoErrors();
        $journals = DB::table('journal_entries')->count();
        $this->post(route('product-service.stock-counts.approve', $count))->assertSessionHasErrors('accounts');
        $this->assertSame(['submitted', $journals, 11.0], [$count->fresh()->status, DB::table('journal_entries')->count(),
            (float) DB::table('warehouse_stocks')->where(['warehouse_id' => self::WAREHOUSE, 'product_id' => self::PRODUCT])->value('quantity')]);
    }

    public function test_reversal_dates_stock_and_journal_together(): void
    {
        setSetting(StockCountPolicy::SEPARATE_APPROVER, 'off', self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);

        // Open month: both on the count date; the original journal stays posted.
        $open = $this->create('2026-12-20');
        $this->enter($open, 8, 2)->assertSessionHasNoErrors();
        $this->post(route('product-service.stock-counts.submit', $open))->assertSessionHasNoErrors();
        $this->post(route('product-service.stock-counts.approve', $open))->assertSessionHasNoErrors();
        $this->post(route('product-service.stock-counts.reverse', $open), ['reason' => 'Wrong shelf'])->assertSessionHasNoErrors();
        $open->refresh();
        $this->assertSame('2026-12-20', substr((string) DB::table('journal_entries')->where('id', $open->reversal_journal_id)->value('journal_date'), 0, 10));
        $this->assertSame(['2026-12-20'], DB::table('stock_movements')->where('reference_type', 'stock_count')->where('reference_id', $open->id)->where('reason', 'Stock count reversal')
            ->pluck('movement_date')->map(fn ($d) => substr((string) $d, 0, 10))->unique()->values()->all());
        $this->assertSame('posted', DB::table('journal_entries')->where('id', $open->journal_entry_id)->value('status'));
        $net = DB::table('journal_entry_items')->whereIn('journal_entry_id', [$open->journal_entry_id, $open->reversal_journal_id])->selectRaw('SUM(debit_amount) - SUM(credit_amount) n, SUM(debit_amount) d')->first();
        $this->assertEquals([0.0, 110.0], [round((float) $net->n, 2), round((float) $net->d, 2)]);

        // Closed month: both on today.
        DB::table('warehouse_stocks')->updateOrInsert(['warehouse_id' => self::WAREHOUSE, 'product_id' => self::PRODUCT], ['quantity' => 11]);
        DB::table('warehouse_stocks')->updateOrInsert(['warehouse_id' => self::WAREHOUSE, 'product_id' => self::SECOND], ['quantity' => 0]);
        $closed = $this->create('2026-11-20');
        $this->enter($closed, 8, 2)->assertSessionHasNoErrors();
        $this->post(route('product-service.stock-counts.submit', $closed))->assertSessionHasNoErrors();
        $this->post(route('product-service.stock-counts.approve', $closed))->assertSessionHasNoErrors();
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => '2000-01-01', 'closed_through' => '2026-11-30']);
        $this->post(route('product-service.stock-counts.reverse', $closed), ['reason' => 'Late find'])->assertSessionHasNoErrors();
        $closed->refresh();
        $today = now()->toDateString();
        $this->assertSame($today, substr((string) DB::table('journal_entries')->where('id', $closed->reversal_journal_id)->value('journal_date'), 0, 10));
        $this->assertSame([$today], DB::table('stock_movements')->where('reference_type', 'stock_count')->where('reference_id', $closed->id)->where('reason', 'Stock count reversal')
            ->pluck('movement_date')->map(fn ($d) => substr((string) $d, 0, 10))->unique()->values()->all());
    }
}
