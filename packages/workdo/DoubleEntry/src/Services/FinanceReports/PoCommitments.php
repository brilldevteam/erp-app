<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Workdo\Account\Services\CurrencyConversionService;

/**
 * Finance phase 2, Planning B1b stage 4 (Shakir #53): outstanding purchase order commitments.
 *
 * Rules (docs/plans/finance-phase-2-planning-plan.md section 8, reviewed by Codex):
 * - Approved or issued, not deleted POs of the company only.
 * - Net line value = subtotal (gross) - line discount: before document discount, shipping, adjustment and tax.
 * - Posted billed quantity counts PO-to-bill links of bills that are posted, partial, paid or overdue only.
 *   A draft bill does not release the commitment; a receipt does not either.
 * - Outstanding = max(0, ordered - posted billed) / ordered x net line value. Over-billed lines are 0 and flagged.
 * - Month = expected delivery date, else order date. Base amount = line value x the PO's saved rate.
 *   A missing or non-positive rate makes the amount unknown (null), never 0. Rate 1 on a foreign currency is
 *   counted but flagged for review. A later bill's rate is never used.
 * - The PO line has no purchase account: stock products map provisionally to 1200, everything else has no account.
 */
class PoCommitments
{
    public const BILLED_STATUSES = ['posted', 'partial', 'paid', 'overdue'];
    public const ORDER_STATUSES = ['approved', 'issued'];

    /** @return Collection<int,array> one entry per PO line with an outstanding or flagged commitment in the period */
    public function lines(string $from, string $to): Collection
    {
        if (!Schema::hasTable('purchase_orders') || !Schema::hasTable('purchase_order_items')) {
            return collect();
        }
        $company = creatorId();
        $base = app(CurrencyConversionService::class)->baseCurrency($company);

        $billed = DB::table('purchase_order_invoice_items as link')
            ->join('purchase_invoices as bill', 'bill.id', '=', 'link.purchase_invoice_id')
            ->where('bill.created_by', $company)
            ->whereIn('bill.status', self::BILLED_STATUSES)
            ->groupBy('link.purchase_order_item_id')
            ->selectRaw('link.purchase_order_item_id, SUM(link.quantity) as billed');

        $rows = DB::table('purchase_order_items as item')
            ->join('purchase_orders as po', 'po.id', '=', 'item.purchase_order_id')
            ->leftJoin('product_service_items as product', 'product.id', '=', 'item.product_id')
            ->leftJoinSub($billed, 'billed', 'billed.purchase_order_item_id', '=', 'item.id')
            ->where('po.created_by', $company)
            ->whereNull('po.deleted_at')
            ->whereIn('po.order_status', self::ORDER_STATUSES)
            ->whereRaw('COALESCE(po.expected_delivery_date, po.order_date) BETWEEN ? AND ?', [$from, $to])
            ->orderByRaw('COALESCE(po.expected_delivery_date, po.order_date)')->orderBy('po.id')->orderBy('item.line_order')
            ->get(['po.id as po_id', 'po.purchase_order_number', 'po.vendor_id', 'po.order_date', 'po.expected_delivery_date',
                'po.currency_code', 'po.exchange_rate', 'item.id as item_id', 'item.item_name', 'item.quantity', 'item.subtotal',
                'item.discount_amount', 'product.type as product_type', 'billed.billed']);

        return $rows->map(function ($row) use ($base) {
            $ordered = round((float) $row->quantity, 4);
            $posted = round((float) ($row->billed ?? 0), 4);
            $net = round((float) $row->subtotal - (float) $row->discount_amount, 2);
            $outstandingQty = max(0.0, round($ordered - $posted, 4));
            $outstanding = $ordered > 0 ? round($net * $outstandingQty / $ordered, 2) : 0.0;
            $currency = $row->currency_code ?: $base;
            $rate = (float) $row->exchange_rate;
            $foreign = strtoupper($currency) !== strtoupper($base);
            $flags = [];
            if ($posted > $ordered + 0.0001) {
                $flags[] = __('Billed more than ordered');
            }
            $amount = $outstanding;
            if ($foreign) {
                if ($rate <= 0) {
                    $amount = null;
                    $flags[] = __('Exchange rate missing');
                } else {
                    $amount = round($outstanding * $rate, 2);
                    if (abs($rate - 1) < 0.0000001) {
                        $flags[] = __('Rate 1 on a foreign currency, needs review');
                    }
                }
            }

            return [
                'po_id' => (int) $row->po_id,
                'number' => $row->purchase_order_number,
                'vendor_id' => $row->vendor_id ? (int) $row->vendor_id : null,
                'date' => substr((string) ($row->expected_delivery_date ?: $row->order_date), 0, 10),
                'item' => (string) $row->item_name,
                'account' => $row->product_type === 'product' ? 'stock' : 'none',
                'ordered' => $ordered,
                'posted_billed' => $posted,
                'outstanding_qty' => $outstandingQty,
                'currency' => $currency,
                'rate' => $foreign ? $rate : 1.0,
                'amount' => $amount,
                'flags' => $flags,
            ];
        })->filter(fn ($line) => $line['outstanding_qty'] > 0 || $line['flags'])->values();
    }

    /**
     * Totals for the report.
     *
     * @return array{stock:float,none:float,unknown:int,flags:int,header:?float,lines:Collection}
     */
    public function totals(string $from, string $to): array
    {
        $lines = $this->lines($from, $to);
        $known = $lines->whereNotNull('amount');

        return [
            'stock' => round((float) $known->where('account', 'stock')->sum('amount'), 2),
            'none' => round((float) $known->where('account', 'none')->sum('amount'), 2),
            'unknown' => $lines->whereNull('amount')->count(),
            // Lines of unknown value are counted on their own, not again as flagged.
            'flags' => $lines->filter(fn ($line) => $line['flags'] && $line['amount'] !== null)->count(),
            'header' => $this->headerAmounts($lines->pluck('po_id')->unique()->all()),
            'lines' => $lines,
        ];
    }

    /** Document discount, shipping and adjustment of the committed POs, in base currency; not part of the commitment. */
    private function headerAmounts(array $poIds): ?float
    {
        if (!$poIds) {
            return 0.0;
        }
        $base = app(CurrencyConversionService::class)->baseCurrency(creatorId());
        $total = 0.0;
        foreach (DB::table('purchase_orders')->whereIn('id', $poIds)->get(['currency_code', 'exchange_rate', 'shipping_amount', 'adjustment_amount', 'document_discount_amount']) as $po) {
            $amount = (float) $po->shipping_amount + (float) $po->adjustment_amount - (float) $po->document_discount_amount;
            if (abs($amount) < 0.005) {
                continue;
            }
            $foreign = strtoupper($po->currency_code ?: $base) !== strtoupper($base);
            if ($foreign && (float) $po->exchange_rate <= 0) {
                return null;
            }
            $total += $foreign ? $amount * (float) $po->exchange_rate : $amount;
        }

        return round($total, 2);
    }

    /** Posted, not cancelled bills in the period with no PO line link; and those of them that name a PO in their reference. */
    public function unlinkedBills(string $from, string $to): array
    {
        $company = creatorId();
        $query = DB::table('purchase_invoices as bill')
            ->where('bill.created_by', $company)
            ->whereIn('bill.status', self::BILLED_STATUSES)
            ->whereBetween('bill.invoice_date', [$from, $to])
            ->whereNotExists(fn ($q) => $q->from('purchase_order_invoice_items as link')->whereColumn('link.purchase_invoice_id', 'bill.id'))
            // A cancelled bill keeps its status and loses its PO links; it is not an unmatched bill.
            ->whereNotExists(fn ($q) => $q->from('invoice_status_histories as h')->whereColumn('h.document_id', 'bill.id')
                ->where('h.document_type', 'purchase_invoice')->where('h.action', 'cancelled'));
        $withReference = Schema::hasColumn('purchase_invoices', 'purchase_order_reference')
            ? (clone $query)->whereNotNull('bill.purchase_order_reference')->where('bill.purchase_order_reference', '!=', '')->count()
            : 0;

        return ['count' => $query->count(), 'with_reference' => $withReference];
    }
}
