<?php

namespace Workdo\PurchaseOrder\Services;

use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Workdo\Account\Services\PeriodLock;
use Workdo\PurchaseOrder\Models\GoodsReceipt;
use Workdo\PurchaseOrder\Models\PurchaseOrder;
use Workdo\PurchaseOrder\Models\PurchaseOrderItem;

/**
 * Goods receipts against purchase order lines (Shakir Part C, stage 1).
 *
 * Provisional policy, to be validated by Shakir/accounts before live use:
 * - Only an issued purchase order can be received; a receipt is a draft until "received".
 * - No over-receipt: received (net of returns) never exceeds the ordered quantity.
 * - A return goes against one received receipt, up to what that receipt brought in and is not yet
 *   billed on the order line; goods already billed go back through the bill's purchase return (debit note).
 * - A received document is cancelled, never edited or deleted; only drafts are deleted.
 * - The receipt date must be in an open month to receive or cancel.
 * - Stage 1 records quantities only. With goods receipts on, receiving moves stock only (GrniPosting, finance phase 2 D1a); the bill posts the value.
 * Every check is repeated under row locks, so two users or a double click cannot receive twice.
 */
class GoodsReceiptService
{
    public function __construct(private PeriodLock $periods)
    {
    }

    /** A new receipt (draft, or received at once). The same request_token returns the receipt already saved. */
    public function create(PurchaseOrder $order, array $data, int $userId): GoodsReceipt
    {
        if ($existing = $this->byToken((int) $order->created_by, $data['request_token'] ?? null)) {
            return $existing;
        }

        // Saving and receiving together are one change: a refused receive leaves no draft behind.
        return DB::transaction(fn () => $this->createReceipt($order, $data, $userId));
    }

    private function createReceipt(PurchaseOrder $order, array $data, int $userId): GoodsReceipt
    {
        $receipt = app(AuditTrail::class)->created(function () use ($order, $data, $userId) {
            $order = PurchaseOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->order_status !== 'issued') {
                throw ValidationException::withMessages(['purchase_order' => __('Only issued purchase orders can be received.')]);
            }
            $this->notBeforeOrder($order, $data['receipt_date']);
            $items = $order->items()->lockForUpdate()->get()->keyBy('id');
            $received = $this->netReceived($items->keys()->all());
            $lines = [];
            foreach ($data['quantities'] ?? [] as $itemId => $quantity) {
                $quantity = round((float) $quantity, 4);
                if ($quantity <= 0) {
                    continue;
                }
                $item = $items->get((int) $itemId) ?? throw ValidationException::withMessages(['quantities' => __('A line is not on this purchase order.')]);
                $open = round((float) $item->quantity - ($received[$item->id] ?? 0), 4);
                if ($quantity > $open) {
                    throw ValidationException::withMessages(["quantities.{$item->id}" => __('More than the quantity still to receive (:open).', ['open' => $this->qty($open)])]);
                }
                $lines[] = [$item, $quantity];
            }
            if ($lines === []) {
                throw ValidationException::withMessages(['quantities' => __('Enter at least one quantity received.')]);
            }

            $receipt = GoodsReceipt::create([
                'receipt_number' => $this->nextNumber((int) $order->created_by, 'GRN', $data['receipt_date']),
                'type' => 'receipt',
                'purchase_order_id' => $order->id,
                'vendor_id' => $order->vendor_id,
                'warehouse_id' => $data['warehouse_id'] ?? $order->warehouse_id,
                'receipt_date' => $data['receipt_date'],
                'vendor_reference' => $data['vendor_reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'request_token' => $data['request_token'] ?? null,
                'status' => 'draft',
                'creator_id' => $userId,
                'created_by' => $order->created_by,
            ]);
            foreach ($lines as [$item, $quantity]) {
                $receipt->items()->create([
                    'purchase_order_item_id' => $item->id, 'product_id' => $item->product_id, 'item_name' => $item->item_name,
                    'unit' => $item->unit, 'quantity' => $quantity, 'unit_price' => $item->unit_price,
                ]);
            }

            return $receipt;
        });

        return !empty($data['receive']) ? $this->receive($receipt, $userId) : $receipt;
    }

    /** A return of goods that came in on one received receipt. */
    public function createReturn(GoodsReceipt $original, array $data, int $userId): GoodsReceipt
    {
        if ($existing = $this->byToken((int) $original->created_by, $data['request_token'] ?? null)) {
            return $existing;
        }

        return DB::transaction(fn () => $this->createReturnDocument($original, $data, $userId));
    }

    private function createReturnDocument(GoodsReceipt $original, array $data, int $userId): GoodsReceipt
    {
        $return = app(AuditTrail::class)->created(function () use ($original, $data, $userId) {
            $original = GoodsReceipt::whereKey($original->id)->lockForUpdate()->firstOrFail();
            if ($original->type !== 'receipt' || $original->status !== 'received') {
                throw ValidationException::withMessages(['receipt' => __('Only a received goods receipt can be returned.')]);
            }
            $order = PurchaseOrder::whereKey($original->purchase_order_id)->lockForUpdate()->firstOrFail();
            if ($data['receipt_date'] < $original->receipt_date->toDateString()) {
                throw ValidationException::withMessages(['receipt_date' => __('A return cannot be dated before its receipt.')]);
            }
            $lines = [];
            foreach ($data['quantities'] ?? [] as $lineId => $quantity) {
                $quantity = round((float) $quantity, 4);
                if ($quantity <= 0) {
                    continue;
                }
                $line = $original->items()->whereKey((int) $lineId)->first() ?? throw ValidationException::withMessages(['quantities' => __('A line is not on this goods receipt.')]);
                $open = $this->returnable($line->id, $line->purchase_order_item_id, (float) $line->quantity);
                if ($quantity > $open) {
                    throw ValidationException::withMessages(["quantities.{$line->id}" => __('More than can be returned (:open). Goods already billed go back through a purchase return on the bill.', ['open' => $this->qty($open)])]);
                }
                $lines[] = [$line, $quantity];
            }
            if ($lines === []) {
                throw ValidationException::withMessages(['quantities' => __('Enter at least one quantity to return.')]);
            }

            $return = GoodsReceipt::create([
                'receipt_number' => $this->nextNumber((int) $original->created_by, 'GRT', $data['receipt_date']),
                'type' => 'return',
                'purchase_order_id' => $order->id,
                'return_of_id' => $original->id,
                'vendor_id' => $original->vendor_id,
                'warehouse_id' => $original->warehouse_id,
                'receipt_date' => $data['receipt_date'],
                'vendor_reference' => $data['vendor_reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'request_token' => $data['request_token'] ?? null,
                'status' => 'draft',
                'creator_id' => $userId,
                'created_by' => $original->created_by,
            ]);
            foreach ($lines as [$line, $quantity]) {
                $return->items()->create([
                    'purchase_order_item_id' => $line->purchase_order_item_id, 'return_of_item_id' => $line->id,
                    'product_id' => $line->product_id, 'item_name' => $line->item_name, 'unit' => $line->unit,
                    'quantity' => $quantity, 'unit_price' => $line->unit_price,
                ]);
            }

            return $return;
        });

        return !empty($data['receive']) ? $this->receive($return, $userId) : $return;
    }

    /** Draft to received. The quantities are checked again, under lock, against what is received now. */
    public function receive(GoodsReceipt $receipt, int $userId): GoodsReceipt
    {
        return app(AuditTrail::class)->record($receipt, 'received', function () use ($receipt, $userId) {
            $receipt = GoodsReceipt::whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            if ($receipt->status !== 'draft') {
                throw ValidationException::withMessages(['status' => __('Only a draft goods receipt can be received.')]);
            }
            $order = PurchaseOrder::whereKey($receipt->purchase_order_id)->lockForUpdate()->firstOrFail();
            $this->periods->assertOpen((int) $receipt->created_by, $receipt->receipt_date);
            app(\Workdo\Account\Services\ModuleLock::class)->assertOpen((int) $receipt->created_by, ['inventory', 'purchases'], $receipt->receipt_date);
            $items = PurchaseOrderItem::where('purchase_order_id', $order->id)->lockForUpdate()->get()->keyBy('id');
            $received = $this->netReceived($items->keys()->all());

            if ($receipt->type === 'receipt') {
                if ($order->order_status !== 'issued') {
                    throw ValidationException::withMessages(['purchase_order' => __('Only issued purchase orders can be received.')]);
                }
                foreach ($receipt->items as $line) {
                    $item = $items->get($line->purchase_order_item_id);
                    $open = round((float) $item->quantity - ($received[$item->id] ?? 0), 4);
                    if ((float) $line->quantity > $open) {
                        throw ValidationException::withMessages(['quantities' => __(':item: more than the quantity still to receive (:open).', ['item' => $line->item_name, 'open' => $this->qty($open)])]);
                    }
                }
            } else {
                $original = GoodsReceipt::whereKey($receipt->return_of_id)->lockForUpdate()->firstOrFail();
                if ($original->status !== 'received') {
                    throw ValidationException::withMessages(['receipt' => __('The goods receipt of this return is no longer received.')]);
                }
                foreach ($receipt->items as $line) {
                    $source = $original->items()->whereKey($line->return_of_item_id)->firstOrFail();
                    $open = $this->returnable($source->id, $source->purchase_order_item_id, (float) $source->quantity);
                    if ((float) $line->quantity > $open) {
                        throw ValidationException::withMessages(['quantities' => __(':item: more than can be returned (:open).', ['item' => $line->item_name, 'open' => $this->qty($open)])]);
                    }
                }
            }

            // D1a: stock and its history, in this transaction (a failure leaves neither). No journal. Off = quantities only.
            app(GrniPosting::class)->postReceipt($receipt);
            $receipt->update(['status' => 'received', 'received_by' => $userId, 'received_at' => now()]);
            $this->refreshReceiptStatus($order);

            return $receipt;
        });
    }

    /** A received document is cancelled, not edited. The receipt date must be in an open month. */
    public function cancel(GoodsReceipt $receipt, int $userId, ?string $reason): GoodsReceipt
    {
        return app(AuditTrail::class)->record($receipt, 'cancelled', function () use ($receipt, $userId, $reason) {
            $receipt = GoodsReceipt::whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            if ($receipt->status !== 'received') {
                throw ValidationException::withMessages(['status' => __('Only a received goods receipt can be cancelled. Delete a draft instead.')]);
            }
            $order = PurchaseOrder::whereKey($receipt->purchase_order_id)->lockForUpdate()->firstOrFail();
            $this->periods->assertOpen((int) $receipt->created_by, $receipt->receipt_date, true);
            app(\Workdo\Account\Services\ModuleLock::class)->assertOpen((int) $receipt->created_by, ['inventory', 'purchases'], $receipt->receipt_date, true);
            if ($receipt->type === 'receipt' && $receipt->returns()->where('status', '!=', 'cancelled')->exists()) {
                throw ValidationException::withMessages(['status' => __('Cancel or delete the returns of this goods receipt first.')]);
            }
            if ($receipt->type === 'return') {
                // Taking the return back brings the goods in again: still not above the ordered quantity.
                $items = PurchaseOrderItem::where('purchase_order_id', $order->id)->lockForUpdate()->get()->keyBy('id');
                $received = $this->netReceived($items->keys()->all());
                foreach ($receipt->items as $line) {
                    $item = $items->get($line->purchase_order_item_id);
                    if (($received[$item->id] ?? 0) + (float) $line->quantity > (float) $item->quantity + 0.00001) {
                        throw ValidationException::withMessages(['status' => __(':item would be received above the ordered quantity.', ['item' => $line->item_name])]);
                    }
                }
            }
            app(GrniPosting::class)->reverseReceipt($receipt, (string) $reason);
            $receipt->update(['status' => 'cancelled', 'cancelled_by' => $userId, 'cancelled_at' => now(), 'cancel_reason' => $reason]);
            $this->refreshReceiptStatus($order);

            return $receipt;
        });
    }

    /** Only a draft can be deleted. */
    public function delete(GoodsReceipt $receipt): void
    {
        app(AuditTrail::class)->record($receipt, 'deleted', function () use ($receipt) {
            $receipt = GoodsReceipt::whereKey($receipt->id)->lockForUpdate()->firstOrFail();
            if ($receipt->status !== 'draft') {
                throw ValidationException::withMessages(['status' => __('Only a draft goods receipt can be deleted.')]);
            }
            $receipt->items()->delete();
            $receipt->delete();
        });
    }

    /** Ordered line id => quantity received net of returns (received documents only). */
    public function netReceived(array $orderItemIds): array
    {
        if ($orderItemIds === []) {
            return [];
        }

        return DB::table('goods_receipt_items as gri')
            ->join('goods_receipts as gr', 'gr.id', '=', 'gri.goods_receipt_id')
            ->where('gr.status', 'received')
            ->whereIn('gri.purchase_order_item_id', $orderItemIds)
            ->groupBy('gri.purchase_order_item_id')
            ->selectRaw("gri.purchase_order_item_id as id, SUM(CASE WHEN gr.type = 'return' THEN -gri.quantity ELSE gri.quantity END) as qty")
            ->pluck('qty', 'id')->map(fn ($value) => round((float) $value, 4))->all();
    }

    /** What can still go back from one receipt line: not more than it brought in, nor more than is received and not billed. */
    public function returnable(int $receiptLineId, int $orderItemId, float $lineQuantity): float
    {
        $returned = (float) DB::table('goods_receipt_items as gri')
            ->join('goods_receipts as gr', 'gr.id', '=', 'gri.goods_receipt_id')
            ->where('gri.return_of_item_id', $receiptLineId)->where('gr.status', 'received')->sum('gri.quantity');
        $billed = (float) DB::table('purchase_order_invoice_items')->where('purchase_order_item_id', $orderItemId)->sum('quantity');
        $received = $this->netReceived([$orderItemId])[$orderItemId] ?? 0;

        return max(0, round(min($lineQuantity - $returned, $received - $billed), 4));
    }

    public function refreshReceiptStatus(PurchaseOrder $order): void
    {
        $items = PurchaseOrderItem::where('purchase_order_id', $order->id)->get(['id', 'quantity']);
        $received = $this->netReceived($items->pluck('id')->all());
        $total = array_sum($received);
        $complete = $items->every(fn ($item) => ($received[$item->id] ?? 0) + 0.00001 >= (float) $item->quantity);
        $order->update(['receipt_status' => $total <= 0 ? 'not_received' : ($complete ? 'received' : 'partially_received')]);
    }

    private function byToken(int $companyId, ?string $token): ?GoodsReceipt
    {
        return $token ? GoodsReceipt::where('created_by', $companyId)->where('request_token', $token)->first() : null;
    }

    private function notBeforeOrder(PurchaseOrder $order, string $date): void
    {
        if ($date < $order->order_date->toDateString()) {
            throw ValidationException::withMessages(['receipt_date' => __('Goods cannot be received before the order date.')]);
        }
    }

    private function nextNumber(int $companyId, string $prefix, string $date): string
    {
        $prefix = $prefix.'-'.substr($date, 0, 7).'-';
        $last = GoodsReceipt::where('created_by', $companyId)->where('receipt_number', 'like', $prefix.'%')
            ->lockForUpdate()->orderByDesc('receipt_number')->value('receipt_number');

        return $prefix.str_pad((string) ($last ? ((int) substr($last, strlen($prefix)) + 1) : 1), 3, '0', STR_PAD_LEFT);
    }

    private function qty(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }
}
