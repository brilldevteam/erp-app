<?php

namespace Tests\Smoke;

use App\Models\AuditLog;
use App\Models\Transfer;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\Assets\Models\Asset;
use Workdo\Hrm\Models\Payroll;
use Workdo\Hrm\Models\PayrollEntry;
use Workdo\Pos\Models\Pos;
use Workdo\Pos\Models\PosBillingCounter;
use Workdo\Pos\Models\PosReturn;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Models\WarehouseStock;

/** Every payroll, stock transfer, asset disposal and POS action, sent through its real route, leaves the right audit record. */
class AuditPayrollStockPosTest extends TestCase
{
    use AuditAssertions;
    use ClosedMonthReports;
    use DatabaseTransactions;

    private const COMPANY = 4;

    private int $bank;

    private Warehouse $shop;

    private Warehouse $store;

    private ProductServiceItem $product;

    private PosBillingCounter $counter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signInAsCompany();
        $this->bank = DB::table('bank_accounts')->where('created_by', self::COMPANY)->whereNotNull('gl_account_id')->whereNull('currency_code')->value('id');
        [$this->shop, $this->store] = array_map(fn ($name) => $this->make(Warehouse::class, ['name' => $name, 'address' => 'Test', 'city' => 'Doha', 'zip_code' => '0', 'is_active' => true]),
            ['Audit Shop', 'Audit Store']);
        $this->product = $this->make(ProductServiceItem::class, ['name' => 'Audit Water', 'sku' => uniqid(), 'sale_price' => 20, 'purchase_price' => 6, 'type' => 'product', 'is_active' => true]);
        WarehouseStock::create(['product_id' => $this->product->id, 'warehouse_id' => $this->shop->id, 'quantity' => 10]);
        $this->counter = $this->make(PosBillingCounter::class, ['name' => 'Audit Counter', 'code' => 'AU'.uniqid(), 'status' => true, 'bank_account_id' => $this->bank]);
    }

    private function stock(Warehouse $warehouse): float
    {
        return (float) WarehouseStock::where('warehouse_id', $warehouse->id)->where('product_id', $this->product->id)->value('quantity');
    }

    private function payrollRequest(): array
    {
        return ['title' => 'Audit payroll', 'payroll_frequency' => 'monthly', 'pay_period_start' => '2026-11-01', 'pay_period_end' => '2026-11-30', 'pay_date' => '2026-12-01', 'notes' => null];
    }

    public function test_payroll_actions(): void
    {
        $this->ok($this->post(route('hrm.payrolls.store'), $this->payrollRequest() + ['bank_account_id' => $this->bank]));
        $this->assertSame(['payroll created'], $this->recorded(true));
        $this->assertEquals($this->bank, $this->last('payroll')->new_values['bank_account_id']);
        $payroll = Payroll::findOrFail($this->last('payroll')->document_id);

        $other = DB::table('bank_accounts')->where('created_by', self::COMPANY)->whereNotNull('gl_account_id')->where('id', '!=', $this->bank)->value('id');
        $this->ok($this->put(route('hrm.payrolls.update', $payroll), ['title' => 'Audit changed', 'status' => 'draft', 'bank_account_id' => $other] + $this->payrollRequest()));
        $this->assertSame(['payroll changed'], $this->recorded(true));
        $this->assertEquals([$this->bank, $other], [$this->last('payroll')->old_values['bank_account_id'], $this->last('payroll')->new_values['bank_account_id']]);

        $this->ok($this->post(route('hrm.payrolls.run', $payroll)));
        $entries = PayrollEntry::where('payroll_id', $payroll->id)->orderBy('id')->get();
        $this->assertGreaterThan(1, $entries->count());
        $this->assertSame([...array_fill(0, $entries->count(), 'payroll_entry created'), 'payroll processed'], $this->sorted($this->recorded(true)));
        $this->assertSame(['completed', $entries->count()], [$payroll->fresh()->status, (int) $this->last('payroll')->new_values['employee_count']]);

        // A second run adds nothing.
        $this->post(route('hrm.payrolls.run', $payroll))->assertSessionHas('error');
        $this->forgetMessages();
        $this->assertSame([], $this->recorded(true));

        PayrollEntry::whereKey($entries[0]->id)->update(['net_pay' => 100]);
        $this->ok($this->patch(route('hrm.payroll-entries.pay', $entries[0])));
        $this->assertSame(['journal_entry created', 'payroll_entry paid'], $this->recorded(true));
        $this->assertSame([['status' => 'unpaid'], ['status' => 'paid']], [$this->last('payroll_entry')->old_values, $this->last('payroll_entry')->new_values]);

        $this->ok($this->delete(route('hrm.payroll-entries.destroy', $entries[1])));
        $this->assertSame(['payroll_entry deleted', 'payroll payslip_deleted'], $this->sorted($this->recorded(true)));

        // A paid salary is in the books: neither its payslip nor its payroll can be deleted.
        foreach ([route('hrm.payroll-entries.destroy', $entries[0]), route('hrm.payrolls.destroy', $payroll)] as $url) {
            $this->delete($url)->assertSessionHas('error', fn ($text) => str_contains($text, 'cannot be deleted'));
            $this->forgetMessages();
        }
        $this->assertSame([], $this->recorded(true));

        $left = $entries->count() - 1;
        PayrollEntry::whereKey($entries[0]->id)->update(['status' => 'unpaid']);
        $this->ok($this->delete(route('hrm.payrolls.destroy', $payroll)));
        $this->assertSame([...array_fill(0, $left, 'payroll_entry deleted'), 'payroll deleted'], $this->sorted($this->recorded(true)));
    }

    public function test_paying_the_last_salary_records_the_payroll_as_paid(): void
    {
        $payroll = $this->make(Payroll::class, $this->payrollRequest() + ['status' => 'completed', 'is_payroll_paid' => 'unpaid', 'bank_account_id' => $this->bank]);
        $entry = $this->make(PayrollEntry::class, ['payroll_id' => $payroll->id, 'net_pay' => 100, 'status' => 'unpaid',
            'employee_id' => DB::table('employees')->where('created_by', self::COMPANY)->value('user_id')]);

        $this->ok($this->patch(route('hrm.payroll-entries.pay', $entry)));

        // Salaries stay out of a normal look at the audit trail, the journal included.
        $this->assertSame(0, AuditLog::where('id', '>', $this->lastId)->count());
        $this->assertSame(['payroll_entry paid', 'journal_entry created', 'payroll paid'], $this->sorted($this->recorded(true)));
    }

    /** Payslips first, the payroll itself last. */
    private function sorted(array $records): array
    {
        usort($records, fn ($a, $b) => [!str_starts_with($a, 'payroll_entry'), str_starts_with($a, 'payroll '), $a] <=> [!str_starts_with($b, 'payroll_entry'), str_starts_with($b, 'payroll '), $b]);

        return $records;
    }

    public function test_a_failed_payroll_run_saves_nothing(): void
    {
        $this->checkFailure = false;
        $payroll = $this->make(Payroll::class, $this->payrollRequest() + ['status' => 'draft']);
        $count = 0;
        PayrollEntry::creating(function () use (&$count) {
            if (++$count === 2) {
                throw new \RuntimeException('Stopped on purpose');
            }
        });

        $this->post(route('hrm.payrolls.run', $payroll))->assertSessionHas('error');

        $this->assertSame(2, $count);
        $this->assertSame(['draft', 0], [$payroll->fresh()->status, $payroll->payrollEntries()->count()]);
        $this->assertSame([], $this->recorded(true));
    }

    public function test_stock_transfer_actions(): void
    {
        $this->ok($this->post(route('transfers.store'), ['from_warehouse' => $this->shop->id, 'to_warehouse' => $this->store->id, 'product_id' => $this->product->id,
            'quantity' => 4, 'date' => now()->toDateString()]));
        $this->assertSame(['journal_entry created', 'stock_transfer created'], $this->recorded(true));
        $transfer = Transfer::findOrFail($this->last('stock_transfer')->document_id);

        $this->ok($this->delete(route('transfers.destroy', $transfer)));
        $this->assertSame(['journal_entry deleted', 'stock_transfer deleted'], $this->recorded(true));
        $this->assertSame([10.0, 0.0], [$this->stock($this->shop), $this->stock($this->store)]);
    }

    /** The other request deletes the transfer after this one has already loaded it. */
    public function test_a_transfer_deleted_twice_puts_the_stock_back_once(): void
    {
        $this->checkFailure = false; // the trigger below works once
        $transfer = $this->make(Transfer::class, ['from_warehouse' => $this->shop->id, 'to_warehouse' => $this->store->id, 'product_id' => $this->product->id, 'quantity' => 4, 'date' => now()]);
        $deleted = false;
        Transfer::retrieved(function ($model) use ($transfer, &$deleted) {
            if (!$deleted && $model->id === $transfer->id) {
                $deleted = true;
                DB::table('transfers')->where('id', $transfer->id)->delete();
            }
        });

        $this->delete(route('transfers.destroy', $transfer))->assertSessionHas('error');

        $this->assertTrue($deleted);
        $this->assertSame(10.0, $this->stock($this->shop));
        $this->assertSame([], $this->recorded(true));
    }

    public function test_asset_disposal_actions(): void
    {
        $asset = Asset::where('created_by', self::COMPANY)->whereNotNull('purchase_date')->firstOrFail();
        $this->ok($this->post(route('assets.assets.dispose', $asset), ['disposal_date' => now()->toDateString(), 'disposal_type' => 'sold', 'proceeds' => 70, 'reason' => 'Audit test']));
        $this->assertSame(['asset_disposal created'], $this->recorded(true));
        $this->assertEquals([$asset->id, 70], [$this->last('asset_disposal')->new_values['asset_id'], $this->last('asset_disposal')->new_values['proceeds']]);

        $this->ok($this->delete(route('assets.assets.undo-disposal', $asset)));
        $this->assertSame(['asset_disposal undone'], $this->recorded(true));
        $this->assertEquals(self::COMPANY, $this->last('asset_disposal')->new_values['voided_by']);
    }

    private function sell()
    {
        return $this->post(route('pos.store'), ['customer_id' => null, 'warehouse_id' => $this->shop->id, 'pos_date' => now()->toDateString(), 'billing_counter_id' => $this->counter->id,
            'items' => [['id' => $this->product->id, 'quantity' => 3, 'price' => 20]], 'tax_amount' => 0, 'discount' => 0]);
    }

    private function sale(): Pos
    {
        $this->ok($this->sell());

        return Pos::where('warehouse_id', $this->shop->id)->latest('id')->firstOrFail();
    }

    public function test_pos_sale_and_void(): void
    {
        $sale = $this->sale();
        $this->assertSame(['journal_entry created', 'journal_entry created', 'pos_sale created'], $this->recorded(true));
        $log = $this->last('pos_sale');
        $this->assertSame([$sale->sale_number, 1, 1], [$log->document_number, count($log->new_values['items']), count($log->new_values['payment'])]);
        $this->assertEquals(60, $log->new_values['payment'][0]['amount']);

        $this->ok($this->post(route('pos.void', $sale), ['reason' => 'Audit test']));
        $this->assertSame(['journal_entry created', 'journal_entry created', 'journal_entry reversed', 'journal_entry reversed', 'pos_sale voided'], $this->recorded(true));
        $this->assertSame(['completed', 'cancelled', 'Audit test'], [$this->last('pos_sale')->old_values['status'], $this->last('pos_sale')->new_values['status'], $this->last('pos_sale')->new_values['void_reason']]);
    }

    /** A sale of a closed month keeps its figures there; the opposite journals, the bank line and the stock are of today. */
    public function test_a_sale_of_a_closed_month_is_voided_today(): void
    {
        $from = now()->subMonthNoOverflow()->startOfMonth()->toDateString();
        $to = now()->subMonthNoOverflow()->endOfMonth()->toDateString();
        $this->ok($this->post(route('pos.store'), ['customer_id' => null, 'warehouse_id' => $this->shop->id, 'pos_date' => $from, 'billing_counter_id' => $this->counter->id,
            'items' => [['id' => $this->product->id, 'quantity' => 3, 'price' => 20]], 'tax_amount' => 0, 'discount' => 0]));
        $sale = Pos::where('warehouse_id', $this->shop->id)->latest('id')->firstOrFail();
        $bank = (float) DB::table('bank_accounts')->where('id', $this->bank)->value('current_balance');
        $this->closeThrough(self::COMPANY, $to);
        // Slow-moving stock counts the stock of today, and the register column of the cash position is the bank balance of
        // today; any later sale changes them as well. The GL figures of the month must stay.
        $closedMonth = function () use ($from, $to) {
            $reports = $this->reportsOf($from, $to, ['slow-moving-stock']);
            $cash = json_decode($reports['cash-position'], true);
            array_walk_recursive($cash, function (&$value, $field) {
                $value = $field === 'register' ? null : $value;
            });
            $reports['cash-position'] = json_encode($cash);

            return $reports;
        };
        $reports = $closedMonth();
        $this->mark();

        $this->ok($this->post(route('pos.void', $sale), ['reason' => 'Closed month']));
        $this->assertSame(['journal_entry created', 'journal_entry created', 'pos_sale voided'], $this->recorded(true));
        $this->assertSame('cancelled', $sale->fresh()->status);
        $this->assertSame(10.0, $this->stock($this->shop));
        $this->assertEqualsWithDelta($bank - 60, (float) DB::table('bank_accounts')->where('id', $this->bank)->value('current_balance'), 0.001);
        $this->assertSame(now()->toDateString(), substr(DB::table('bank_transactions')->where('bank_account_id', $this->bank)->latest('id')->value('transaction_date'), 0, 10));

        $originals = DB::table('journal_entries')->where('reference_id', $sale->id)->whereIn('reference_type', ['pos_sale', 'pos_sale_cogs'])->get();
        $this->assertSame(['posted', 'posted'], $originals->pluck('status')->all());
        foreach ($originals as $original) {
            $reversal = DB::table('journal_entries')->where('reversal_of_id', $original->id)->first();
            $this->assertSame(['posted', $original->reference_type.'_reversal', now()->toDateString()], [$reversal->status, $reversal->reference_type, substr($reversal->journal_date, 0, 10)]);
        }
        // The sale and its void together are zero on every account; the closed month is the same.
        $ids = $originals->pluck('id')->merge(DB::table('journal_entries')->whereIn('reversal_of_id', $originals->pluck('id'))->pluck('id'));
        $this->assertSame([], DB::table('journal_entry_items')->whereIn('journal_entry_id', $ids)->groupBy('account_id')
            ->havingRaw('ROUND(SUM(debit_amount - credit_amount), 2) <> 0')->pluck('account_id')->all());
        $this->assertSame([], array_keys(array_diff_assoc($closedMonth(), $reports)), 'A report of the closed month changed.');

        $this->post(route('pos.void', $sale), ['reason' => 'Again'])->assertSessionHas('error');
        $this->assertSame(10.0, $this->stock($this->shop));
    }

    /** A transfer of a closed month is not deleted; the message tells to transfer back in an open month. */
    public function test_a_transfer_of_a_closed_month_says_to_transfer_back(): void
    {
        $to = now()->subMonthNoOverflow()->endOfMonth()->toDateString();
        $this->checkFailure = false;
        $this->ok($this->post(route('transfers.store'), ['from_warehouse' => $this->shop->id, 'to_warehouse' => $this->store->id, 'product_id' => $this->product->id,
            'quantity' => 4, 'date' => $to]));
        $transfer = Transfer::where('from_warehouse', $this->shop->id)->latest('id')->firstOrFail();
        $this->closeThrough(self::COMPANY, $to);

        $this->delete(route('transfers.destroy', $transfer))->assertSessionHas('error', fn ($text) => str_contains($text, 'Make a transfer back in an open month'));
        $this->assertSame([6.0, 4.0, true], [$this->stock($this->shop), $this->stock($this->store), Transfer::whereKey($transfer->id)->exists()]);

        $this->ok($this->post(route('transfers.store'), ['from_warehouse' => $this->store->id, 'to_warehouse' => $this->shop->id, 'product_id' => $this->product->id,
            'quantity' => 4, 'date' => now()->toDateString()]));
        $this->assertSame([10.0, 0.0], [$this->stock($this->shop), $this->stock($this->store)]);
    }

    public function test_pos_return_actions(): void
    {
        $sale = $this->sale();
        $this->mark();
        $request = ['return_date' => now()->toDateString(), 'original_pos_id' => $sale->id, 'reason' => 'Audit', 'items' => [['product_id' => $this->product->id,
            'original_pos_item_id' => $sale->items()->value('id'), 'return_quantity' => 1, 'unit_price' => 20]]];

        $this->ok($this->post(route('pos.returns.store'), $request));
        $this->assertSame(['pos_return created'], $this->recorded(true));
        $this->assertCount(1, $this->last('pos_return')->new_values['items']);
        $return = PosReturn::findOrFail($this->last('pos_return')->document_id);

        $this->ok($this->post(route('pos.returns.approve', $return)));
        $this->assertSame(['journal_entry created', 'journal_entry created', 'pos_return approved'], $this->recorded(true));
        $this->ok($this->post(route('pos.returns.complete', $return)));
        $this->assertSame(['pos_return completed'], $this->recorded(true));
        $this->assertSame(8.0, $this->stock($this->shop));

        $this->ok($this->post(route('pos.returns.store'), $request));
        $this->ok($this->delete(route('pos.returns.destroy', $this->last('pos_return')->document_id)));
        $this->assertSame(['pos_return cancelled', 'pos_return created'], $this->recorded(true));
    }

    /** The cost journal used to fail in silence: the sale was saved and the profit was too high. */
    public function test_a_sale_is_not_saved_when_its_cost_cannot_be_posted(): void
    {
        DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('account_code', '5100')->update(['account_code' => 'X5100']);

        $this->sell()->assertSessionHasErrors('pos');

        $this->assertSame(0, Pos::where('warehouse_id', $this->shop->id)->count());
        $this->assertSame(10.0, $this->stock($this->shop));
        $this->assertSame([], $this->recorded(true));
    }

    public function test_a_failed_record_undoes_the_action(): void
    {
        $sale = $this->sale();
        $transfer = $this->make(Transfer::class, ['from_warehouse' => $this->shop->id, 'to_warehouse' => $this->store->id, 'product_id' => $this->product->id, 'quantity' => 1, 'date' => now()]);
        $payroll = $this->make(Payroll::class, $this->payrollRequest() + ['status' => 'draft']);
        $books = fn () => [DB::table('journal_entries')->count(), DB::table('bank_transactions')->count(), DB::table('pos')->count(), DB::table('payroll_entries')->count(),
            DB::table('transfers')->count(), $this->stock($this->shop), $this->stock($this->store), $sale->fresh()->status, $payroll->fresh()->status,
            DB::table('bank_accounts')->where('created_by', self::COMPANY)->pluck('current_balance')->all(),
            DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->pluck('current_balance')->all()];
        $before = $books();
        $stopped = 0;
        AuditLog::creating(function () use (&$stopped) {
            $stopped++;
            throw new \RuntimeException('Audit stopped on purpose');
        });

        $this->checkFailure = false;
        $this->sell();
        $this->post(route('pos.void', $sale), ['reason' => 'Audit test']);
        $this->delete(route('transfers.destroy', $transfer));
        $this->post(route('hrm.payrolls.run', $payroll));

        $this->assertSame(4, $stopped);
        $this->assertSame($before, $books());
    }
}
