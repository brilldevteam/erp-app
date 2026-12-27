<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\JournalEntry;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Services\StockAdjustmentService;
use Workdo\ProductService\Services\StockCosting;
use Workdo\ProductService\Services\StockCountPolicy;
use Workdo\ProductService\Services\StockOpening;

/**
 * Finance phase 2 E1c (PROVISIONAL): opening valuation. Snapshot of today's stock outside the history, hints never
 * used without confirmation, approval rechecks under locks and writes layers once, one active approval per company,
 * separate approver, cancel rules, GL 1200 tie-out on the trial-balance basis, difference journal refused while Unknown,
 * period lock, readiness, isolation and permission. Plan section 13.5.
 */
class StockOpeningTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER = 4;
    private const PRODUCT = 1287;
    private const WAREHOUSE = 9;

    private StockOpening $opening;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::findOrFail(self::COMPANY);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
        foreach (['stock_valuation_layers', 'stock_costing_products', 'stock_layer_consumptions', 'stock_opening_snapshots'] as $table) {
            DB::table($table)->where('created_by', self::COMPANY)->delete();
        }
        $this->set(StockCosting::ENABLED, 'on');
        $this->set(StockCountPolicy::SEPARATE_APPROVER, 'off');
        $this->opening = app(StockOpening::class);
    }

    protected function tearDown(): void
    {
        foreach ([self::COMPANY, self::OTHER] as $company) {
            Cache::forget('company_settings_'.$company);
            Cache::forget('company_settings_'.$company.'_public');
        }
        parent::tearDown();
    }

    private function set(string $key, string $value): void
    {
        setSetting($key, $value, self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
    }

    private function line(int $snapshot): object
    {
        return DB::table('stock_opening_snapshot_lines')->where('snapshot_id', $snapshot)->where('product_id', self::PRODUCT)->where('warehouse_id', self::WAREHOUSE)->first();
    }

    private function refused(callable $fn, string $contains): void
    {
        try {
            $fn();
            $this->fail('expected a refusal: '.$contains);
        } catch (ValidationException $e) {
            $this->assertStringContainsString($contains, implode(' ', $e->validator->errors()->all()));
        }
    }

    public function test_snapshot_confirm_approve_once_and_recheck(): void
    {
        DB::table('warehouse_stocks')->where('product_id', self::PRODUCT)->where('warehouse_id', self::WAREHOUSE)->update(['quantity' => 12]);
        app(StockCosting::class)->in(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 2, 5.0, 'qa', 1, 'a', now()->toDateString());   // 2 already in history

        $snapshot = $this->opening->create(self::COMPANY);
        $line = $this->line($snapshot->id);
        $this->assertSame(['10.0000', 0], [$line->quantity, (int) $line->confirmed], 'stock outside the history only, nothing confirmed by default');
        $this->assertNull($line->cost, 'a hint is never used without confirmation');
        $this->refused(fn () => $this->opening->approve(self::COMPANY, $snapshot->id), 'Confirm a cost');

        $this->opening->confirm(self::COMPANY, $snapshot->id, [$line->id => ['cost' => 6, 'basis' => 'QA invoice']]);
        $this->refused(fn () => $this->opening->confirm(self::COMPANY, $snapshot->id, [$line->id => ['cost' => 6, 'basis' => '']]), 'its basis');
        $this->opening->markRestUnknown(self::COMPANY, $snapshot->id);
        $this->assertSame('6.000000', $this->line($snapshot->id)->cost, 'a confirmed line keeps its cost');

        // Stock moved since the snapshot: approval refused, nothing written.
        app(StockAdjustmentService::class)->adjust(ProductServiceItem::findOrFail(self::PRODUCT), self::WAREHOUSE, 'set', 13, 'QA move');
        app(StockCosting::class)->reverseSource(self::COMPANY, 'stock_adjustment', (int) DB::table('stock_movements')->where('product_id', self::PRODUCT)->max('id'), now()->toDateString());
        $this->refused(fn () => $this->opening->approve(self::COMPANY, $snapshot->id), 'Stock moved');
        $this->assertSame(0, DB::table('stock_valuation_layers')->where('source_type', 'opening_snapshot')->count());

        DB::table('warehouse_stocks')->where('product_id', self::PRODUCT)->where('warehouse_id', self::WAREHOUSE)->update(['quantity' => 12]);
        $this->opening->approve(self::COMPANY, $snapshot->id);
        $layer = DB::table('stock_valuation_layers')->where('source_type', 'opening_snapshot')->where('source_id', $snapshot->id)->where('product_id', self::PRODUCT)->first();
        $this->assertSame(['10.0000', '6.000000', '60.00', 'in'], [$layer->quantity, $layer->unit_cost, $layer->value, $layer->event]);
        $this->assertSame([], array_values(array_filter($this->opening->gaps(self::COMPANY), fn ($g) => $g['product_id'] === self::PRODUCT && $g['warehouse_id'] === self::WAREHOUSE)));
        $this->refused(fn () => $this->opening->create(self::COMPANY), 'already approved');
    }

    public function test_separate_approver_cancel_rules_and_negative_gap(): void
    {
        $this->set(StockCountPolicy::SEPARATE_APPROVER, 'on');
        $snapshot = $this->opening->create(self::COMPANY);
        $this->opening->markRestUnknown(self::COMPANY, $snapshot->id);
        $this->refused(fn () => $this->opening->approve(self::COMPANY, $snapshot->id), 'different user');
        DB::table('stock_opening_snapshots')->where('id', $snapshot->id)->update(['creator_id' => self::OTHER]);
        $this->opening->approve(self::COMPANY, $snapshot->id);

        // Once a layer is used, the snapshot cannot be cancelled.
        app(StockCosting::class)->out(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 1, 'sales_invoice', 990010, 'item:1:w9', now()->toDateString());
        $this->refused(fn () => $this->opening->cancel(self::COMPANY, $snapshot->id, 'QA'), 'Stock has moved');
        app(StockCosting::class)->reverseSource(self::COMPANY, 'sales_invoice', 990010, now()->toDateString());
        $this->refused(fn () => $this->opening->cancel(self::COMPANY, $snapshot->id, 'QA'), 'Stock has moved'); // a later layer exists

        // A negative gap (more history than stock) blocks approval.
        DB::table('stock_valuation_layers')->where('created_by', self::COMPANY)->delete();
        DB::table('stock_opening_snapshots')->where('created_by', self::COMPANY)->delete();
        DB::table('stock_costing_products')->where('created_by', self::COMPANY)->delete();
        $onHand = (float) DB::table('warehouse_stocks')->where('product_id', self::PRODUCT)->where('warehouse_id', self::WAREHOUSE)->value('quantity');
        app(StockCosting::class)->in(self::COMPANY, self::PRODUCT, self::WAREHOUSE, $onHand + 3, 5.0, 'qa', 2, 'a', now()->toDateString());
        $draft = $this->opening->create(self::COMPANY);
        $this->assertSame('-3.0000', $this->line($draft->id)->quantity);
        DB::table('stock_opening_snapshots')->where('id', $draft->id)->update(['creator_id' => self::OTHER]);
        $this->opening->markRestUnknown(self::COMPANY, $draft->id);
        $this->refused(fn () => $this->opening->approve(self::COMPANY, $draft->id), 'more in the cost history');
        $this->opening->cancel(self::COMPANY, $draft->id, 'QA draft');
        $this->assertSame('cancelled', DB::table('stock_opening_snapshots')->where('id', $draft->id)->value('status'));
    }

    public function test_tie_out_difference_journal_period_lock_and_readiness(): void
    {
        $snapshot = $this->opening->create(self::COMPANY);
        $this->opening->markRestUnknown(self::COMPANY, $snapshot->id);
        $this->opening->approve(self::COMPANY, $snapshot->id);
        $account = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '!=', '1200')->where('account_code', 'like', '3%')->firstOrFail();
        $this->set(StockOpening::OPENING_ACCOUNT, (string) $account->id);
        $this->refused(fn () => $this->opening->postDifference(self::COMPANY, $snapshot->id, 'QA'), 'unknown cost');

        // Fresh snapshot with every line costed.
        DB::table('stock_valuation_layers')->where('created_by', self::COMPANY)->delete();
        DB::table('stock_costing_products')->where('created_by', self::COMPANY)->delete();
        DB::table('stock_opening_snapshots')->where('created_by', self::COMPANY)->delete();
        $snapshot = $this->opening->create(self::COMPANY);
        $lines = DB::table('stock_opening_snapshot_lines')->where('snapshot_id', $snapshot->id)->pluck('id')->mapWithKeys(fn ($id) => [$id => ['cost' => 1, 'basis' => 'QA']])->all();
        $this->opening->confirm(self::COMPANY, $snapshot->id, $lines);
        $this->opening->approve(self::COMPANY, $snapshot->id);
        $tie = $this->opening->tieOut(self::COMPANY);
        $this->assertTrue($tie['complete']);

        DB::table('accounting_period_locks')->updateOrInsert(['company_id' => self::COMPANY], ['closed_through' => now()->toDateString(), 'closed_from' => '2000-01-01']);
        try {
            $this->opening->postDifference(self::COMPANY, $snapshot->id, 'QA');
            $this->fail('a closed period refuses the difference journal');
        } catch (\Throwable $e) {
            $this->assertNull(DB::table('stock_opening_snapshots')->where('id', $snapshot->id)->value('journal_id'));
        }
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);

        if (abs($tie['difference']) >= 0.01) {
            $journal = $this->opening->postDifference(self::COMPANY, $snapshot->id, 'QA opening difference');
            $items = $journal->items()->get();
            $this->assertEqualsWithDelta(abs($tie['difference']), (float) $items->sum('debit_amount'), 0.001);
            $this->assertEqualsWithDelta((float) $items->sum('debit_amount'), (float) $items->sum('credit_amount'), 0.001);
            $this->assertSame('inventory_opening', $journal->reference_type);
            $this->refused(fn () => $this->opening->postDifference(self::COMPANY, $snapshot->id, 'again'), 'already posted');
            $this->refused(fn () => $this->opening->cancel(self::COMPANY, $snapshot->id, 'QA'), 'difference journal');
        }
        $checks = collect($this->opening->readiness(self::COMPANY)['checks'])->keyBy('key');
        $this->assertTrue($checks['snapshot']['ok']);
        $this->assertTrue($checks['gl']['ok'], (string) $checks['gl']['detail']);
        $this->assertTrue($checks['unknown']['ok']);
    }

    public function test_pages_permission_isolation_and_switch(): void
    {
        $this->get(route('product-service.stock-counts.opening.index'))->assertOk();
        $this->post(route('product-service.stock-counts.opening.store'))->assertSessionHasNoErrors();
        $id = (int) DB::table('stock_opening_snapshots')->where('created_by', self::COMPANY)->max('id');
        $this->put(route('product-service.stock-counts.opening.account'), ['account_id' => ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '1200')->value('id')])
            ->assertSessionHasErrors('account_id');
        $foreign = ChartOfAccount::where('created_by', self::OTHER)->value('id');
        $this->put(route('product-service.stock-counts.opening.account'), ['account_id' => $foreign])->assertSessionHasErrors('account_id');

        $other = User::findOrFail(self::OTHER);
        $this->actingAs($other)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($other->security_version ?? 1))]);
        $this->post(route('product-service.stock-counts.opening.unknown', $id))->assertNotFound();

        $staff = User::where('created_by', self::COMPANY)->where('type', '!=', 'company')->get()->first(fn ($u) => !$u->can(StockCosting::PERMISSION));
        if ($staff) {
            $this->actingAs($staff)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($staff->security_version ?? 1))]);
            $this->get(route('product-service.stock-counts.opening.index'))->assertForbidden();
        }

        $this->actingAs(User::findOrFail(self::COMPANY));
        $this->set(StockCosting::ENABLED, 'off');
        $this->refused(fn () => $this->opening->create(self::COMPANY), 'switched off');
    }
}
