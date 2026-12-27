<?php

namespace Workdo\PurchaseOrder\Services;

use App\Support\ProvisionalFeatures;
use App\Models\InvoiceStatusHistory;
use App\Models\PurchaseInvoice;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Shakir Part C stage C3: three-way match of purchase order, goods receipt and bill. PROVISIONAL policy,
 * waiting for Shakir/accounts:
 * - Runs only while goods receipts are switched on for the company; otherwise a bill is not checked.
 * - Each bill line linked to an order line is compared with the ordered quantity, the quantity received
 *   (net of returns, received documents only) and the order price. Tolerances are percentages set by the
 *   company and default to 0 (exact match).
 * - The result is a warning by default. Blocking is a separate switch, off by default: when on, a bill with
 *   an exception posts only for a user with "override-three-way-match" who gives a reason, which is kept in
 *   the bill's history.
 * Finance phase 2 D1b adds two hard controls at posting, checked first and never overridable:
 * - a linked line may not take the posted billed quantity of its order line above the ordered quantity;
 * - under "received" goods control (default), a stocked goods line may not be billed for more than was received and
 *   not yet billed, unless the vendor is allowed to bill before receipt. Services and typed lines are not checked.
 * Lines and "To check" count posted bills only; a draft bill reserves nothing.
 */
class ThreeWayMatch
{
    public const QTY_TOLERANCE = 'three_way_qty_tolerance_percent';
    public const PRICE_TOLERANCE = 'three_way_price_tolerance_percent';
    public const BLOCK = 'three_way_block_posting';
    public const OVERRIDE_PERMISSION = 'override-three-way-match';
    public const GOODS_CONTROL = 'three_way_goods_control';   // received (default) | ordered
    public const VENDOR_PERMISSION = 'allow-bill-before-receipt';
    private const POSTED_BILL = ['posted', 'partially_paid', 'paid', 'overdue'];

    /** Every state a line can have; "matched" means none of the others. */
    public const STATES = [
        'matched' => 'Matched',
        'not_received' => 'Not received',
        'billed_above_received' => 'Billed more than received',
        'billed_above_ordered' => 'Billed more than ordered',
        'price_above_order' => 'Price above order',
        'price_below_order' => 'Price below order',
        'not_on_order' => 'Not on the purchase order',
    ];

    public static function active(?int $companyId = null): bool
    {
        return GoodsReceiptPolicy::enabled($companyId ?? creatorId());
    }

    public static function blocking(?int $companyId = null): bool
    {
        $companyId ??= creatorId();

        return self::active($companyId) && ProvisionalFeatures::on(self::BLOCK, $companyId);
    }

    public static function goodsControl(int $companyId): string
    {
        return company_setting(self::GOODS_CONTROL, $companyId) === 'ordered' ? 'ordered' : 'received';
    }

    /** Whether the bill's vendor may bill stock goods before they are received. */
    public static function vendorAllowsBillBeforeReceipt(PurchaseInvoice $bill): bool
    {
        return DB::getSchemaBuilder()->hasColumn('vendors', 'allow_bill_before_receipt')
            && (bool) DB::table('vendors')->where('user_id', $bill->vendor_id)->where('created_by', $bill->created_by)->value('allow_bill_before_receipt');
    }

    public static function tolerances(int $companyId): array
    {
        return [
            'qty' => max(0, (float) (company_setting(self::QTY_TOLERANCE, $companyId) ?: 0)),
            'price' => max(0, (float) (company_setting(self::PRICE_TOLERANCE, $companyId) ?: 0)),
        ];
    }

    /**
     * The match of each line of a bill that is linked to a purchase order; [] when the bill has no order
     * lines or goods receipts are off. Quantities billed to date count this bill plus the other posted (not
     * cancelled) bills of the order line; drafts reserve nothing (D1b).
     */
    public function lines(PurchaseInvoice $bill): array
    {
        $companyId = (int) $bill->created_by;
        if (!self::active($companyId)) {
            return [];
        }
        $links = DB::table('purchase_order_invoice_items')->where('purchase_invoice_id', $bill->id)->whereNotNull('purchase_invoice_item_id')->get();
        // A bill still linked to an order but whose lines lost their order-line links (for example after an edit)
        // is checked too: its stock lines show as not on the order instead of skipping the check.
        if ($links->isEmpty() && !DB::table('purchase_order_invoice_links')->where('purchase_invoice_id', $bill->id)->exists()) {
            return [];
        }
        $tolerance = self::tolerances($companyId);
        $orderItems = DB::table('purchase_order_items as i')->join('purchase_orders as o', 'o.id', '=', 'i.purchase_order_id')
            ->whereIn('i.id', $links->pluck('purchase_order_item_id')->unique()->all())->where('o.created_by', $companyId)
            ->get(['i.id', 'i.quantity', 'i.unit_price', 'i.item_name', 'o.purchase_order_number', 'o.currency_code', 'o.exchange_rate'])->keyBy('id');
        $received = app(GoodsReceiptService::class)->netReceived($orderItems->keys()->all());
        $billedElsewhere = $this->postedBilledElsewhere($orderItems->keys()->all(), (int) $bill->id);
        $billItems = DB::table('purchase_invoice_items as i')->leftJoin('product_service_items as p', 'p.id', '=', 'i.product_id')
            ->where('i.invoice_id', $bill->id)->orderBy('i.id')
            ->get(['i.id', 'i.quantity', 'i.unit_price', 'i.item_name', 'i.product_id', 'p.name as product_name', 'p.type as product_type']);
        $linkedTo = $links->groupBy('purchase_invoice_item_id');
        $rows = [];

        foreach ($billItems as $item) {
            $name = $item->item_name ?: ($item->product_name ?? '');
            $itemLinks = $linkedTo->get($item->id);
            if (!$itemLinks) {
                // A stock line on an order bill that is not on the order cannot be matched to a receipt.
                if ($item->product_type === 'product') {
                    $rows[] = ['bill_item_id' => $item->id, 'item' => $name, 'po' => '', 'ordered' => null, 'received' => null, 'billed' => (float) $item->quantity,
                        'billed_to_date' => (float) $item->quantity, 'bill_price' => (float) $item->unit_price, 'order_price' => null, 'states' => ['not_on_order']];
                }
                continue;
            }
            foreach ($itemLinks as $link) {
                $order = $orderItems->get($link->purchase_order_item_id);
                if (!$order) {
                    continue;
                }
                $ordered = (float) $order->quantity;
                $got = (float) ($received[$order->id] ?? 0);
                // This bill's own quantity is what the bill line says now (it can be edited after conversion).
                $thisBill = $itemLinks->count() > 1 ? (float) $link->quantity : (float) $item->quantity;
                $toDate = round((float) ($billedElsewhere[$order->id] ?? 0) + $thisBill, 4);
                $slack = $ordered * $tolerance['qty'] / 100;
                $states = [];
                if ($toDate > $ordered + $slack + 0.00001) {
                    $states[] = 'billed_above_ordered';
                }
                if ($got <= 0.00001) {
                    $states[] = 'not_received';
                } elseif ($toDate > $got + $slack + 0.00001) {
                    $states[] = 'billed_above_received';
                }
                $billPrice = $this->inOrderTerms((float) $item->unit_price, $bill, $order);
                $orderPrice = (float) $order->unit_price;
                if ($orderPrice > 0 && abs($billPrice - $orderPrice) / $orderPrice * 100 > $tolerance['price'] + 0.000001) {
                    $states[] = $billPrice > $orderPrice ? 'price_above_order' : 'price_below_order';
                }
                $rows[] = [
                    'bill_item_id' => $item->id, 'item' => $name ?: $order->item_name, 'po' => $order->purchase_order_number,
                    'ordered' => $ordered, 'received' => round($got, 4), 'billed' => $thisBill, 'billed_to_date' => $toDate,
                    'bill_price' => round($billPrice, 4), 'order_price' => round($orderPrice, 4), 'states' => $states ?: ['matched'],
                ];
            }
        }

        return $rows;
    }

    /** Lines with at least one exception. */
    public function exceptions(PurchaseInvoice $bill): array
    {
        return array_values(array_filter($this->lines($bill), fn ($row) => $row['states'] !== ['matched']));
    }

    /** For the bill page. */
    public function summary(PurchaseInvoice $bill): ?array
    {
        $lines = $this->lines($bill);
        if ($lines === []) {
            return null;
        }
        $exceptions = array_filter($lines, fn ($row) => $row['states'] !== ['matched']);
        $blocking = self::blocking((int) $bill->created_by);

        return [
            'lines' => array_map(fn ($row) => $row + ['labels' => array_map(fn ($state) => __(self::STATES[$state]), $row['states'])], $lines),
            'exceptions' => count($exceptions),
            'blocking' => $blocking,
            'blocked' => $blocking && $exceptions !== [] && $bill->status === 'draft',
            'can_override' => (bool) Auth::user()?->can(self::OVERRIDE_PERMISSION),
            'tolerances' => self::tolerances((int) $bill->created_by),
            // D1b: a posted bill with an exception is "To check"; the vendor exception is shown when the vendor has it.
            'to_check' => $exceptions !== [] && $bill->status !== 'draft',
            'goods_control' => self::goodsControl((int) $bill->created_by),
            'vendor_bill_before_receipt' => self::vendorAllowsBillBeforeReceipt($bill),
        ];
    }

    /** Bill ids among these that are "To check" (posted with an exception), for the bill list. */
    public function toCheckIds(iterable $bills): array
    {
        $ids = [];
        foreach ($bills as $bill) {
            if ($bill instanceof PurchaseInvoice && $bill->status !== 'draft' && $bill->status !== 'cancelled' && $this->exceptions($bill) !== []) {
                $ids[] = (int) $bill->id;
            }
        }

        return $ids;
    }

    /**
     * Called before a bill posts, inside its lock. Warning mode never refuses. Blocking mode refuses a bill
     * with exceptions unless the user may override and gives a reason; the override is kept in the history.
     */
    public function assertCanPost(PurchaseInvoice $bill, ?string $overrideReason): void
    {
        $companyId = (int) $bill->created_by;
        if (!self::active($companyId)) {
            return;
        }
        $vendorException = $this->assertHardControls($bill);
        $exceptions = $this->exceptions($bill);
        if ($exceptions !== [] || $vendorException) {
            // An unchanging record of what the bill looked like when it posted; later receipts change the live view.
            InvoiceStatusHistory::create([
                'document_type' => 'purchase_invoice', 'document_id' => $bill->id, 'from_status' => 'draft', 'to_status' => 'draft',
                'action' => 'three_way_snapshot', 'reason' => $vendorException ? __('Vendor may bill before receipt') : __('Posted with a three-way match exception'),
                'metadata' => ['invoice_number' => $bill->invoice_number, 'goods_control' => self::goodsControl($companyId), 'vendor_bill_before_receipt' => $vendorException,
                    'exceptions' => array_map(fn ($row) => ['item' => $row['item'], 'po' => $row['po'], 'states' => $row['states'], 'ordered' => $row['ordered'],
                        'received' => $row['received'], 'billed_to_date' => $row['billed_to_date']], $exceptions)],
                'actor_id' => Auth::id(), 'created_by' => $bill->created_by,
            ]);
        }
        if (!self::blocking($companyId) || $exceptions === []) {
            return;
        }
        $reason = trim((string) $overrideReason);
        if (!Auth::user()?->can(self::OVERRIDE_PERMISSION) || $reason === '') {
            $first = $exceptions[0];
            throw ValidationException::withMessages(['three_way' => __('This bill does not match its purchase order and goods receipts (:item: :state). Fix the bill, receive the goods, or post with an override.', [
                'item' => $first['item'], 'state' => __(self::STATES[$first['states'][0]]),
            ])]);
        }
        InvoiceStatusHistory::create([
            'document_type' => 'purchase_invoice',
            'document_id' => $bill->id,
            'from_status' => 'draft',
            'to_status' => 'draft',
            'action' => 'three_way_override',
            'reason' => $reason,
            'metadata' => ['invoice_number' => $bill->invoice_number, 'exceptions' => array_map(fn ($row) => ['item' => $row['item'], 'po' => $row['po'], 'states' => $row['states']], $exceptions)],
            'actor_id' => Auth::id(),
            'created_by' => $bill->created_by,
        ]);
    }

    /**
     * D1b hard controls, inside the bill-post transaction with the order lines locked. Returns true when a line
     * was billed before receipt under the vendor's exception (recorded in the snapshot and shown on the bill).
     */
    private function assertHardControls(PurchaseInvoice $bill): bool
    {
        $links = DB::table('purchase_order_invoice_items')->where('purchase_invoice_id', $bill->id)->whereNotNull('purchase_invoice_item_id')->orderBy('id')->get();
        if ($links->isEmpty()) {
            return false;
        }
        $orderItemIds = $links->pluck('purchase_order_item_id')->unique()->values()->all();
        $orderItems = DB::table('purchase_order_items as i')->join('purchase_orders as o', 'o.id', '=', 'i.purchase_order_id')
            ->whereIn('i.id', $orderItemIds)->where('o.created_by', $bill->created_by)->orderBy('i.id')->lockForUpdate()
            ->get(['i.id', 'i.quantity', 'i.item_name'])->keyBy('id');
        $items = DB::table('purchase_invoice_items as i')->leftJoin('product_service_items as p', 'p.id', '=', 'i.product_id')
            ->whereIn('i.id', $links->pluck('purchase_invoice_item_id')->all())->get(['i.id', 'i.quantity', 'i.item_name', 'p.name as product_name', 'p.type as product_type'])->keyBy('id');
        $linkCount = $links->groupBy('purchase_invoice_item_id')->map->count();
        $elsewhere = $this->postedBilledElsewhere($orderItemIds, (int) $bill->id);

        // 1. Never above the ordered quantity (posted bills only, no tolerance, no override).
        $thisBill = [];
        foreach ($links as $link) {
            $item = $items->get($link->purchase_invoice_item_id);
            if (!$item || !$orderItems->has($link->purchase_order_item_id)) {
                continue;
            }
            $quantity = ($linkCount[$item->id] ?? 1) > 1 ? (float) $link->quantity : (float) $item->quantity;
            $thisBill[$link->purchase_order_item_id] = ($thisBill[$link->purchase_order_item_id] ?? 0) + $quantity;
        }
        foreach ($thisBill as $orderItemId => $quantity) {
            $ordered = (float) $orderItems[$orderItemId]->quantity;
            $toDate = round((float) ($elsewhere[$orderItemId] ?? 0) + $quantity, 4);
            if ($toDate > $ordered + 0.00001) {
                throw ValidationException::withMessages(['three_way' => __(':item: billing :billed would take the billed quantity to :to_date, above the :ordered ordered. Reduce the bill or change the purchase order.', [
                    'item' => $orderItems[$orderItemId]->item_name, 'billed' => $this->qty($quantity), 'to_date' => $this->qty($toDate), 'ordered' => $this->qty($ordered),
                ])]);
            }
        }

        // 2. Stocked goods not billed before they are received, unless the vendor may (received control only).
        if (self::goodsControl((int) $bill->created_by) !== 'received') {
            return false;
        }
        $stockQty = [];
        foreach ($links as $link) {
            $item = $items->get($link->purchase_invoice_item_id);
            if (!$item || $item->product_type !== 'product' || !$orderItems->has($link->purchase_order_item_id)) {
                continue;
            }
            $quantity = ($linkCount[$item->id] ?? 1) > 1 ? (float) $link->quantity : (float) $item->quantity;
            $stockQty[$link->purchase_order_item_id] = ($stockQty[$link->purchase_order_item_id] ?? 0) + $quantity;
        }
        if ($stockQty === []) {
            return false;
        }
        $open = app(GrniPosting::class)->openByLine(array_keys($stockQty));
        $vendorAllows = null;
        $used = false;
        foreach ($stockQty as $orderItemId => $quantity) {
            $available = (float) ($open[$orderItemId]['quantity'] ?? 0);
            if ($quantity <= $available + 0.00001) {
                continue;
            }
            $vendorAllows ??= self::vendorAllowsBillBeforeReceipt($bill);
            if (!$vendorAllows) {
                throw ValidationException::withMessages(['three_way' => __(':item: billing :billed but only :available received and not yet billed. Receive the goods first, or allow this vendor to bill before receipt.', [
                    'item' => $orderItems[$orderItemId]->item_name, 'billed' => $this->qty($quantity), 'available' => $this->qty($available),
                ])]);
            }
            $used = true;
        }

        return $used;
    }

    /** Order line id => quantity on other posted, not cancelled bills. */
    private function postedBilledElsewhere(array $orderItemIds, int $billId): \Illuminate\Support\Collection
    {
        return DB::table('purchase_order_invoice_items as l')->join('purchase_invoices as b', 'b.id', '=', 'l.purchase_invoice_id')
            ->whereIn('l.purchase_order_item_id', $orderItemIds ?: [0])->where('l.purchase_invoice_id', '!=', $billId)->whereIn('b.status', self::POSTED_BILL)
            ->groupBy('l.purchase_order_item_id')->selectRaw('l.purchase_order_item_id as id, SUM(l.quantity) as qty')->pluck('qty', 'id');
    }

    private function qty(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }

    /** The bill price in the order's currency, so a bill in another currency compares like for like. */
    private function inOrderTerms(float $billPrice, PurchaseInvoice $bill, object $order): float
    {
        $billCurrency = $bill->currency_code ?: $order->currency_code;
        if ($billCurrency === $order->currency_code) {
            return $billPrice;
        }
        $orderRate = (float) ($order->exchange_rate ?: 1);

        return $orderRate > 0 ? $billPrice * (float) ($bill->exchange_rate ?: 1) / $orderRate : $billPrice;
    }
}
