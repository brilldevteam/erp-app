<?php

namespace Tests\Smoke;

use App\Models\PurchaseInvoice;
use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\JournalEntry;
use Workdo\PurchaseOrder\Models\PurchaseOrder;
use Workdo\PurchaseOrder\Services\GoodsReceiptPolicy;
use Workdo\PurchaseOrder\Services\GrniAccrual;
use Workdo\PurchaseOrder\Services\GrniPosting;
use Workdo\PurchaseOrder\Services\PurchaseOrderToInvoiceService;
use Workdo\PurchaseOrder\Services\ThreeWayMatch;

/** Finance phase 2, D1c: month-end GRNI accrual (accrual on the month end, reversal on day 1, compensating cancel). */
class GrniAccrualTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const PRODUCT = 1287;
    private const WAREHOUSE = 9;
    private const END = '2026-12-31';

    private ChartOfAccount $grni;
    private ChartOfAccount $inventory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn(User::findOrFail(self::COMPANY));
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
        $liability = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '2100')->firstOrFail();
        $this->grni = $liability->replicate(['current_balance'])->fill(['account_code' => '2198', 'account_name' => 'QA GRNI accrual', 'current_balance' => 0]);
        $this->grni->save();
        $this->inventory = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '1200')->firstOrFail();
        foreach ([GoodsReceiptPolicy::ENABLED => 'on', GrniPosting::GRNI_ACCOUNT => (string) $this->grni->id, GrniPosting::INVENTORY_ACCOUNT => (string) $this->inventory->id,
            ThreeWayMatch::GOODS_CONTROL => 'ordered', ThreeWayMatch::BLOCK => 'off'] as $key => $value) {
            setSetting($key, $value, self::COMPANY);
        }
        DB::table('grni_accrual_runs')->where('company_id', self::COMPANY)->where('period_end', self::END)->update(['active' => null, 'status' => 'cancelled']);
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

    /** Issued order of 10 at 5.00 (unit cost 5 x rate). */
    private function order(float $rate = 1, string $currency = 'QAR'): array
    {
        $vendor = (int) DB::table('purchase_invoices')->where('created_by', self::COMPANY)->value('vendor_id');
        $order = new PurchaseOrder();
        $order->forceFill(['purchase_order_number' => 'PO-ACR-'.uniqid(), 'vendor_id' => $vendor, 'warehouse_id' => self::WAREHOUSE, 'order_date' => '2026-12-01',
            'currency_code' => $currency, 'exchange_rate' => $rate, 'order_status' => 'issued', 'subtotal' => 50, 'total_amount' => 50,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY])->save();
        $line = $order->items()->make()->forceFill(['product_id' => self::PRODUCT, 'item_name' => 'Stock item', 'quantity' => 10, 'unit_price' => 5, 'subtotal' => 50,
            'discount_type' => 'percentage', 'discount_value' => 0, 'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => 50, 'line_order' => 1]);
        $line->save();

        return [$order, $line->id];
    }

    private function receive(PurchaseOrder $order, int $line, float $quantity, string $date = '2026-12-10'): void
    {
        $this->post(route('goods-receipts.store', $order), ['receipt_date' => $date, 'warehouse_id' => self::WAREHOUSE, 'quantities' => [$line => $quantity], 'receive' => 1])
            ->assertSessionHasNoErrors();
    }

    private function postedBill(PurchaseOrder $order, int $line, float $quantity, string $date): PurchaseInvoice
    {
        $bill = app(PurchaseOrderToInvoiceService::class)->convert($order->fresh(), [$line => $quantity], self::COMPANY);
        $bill->forceFill(['invoice_date' => $date, 'due_date' => '2027-02-15', 'warehouse_id' => self::WAREHOUSE])->save();
        $this->post(route('purchase-invoices.post', $bill))->assertSessionHasNoErrors();
        $this->assertSame('posted', $bill->fresh()->status);

        return $bill->fresh();
    }

    private function lines(int $journalId): array
    {
        return DB::table('journal_entry_items')->where('journal_entry_id', $journalId)->orderBy('id')->get()
            ->map(fn ($i) => [(int) $i->account_id, (float) $i->debit_amount, (float) $i->credit_amount])->all();
    }

    /** This order's open quantity and amount in the snapshot (other company data may also be in it). */
    private function forOrder(PurchaseOrder $order, string $end = self::END): array
    {
        $snap = app(GrniAccrual::class)->snapshot(self::COMPANY, $end);
        $mine = array_values(array_filter([...$snap['lines'], ...$snap['unknown']], fn ($l) => $l['order'] === $order->purchase_order_number));

        return [array_sum(array_column($mine, 'quantity')), $mine === [] ? 0.0 : array_sum(array_map(fn ($l) => (float) $l['amount'], $mine)), $mine, $snap];
    }

    public function test_accrual_and_day_one_reversal_post_together_once(): void
    {
        [$order, $line] = $this->order();
        $this->receive($order, $line, 6);
        $this->postedBill($order, $line, 2, '2026-12-15');
        [$qty, $amount, , $snap] = $this->forOrder($order);
        $this->assertSame([4.0, 20.0], [(float) $qty, (float) $amount]);

        $this->post(route('goods-receipts.accrual.store'), ['period_end' => self::END])->assertSessionHasNoErrors()->assertSessionHas('success');
        $run = DB::table('grni_accrual_runs')->where('company_id', self::COMPANY)->where('period_end', self::END)->where('active', true)->sole();
        $this->assertSame(['2027-01-01', round($snap['total'], 2)], [$run->reversal_date, round((float) $run->total, 2)]);
        $accrual = JournalEntry::findOrFail($run->journal_id);
        $reversal = JournalEntry::findOrFail($run->reversal_journal_id);
        $this->assertSame([self::END, 'posted', 'grni_accrual'], [$accrual->journal_date->toDateString(), $accrual->status, $accrual->reference_type]);
        $this->assertSame(['2027-01-01', 'posted', $accrual->id], [$reversal->journal_date->toDateString(), $reversal->status, (int) $reversal->reversal_of_id]);
        $total = (float) $run->total;
        $this->assertSame([[$this->inventory->id, $total, 0.0], [$this->grni->id, 0.0, $total]], $this->lines($accrual->id));
        $this->assertSame([[$this->grni->id, $total, 0.0], [$this->inventory->id, 0.0, $total]], $this->lines($reversal->id));

        // A second request for the same month end (double click) posts nothing more.
        $this->post(route('goods-receipts.accrual.store'), ['period_end' => self::END])->assertSessionHasErrors('period_end');
        $this->assertSame(1, DB::table('grni_accrual_runs')->where('company_id', self::COMPANY)->where('period_end', self::END)->where('active', true)->count());
        $this->assertSame(1, JournalEntry::where('reference_type', 'grni_accrual')->where('reference_id', $run->id)->count());
    }

    public function test_cutoff_uses_receipt_and_bill_dates(): void
    {
        [$order, $line] = $this->order();
        DB::table('purchase_orders')->where('id', $order->id)->update(['order_date' => '2026-11-01']);
        $this->receive($order, $line, 5, '2026-11-10');
        $this->receive($order, $line, 3, '2026-12-03');
        // A bill dated in December does not reduce the November accrual; a bill dated in November, posted later, does.
        $this->postedBill($order, $line, 2, '2026-12-05');
        $this->assertSame([5.0, 25.0], array_map('floatval', array_slice($this->forOrder($order, '2026-11-30'), 0, 2)));
        $this->postedBill($order, $line, 1, '2026-11-29');
        $this->assertSame([4.0, 20.0], array_map('floatval', array_slice($this->forOrder($order, '2026-11-30'), 0, 2)));
        // At the end of December both receipts and both bills count: 8 received, 3 billed.
        $this->assertSame([5.0, 25.0], array_map('floatval', array_slice($this->forOrder($order), 0, 2)));
    }

    public function test_returns_and_unknown_costs(): void
    {
        [$order, $line] = $this->order();
        $this->receive($order, $line, 6);
        $receipt = \Workdo\PurchaseOrder\Models\GoodsReceipt::where('purchase_order_id', $order->id)->where('type', 'receipt')->firstOrFail();
        $item = $receipt->items()->firstOrFail();
        $this->post(route('goods-receipts.return.store', $receipt), ['receipt_date' => '2026-12-20', 'quantities' => [$item->id => 2], 'receive' => 1])->assertSessionHasNoErrors();
        $this->assertSame([4.0, 20.0], array_map('floatval', array_slice($this->forOrder($order), 0, 2)));

        // A foreign order without a rate is Unknown: listed, never valued at rate 1 or zero, and left out of the total.
        DB::table('purchase_orders')->where('id', $order->id)->update(['currency_code' => 'USD', 'exchange_rate' => 0]);
        [, , $mine, $snap] = $this->forOrder($order);
        $this->assertNull($mine[0]['amount']);
        $this->assertContains($order->purchase_order_number, array_column($snap['unknown'], 'order'));
        $this->assertNotContains($order->purchase_order_number, array_column($snap['lines'], 'order'));
    }

    public function test_closed_month_and_wrong_date_are_refused_and_nothing_is_written(): void
    {
        [$order, $line] = $this->order();
        $this->receive($order, $line, 6);
        $before = DB::table('journal_entries')->where('created_by', self::COMPANY)->count();

        $this->post(route('goods-receipts.accrual.store'), ['period_end' => '2026-12-30'])->assertSessionHasErrors('period_end');
        DB::table('accounting_period_locks')->updateOrInsert(['company_id' => self::COMPANY], ['closed_from' => '2026-01-01', 'closed_through' => self::END]);
        $this->post(route('goods-receipts.accrual.store'), ['period_end' => self::END])->assertSessionHas('error');
        $this->assertSame($before, DB::table('journal_entries')->where('created_by', self::COMPANY)->count());
        $this->assertSame(0, DB::table('grni_accrual_runs')->where('company_id', self::COMPANY)->where('period_end', self::END)->where('active', true)->count());
    }

    public function test_cancel_posts_a_compensating_pair_and_allows_a_new_run(): void
    {
        [$order, $line] = $this->order();
        $this->receive($order, $line, 6);
        $this->post(route('goods-receipts.accrual.store'), ['period_end' => self::END])->assertSessionHasNoErrors();
        $run = DB::table('grni_accrual_runs')->where('company_id', self::COMPANY)->where('period_end', self::END)->where('active', true)->sole();

        $this->post(route('goods-receipts.accrual.cancel', $run->id), ['cancel_reason' => ''])->assertSessionHasErrors('cancel_reason');
        $this->post(route('goods-receipts.accrual.cancel', $run->id), ['cancel_reason' => 'Wrong receipts'])->assertSessionHasNoErrors();
        $cancelled = DB::table('grni_accrual_runs')->find($run->id);
        $this->assertSame(['cancelled', null], [$cancelled->status, $cancelled->active]);
        $total = (float) $run->total;
        $this->assertSame([[$this->grni->id, $total, 0.0], [$this->inventory->id, 0.0, $total]], $this->lines($cancelled->cancel_journal_id));
        $this->assertSame([[$this->inventory->id, $total, 0.0], [$this->grni->id, 0.0, $total]], $this->lines($cancelled->cancel_reversal_journal_id));
        $this->assertSame([self::END, '2027-01-01'], [JournalEntry::find($cancelled->cancel_journal_id)->journal_date->toDateString(), JournalEntry::find($cancelled->cancel_reversal_journal_id)->journal_date->toDateString()]);
        // The original pair stays posted and unchanged; it is never reversed a second time.
        $this->assertSame(['posted', 'posted'], [JournalEntry::find($run->journal_id)->status, JournalEntry::find($run->reversal_journal_id)->status]);

        $this->post(route('goods-receipts.accrual.cancel', $run->id), ['cancel_reason' => 'Again'])->assertSessionHasErrors('cancel_reason');
        $this->post(route('goods-receipts.accrual.store'), ['period_end' => self::END])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('grni_accrual_runs')->where('company_id', self::COMPANY)->where('period_end', self::END)->where('active', true)->count());
    }

    public function test_permission_company_isolation_and_switch(): void
    {
        [$order, $line] = $this->order();
        $this->receive($order, $line, 6);
        $this->post(route('goods-receipts.accrual.store'), ['period_end' => self::END])->assertSessionHasNoErrors();
        $run = DB::table('grni_accrual_runs')->where('company_id', self::COMPANY)->where('period_end', self::END)->where('active', true)->sole();

        $staffId = DB::table('users')->insertGetId(['name' => 'ACR Staff', 'email' => 'acr-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'staff',
            'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $this->signIn(User::findOrFail($staffId));
        $this->get(route('goods-receipts.accrual'))->assertForbidden();
        $this->post(route('goods-receipts.accrual.cancel', $run->id), ['cancel_reason' => 'x'])->assertForbidden();

        // Another company cannot see or cancel this run.
        $other = User::findOrFail(4);
        $other->givePermissionTo('post-grni-accrual');
        $this->signIn($other->fresh());
        $this->post(route('goods-receipts.accrual.cancel', $run->id), ['cancel_reason' => 'x'])->assertNotFound();
        $this->assertSame('posted', DB::table('grni_accrual_runs')->find($run->id)->status);

        // With goods receipts off the accrual cannot post.
        $this->signIn(User::findOrFail(self::COMPANY));
        setSetting(GoodsReceiptPolicy::ENABLED, 'off', self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
        $this->post(route('goods-receipts.accrual.store'), ['period_end' => '2027-01-31'])->assertSessionHasErrors('period_end');
        $this->get(route('goods-receipts.accrual'))->assertOk();
    }
}
