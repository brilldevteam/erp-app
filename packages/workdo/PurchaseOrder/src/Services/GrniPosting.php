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
 * Shakir Part C, stage C2: goods received not invoiced (GRNI). PROVISIONAL policy, off unless the company
 * switches it on; it must be validated by Shakir/accounts before any live company uses it.
 *
 * - Receiving stock items: stock goes up and Dr Inventory / Cr GRNI at the order price x order rate.
 * - Returning them before the bill: stock goes down and Dr GRNI / Cr Inventory at the receipt's cost.
 * - Posting a bill line linked to the order line: the received and not yet billed part clears GRNI
 *   (Dr GRNI at the receipt cost) instead of debiting Inventory, and adds no stock; the difference between
 *   the bill amount and the receipt cost (price, discount or rate) goes to the price variance account.
 *   Any part of the bill line not received yet posts and adds stock exactly as before.
 * - Goods a bill already stocked before they were received are not valued again by a later receipt.
 * - Services and free-text lines are never valued here; their bill posts as before.
 * Stock and journal change in the caller's transaction: if one fails, neither stays.
 */
class GrniPosting
{
    public const POSTING = 'goods_receipts_posting';
    public const GRNI_ACCOUNT = 'grni_account_id';
    public const INVENTORY_ACCOUNT = 'grni_inventory_account_id';
    public const VARIANCE_ACCOUNT = 'grni_price_variance_account_id';

    /** Bill statuses that count as posted. */
    private const POSTED_BILL = ['posted', 'partially_paid', 'paid', 'overdue'];

    public static function enabled(?int $companyId = null): bool
    {
        $companyId ??= creatorId();

        return GoodsReceiptPolicy::enabled($companyId) && ProvisionalFeatures::on(self::POSTING, $companyId);
    }

    /** The account a bill debits for a stock line without its own account (JournalService uses code 1200). */
    public static function billInventoryAccountId(int $companyId): ?int
    {
        $id = ChartOfAccount::where('created_by', $companyId)->where('account_code', '1200')->value('id');

        return $id ? (int) $id : null;
    }

    /** True when GRNI receipts debit a different inventory account than bills do: inventory is then split. */
    public static function inventoryDiffers(int $companyId): bool
    {
        $chosen = (int) company_setting(self::INVENTORY_ACCOUNT, $companyId);
        $bills = self::billInventoryAccountId($companyId);

        return $chosen > 0 && $bills !== null && $chosen !== $bills;
    }

    /** The three configured accounts of the company, or a clear message naming what is missing. */
    public function accounts(int $companyId): array
    {
        $accounts = [];
        foreach ([self::GRNI_ACCOUNT => 'GRNI account', self::INVENTORY_ACCOUNT => 'Inventory account', self::VARIANCE_ACCOUNT => 'Price variance account'] as $key => $label) {
            $account = ChartOfAccount::where('created_by', $companyId)->whereKey(company_setting($key, $companyId))->first();
            if (!$account) {
                throw ValidationException::withMessages(['accounts' => __(':account must be set in Goods receipt settings before receipts can post.', ['account' => __($label)])]);
            }
            $accounts[$key] = $account;
        }

        return $accounts;
    }

    // ---------------------------------------------------------------- receipts

    /** What receiving or returning this draft would post, without changing anything. */
    public function previewReceipt(GoodsReceipt $receipt): array
    {
        if ($receipt->posting_mode === 'posted' && $receipt->journal_entry_id) {
            return $this->journalLines(JournalEntry::with('items.account')->find($receipt->journal_entry_id));
        }
        if (!$this->posts($receipt)) {
            return ['lines' => [], 'note' => $receipt->type === 'return'
                ? __('Its goods receipt recorded quantities only, so this return posts nothing.')
                : __('Receipts record quantities only: GRNI posting is off for this company.')];
        }
        try {
            $accounts = $this->accounts((int) $receipt->created_by);
        } catch (ValidationException $e) {
            return ['lines' => [], 'note' => collect($e->errors())->flatten()->first()];
        }
        [$lines] = $this->valuation($receipt);

        return ['lines' => $this->entryLines($receipt, $lines, $accounts), 'note' => null, 'preview' => true];
    }

    /** Called inside receive(), under the same locks and transaction. */
    public function postReceipt(GoodsReceipt $receipt): void
    {
        if (!$this->posts($receipt)) {
            return;
        }
        $accounts = $this->accounts((int) $receipt->created_by);
        if (!$receipt->warehouse_id) {
            throw ValidationException::withMessages(['warehouse_id' => __('Choose the warehouse the goods went into: GRNI posting moves stock.')]);
        }
        [$lines, $rate] = $this->valuation($receipt);

        foreach ($lines as $line) {
            $line['item']->update(['valued_quantity' => $line['quantity'], 'unit_cost' => $line['unit_cost'], 'value' => $line['value']]);
            if ($line['quantity'] > 0) {
                $change = $receipt->type === 'return' ? -$line['quantity'] : $line['quantity'];
                $this->moveStock((int) $receipt->warehouse_id, (int) $line['item']->product_id, $change);
                $this->history($receipt, (int) $line['item']->product_id, $change, (float) $line['unit_cost'], $receipt->type === 'return' ? 'Goods return' : 'Goods receipt',
                    $receipt->receipt_number, $receipt->receipt_date);
            }
        }

        $entry = $this->entryLines($receipt, $lines, $accounts);
        $journalId = null;
        if ($entry !== []) {
            $total = round(array_sum(array_column($entry, 'debit')), 2);
            $journal = JournalEntry::create([
                'journal_date' => $receipt->receipt_date,
                'entry_type' => 'automatic',
                'reference_type' => 'goods_receipt',
                'reference_id' => $receipt->id,
                'description' => ($receipt->type === 'return' ? 'Goods return ' : 'Goods receipt ').$receipt->receipt_number,
                'total_debit' => $total,
                'total_credit' => $total,
                'currency_code' => company_setting('defaultCurrency', $receipt->created_by) ?: 'QAR',
                'base_currency_code' => company_setting('defaultCurrency', $receipt->created_by) ?: 'QAR',
                'exchange_rate' => 1,
                'foreign_amount' => $total,
                'base_amount' => $total,
                'status' => 'posted',
                'creator_id' => Auth::id(),
                'created_by' => $receipt->created_by,
            ]);
            foreach ($entry as $row) {
                JournalEntryItem::create([
                    'journal_entry_id' => $journal->id, 'account_id' => $row['account_id'], 'description' => $row['description'],
                    'debit_amount' => $row['debit'], 'credit_amount' => $row['credit'],
                    'creator_id' => Auth::id(), 'created_by' => $receipt->created_by,
                ]);
            }
            app(JournalService::class)->updateAccountBalances($journal);
            $journalId = $journal->id;
        }
        $receipt->update(['posting_mode' => 'posted', 'journal_entry_id' => $journalId]);
    }

    /** Called inside cancel(): takes the stock back out (or in, for a return) and reverses the journal. */
    public function reverseReceipt(GoodsReceipt $receipt, string $reason): void
    {
        if ($receipt->posting_mode !== 'posted') {
            return;
        }
        $receipt->load('items');
        if ($receipt->type === 'receipt') {
            $open = $this->openByLine($receipt->items->pluck('purchase_order_item_id')->all());
            foreach ($receipt->items as $item) {
                if ((float) $item->valued_quantity > ($open[$item->purchase_order_item_id]['quantity'] ?? 0) + 0.00001) {
                    throw ValidationException::withMessages(['status' => __(':item is already billed against this receipt. Cancel or revert the bill first.', ['item' => $item->item_name])]);
                }
            }
        }
        foreach ($receipt->items as $item) {
            if ((float) $item->valued_quantity > 0) {
                $change = $receipt->type === 'return' ? (float) $item->valued_quantity : -(float) $item->valued_quantity;
                $this->moveStock((int) $receipt->warehouse_id, (int) $item->product_id, $change);
                $this->history($receipt, (int) $item->product_id, $change, (float) $item->unit_cost, $receipt->type === 'return' ? 'Return cancelled' : 'Receipt cancelled',
                    mb_substr($receipt->receipt_number.': '.$reason, 0, 500), now()->toDateString());
            }
        }
        if ($receipt->journal_entry_id) {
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

    /** A receipt posts when GRNI posting is on; a return posts exactly when its receipt posted, whatever the switch says now. */
    private function posts(GoodsReceipt $receipt): bool
    {
        if ($receipt->type === 'return') {
            return GoodsReceipt::whereKey($receipt->return_of_id)->value('posting_mode') === 'posted';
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

    private function entryLines(GoodsReceipt $receipt, array $lines, array $accounts): array
    {
        $return = $receipt->type === 'return';
        $rows = [];
        $total = 0.0;
        foreach ($lines as $line) {
            if ($line['value'] <= 0) {
                continue;
            }
            $total += $line['value'];
            $rows[] = $this->row($accounts[self::INVENTORY_ACCOUNT], ($return ? 'Returned: ' : 'Received: ').$line['item']->item_name.' x '.$this->qty($line['quantity']),
                $return ? 0 : $line['value'], $return ? $line['value'] : 0);
        }
        if ($rows === []) {
            return [];
        }
        $total = round($total, 2);
        $rows[] = $this->row($accounts[self::GRNI_ACCOUNT], ($return ? 'GRNI released by ' : 'GRNI for ').$receipt->receipt_number, $return ? $total : 0, $return ? 0 : $total);

        return $return ? array_merge([array_pop($rows)], $rows) : $rows;
    }

    // ---------------------------------------------------------------- bills

    /**
     * The GRNI part of each line of a bill being posted, saved once: a second call (the stock listener and
     * the journal both ask) returns the same rows. Empty when posting is off or the bill has no order lines.
     */
    public function billMatches(PurchaseInvoice $bill): Collection
    {
        $existing = DB::table('goods_receipt_bill_matches')->where('purchase_invoice_id', $bill->id)->where('status', 'active')->get();
        if ($existing->isNotEmpty() || !self::enabled((int) $bill->created_by)) {
            return $existing;
        }

        return collect($this->computeMatches($bill, true));
    }

    /** What posting this draft bill would clear from GRNI, without saving. */
    public function previewBill(PurchaseInvoice $bill): array
    {
        if (!self::enabled((int) $bill->created_by)) {
            return [];
        }

        return $this->computeMatches($bill, false);
    }

    /** For the bill page: the GRNI part of each line (a preview while the bill is a draft), or null when there is none. */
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

        return ['preview' => $draft, 'rows' => $rows->map(fn ($row) => [
            'item' => $names[$row->purchase_invoice_item_id] ?? '', 'quantity' => (float) $row->quantity,
            'grni' => (float) $row->grni_amount, 'bill' => (float) $row->bill_amount, 'variance' => (float) $row->variance_amount,
        ])->values()->all()];
    }

    private function computeMatches(PurchaseInvoice $bill, bool $save): array
    {
        $links = DB::table('purchase_order_invoice_items')->where('purchase_invoice_id', $bill->id)->whereNotNull('purchase_invoice_item_id')->orderBy('id')->get();
        if ($links->isEmpty()) {
            return [];
        }
        if ($save) {
            DB::table('purchase_order_items')->whereIn('id', $links->pluck('purchase_order_item_id')->all())->orderBy('id')->lockForUpdate()->get();
        }
        $open = $this->openByLine($links->pluck('purchase_order_item_id')->unique()->all());
        $items = DB::table('purchase_invoice_items')->whereIn('id', $links->pluck('purchase_invoice_item_id')->all())->get()->keyBy('id');
        $rate = (float) ($bill->exchange_rate ?: 1);
        $rows = [];

        foreach ($links as $link) {
            $item = $items->get($link->purchase_invoice_item_id);
            $line = &$open[$link->purchase_order_item_id];
            if (!$item || !$line || $line['quantity'] <= 0.00001) {
                unset($line);
                continue;
            }
            $quantity = round(min((float) $link->quantity, (float) $item->quantity, $line['quantity']), 4);
            if ($quantity <= 0) {
                unset($line);
                continue;
            }
            $grni = abs($quantity - $line['quantity']) < 0.00001 ? round($line['value'], 2) : round($line['value'] / $line['quantity'] * $quantity, 2);
            $net = (float) $item->quantity * (float) $item->unit_price - (float) $item->discount_amount;
            $billAmount = round($net * $quantity / max((float) $item->quantity, 0.0001) * $rate, 2);
            $rows[] = [
                'purchase_invoice_id' => $bill->id, 'purchase_invoice_item_id' => $item->id, 'purchase_order_item_id' => $link->purchase_order_item_id,
                'quantity' => $quantity, 'grni_amount' => $grni, 'bill_amount' => $billAmount, 'variance_amount' => round($billAmount - $grni, 2),
                'status' => 'active', 'created_by' => $bill->created_by, 'created_at' => now(), 'updated_at' => now(),
            ];
            $line['quantity'] = round($line['quantity'] - $quantity, 4);
            $line['value'] = round($line['value'] - $grni, 2);
            unset($line);
        }
        if ($save && $rows !== []) {
            DB::table('goods_receipt_bill_matches')->insert($rows);
        }

        return array_map(fn ($row) => (object) $row, $rows);
    }

    /** Bill line id => quantity that cleared GRNI (the stock of that part came in on the receipt). */
    public function matchedQuantities(int $billId): array
    {
        return DB::table('goods_receipt_bill_matches')->where('purchase_invoice_id', $billId)->where('status', 'active')
            ->groupBy('purchase_invoice_item_id')->selectRaw('purchase_invoice_item_id as id, SUM(quantity) as qty')
            ->pluck('qty', 'id')->map(fn ($v) => (float) $v)->all();
    }

    /** The bill goes back to draft or is cancelled: its GRNI part is open again (its journal is reversed by the caller). */
    public function releaseBill(int $billId): void
    {
        DB::table('goods_receipt_bill_matches')->where('purchase_invoice_id', $billId)->where('status', 'active')
            ->update(['status' => 'reversed', 'updated_at' => now()]);
    }

    // ---------------------------------------------------------------- balances

    /** Order line id => ['quantity','value'] received and valued, not yet billed (the GRNI subledger). */
    public function openByLine(array $orderItemIds): array
    {
        $open = [];
        if ($orderItemIds === []) {
            return $open;
        }
        $received = DB::table('goods_receipt_items as gri')->join('goods_receipts as gr', 'gr.id', '=', 'gri.goods_receipt_id')
            ->where('gr.status', 'received')->where('gr.posting_mode', 'posted')->whereIn('gri.purchase_order_item_id', $orderItemIds)
            ->groupBy('gri.purchase_order_item_id')
            ->selectRaw("gri.purchase_order_item_id as id, SUM(CASE WHEN gr.type = 'return' THEN -gri.valued_quantity ELSE gri.valued_quantity END) as qty, SUM(CASE WHEN gr.type = 'return' THEN -gri.value ELSE gri.value END) as amount")
            ->get()->keyBy('id');
        $billed = DB::table('goods_receipt_bill_matches')->where('status', 'active')->whereIn('purchase_order_item_id', $orderItemIds)
            ->groupBy('purchase_order_item_id')->selectRaw('purchase_order_item_id as id, SUM(quantity) as qty, SUM(grni_amount) as amount')
            ->get()->keyBy('id');
        foreach ($orderItemIds as $id) {
            $open[$id] = [
                'quantity' => round((float) ($received[$id]->qty ?? 0) - (float) ($billed[$id]->qty ?? 0), 4),
                'value' => round((float) ($received[$id]->amount ?? 0) - (float) ($billed[$id]->amount ?? 0), 2),
            ];
        }

        return $open;
    }

    /** Valued quantity received net of valued returns. */
    private function valuedReceived(array $orderItemIds): array
    {
        return DB::table('goods_receipt_items as gri')->join('goods_receipts as gr', 'gr.id', '=', 'gri.goods_receipt_id')
            ->where('gr.status', 'received')->where('gr.posting_mode', 'posted')->whereIn('gri.purchase_order_item_id', $orderItemIds)
            ->groupBy('gri.purchase_order_item_id')
            ->selectRaw("gri.purchase_order_item_id as id, SUM(CASE WHEN gr.type = 'return' THEN -gri.valued_quantity ELSE gri.valued_quantity END) as qty")
            ->pluck('qty', 'id')->map(fn ($v) => (float) $v)->all();
    }

    /** Quantity that posted bills stocked themselves (billed on the order line without clearing GRNI). */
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
