<?php

namespace Workdo\PurchaseOrder\Services;

use App\Support\ProvisionalFeatures;
use App\Models\PurchaseInvoice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\JournalEntryItem;
use Workdo\Account\Services\JournalReversal;
use Workdo\Account\Services\JournalService;
use Workdo\ProductService\Models\StockMovement;
use Workdo\ProductService\Models\WarehouseStock;
use Workdo\PurchaseOrder\Models\GoodsReceipt;
use Workdo\PurchaseOrder\Models\PurchaseOrder;

/**
 * Goods receipts and GRNI. Finance phase 2, D1a (docs/plans/finance-phase-2-postings-plan.md), PROVISIONAL and
 * off unless the company switches goods receipts on; the server lock keeps it off on live.
 *
 * - Receiving stock items moves stock only: no journal (Odoo/Zoho periodic flow). Returning them before the
 *   bill takes the stock back out, also with no journal.
 * - The bill posts its normal journal (Dr line account / Cr AP). For a bill line linked to an order line, the
 *   quantity already received on a receipt adds no stock again: it is matched to receipt lines, oldest first.
 * - Goods a bill already stocked before they were received are not stocked again by a later receipt.
 * - Services and free-text lines are never received or stocked here.
 * - Old C2 receipts (posting_mode = 'posted') keep their journal and reverse it if cancelled.
 * - Received-not-billed goods are accrued at month end by GrniAccrual (D1c), not here.
 * Stock changes happen in the caller's transaction: if anything fails, nothing stays.
 */
class GrniPosting
{
    /** @deprecated D1a: receipts no longer post a journal. Kept so old settings rows stay readable. */
    public const POSTING = 'goods_receipts_posting';
    public const GRNI_ACCOUNT = 'grni_account_id';
    public const INVENTORY_ACCOUNT = 'grni_inventory_account_id';
    /** @deprecated D1a: no price-variance account; the bill price is the cost. Kept for old settings rows. */
    public const VARIANCE_ACCOUNT = 'grni_price_variance_account_id';

    /** Bill statuses that count as posted. */
    private const POSTED_BILL = ['posted', 'partially_paid', 'paid', 'overdue'];

    /** Receipts move stock (and bills match them) whenever goods receipts are on for the company. */
    public static function enabled(?int $companyId = null): bool
    {
        return GoodsReceiptPolicy::enabled($companyId ?? creatorId());
    }

    /** The account a bill debits for a stock line without its own account (JournalService uses code 1200). */
    public static function billInventoryAccountId(int $companyId): ?int
    {
        $id = ChartOfAccount::where('created_by', $companyId)->where('account_code', '1200')->value('id');

        return $id ? (int) $id : null;
    }

    /** True when the GRNI accrual debits a different inventory account than bills do: inventory is then split. */
    public static function inventoryDiffers(int $companyId): bool
    {
        $chosen = (int) company_setting(self::INVENTORY_ACCOUNT, $companyId);
        $bills = self::billInventoryAccountId($companyId);

        return $chosen > 0 && $bills !== null && $chosen !== $bills;
    }

    /** The GRNI and inventory accounts used by the month-end accrual, or a clear message naming what is missing. */
    public function accounts(int $companyId): array
    {
        $accounts = [];
        foreach ([self::GRNI_ACCOUNT => 'GRNI account', self::INVENTORY_ACCOUNT => 'Inventory account'] as $key => $label) {
            $account = ChartOfAccount::where('created_by', $companyId)->whereKey(company_setting($key, $companyId))->first();
            if (!$account) {
                throw ValidationException::withMessages(['accounts' => __(':account must be set in Goods receipt settings before the GRNI accrual can post.', ['account' => __($label)])]);
            }
            $accounts[$key] = $account;
        }

        return $accounts;
    }

    // ---------------------------------------------------------------- receipts

    /** For the receipt page: the old C2 journal if there is one; otherwise receipts post no journal. */
    public function previewReceipt(GoodsReceipt $receipt): array
    {
        if ($receipt->journal_entry_id) {
            return $this->journalLines(JournalEntry::with('items.account')->find($receipt->journal_entry_id));
        }

        return ['lines' => [], 'note' => $this->movesStock($receipt)
            ? __('Receipts move stock only and post no journal. The bill posts the value; goods received and not billed are accrued at month end.')
            : __('Receipts record quantities only: goods receipts are off for this company.')];
    }

    /** Called inside receive(), under the same locks and transaction: stock only, no journal. */
    public function postReceipt(GoodsReceipt $receipt): void
    {
        if (!$this->movesStock($receipt)) {
            return;
        }
        [$lines] = $this->valuation($receipt);
        // Only stocked products move stock; service and typed lines need no warehouse.
        if (!$receipt->warehouse_id && collect($lines)->contains(fn ($line) => $line['quantity'] > 0)) {
            throw ValidationException::withMessages(['warehouse_id' => __('Choose the warehouse the goods went into: receiving moves stock.')]);
        }

        foreach ($lines as $line) {
            // unit_cost and value are the order price x order rate, kept for the month-end accrual (not a journal).
            $line['item']->update(['valued_quantity' => $line['quantity'], 'unit_cost' => $line['unit_cost'], 'value' => $line['value']]);
            if ($line['quantity'] > 0) {
                $change = $receipt->type === 'return' ? -$line['quantity'] : $line['quantity'];
                $this->moveStock((int) $receipt->warehouse_id, (int) $line['item']->product_id, $change);
                $this->history($receipt, (int) $line['item']->product_id, $change, (float) $line['unit_cost'], $receipt->type === 'return' ? 'Goods return' : 'Goods receipt',
                    $receipt->receipt_number, $receipt->receipt_date);
                // Finance phase 2 E1a (PROVISIONAL, shadow): in at order price x order rate; a return goes back at that cost.
                $costing = app(\Workdo\ProductService\Services\StockCosting::class);
                $company = (int) $receipt->created_by;
                $date = (string) $receipt->receipt_date;
                if ($receipt->type === 'return') {
                    $costing->out($company, (int) $line['item']->product_id, (int) $receipt->warehouse_id, (float) $line['quantity'], 'goods_receipt', (int) $receipt->id,
                        'item:'.$line['item']->id, $date, (float) $line['unit_cost']);
                } else {
                    $costing->in($company, (int) $line['item']->product_id, (int) $receipt->warehouse_id, (float) $line['quantity'], (float) $line['unit_cost'], 'goods_receipt', (int) $receipt->id,
                        'item:'.$line['item']->id, $date);
                }
            }
        }
        $receipt->update(['stock_moved' => true]);
    }

    /** Called inside cancel(): takes the stock back out (or in, for a return); an old C2 journal is reversed too. */
    public function reverseReceipt(GoodsReceipt $receipt, string $reason): void
    {
        if (!$receipt->stock_moved) {
            return;
        }
        $receipt->load('items');
        if ($receipt->type === 'receipt') {
            $open = $this->openByReceiptItem($receipt->items->pluck('purchase_order_item_id')->all());
            foreach ($receipt->items as $item) {
                if ((float) $item->valued_quantity > ($open[$item->id] ?? 0) + 0.00001) {
                    throw ValidationException::withMessages(['status' => __(':item is already billed against this receipt. Cancel or revert the bill first.', ['item' => $item->item_name])]);
                }
            }
        }
        app(\Workdo\ProductService\Services\StockCosting::class)->reverseSource((int) $receipt->created_by, 'goods_receipt', (int) $receipt->id, now()->toDateString(), 'Receipt cancelled');
        foreach ($receipt->items as $item) {
            if ((float) $item->valued_quantity > 0) {
                $change = $receipt->type === 'return' ? (float) $item->valued_quantity : -(float) $item->valued_quantity;
                $this->moveStock((int) $receipt->warehouse_id, (int) $item->product_id, $change);
                $this->history($receipt, (int) $item->product_id, $change, (float) $item->unit_cost, $receipt->type === 'return' ? 'Return cancelled' : 'Receipt cancelled',
                    mb_substr($receipt->receipt_number.': '.$reason, 0, 500), now()->toDateString());
            }
        }
        if ($receipt->journal_entry_id) {
            // Old C2 receipt: its Dr Inventory / Cr GRNI journal is reversed as before.
            $journal = JournalEntry::findOrFail($receipt->journal_entry_id);
            $reversal = app(JournalReversal::class)->reverse($journal, [
                'reference_type' => 'goods_receipt_reversal',
                'reference_id' => $receipt->id,
                'description' => "Reversal of {$journal->journal_number} for {$receipt->receipt_number}: {$reason}",
            ]);
            app(JournalService::class)->updateAccountBalances($reversal);
            if ($reversal->status === 'reversed') {
                $journal->update(['status' => 'reversed']);
            }
        }
    }

    /** A receipt moves stock when goods receipts are on; a return moves stock exactly when its receipt did. */
    private function movesStock(GoodsReceipt $receipt): bool
    {
        if ($receipt->type === 'return') {
            return (bool) GoodsReceipt::whereKey($receipt->return_of_id)->value('stock_moved');
        }

        return self::enabled((int) $receipt->created_by);
    }

    /**
     * Per line: the quantity to value and its cost. A receipt values only what no posted bill has stocked
     * already; a return takes back only what its receipt line valued and is not returned yet.
     */
    private function valuation(GoodsReceipt $receipt): array
    {
        $receipt->loadMissing('items');
        $order = PurchaseOrder::findOrFail($receipt->purchase_order_id);
        $rate = (float) ($order->exchange_rate ?: 1);
        $stockItems = DB::table('product_service_items')->whereIn('id', $receipt->items->pluck('product_id')->filter()->all())
            ->where('type', 'product')->pluck('id')->flip();
        $lines = [];

        if ($receipt->type === 'receipt') {
            $orderItemIds = $receipt->items->pluck('purchase_order_item_id')->all();
            $ordered = DB::table('purchase_order_items')->whereIn('id', $orderItemIds)->pluck('quantity', 'id');
            $valued = $this->valuedReceived($orderItemIds);
            $direct = $this->billedDirect($orderItemIds);
            foreach ($receipt->items as $item) {
                $quantity = 0.0;
                if ($item->product_id && $stockItems->has($item->product_id)) {
                    $room = (float) ($ordered[$item->purchase_order_item_id] ?? 0) - ($valued[$item->purchase_order_item_id] ?? 0) - ($direct[$item->purchase_order_item_id] ?? 0);
                    $quantity = round(max(0, min((float) $item->quantity, $room)), 4);
                }
                $unitCost = round((float) $item->unit_price * $rate, 6);
                $lines[] = ['item' => $item, 'quantity' => $quantity, 'unit_cost' => $unitCost, 'value' => round($quantity * $unitCost, 2)];
            }
        } else {
            foreach ($receipt->items as $item) {
                $source = DB::table('goods_receipt_items')->where('id', $item->return_of_item_id)->first();
                $returned = (float) DB::table('goods_receipt_items as gri')->join('goods_receipts as gr', 'gr.id', '=', 'gri.goods_receipt_id')
                    ->where('gri.return_of_item_id', $item->return_of_item_id)->where('gr.status', 'received')->where('gr.id', '!=', $receipt->id)
                    ->sum('gri.valued_quantity');
                $quantity = round(max(0, min((float) $item->quantity, (float) $source->valued_quantity - $returned)), 4);
                $lines[] = ['item' => $item, 'quantity' => $quantity, 'unit_cost' => (float) $source->unit_cost, 'value' => round($quantity * (float) $source->unit_cost, 2)];
            }
        }

        return [$lines, $rate];
    }

    // ---------------------------------------------------------------- bills

    /**
     * The receipt quantity each line of a bill being posted takes, saved once: a second call (the stock listener
     * asks after posting) returns the same rows. Empty when goods receipts are off or the bill has no order lines.
     */
    public function billMatches(PurchaseInvoice $bill): Collection
    {
        $existing = DB::table('goods_receipt_bill_matches')->where('purchase_invoice_id', $bill->id)->where('status', 'active')->get();
        if ($existing->isNotEmpty() || !self::enabled((int) $bill->created_by)) {
            return $existing;
        }

        return collect($this->computeMatches($bill, true));
    }

    /** What posting this draft bill would match, without saving. */
    public function previewBill(PurchaseInvoice $bill): array
    {
        if (!self::enabled((int) $bill->created_by)) {
            return [];
        }

        return $this->computeMatches($bill, false);
    }

    /** For the bill page: the received quantity each line uses (a preview while the bill is a draft), or null when there is none. */
    public function billSummary(PurchaseInvoice $bill): ?array
    {
        $draft = $bill->status === 'draft';
        $rows = $draft ? collect($this->previewBill($bill))
            : DB::table('goods_receipt_bill_matches')->where('purchase_invoice_id', $bill->id)->where('status', 'active')->get();
        if ($rows->isEmpty()) {
            return null;
        }
        // A product line keeps its name on the product, a typed line on the bill line.
        $names = DB::table('purchase_invoice_items as i')->leftJoin('product_service_items as p', 'p.id', '=', 'i.product_id')
            ->whereIn('i.id', $rows->pluck('purchase_invoice_item_id')->all())->selectRaw('i.id, COALESCE(NULLIF(i.item_name, \'\'), p.name) as name')->pluck('name', 'id');
        $receipts = DB::table('goods_receipt_items as gri')->join('goods_receipts as gr', 'gr.id', '=', 'gri.goods_receipt_id')
            ->whereIn('gri.id', $rows->pluck('goods_receipt_item_id')->filter()->all())->pluck('gr.receipt_number', 'gri.id');

        return ['preview' => $draft, 'rows' => $rows->map(fn ($row) => [
            'item' => $names[$row->purchase_invoice_item_id] ?? '', 'quantity' => (float) $row->quantity,
            'receipt' => $row->goods_receipt_item_id ? ($receipts[$row->goods_receipt_item_id] ?? '') : '',
        ])->values()->all()];
    }

    /**
     * Matches each linked bill line to received, not yet billed receipt lines of its order line in the bill's
     * warehouse, oldest receipt first (receipt date, then line id). Quantity only: the bill journal is the
     * normal one. Goods received into another warehouse cannot be billed from this one.
     */
    private function computeMatches(PurchaseInvoice $bill, bool $save): array
    {
        $links = DB::table('purchase_order_invoice_items')->where('purchase_invoice_id', $bill->id)->whereNotNull('purchase_invoice_item_id')->orderBy('id')->get();
        if ($links->isEmpty()) {
            return [];
        }
        $orderItemIds = $links->pluck('purchase_order_item_id')->unique()->values()->all();
        if ($save) {
            DB::table('purchase_order_items')->whereIn('id', $orderItemIds)->orderBy('id')->lockForUpdate()->get();
        }
        $receiptLines = $this->receiptLines($orderItemIds);
        $open = $this->openByReceiptItem($orderItemIds, $receiptLines);
        $items = DB::table('purchase_invoice_items')->whereIn('id', $links->pluck('purchase_invoice_item_id')->all())->get()->keyBy('id');
        $rows = [];

        foreach ($links as $link) {
            $item = $items->get($link->purchase_invoice_item_id);
            if (!$item) {
                continue;
            }
            $wanted = round(min((float) $link->quantity, (float) $item->quantity), 4);
            $lines = $receiptLines->where('purchase_order_item_id', $link->purchase_order_item_id);
            $here = $lines->where('warehouse_id', $bill->warehouse_id);
            $openHere = $here->sum(fn ($line) => $open[$line->id] ?? 0);
            $openElsewhere = $lines->where('warehouse_id', '!=', $bill->warehouse_id)->sum(fn ($line) => $open[$line->id] ?? 0);
            if ($save && $openElsewhere > 0.00001 && $openHere + 0.00001 < $wanted) {
                throw ValidationException::withMessages(['warehouse_id' => __(':item was received into another warehouse. Bill it from that warehouse.', ['item' => $item->item_name ?: $item->product_id])]);
            }
            foreach ($here as $line) {
                $take = round(min($wanted, $open[$line->id] ?? 0), 4);
                if ($take <= 0) {
                    continue;
                }
                $rows[] = [
                    'purchase_invoice_id' => $bill->id, 'purchase_invoice_item_id' => $item->id, 'purchase_order_item_id' => $link->purchase_order_item_id,
                    'goods_receipt_item_id' => $line->id, 'quantity' => $take, 'grni_amount' => null, 'bill_amount' => null, 'variance_amount' => null,
                    'status' => 'active', 'created_by' => $bill->created_by, 'created_at' => now(), 'updated_at' => now(),
                ];
                $open[$line->id] = round($open[$line->id] - $take, 4);
                $wanted = round($wanted - $take, 4);
                if ($wanted <= 0) {
                    break;
                }
            }
        }
        if ($save && $rows !== []) {
            DB::table('goods_receipt_bill_matches')->insert($rows);
        }

        return array_map(fn ($row) => (object) $row, $rows);
    }

    /** Bill line id => quantity matched to receipts (the stock of that part came in on the receipt). */
    public function matchedQuantities(int $billId): array
    {
        return DB::table('goods_receipt_bill_matches')->where('purchase_invoice_id', $billId)->where('status', 'active')
            ->groupBy('purchase_invoice_item_id')->selectRaw('purchase_invoice_item_id as id, SUM(quantity) as qty')
            ->pluck('qty', 'id')->map(fn ($v) => (float) $v)->all();
    }

    /** The bill goes back to draft or is cancelled: the receipt quantity it used is open again. */
    public function releaseBill(int $billId): void
    {
        DB::table('goods_receipt_bill_matches')->where('purchase_invoice_id', $billId)->where('status', 'active')
            ->update(['status' => 'reversed', 'updated_at' => now()]);
    }

    // ---------------------------------------------------------------- balances

    /** Received receipt lines (stock moved) of these order lines, oldest first, with what is left after their returns. */
    private function receiptLines(array $orderItemIds): Collection
    {
        if ($orderItemIds === []) {
            return collect();
        }
        $returned = DB::table('goods_receipt_items as ri')->join('goods_receipts as r', 'r.id', '=', 'ri.goods_receipt_id')
            ->where('r.type', 'return')->where('r.status', 'received')->where('r.stock_moved', true)->whereIn('ri.purchase_order_item_id', $orderItemIds)
            ->groupBy('ri.return_of_item_id')->selectRaw('ri.return_of_item_id as id, SUM(ri.valued_quantity) as qty')->pluck('qty', 'id');

        return DB::table('goods_receipt_items as gri')->join('goods_receipts as gr', 'gr.id', '=', 'gri.goods_receipt_id')
            ->where('gr.type', 'receipt')->where('gr.status', 'received')->where('gr.stock_moved', true)->whereIn('gri.purchase_order_item_id', $orderItemIds)
            ->orderBy('gr.receipt_date')->orderBy('gri.id')
            ->get(['gri.id', 'gri.purchase_order_item_id', 'gri.valued_quantity', 'gri.unit_cost', 'gr.warehouse_id', 'gr.receipt_date'])
            ->each(fn ($line) => $line->net = round((float) $line->valued_quantity - (float) ($returned[$line->id] ?? 0), 4));
    }

    /**
     * Receipt line id => received quantity not yet billed. Matches with a receipt line use that line; old C2
     * matches without one use the oldest lines of their order line first.
     */
    public function openByReceiptItem(array $orderItemIds, ?Collection $lines = null): array
    {
        $lines ??= $this->receiptLines($orderItemIds);
        if ($lines->isEmpty()) {
            return [];
        }
        $matched = DB::table('goods_receipt_bill_matches')->where('status', 'active')->whereIn('purchase_order_item_id', $orderItemIds)
            ->get(['purchase_order_item_id', 'goods_receipt_item_id', 'quantity']);
        $byLine = $matched->whereNotNull('goods_receipt_item_id')->groupBy('goods_receipt_item_id')->map(fn ($rows) => (float) $rows->sum('quantity'));
        $unassigned = $matched->whereNull('goods_receipt_item_id')->groupBy('purchase_order_item_id')->map(fn ($rows) => (float) $rows->sum('quantity'))->all();
        $open = [];
        foreach ($lines as $line) {
            $left = max(0, $line->net - ($byLine[$line->id] ?? 0));
            $old = min($left, $unassigned[$line->purchase_order_item_id] ?? 0);
            $unassigned[$line->purchase_order_item_id] = ($unassigned[$line->purchase_order_item_id] ?? 0) - $old;
            $open[$line->id] = round($left - $old, 4);
        }

        return $open;
    }

    /** Order line id => ['quantity','value'] received and not yet billed, at the receipt cost (order price x order rate). */
    public function openByLine(array $orderItemIds): array
    {
        $lines = $this->receiptLines($orderItemIds);
        $open = $this->openByReceiptItem($orderItemIds, $lines);
        $result = array_fill_keys($orderItemIds, ['quantity' => 0.0, 'value' => 0.0]);
        foreach ($lines as $line) {
            $quantity = $open[$line->id] ?? 0;
            $result[$line->purchase_order_item_id]['quantity'] = round($result[$line->purchase_order_item_id]['quantity'] + $quantity, 4);
            $result[$line->purchase_order_item_id]['value'] = round($result[$line->purchase_order_item_id]['value'] + $quantity * (float) $line->unit_cost, 2);
        }

        return $result;
    }

    /** Received quantity (stock moved) net of returns, per order line (reports). */
    public function receivedByLine(array $orderItemIds): array
    {
        return $this->valuedReceived($orderItemIds);
    }

    /** Received quantity (stock moved) net of returns, per order line. */
    private function valuedReceived(array $orderItemIds): array
    {
        return $this->receiptLines($orderItemIds)->groupBy('purchase_order_item_id')->map(fn ($rows) => (float) $rows->sum('net'))->all();
    }

    /** Quantity that posted bills stocked themselves (billed on the order line without a matching receipt). */
    private function billedDirect(array $orderItemIds): array
    {
        $billed = DB::table('purchase_order_invoice_items as l')->join('purchase_invoices as b', 'b.id', '=', 'l.purchase_invoice_id')
            ->whereIn('b.status', self::POSTED_BILL)->whereIn('l.purchase_order_item_id', $orderItemIds)
            ->groupBy('l.purchase_order_item_id')->selectRaw('l.purchase_order_item_id as id, SUM(l.quantity) as qty')
            ->pluck('qty', 'id')->map(fn ($v) => (float) $v)->all();
        $matched = DB::table('goods_receipt_bill_matches')->where('status', 'active')->whereIn('purchase_order_item_id', $orderItemIds)
            ->groupBy('purchase_order_item_id')->selectRaw('purchase_order_item_id as id, SUM(quantity) as qty')
            ->pluck('qty', 'id')->map(fn ($v) => (float) $v)->all();
        $direct = [];
        foreach ($orderItemIds as $id) {
            $direct[$id] = max(0, ($billed[$id] ?? 0) - ($matched[$id] ?? 0));
        }

        return $direct;
    }

    // ---------------------------------------------------------------- helpers

    /**
     * Stage C5: the Stock Movements history row of a stock change made by a receipt or return. It is
     * history only: the stock was already changed by moveStock() in the same transaction.
     */
    private function history(GoodsReceipt $receipt, int $productId, float $quantity, float $unitCost, string $reason, string $notes, $date): void
    {
        StockMovement::create([
            'product_id' => $productId,
            'warehouse_id' => $receipt->warehouse_id,
            'quantity' => round($quantity, 4),
            'unit_cost' => round($unitCost, 6),
            'total_cost' => round(abs($quantity) * $unitCost, 4),
            'movement_type' => $receipt->type === 'return' ? 'goods_return' : 'goods_receipt',
            'reason' => $reason,
            'notes' => $notes,
            'reference_type' => 'goods_receipt',
            'reference_id' => $receipt->id,
            'movement_date' => $date,
            'creator_id' => Auth::id(),
            'created_by' => $receipt->created_by,
        ]);
    }

    private function moveStock(int $warehouseId, int $productId, float $quantity): void
    {
        $stock = WarehouseStock::where('warehouse_id', $warehouseId)->where('product_id', $productId)->lockForUpdate()->first();
        if ($quantity < 0 && (!$stock || (float) $stock->quantity + $quantity < -0.00001)) {
            throw ValidationException::withMessages(['stock' => __('Not enough stock in the warehouse to take these goods out.')]);
        }
        if ($stock) {
            $stock->increment('quantity', $quantity);
        } else {
            WarehouseStock::create(['warehouse_id' => $warehouseId, 'product_id' => $productId, 'quantity' => $quantity]);
        }
    }

    private function row(ChartOfAccount $account, string $description, float $debit, float $credit): array
    {
        return ['account_id' => $account->id, 'account' => $account->account_code.' - '.$account->account_name, 'description' => $description,
            'debit' => round($debit, 2), 'credit' => round($credit, 2)];
    }

    private function journalLines(?JournalEntry $journal): array
    {
        if (!$journal) {
            return ['lines' => [], 'note' => null];
        }

        return ['journal_number' => $journal->journal_number, 'status' => $journal->status, 'note' => null, 'lines' => $journal->items->map(fn ($item) => [
            'account' => $item->account?->account_code.' - '.$item->account?->account_name, 'description' => $item->description,
            'debit' => (float) $item->debit_amount, 'credit' => (float) $item->credit_amount,
        ])->all()];
    }

    private function qty(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }
}
