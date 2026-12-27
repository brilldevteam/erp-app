<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\JournalEntry;
use Workdo\ProductService\Models\StockCount;
use Workdo\ProductService\Services\StockCountPolicy;

/**
 * Shakir Part C stage C4 (PROVISIONAL): stock counts with draft, review and approval; gain/loss journal when
 * posting is on; unknown costs block approval; reversals; isolation, permissions and closed months.
 */
class StockCountsTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const PRODUCT = 1287;   // Brill stock product, 11 in Main Warehouse
    private const SECOND = 1297;    // Brill second stock product, 0 in Main Warehouse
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
        $income = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '4300')->firstOrFail();
        $expense = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '5100')->firstOrFail();
        $this->gain = $income->replicate(['current_balance'])->fill(['account_code' => '4399', 'account_name' => 'QA Count Gain', 'current_balance' => 0]);
        $this->gain->save();
        $this->loss = $expense->replicate(['current_balance'])->fill(['account_code' => '5198', 'account_name' => 'QA Count Loss', 'current_balance' => 0]);
        $this->loss->save();
        DB::table('product_service_items')->where('id', self::PRODUCT)->update(['purchase_price' => 5]);
        DB::table('product_service_items')->where('id', self::SECOND)->update(['purchase_price' => 20]);
        DB::table('warehouse_stocks')->updateOrInsert(['warehouse_id' => self::WAREHOUSE, 'product_id' => self::PRODUCT], ['quantity' => 11]);
        DB::table('warehouse_stocks')->updateOrInsert(['warehouse_id' => self::WAREHOUSE, 'product_id' => self::SECOND], ['quantity' => 0]);
        $this->set([StockCountPolicy::ENABLED => 'on', StockCountPolicy::POSTING => 'on', StockCountPolicy::VALUATION => 'purchase_price',
            StockCountPolicy::INVENTORY_ACCOUNT => (string) $this->inventory->id, StockCountPolicy::GAIN_ACCOUNT => (string) $this->gain->id,
            StockCountPolicy::LOSS_ACCOUNT => (string) $this->loss->id,
            // D4b's separate-approver rule is tested in StockCountControlsTest; here one user submits and approves.
            StockCountPolicy::SEPARATE_APPROVER => 'off']);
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

    private function set(array $settings): void
    {
        foreach ($settings as $key => $value) {
            setSetting($key, $value, self::COMPANY);
        }
    }

    private function stock(int $product = self::PRODUCT): float
    {
        return (float) DB::table('warehouse_stocks')->where(['warehouse_id' => self::WAREHOUSE, 'product_id' => $product])->value('quantity');
    }

    /** A submitted count of both products with the given counted quantities. */
    private function submitted(float $first, float $second, string $date = '2026-12-20'): StockCount
    {
        $this->post(route('product-service.stock-counts.store'), ['warehouse_id' => self::WAREHOUSE, 'count_date' => $date,
            'product_ids' => [self::PRODUCT, self::SECOND]])->assertSessionHasNoErrors();
        $count = StockCount::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
        $lines = $count->lines()->pluck('id', 'product_id');
        $this->put(route('product-service.stock-counts.counts', $count), ['counts' => [$lines[self::PRODUCT] => $first, $lines[self::SECOND] => $second]])
            ->assertSessionHasNoErrors();
        $this->post(route('product-service.stock-counts.submit', $count))->assertSessionHasNoErrors();

        return $count->fresh();
    }

    private function journal(StockCount $count): array
    {
        return DB::table('journal_entry_items')->where('journal_entry_id', $count->fresh()->journal_entry_id)->get()
            ->groupBy('account_id')->map(fn ($rows) => round($rows->sum('debit_amount') - $rows->sum('credit_amount'), 2))->all();
    }

    public function test_approval_sets_the_stock_and_posts_gain_and_loss(): void
    {
        $adjustmentsBefore = DB::table('stock_movements')->where('created_by', self::COMPANY)->where('movement_type', 'adjustment')->whereNull('reference_type')->count();
        $count = $this->submitted(8, 2); // 3 short at 5 = 15 loss; 2 over at 20 = 40 gain
        $this->assertSame('submitted', $count->status);
        $this->assertEquals(11, $this->stock(), 'nothing moves before approval');

        $this->post(route('product-service.stock-counts.approve', $count))->assertSessionHasNoErrors();
        $count->refresh();
        $this->assertSame(['approved', 'posted', 'purchase_price'], [$count->status, $count->posting_mode, $count->valuation_method]);
        $this->assertEquals([8.0, 2.0], [$this->stock(), $this->stock(self::SECOND)]);
        $this->assertEquals([$this->loss->id => 15.0, $this->inventory->id => 25.0, $this->gain->id => -40.0], $this->journal($count));
        $journal = JournalEntry::findOrFail($count->journal_entry_id);
        $this->assertSame(['posted', 'stock_count', '2026-12-20'], [$journal->status, $journal->reference_type, $journal->journal_date->toDateString()]);
        $this->assertEquals($journal->total_debit, $journal->total_credit);

        $lines = $count->lines()->get()->keyBy('product_id');
        $this->assertEquals([11.0, -3.0, -15.0], [(float) $lines[self::PRODUCT]->system_quantity, (float) $lines[self::PRODUCT]->difference, (float) $lines[self::PRODUCT]->value]);
        $movements = DB::table('stock_movements')->where('reference_type', 'stock_count')->where('reference_id', $count->id)->orderBy('id')->get();
        $this->assertEquals([[-3.0, 5.0], [2.0, 20.0]], $movements->map(fn ($m) => [(float) $m->quantity, (float) $m->unit_cost])->all());
        $this->assertSame($adjustmentsBefore, DB::table('stock_movements')->where('created_by', self::COMPANY)->where('movement_type', 'adjustment')->whereNull('reference_type')->count(), 'old adjustments untouched');

        // Approving again changes nothing.
        $this->post(route('product-service.stock-counts.approve', $count))->assertSessionHasErrors('status');
        $this->assertEquals(8, $this->stock());
        $this->assertSame(1, JournalEntry::where('reference_type', 'stock_count')->where('reference_id', $count->id)->count());

        // The Stock Count Variance report lists the count's movements with their value.
        $report = $this->getJson(route('double-entry.reports.finance.show', ['report' => 'stock-count-variance', 'from_date' => '2026-12-01', 'to_date' => '2026-12-31']))->assertOk()->json();
        $rows = collect($report['rows'])->filter(fn ($row) => in_array($count->count_number, $row, true));
        $this->assertCount(2, $rows);
    }

    public function test_stock_moved_after_submission_counts_against_the_stock_at_approval(): void
    {
        $count = $this->submitted(8, 0);
        DB::table('warehouse_stocks')->where(['warehouse_id' => self::WAREHOUSE, 'product_id' => self::PRODUCT])->update(['quantity' => 9]); // 2 sold meanwhile
        $this->post(route('product-service.stock-counts.approve', $count))->assertSessionHasNoErrors();
        $this->assertEquals(8, $this->stock());
        $this->assertEquals([9.0, -1.0], [(float) $count->lines()->where('product_id', self::PRODUCT)->value('system_quantity'), (float) $count->lines()->where('product_id', self::PRODUCT)->value('difference')]);
        $this->assertEquals([$this->loss->id => 5.0, $this->inventory->id => -5.0], $this->journal($count));
    }

    public function test_unknown_cost_blocks_approval_and_changes_nothing(): void
    {
        DB::table('product_service_items')->where('id', self::SECOND)->update(['purchase_price' => 0]);
        $count = $this->submitted(8, 2);
        $journals = JournalEntry::where('created_by', self::COMPANY)->count();

        $this->post(route('product-service.stock-counts.approve', $count))->assertSessionHasErrors('counts');
        $this->assertSame('submitted', $count->fresh()->status);
        $this->assertEquals([11.0, 0.0], [$this->stock(), $this->stock(self::SECOND)]);
        $this->assertSame($journals, JournalEntry::where('created_by', self::COMPANY)->count());
        $this->assertSame(0, DB::table('stock_movements')->where('reference_type', 'stock_count')->where('reference_id', $count->id)->count());

        // An unknown cost with no difference does not block.
        DB::table('stock_counts')->where('id', $count->id)->update(['status' => 'draft']);
        $line = $count->lines()->where('product_id', self::SECOND)->value('id');
        $this->put(route('product-service.stock-counts.counts', $count), ['counts' => [$line => 0]])->assertSessionHasNoErrors();
        $this->post(route('product-service.stock-counts.submit', $count))->assertSessionHasNoErrors();
        $this->post(route('product-service.stock-counts.approve', $count))->assertSessionHasNoErrors();
        $this->assertEquals(8, $this->stock());
    }

    public function test_last_bill_price_and_posting_off(): void
    {
        $this->set([StockCountPolicy::POSTING => 'off', StockCountPolicy::VALUATION => 'last_bill_price']);
        $billPrice = DB::table('purchase_invoice_items as i')->join('purchase_invoices as b', 'b.id', '=', 'i.invoice_id')->where('b.created_by', self::COMPANY)
            ->where('i.product_id', self::PRODUCT)->whereIn('b.status', ['posted', 'partial', 'paid', 'overdue'])->orderByDesc('b.invoice_date')->orderByDesc('b.id')
            ->first(['i.unit_price', 'b.exchange_rate']);
        $count = $this->submitted(10, 0);
        $journals = JournalEntry::where('created_by', self::COMPANY)->count();

        if (!$billPrice || (float) $billPrice->unit_price <= 0) {
            $this->post(route('product-service.stock-counts.approve', $count))->assertSessionHasErrors('counts');

            return;
        }
        $this->post(route('product-service.stock-counts.approve', $count))->assertSessionHasNoErrors();
        $count->refresh();
        $this->assertSame(['approved', 'quantity', null], [$count->status, $count->posting_mode, $count->journal_entry_id]);
        $this->assertEquals(10, $this->stock());
        $this->assertEqualsWithDelta((float) $billPrice->unit_price * ((float) $billPrice->exchange_rate ?: 1), (float) $count->lines()->where('product_id', self::PRODUCT)->value('unit_cost'), 0.0001);
        $this->assertSame($journals, JournalEntry::where('created_by', self::COMPANY)->count(), 'posting off: no journal');
    }

    public function test_reversal_restores_stock_and_reverses_the_journal(): void
    {
        $count = $this->submitted(8, 2);
        $this->post(route('product-service.stock-counts.approve', $count))->assertSessionHasNoErrors();
        $this->post(route('product-service.stock-counts.reverse', $count), ['reason' => ''])->assertSessionHasErrors('reason');

        $this->post(route('product-service.stock-counts.reverse', $count), ['reason' => 'Counted the wrong shelf'])->assertSessionHasNoErrors();
        $count->refresh();
        $this->assertSame('reversed', $count->status);
        $this->assertEquals([11.0, 0.0], [$this->stock(), $this->stock(self::SECOND)]);
        $reversal = JournalEntry::findOrFail($count->reversal_journal_id);
        $sum = DB::table('journal_entry_items')->whereIn('journal_entry_id', [$count->journal_entry_id, $reversal->id])->where('account_id', $this->inventory->id)
            ->selectRaw('SUM(debit_amount - credit_amount) s')->value('s');
        $this->assertEquals(0.0, round((float) $sum, 2), 'inventory back to where it was');
        $this->assertSame(2, DB::table('stock_movements')->where('reference_id', $count->id)->where('reference_type', 'stock_count')->where('reason', 'Stock count reversal')->count());

        $this->post(route('product-service.stock-counts.reverse', $count), ['reason' => 'again'])->assertSessionHasErrors('status');
        $this->assertEquals(11, $this->stock());
    }

    public function test_reversal_is_refused_when_the_stock_is_no_longer_there(): void
    {
        $count = $this->submitted(11, 2); // +2 of the second product
        $this->post(route('product-service.stock-counts.approve', $count))->assertSessionHasNoErrors();
        DB::table('warehouse_stocks')->where(['warehouse_id' => self::WAREHOUSE, 'product_id' => self::SECOND])->update(['quantity' => 1]);
        $this->post(route('product-service.stock-counts.reverse', $count), ['reason' => 'Wrong'])->assertSessionHasErrors('reverse');
        $this->assertSame('approved', $count->fresh()->status);
        $this->assertEquals(1, $this->stock(self::SECOND));
        $this->assertNull($count->fresh()->reversal_journal_id);
    }

    public function test_workflow_rules_duplicates_closed_month_and_cancel(): void
    {
        // Submitting needs every product counted.
        $this->post(route('product-service.stock-counts.store'), ['warehouse_id' => self::WAREHOUSE, 'count_date' => '2026-12-20', 'request_token' => 'tok-1'])->assertSessionHasNoErrors();
        $this->post(route('product-service.stock-counts.store'), ['warehouse_id' => self::WAREHOUSE, 'count_date' => '2026-12-20', 'request_token' => 'tok-1'])->assertSessionHasNoErrors();
        $this->assertSame(1, StockCount::where('created_by', self::COMPANY)->where('request_token', 'tok-1')->count(), 'same token, one count');
        $count = StockCount::where('created_by', self::COMPANY)->where('request_token', 'tok-1')->firstOrFail();
        $this->assertGreaterThanOrEqual(2, $count->lines()->count(), 'all stock products of the warehouse');
        $this->post(route('product-service.stock-counts.submit', $count))->assertSessionHasErrors('counts');
        $this->post(route('product-service.stock-counts.approve', $count))->assertSessionHasErrors('status');

        // Recount sends a submitted count back; cancel ends a draft.
        $counted = $this->submitted(8, 0);
        $this->post(route('product-service.stock-counts.recount', $counted))->assertSessionHasNoErrors();
        $this->assertSame('counting', $counted->fresh()->status);
        $this->post(route('product-service.stock-counts.cancel', $counted), ['reason' => 'Not needed'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $counted->fresh()->status);
        $this->post(route('product-service.stock-counts.approve', $counted))->assertSessionHasErrors('status');

        // A closed month refuses new counts and approval.
        $late = $this->submitted(8, 0, '2026-11-20');
        DB::table('accounting_period_locks')->updateOrInsert(['company_id' => self::COMPANY], ['closed_through' => '2026-11-30']);
        $this->post(route('product-service.stock-counts.approve', $late))->assertSessionHas('error');
        $this->assertSame('submitted', $late->fresh()->status);
        $this->assertEquals(11, $this->stock());
        $this->post(route('product-service.stock-counts.store'), ['warehouse_id' => self::WAREHOUSE, 'count_date' => '2026-11-25']);
        $this->assertSame(0, StockCount::where('created_by', self::COMPANY)->where('count_date', '2026-11-25')->count());
    }

    public function test_switch_off_permissions_and_other_companies(): void
    {
        $count = $this->submitted(8, 0);

        // Staff who may count but not approve.
        $staffId = DB::table('users')->insertGetId(['name' => 'Count Staff', 'email' => 'count-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'staff',
            'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $staff = User::findOrFail($staffId);
        $staff->givePermissionTo(['manage-stock-counts', 'create-stock-counts']);
        $this->signIn($staff->fresh());
        $this->get(route('product-service.stock-counts.show', $count))->assertOk();
        $this->post(route('product-service.stock-counts.approve', $count))->assertForbidden();
        $this->get(route('product-service.stock-counts.settings'))->assertForbidden();
        $this->assertSame('submitted', $count->fresh()->status);

        // Another company sees nothing.
        $other = User::findOrFail(4);
        $this->signIn($other);
        $this->get(route('product-service.stock-counts.show', $count))->assertNotFound();
        $this->post(route('product-service.stock-counts.approve', $count))->assertNotFound();
        $this->assertSame('submitted', $count->fresh()->status);

        // Switched off: everything but the list is refused.
        $this->signIn(User::findOrFail(self::COMPANY));
        $this->set([StockCountPolicy::ENABLED => 'off']);
        $this->get(route('product-service.stock-counts.index'))->assertOk();
        $this->get(route('product-service.stock-counts.create'))->assertForbidden();
        $this->post(route('product-service.stock-counts.approve', $count))->assertForbidden();
        $this->assertSame('submitted', $count->fresh()->status);
    }

    public function test_settings_validate_accounts_and_the_inventory_account(): void
    {
        $base = ['enabled' => true, 'posting' => true, 'valuation' => 'purchase_price', 'inventory_account_id' => $this->inventory->id,
            'gain_account_id' => $this->gain->id, 'loss_account_id' => $this->loss->id];
        $this->put(route('product-service.stock-counts.settings.update'), ['posting' => true, 'enabled' => false] + $base)->assertSessionHasErrors('posting');
        $this->put(route('product-service.stock-counts.settings.update'), ['gain_account_id' => $this->inventory->id] + $base)->assertSessionHasErrors('gain_account_id');
        $liability = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '2100')->value('id');
        $this->put(route('product-service.stock-counts.settings.update'), ['inventory_account_id' => $liability] + $base)->assertSessionHasErrors('inventory_account_id');
        $prepaid = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '1300')->value('id');
        $this->put(route('product-service.stock-counts.settings.update'), ['inventory_account_id' => $prepaid] + $base)->assertSessionHasErrors('inventory_account_id');
        $this->put(route('product-service.stock-counts.settings.update'), ['inventory_account_id' => $prepaid, 'accept_inventory_difference' => true] + $base)->assertSessionHasNoErrors();
        $this->put(route('product-service.stock-counts.settings.update'), ['valuation' => 'average'] + $base)->assertSessionHasErrors('valuation');
        $this->put(route('product-service.stock-counts.settings.update'), $base)->assertSessionHasNoErrors();
        $this->assertTrue(StockCountPolicy::posting(self::COMPANY));
    }
}
