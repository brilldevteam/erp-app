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
 */
class ThreeWayMatch
{
    public const QTY_TOLERANCE = 'three_way_qty_tolerance_percent';
    public const PRICE_TOLERANCE = 'three_way_price_tolerance_percent';
    public const BLOCK = 'three_way_block_posting';
    public const OVERRIDE_PERMISSION = 'override-three-way-match';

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

    public static function tolerances(int $companyId): array
    {
        return [
            'qty' => max(0, (float) (company_setting(self::QTY_TOLERANCE, $companyId) ?: 0)),
            'price' => max(0, (float) (company_setting(self::PRICE_TOLERANCE, $companyId) ?: 0)),
        ];
    }

    /**
     * The match of each line of a bill that is linked to a purchase order; [] when the bill has no order
     * lines or goods receipts are off. Quantities billed to date count every bill linked to the order line
     * (a draft bill reserves its quantity on the order, as the order page shows it).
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
        $billedElsewhere = DB::table('purchase_order_invoice_items')->whereIn('purchase_order_item_id', $orderItems->keys()->all())
            ->where('purchase_invoice_id', '!=', $bill->id)->groupBy('purchase_order_item_id')
            ->selectRaw('purchase_order_item_id as id, SUM(quantity) as qty')->pluck('qty', 'id');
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
        ];
    }

    /**
     * Called before a bill posts, inside its lock. Warning mode never refuses. Blocking mode refuses a bill
     * with exceptions unless the user may override and gives a reason; the override is kept in the history.
     */
    public function assertCanPost(PurchaseInvoice $bill, ?string $overrideReason): void
    {
        if (!self::blocking((int) $bill->created_by)) {
            return;
        }
        $exceptions = $this->exceptions($bill);
        if ($exceptions === []) {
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
