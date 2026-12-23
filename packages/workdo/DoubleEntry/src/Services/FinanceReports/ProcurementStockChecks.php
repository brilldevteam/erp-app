<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Read-only checks from Shakir's list that need no accounting rule (Part C, safe part):
 * - PO vs Bill differences: a TWO-WAY check (purchase order against bill). The ERP has no goods receipt,
 *   so this is not a three-way match. Every difference is listed; no tolerance is applied.
 * - Stock count variance: the manual stock adjustments with the value saved on each movement.
 *   Adjustments post no journal today; no valuation rule is applied here.
 * Nothing here posts, changes or values anything new.
 */
class ProcurementStockChecks
{
    public function __construct(private PartyNames $parties, private SourceDocuments $sources)
    {
    }

    /** Bill lines made from a purchase order whose quantity or unit price differs from the order. */
    public function poBillTwoWay(array $filters): array
    {
        $company = creatorId();

        // Every bill line linked to an order line, bills of the period only, drafts included (shown by status).
        // A cancelled bill frees its order lines (InvoiceCancellationService), so its links are already gone.
        $lines = DB::table('purchase_order_invoice_items as link')
            ->join('purchase_order_items as poi', 'poi.id', '=', 'link.purchase_order_item_id')
            ->join('purchase_orders as po', 'po.id', '=', 'poi.purchase_order_id')
            ->join('purchase_invoices as pi', 'pi.id', '=', 'link.purchase_invoice_id')
            ->leftJoin('purchase_invoice_items as pii', 'pii.id', '=', 'link.purchase_invoice_item_id')
            ->where('po.created_by', $company)
            ->where('pi.created_by', $company)
            ->whereBetween('pi.invoice_date', [$filters['from_date'], $filters['to_date']])
            ->orderBy('pi.invoice_date')->orderBy('pi.id')->orderBy('link.id')
            ->get([
                'link.purchase_order_item_id', 'link.quantity as billed_quantity',
                'poi.quantity as ordered_quantity', 'poi.unit_price as order_price', 'poi.item_name as order_item',
                'po.id as po_id', 'po.purchase_order_number', 'po.vendor_id', 'po.currency_code as order_currency',
                'pi.id as bill_id', 'pi.invoice_number', 'pi.invoice_date', 'pi.status as bill_status', 'pi.currency_code as bill_currency',
                'pii.unit_price as bill_price', 'pii.item_name as bill_item',
            ]);

        // Quantity billed so far on each order line, over all bills (not only the period), as the order sees it.
        $billedSoFar = DB::table('purchase_order_invoice_items as link')
            ->join('purchase_invoices as pi', 'pi.id', '=', 'link.purchase_invoice_id')
            ->where('pi.created_by', $company)
            ->whereIn('link.purchase_order_item_id', $lines->pluck('purchase_order_item_id')->unique()->all())
            ->groupBy('link.purchase_order_item_id')
            ->selectRaw('link.purchase_order_item_id, SUM(link.quantity) as billed')
            ->pluck('billed', 'purchase_order_item_id');

        $names = $this->parties->vendors($lines->pluck('vendor_id')->all());
        $rows = [];
        $count = ['lines' => 0, 'quantity' => 0, 'price' => 0, 'currency' => 0];
        $priceValue = 0.0;

        foreach ($lines as $line) {
            $count['lines']++;
            $ordered = round((float) $line->ordered_quantity, 4);
            $billed = round((float) ($billedSoFar[$line->purchase_order_item_id] ?? 0), 4);
            $issues = [];

            $overBilled = $billed - $ordered > 0.00005;
            if ($overBilled) {
                $issues[] = __('Billed more than ordered');
                $count['quantity']++;
            }

            $sameCurrency = strtoupper((string) $line->order_currency) === strtoupper((string) $line->bill_currency)
                || !$line->order_currency || !$line->bill_currency;
            $priceGap = null;
            if (!$sameCurrency) {
                $issues[] = __('Currency differs from the order, price not compared');
                $count['currency']++;
            } elseif ($line->bill_price !== null) {
                $priceGap = round((float) $line->bill_price - (float) $line->order_price, 4);
                if (abs($priceGap) >= 0.005) {
                    $issues[] = $priceGap > 0 ? __('Bill price higher than order') : __('Bill price lower than order');
                    $count['price']++;
                    $priceValue += $priceGap * (float) $line->billed_quantity;
                } else {
                    $priceGap = null;
                }
            }

            if (!$issues) {
                continue;
            }

            $rows[] = [
                'po' => $line->purchase_order_number,
                'bill' => $line->invoice_number,
                'date' => substr((string) $line->invoice_date, 0, 10),
                'status' => ucwords((string) $line->bill_status),
                'vendor' => $names[$line->vendor_id] ?? '',
                'item' => $line->bill_item ?: $line->order_item,
                'ordered' => $ordered,
                'billed' => $billed,
                'over' => $overBilled ? round($billed - $ordered, 4) : null,
                'order_price' => round((float) $line->order_price, 4),
                'bill_price' => $line->bill_price !== null ? round((float) $line->bill_price, 4) : null,
                'price_gap' => $priceGap,
                'issue' => implode('; ', $issues),
                '_link' => array_filter([
                    'po' => $this->sources->url('purchase_order', (int) $line->po_id),
                    'bill' => $this->sources->url('purchase_invoice', (int) $line->bill_id),
                ]),
            ];
        }

        // Data gaps: bills that name an order but have no line linked to it, so they cannot be checked.
        $unlinked = DB::table('purchase_invoices as pi')
            ->where('pi.created_by', $company)
            ->whereBetween('pi.invoice_date', [$filters['from_date'], $filters['to_date']])
            ->whereNotNull('pi.purchase_order_reference')->where('pi.purchase_order_reference', '!=', '')
            ->whereNotExists(fn ($q) => $q->from('purchase_order_invoice_items as link')->whereColumn('link.purchase_invoice_id', 'pi.id'))
            ->count();
        $billsInPeriod = DB::table('purchase_invoices')
            ->where('created_by', $company)
            ->whereBetween('invoice_date', [$filters['from_date'], $filters['to_date']])
            ->count();
        $checkedBills = $lines->pluck('bill_id')->unique()->count();

        // Say plainly which of the three results this is, in the summary and as a row, so screen, PDF and Excel agree.
        if ($count['lines'] === 0) {
            $result = __('Nothing to check: no bill line of the period is linked to a purchase order');
        } elseif (!$rows) {
            $result = __('Checked :count linked line(s): no differences found', ['count' => $count['lines']]);
        } else {
            $result = __('Checked :count linked line(s): :found with differences', ['count' => $count['lines'], 'found' => count($rows)]);
        }
        if (!$rows) {
            $rows[] = ['po' => $result, '_style' => $count['lines'] === 0 ? 'warning' : null];
        }

        $notes = [
            __('Two-way check: purchase order against bill only. The ERP has no goods receipt, so this is not a three-way match.'),
            __('Every difference is listed; no tolerance is applied. Quantities billed are counted over all bills of the order line, not only the period.'),
            __('Bills not made from a purchase order are not checked.'),
        ];
        if ($unlinked > 0) {
            $notes[] = __(':count bill(s) of the period name a purchase order but have no line linked to it, so they could not be checked.', ['count' => $unlinked]);
        }

        return [
            'columns' => [
                ['key' => 'po', 'label' => __('PO #'), 'type' => 'text'],
                ['key' => 'bill', 'label' => __('Bill #'), 'type' => 'text'],
                ['key' => 'date', 'label' => __('Bill Date'), 'type' => 'date'],
                ['key' => 'status', 'label' => __('Bill Status'), 'type' => 'text'],
                ['key' => 'vendor', 'label' => __('Vendor'), 'type' => 'text'],
                ['key' => 'item', 'label' => __('Item'), 'type' => 'text'],
                ['key' => 'ordered', 'label' => __('Ordered Qty'), 'type' => 'number'],
                ['key' => 'billed', 'label' => __('Billed Qty to Date'), 'type' => 'number'],
                ['key' => 'over', 'label' => __('Over-billed Qty'), 'type' => 'number'],
                ['key' => 'order_price', 'label' => __('PO Unit Price'), 'type' => 'money'],
                ['key' => 'bill_price', 'label' => __('Bill Unit Price'), 'type' => 'money'],
                ['key' => 'price_gap', 'label' => __('Price Difference'), 'type' => 'money'],
                ['key' => 'issue', 'label' => __('Difference'), 'type' => 'text'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Result'), 'value' => $result, 'type' => 'text', 'warning' => $count['lines'] === 0],
                ['label' => __('Bills in Period'), 'value' => $billsInPeriod, 'type' => 'number'],
                ['label' => __('Bills Checked Against a PO'), 'value' => $checkedBills, 'type' => 'number'],
                ['label' => __('Bill Lines Checked'), 'value' => $count['lines'], 'type' => 'number'],
                ['label' => __('Lines Billed Over Order'), 'value' => $count['quantity'], 'type' => 'number'],
                ['label' => __('Lines with a Price Difference'), 'value' => $count['price'], 'type' => 'number'],
                ['label' => __('Price Difference x Billed Qty'), 'value' => round($priceValue, 2), 'type' => 'money'],
                ['label' => __('Bills Naming a PO but Not Linked'), 'value' => $unlinked, 'type' => 'number'],
            ],
            'notes' => $notes,
        ];
    }

    /** Manual stock adjustments of the period, with the quantity change and the value saved on each one. */
    public function stockCountVariance(array $filters): array
    {
        $company = creatorId();
        $movements = DB::table('stock_movements as m')
            ->leftJoin('product_service_items as p', 'p.id', '=', 'm.product_id')
            ->leftJoin('warehouses as w', 'w.id', '=', 'm.warehouse_id')
            ->leftJoin('users as u', 'u.id', '=', 'm.creator_id')
            ->where('m.created_by', $company)
            ->where('m.movement_type', 'adjustment')
            ->whereBetween('m.movement_date', [$filters['from_date'], $filters['to_date']])
            ->orderBy('m.movement_date')->orderBy('m.id')
            ->get(['m.id', 'm.movement_date', 'm.quantity', 'm.unit_cost', 'm.reason', 'm.notes',
                'p.name as item', 'p.sku', 'w.name as warehouse', 'u.name as user']);

        $movementsUrl = Route::has('product-service.stock.movements') && Auth::user()->can('manage-stock');
        $unknown = __('Unknown');
        $rows = [];
        // Value sums use adjustments with a known unit cost only; adjustments without one are counted apart.
        $sum = ['qty' => 0.0, 'gain' => 0.0, 'loss' => 0.0, 'unknown' => 0, 'unknown_qty' => 0.0];
        $byReason = [];

        foreach ($movements as $movement) {
            $quantity = round((float) $movement->quantity, 4);
            $unitCost = round((float) $movement->unit_cost, 4);
            // A unit cost of 0 or less is not a reliable cost (the item had no purchase price): its value is unknown, not 0.
            $known = $unitCost > 0;
            $value = $known ? round($quantity * $unitCost, 2) : null;
            $reason = $movement->reason ?: 'Other';
            $sum['qty'] += $quantity;
            $byReason[$reason] ??= ['value' => 0.0, 'unknown' => 0];
            if ($known) {
                if ($value > 0) {
                    $sum['gain'] += $value;
                } else {
                    $sum['loss'] += -$value;
                }
                $byReason[$reason]['value'] += $value;
            } else {
                $sum['unknown']++;
                $sum['unknown_qty'] += $quantity;
                $byReason[$reason]['unknown']++;
            }

            $date = substr((string) $movement->movement_date, 0, 10);
            $rows[] = [
                'date' => $date,
                'warehouse' => $movement->warehouse ?? '',
                'item' => trim(($movement->item ?? '').($movement->sku ? ' ('.$movement->sku.')' : '')),
                'reason' => __($reason),
                'notes' => (string) $movement->notes,
                'user' => $movement->user ?? '',
                'quantity' => $quantity,
                'unit_cost' => $known ? $unitCost : $unknown,
                'value' => $known ? $value : $unknown,
                '_style' => $known ? null : 'warning',
                '_link' => $movementsUrl ? ['item' => route('product-service.stock.movements', [
                    'date_from' => $date, 'date_to' => $date, 'type' => 'adjustment', 'search' => (string) $movement->item,
                ])] : [],
            ];
        }

        $incomplete = $sum['unknown'] > 0;
        // Every money total says so when it leaves out adjustments of unknown value (screen, PDF and Excel use these labels).
        $label = fn (string $text) => $incomplete ? __(':label (known values only)', ['label' => $text]) : $text;
        $net = round($sum['gain'] - $sum['loss'], 2);
        if ($rows) {
            $rows[] = [
                'item' => $incomplete
                    ? __('Total of known values (:count adjustment(s) of unknown value left out)', ['count' => $sum['unknown']])
                    : __('Total'),
                'quantity' => round($sum['qty'], 4),
                'value' => $net,
                '_style' => 'total',
            ];
        }

        $summary = [
            ['label' => __('Adjustments'), 'value' => $movements->count(), 'type' => 'number'],
            ['label' => $label(__('Value of Gains')), 'value' => round($sum['gain'], 2), 'type' => 'money'],
            ['label' => $label(__('Value of Losses')), 'value' => round($sum['loss'], 2), 'type' => 'money'],
            ['label' => $label(__('Net Value')), 'value' => $net, 'type' => 'money'],
            ['label' => __('Adjustments of Unknown Value'), 'value' => $sum['unknown'], 'type' => 'number', 'warning' => $incomplete],
            ['label' => __('Quantity of Unknown Value'), 'value' => round($sum['unknown_qty'], 4), 'type' => 'number', 'warning' => $incomplete],
        ];
        foreach ($byReason as $reason => $item) {
            $text = __('Net Value').': '.__($reason);
            $summary[] = $item['unknown'] > 0
                ? ['label' => __(':label (known values only)', ['label' => $text]), 'value' => round($item['value'], 2), 'type' => 'money', 'warning' => true]
                : ['label' => $text, 'value' => round($item['value'], 2), 'type' => 'money'];
        }

        $notes = [
            __('Lists every stock adjustment: those entered by hand, and those made by approving a stock count (their notes show the count number, such as SC-2026-12-001).'),
            __('Values use the unit cost saved on each adjustment (the item purchase price at that time). No valuation rule is applied.'),
            __('Adjustments entered by hand post no journal, so Inventory to GL Reconciliation differs by their net value. An approved stock count posts a journal only when count posting is on in Stock count settings.'),
        ];
        if ($incomplete) {
            $notes[] = __(':count adjustment(s) have no unit cost (the item had no purchase price), so their value is Unknown. Their quantity is shown, and money totals marked "known values only" leave them out; they are not counted as 0.', ['count' => $sum['unknown']]);
        }

        return [
            'columns' => [
                ['key' => 'date', 'label' => __('Date'), 'type' => 'date'],
                ['key' => 'warehouse', 'label' => __('Warehouse'), 'type' => 'text'],
                ['key' => 'item', 'label' => __('Item'), 'type' => 'text'],
                ['key' => 'reason', 'label' => __('Reason'), 'type' => 'text'],
                ['key' => 'notes', 'label' => __('Notes'), 'type' => 'text'],
                ['key' => 'user', 'label' => __('By'), 'type' => 'text'],
                ['key' => 'quantity', 'label' => __('Quantity Change'), 'type' => 'number'],
                ['key' => 'unit_cost', 'label' => __('Unit Cost'), 'type' => 'money'],
                ['key' => 'value', 'label' => __('Value'), 'type' => 'money'],
            ],
            'rows' => $rows,
            'summary' => $summary,
            'notes' => $notes,
        ];
    }
}
