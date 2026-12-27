<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Workdo\Assets\Models\AssetDepreciation;
use Workdo\Assets\Services\AssetDisposalService;
use Workdo\Assets\Services\FixedAssetRegisterService;

class AssetInventoryReports
{
    public const INVENTORY_CODE = '1200';

    public function __construct(private LedgerHelper $ledger, private FixedAssetRegisterService $register, private PartyNames $parties)
    {
    }

    /**
     * Depreciation charge per asset for a period, grouped by category.
     * Uses the Fixed Asset Register's calculation (counted at each month end), so both reports agree.
     */
    public function depreciationSchedule(array $filters): array
    {
        return $this->schedule($filters, fn ($asset) => $asset->category ?: __('Uncategorised'));
    }

    /** The same depreciation figures, grouped by the cost centre set on each asset. */
    public function depreciationByCostCentre(array $filters): array
    {
        $centres = DB::table('cost_centres')->where('created_by', creatorId())->get(['id', 'code', 'name', 'is_active'])->keyBy('id');

        $report = $this->schedule($filters, function ($asset) use ($centres) {
            $centre = $asset->cost_centre_id ? ($centres[$asset->cost_centre_id] ?? null) : null;

            return $centre ? $centre->code.' - '.$centre->name.($centre->is_active ? '' : ' ('.__('Inactive').')') : __('No cost centre');
        });
        $report['notes'][] = __('Each asset counts under the cost centre set on the asset. Set it on the asset\'s edit page.');

        return $report;
    }

    private function schedule(array $filters, callable $groupOf): array
    {
        $from = Carbon::parse($filters['from_date']);
        $to = Carbon::parse($filters['to_date']);
        $dayBefore = $from->copy()->subDay();

        $disposals = AssetDisposalService::dates();
        $byCategory = [];
        foreach ($this->assets() as $asset) {
            $disposal = $disposals[$asset->id] ?? null;
            if (!$asset->depreciation_id || ($disposal && $disposal < $from->toDateString())) {
                continue;
            }
            // A disposed asset is depreciated up to its disposal date, then its total is taken out.
            $disposed = $disposal && $disposal <= $to->toDateString();
            $opening = $this->accumulatedAt($asset, $dayBefore);
            $reached = $this->accumulatedAt($asset, $disposed ? Carbon::parse($disposal) : $to);
            $closing = $disposed ? 0.0 : $reached;
            $byCategory[$groupOf($asset)][] = [
                'asset' => $asset->name.($disposed ? ' ('.__('disposed').' '.$disposal.')' : ''),
                'method' => ucwords(str_replace('_', ' ', (string) $asset->depreciation_method)),
                'start' => substr((string) $asset->depreciation_start_date, 0, 10),
                'life' => $asset->useful_life_years,
                'cost' => round($this->cost($asset), 2),
                'annual' => round((float) $asset->annual_depreciation, 2),
                'opening' => round($opening, 2),
                'charge' => round($reached - $opening, 2),
                'removed' => $disposed ? round(-$reached, 2) : 0.0,
                'closing' => round($closing, 2),
                'nbv' => $disposed ? 0.0 : round($this->cost($asset) - $closing, 2),
            ];
        }

        ksort($byCategory);
        $rows = [];
        $keys = ['cost', 'annual', 'opening', 'charge', 'removed', 'closing', 'nbv'];
        $grand = array_fill_keys($keys, 0.0);
        foreach ($byCategory as $category => $lines) {
            $rows[] = ['asset' => $category, '_style' => 'section'];
            $subtotal = array_fill_keys($keys, 0.0);
            foreach ($lines as $line) {
                $rows[] = $line + ['level' => 1];
                foreach ($keys as $key) {
                    $subtotal[$key] += $line[$key];
                    $grand[$key] += $line[$key];
                }
            }
            $rows[] = ['asset' => __('Total').' '.$category] + array_map(fn ($v) => round($v, 2), $subtotal) + ['_style' => 'subtotal'];
        }
        $rows[] = ['asset' => __('Total')] + array_map(fn ($v) => round($v, 2), $grand) + ['_style' => 'total'];

        $depreciationIds = $this->ledger->idsWhere(fn ($account) => $account['category'] === 'expenses' && stripos($account['name'], 'depreciation') !== false);
        $booked = array_sum(array_intersect_key($this->ledger->movements($from->toDateString(), $to->toDateString()), array_flip($depreciationIds)));

        return [
            'columns' => [
                ['key' => 'asset', 'label' => __('Asset'), 'type' => 'text'],
                ['key' => 'method', 'label' => __('Method'), 'type' => 'text'],
                ['key' => 'start', 'label' => __('Start Date'), 'type' => 'date'],
                ['key' => 'life', 'label' => __('Life (years)'), 'type' => 'number'],
                ['key' => 'cost', 'label' => __('Cost'), 'type' => 'money'],
                ['key' => 'annual', 'label' => __('Annual Charge'), 'type' => 'money'],
                ['key' => 'opening', 'label' => __('Opening Accumulated'), 'type' => 'money'],
                ['key' => 'charge', 'label' => __('Charge for Period'), 'type' => 'money'],
                ['key' => 'removed', 'label' => __('Removed on Disposal'), 'type' => 'money'],
                ['key' => 'closing', 'label' => __('Closing Accumulated'), 'type' => 'money'],
                ['key' => 'nbv', 'label' => __('Net Book Value'), 'type' => 'money'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Charge for Period (schedule)'), 'value' => round($grand['charge'], 2), 'type' => 'money'],
                ['label' => __('Depreciation Booked in GL'), 'value' => round($booked, 2), 'type' => 'money',
                    '_drill' => DrillDown::ledger($depreciationIds, $from->toDateString(), $to->toDateString())],
                ['label' => __('Difference'), 'value' => round($grand['charge'] - $booked, 2), 'type' => 'money', 'warning' => abs($grand['charge'] - $booked) >= 0.01],
            ],
            'notes' => [
                __('Depreciation is counted at each month end, the same way as the Fixed Asset Register.'),
                __('Assets sold or scrapped in the period are depreciated up to the disposal date, then removed.'),
                __('"Booked in GL" = expense accounts with "Depreciation" in their name. A difference means depreciation journals are not posted yet for the period.'),
            ],
        ];
    }

    /** Quantity and value of stock on hand per item and warehouse. */
    public function inventoryValuation(array $filters): array
    {
        $stock = $this->stockOnHand();
        $rows = [];
        $total = 0.0;
        foreach ($stock as $item) {
            $value = $item['quantity'] * $item['unit_cost'];
            $total += $value;
            $rows[] = [
                'item' => $item['name'],
                'sku' => $item['sku'],
                'warehouse' => $item['warehouse'],
                'quantity' => round($item['quantity'], 4),
                'unit_cost' => round($item['unit_cost'], 4),
                'value' => round($value, 2),
                'basis' => $item['basis'],
            ];
        }
        $rows[] = ['item' => __('Total'), 'value' => round($total, 2), '_style' => 'total'];

        $control = $this->ledger->accountByCode(self::INVENTORY_CODE);
        $gl = $control ? round($this->ledger->balancesAsOf(now()->toDateString())[$control['id']] ?? 0, 2) : null;

        $summary = [
            ['label' => __('Items in Stock'), 'value' => count($stock), 'type' => 'number'],
            ['label' => __('Stock Value'), 'value' => round($total, 2), 'type' => 'money'],
        ];
        if ($gl !== null) {
            $summary[] = ['label' => __('GL').' '.$control['label'], 'value' => $gl, 'type' => 'money',
                '_drill' => DrillDown::ledger([$control['id']], null, now()->toDateString())];
            $summary[] = ['label' => __('Difference'), 'value' => round($total - $gl, 2), 'type' => 'money', 'warning' => abs($total - $gl) >= 0.01];
        }

        return [
            'columns' => [
                ['key' => 'item', 'label' => __('Item'), 'type' => 'text'],
                ['key' => 'sku', 'label' => __('SKU'), 'type' => 'text'],
                ['key' => 'warehouse', 'label' => __('Warehouse'), 'type' => 'text'],
                ['key' => 'quantity', 'label' => __('Quantity'), 'type' => 'number'],
                ['key' => 'unit_cost', 'label' => __('Unit Cost'), 'type' => 'money'],
                ['key' => 'value', 'label' => __('Value'), 'type' => 'money'],
                ['key' => 'basis', 'label' => __('Cost Basis'), 'type' => 'text'],
            ],
            'rows' => $rows,
            'summary' => $summary,
            'notes' => $this->valuationNotes($stock),
        ];
    }

    /** Valuation notes; with the cost history authoritative (E1d) they say so and flag an incomplete total. */
    private function valuationNotes(array $stock): array
    {
        if (!(class_exists(\Workdo\ProductService\Services\StockCosting::class) && \Workdo\ProductService\Services\StockCosting::authoritative((int) creatorId()))) {
            return [__('Unit cost = the latest recorded stock cost for the item, or its purchase price when no stock cost is recorded.')];
        }
        $notes = [__('Unit cost = the company moving average from the cost history (the cost history is the valuation basis).')];
        if (collect($stock)->contains(fn ($item) => !str_starts_with((string) $item['basis'], __('Cost history (average)')))) {
            $notes[] = __('Incomplete: some items have units of unknown cost, so the stock value is not a complete total.');
        }

        return $notes;
    }

    /** Value of all stock on hand today: the same figure as the Inventory Valuation total. */
    public function stockTotal(): float
    {
        return round(array_sum(array_map(fn ($item) => $item['quantity'] * $item['unit_cost'], $this->stockOnHand())), 2);
    }

    /** Stock value per warehouse against the inventory account in the books. */
    public function inventoryReconciliation(array $filters): array
    {
        $warehouses = [];
        foreach ($this->stockOnHand() as $item) {
            $name = $item['warehouse'] ?: __('No warehouse');
            $warehouses[$name] ??= ['warehouse' => $name, 'items' => 0, 'quantity' => 0.0, 'value' => 0.0];
            $warehouses[$name]['items']++;
            $warehouses[$name]['quantity'] += $item['quantity'];
            $warehouses[$name]['value'] += $item['quantity'] * $item['unit_cost'];
        }
        ksort($warehouses);

        $total = $this->stockTotal();
        $control = $this->ledger->accountByCode(self::INVENTORY_CODE);
        $gl = $control ? round($this->ledger->balancesAsOf(now()->toDateString())[$control['id']] ?? 0, 2) : null;
        $difference = $gl === null ? null : round($total - $gl, 2);

        $rows = array_map(fn ($line) => ['quantity' => round($line['quantity'], 4), 'value' => round($line['value'], 2)] + $line, array_values($warehouses));
        $rows[] = ['warehouse' => __('Stock Value in Warehouses'), 'items' => array_sum(array_column($warehouses, 'items')), 'value' => $total, '_style' => 'subtotal'];
        $rows[] = ['warehouse' => $control ? __('GL').' '.$control['label'] : __('GL Inventory account (not found)'), 'value' => $gl, '_style' => 'subtotal',
            '_drill' => $control ? ['value' => DrillDown::ledger([$control['id']], null, now()->toDateString())] : null];
        if ($difference !== null) {
            $rows[] = ['warehouse' => __('Difference'), 'value' => $difference, '_style' => abs($difference) >= 0.01 ? 'warning' : 'total'];
        }

        return [
            'columns' => [
                ['key' => 'warehouse', 'label' => __('Warehouse'), 'type' => 'text'],
                ['key' => 'items', 'label' => __('Items in Stock'), 'type' => 'number'],
                ['key' => 'quantity', 'label' => __('Quantity'), 'type' => 'number'],
                ['key' => 'value', 'label' => __('Value'), 'type' => 'money'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Stock Value'), 'value' => $total, 'type' => 'money'],
                ['label' => $control ? __('GL').' '.$control['label'] : __('GL Inventory account (not found)'), 'value' => $gl, 'type' => 'money'],
                ['label' => __('Difference'), 'value' => $difference, 'type' => 'money', 'warning' => $difference !== null && abs($difference) >= 0.01],
            ],
            'notes' => [
                __('Stock value = quantity on hand x unit cost, the same as the Inventory Valuation report, which lists every item.'),
                __('A difference usually means stock was received or changed without a journal, or a journal was posted to Inventory by hand.'),
            ],
        ];
    }

    /**
     * Cost and depreciation of fixed assets from opening to closing, by category, for the note to the
     * financial statements. Uses the Fixed Asset Register's calculation, so closing equals the register.
     */
    public function assetMovement(array $filters): array
    {
        $from = $filters['from_date'];
        $to = $filters['to_date'];
        $dayBefore = Carbon::parse($from)->subDay();
        $disposals = AssetDisposalService::dates();

        $keys = ['cost_opening', 'additions', 'disposals', 'cost_closing', 'acc_opening', 'charge', 'acc_disposals', 'acc_closing', 'nbv_opening', 'nbv_closing'];
        $categories = [];
        foreach ($this->assets() as $asset) {
            $bought = substr((string) $asset->purchase_date, 0, 10);
            $disposal = $disposals[$asset->id] ?? null;
            if (($bought && $bought > $to) || ($disposal && $disposal < $from)) {
                continue;
            }
            $added = $bought && $bought >= $from;
            $disposed = $disposal && $disposal <= $to;
            $cost = round((float) $asset->purchase_cost, 2);
            $opening = $added ? 0.0 : $this->accumulatedOn($asset, $cost, $dayBefore);
            $reached = $this->accumulatedOn($asset, $cost, Carbon::parse($disposed ? $disposal : $to));

            $line = [
                'cost_opening' => $added ? 0.0 : $cost,
                'additions' => $added ? $cost : 0.0,
                'disposals' => $disposed ? -$cost : 0.0,
                'cost_closing' => $disposed ? 0.0 : $cost,
                'acc_opening' => $opening,
                'charge' => $reached - $opening,
                'acc_disposals' => $disposed ? -$reached : 0.0,
                'acc_closing' => $disposed ? 0.0 : $reached,
            ];
            $line['nbv_opening'] = $line['cost_opening'] - $line['acc_opening'];
            $line['nbv_closing'] = $line['cost_closing'] - $line['acc_closing'];

            $category = $asset->category ?: __('Uncategorised');
            $categories[$category] ??= array_fill_keys($keys, 0.0);
            foreach ($keys as $key) {
                $categories[$category][$key] += $line[$key];
            }
        }
        ksort($categories);

        $rows = [];
        $total = array_fill_keys($keys, 0.0);
        foreach ($categories as $category => $sums) {
            $rows[] = ['category' => $category] + array_map(fn ($value) => round($value, 2), $sums);
            foreach ($keys as $key) {
                $total[$key] += $sums[$key];
            }
        }
        $total = array_map(fn ($value) => round($value, 2), $total);
        $rows[] = ['category' => __('Total')] + $total + ['_style' => 'total'];

        return [
            'columns' => [
                ['key' => 'category', 'label' => __('Category'), 'type' => 'text'],
                ['key' => 'cost_opening', 'label' => __('Opening Cost'), 'type' => 'money'],
                ['key' => 'additions', 'label' => __('Additions'), 'type' => 'money'],
                ['key' => 'disposals', 'label' => __('Disposals (Cost)'), 'type' => 'money'],
                ['key' => 'cost_closing', 'label' => __('Closing Cost'), 'type' => 'money'],
                ['key' => 'acc_opening', 'label' => __('Opening Accumulated'), 'type' => 'money'],
                ['key' => 'charge', 'label' => __('Charge for Period'), 'type' => 'money'],
                ['key' => 'acc_disposals', 'label' => __('Removed on Disposal'), 'type' => 'money'],
                ['key' => 'acc_closing', 'label' => __('Closing Accumulated'), 'type' => 'money'],
                ['key' => 'nbv_opening', 'label' => __('Opening Net Book Value'), 'type' => 'money'],
                ['key' => 'nbv_closing', 'label' => __('Closing Net Book Value'), 'type' => 'money'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Opening Net Book Value'), 'value' => $total['nbv_opening'], 'type' => 'money'],
                ['label' => __('Additions'), 'value' => $total['additions'], 'type' => 'money'],
                ['label' => __('Charge for Period'), 'value' => $total['charge'], 'type' => 'money'],
                ['label' => __('Closing Net Book Value'), 'value' => $total['nbv_closing'], 'type' => 'money'],
            ],
            'notes' => [
                __('Closing figures equal the Fixed Asset Register on the same date. An asset without a purchase date counts as opening.'),
                __('Transfers: the system does not keep the date when an asset changes category, so each asset is shown in its category today.'),
                __('Compare with the books in the Subledger to GL Summary.'),
            ],
        ];
    }

    /** Assets sold or scrapped in a period, with the gain or loss. */
    public function assetDisposals(array $filters): array
    {
        $disposals = DB::table('asset_disposals')
            ->where('created_by', creatorId())
            ->whereNotNull('active_asset_id')
            ->whereBetween('disposal_date', [$filters['from_date'], $filters['to_date']])
            ->orderBy('disposal_date')->orderBy('id')
            ->get();
        $assets = collect($this->assets())->keyBy('id');
        $users = $this->parties->users($disposals->pluck('creator_id')->all());

        $rows = [];
        $sum = ['cost' => 0.0, 'accumulated' => 0.0, 'nbv' => 0.0, 'proceeds' => 0.0, 'gain' => 0.0];
        foreach ($disposals as $disposal) {
            $asset = $assets[$disposal->asset_id] ?? null;
            if (!$asset) {
                continue;
            }
            $cost = round((float) $asset->purchase_cost, 2);
            $accumulated = $this->accumulatedOn($asset, $cost, Carbon::parse($disposal->disposal_date));
            $proceeds = round((float) $disposal->proceeds, 2);
            $line = [
                'date' => substr((string) $disposal->disposal_date, 0, 10),
                'asset' => $asset->name,
                'serial' => $asset->serial_code ?? '',
                'category' => $asset->category ?? '',
                'type' => $disposal->disposal_type === 'sold' ? __('Sold') : __('Scrapped'),
                'cost' => $cost,
                'accumulated' => $accumulated,
                'nbv' => round($cost - $accumulated, 2),
                'proceeds' => $proceeds,
                'gain' => round($proceeds - ($cost - $accumulated), 2),
                'reason' => $disposal->reason,
                'user' => $users[$disposal->creator_id] ?? '',
            ];
            $rows[] = $line;
            foreach ($sum as $key => $value) {
                $sum[$key] += $line[$key];
            }
        }
        $count = count($rows);
        $sum = array_map(fn ($value) => round($value, 2), $sum);
        $rows[] = ['date' => __('Total')] + $sum + ['_style' => 'total'];

        $accounts = $this->ledger->idsWhere(fn ($account) => in_array($account['category'], ['revenue', 'expenses'], true) && stripos($account['name'], 'disposal') !== false);
        $booked = round(0 - array_sum(array_intersect_key($this->ledger->movements($filters['from_date'], $filters['to_date']), array_flip($accounts))), 2);

        return [
            'columns' => [
                ['key' => 'date', 'label' => __('Disposal Date'), 'type' => 'date'],
                ['key' => 'asset', 'label' => __('Asset'), 'type' => 'text'],
                ['key' => 'serial', 'label' => __('Serial Code'), 'type' => 'text'],
                ['key' => 'category', 'label' => __('Category'), 'type' => 'text'],
                ['key' => 'type', 'label' => __('Disposal'), 'type' => 'text'],
                ['key' => 'cost', 'label' => __('Cost'), 'type' => 'money'],
                ['key' => 'accumulated', 'label' => __('Accumulated Depreciation'), 'type' => 'money'],
                ['key' => 'nbv', 'label' => __('Net Book Value'), 'type' => 'money'],
                ['key' => 'proceeds', 'label' => __('Sale Amount'), 'type' => 'money'],
                ['key' => 'gain', 'label' => __('Gain / (Loss)'), 'type' => 'money'],
                ['key' => 'reason', 'label' => __('Reason'), 'type' => 'text'],
                ['key' => 'user', 'label' => __('Recorded By'), 'type' => 'text'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Assets Disposed'), 'value' => $count, 'type' => 'number'],
                ['label' => __('Gain / (Loss)'), 'value' => $sum['gain'], 'type' => 'money'],
                ['label' => __('Gain / (Loss) Booked in GL'), 'value' => $booked, 'type' => 'money',
                    '_drill' => DrillDown::ledger($accounts, $filters['from_date'], $filters['to_date'], -1)],
                ['label' => __('Difference'), 'value' => round($sum['gain'] - $booked, 2), 'type' => 'money', 'warning' => abs($sum['gain'] - $booked) >= 0.01],
            ],
            'notes' => [
                __('Gain or loss = sale amount minus net book value on the disposal date.'),
                __('The system does not post the disposal. The accounts team posts the journal: remove the cost and the accumulated depreciation, record the money received, and book the gain or loss.'),
                __('"Booked in GL" = income and expense accounts with "Disposal" in their name.'),
            ],
        ];
    }

    /** Accumulated depreciation the way the Fixed Asset Register counts it; none without a depreciation record. */
    private function accumulatedOn(object $asset, float $cost, Carbon $date): float
    {
        return $asset->depreciation_id ? $this->register->accumulatedAt($this->depreciationRecord($asset), $cost, $date->copy()->endOfDay()) : 0.0;
    }

    /** Stock with no movement for 90 days or more (or never), for provisioning. */
    public function slowMovingStock(array $filters): array
    {
        $asOf = Carbon::parse($filters['as_of_date'])->endOfDay();
        $lastMove = $this->lastMovementDates();

        $rows = [];
        $buckets = ['90-179' => 0.0, '180-364' => 0.0, '365+' => 0.0, 'none' => 0.0];
        foreach ($this->stockOnHand() as $item) {
            $last = $lastMove[$item['product_id']] ?? null;
            $days = $last ? (int) Carbon::parse($last)->diffInDays($asOf) : null;
            if ($days !== null && $days < 90) {
                continue;
            }
            $bucket = match (true) {
                $days === null => 'none',
                $days >= 365 => '365+',
                $days >= 180 => '180-364',
                default => '90-179',
            };
            $value = $item['quantity'] * $item['unit_cost'];
            $buckets[$bucket] += $value;
            $rows[] = [
                'item' => $item['name'],
                'sku' => $item['sku'],
                'warehouse' => $item['warehouse'],
                'quantity' => round($item['quantity'], 4),
                'value' => round($value, 2),
                'last_movement' => $last ? substr($last, 0, 10) : '',
                'days' => $days,
                'bucket' => $bucket === 'none' ? __('No movement recorded') : $bucket.' '.__('days'),
            ];
        }
        usort($rows, fn ($a, $b) => ($b['days'] ?? PHP_INT_MAX) <=> ($a['days'] ?? PHP_INT_MAX));
        $rows[] = ['item' => __('Total'), 'value' => round(array_sum($buckets), 2), '_style' => 'total'];

        return [
            'columns' => [
                ['key' => 'item', 'label' => __('Item'), 'type' => 'text'],
                ['key' => 'sku', 'label' => __('SKU'), 'type' => 'text'],
                ['key' => 'warehouse', 'label' => __('Warehouse'), 'type' => 'text'],
                ['key' => 'quantity', 'label' => __('Quantity'), 'type' => 'number'],
                ['key' => 'value', 'label' => __('Value'), 'type' => 'money'],
                ['key' => 'last_movement', 'label' => __('Last Movement'), 'type' => 'date'],
                ['key' => 'days', 'label' => __('Days Idle'), 'type' => 'number'],
                ['key' => 'bucket', 'label' => __('Age Band'), 'type' => 'text'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => '90-179 '.__('days'), 'value' => round($buckets['90-179'], 2), 'type' => 'money'],
                ['label' => '180-364 '.__('days'), 'value' => round($buckets['180-364'], 2), 'type' => 'money'],
                ['label' => '365+ '.__('days'), 'value' => round($buckets['365+'], 2), 'type' => 'money'],
                ['label' => __('No Movement Recorded'), 'value' => round($buckets['none'], 2), 'type' => 'money'],
            ],
            'notes' => [__('Movement = any stock movement, sale or purchase of the item.')],
        ];
    }

    /** Revenue less estimated cost per product, from issued sales invoices. */
    public function grossMarginByProduct(array $filters): array
    {
        $items = DB::table('sales_invoice_items as it')
            ->join('sales_invoices as i', 'i.id', '=', 'it.invoice_id')
            ->leftJoin('product_service_items as p', 'p.id', '=', 'it.product_id')
            ->where('i.created_by', creatorId())
            ->whereIn('i.status', ['posted', 'partial', 'overdue', 'paid'])
            ->whereBetween('i.invoice_date', [$filters['from_date'], $filters['to_date']])
            ->groupBy('it.product_id', 'p.name', 'p.type', 'p.purchase_price')
            ->selectRaw('it.product_id, p.name, p.type, p.purchase_price, MAX(it.item_name) as item_name,
                SUM(it.quantity) as quantity, SUM((it.quantity * it.unit_price - COALESCE(it.discount_amount, 0)) * COALESCE(NULLIF(i.exchange_rate, 0), 1)) as revenue')
            ->get();

        $rows = [];
        $sum = ['quantity' => 0.0, 'revenue' => 0.0, 'cost' => 0.0, 'margin' => 0.0];
        foreach ($items as $item) {
            $revenue = (float) $item->revenue;
            $cost = (float) $item->quantity * (float) ($item->purchase_price ?? 0);
            $line = [
                'item' => $item->name ?: $item->item_name,
                'type' => ucfirst((string) $item->type),
                'quantity' => round((float) $item->quantity, 4),
                'revenue' => round($revenue, 2),
                'cost' => round($cost, 2),
                'margin' => round($revenue - $cost, 2),
                'margin_percent' => abs($revenue) >= 0.005 ? round(($revenue - $cost) / $revenue * 100, 1) : null,
            ];
            $rows[] = $line + ($item->product_id ? ['_drill' => ['revenue' => DrillDown::documents('product_sales', [
                'product' => (int) $item->product_id, 'from' => $filters['from_date'], 'to' => $filters['to_date'],
            ])]] : []);
            foreach ($sum as $key => $value) {
                $sum[$key] += $line[$key];
            }
        }
        usort($rows, fn ($a, $b) => $b['revenue'] <=> $a['revenue']);
        $rows[] = ['item' => __('Total')] + array_map(fn ($v) => round($v, 2), $sum)
            + ['margin_percent' => abs($sum['revenue']) >= 0.005 ? round($sum['margin'] / $sum['revenue'] * 100, 1) : null, '_style' => 'total',
                '_drill' => ['revenue' => DrillDown::documents('product_sales', ['from' => $filters['from_date'], 'to' => $filters['to_date']])]];

        return [
            'columns' => [
                ['key' => 'item', 'label' => __('Product / Service'), 'type' => 'text'],
                ['key' => 'type', 'label' => __('Type'), 'type' => 'text'],
                ['key' => 'quantity', 'label' => __('Quantity Sold'), 'type' => 'number'],
                ['key' => 'revenue', 'label' => __('Revenue (excl. tax)'), 'type' => 'money'],
                ['key' => 'cost', 'label' => __('Estimated Cost'), 'type' => 'money'],
                ['key' => 'margin', 'label' => __('Gross Margin'), 'type' => 'money'],
                ['key' => 'margin_percent', 'label' => __('Margin %'), 'type' => 'percent'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Revenue'), 'value' => round($sum['revenue'], 2), 'type' => 'money'],
                ['label' => __('Gross Margin'), 'value' => round($sum['margin'], 2), 'type' => 'money'],
                ['label' => __('Margin %'), 'value' => abs($sum['revenue']) >= 0.005 ? round($sum['margin'] / $sum['revenue'] * 100, 1) : null, 'type' => 'percent'],
            ],
            'notes' => [
                __('Cost = quantity sold x the item\'s current purchase price. Services without a purchase price show no cost.'),
                __('Sales invoices only; POS sales have their own COGS report under POS.'),
                __('Revenue is in the company currency, converted at each invoice\'s exchange rate.'),
            ] + $this->marginHistoryNote(),
        ];
    }

    /** Revenue less estimated cost per customer, on the same basis as Gross Margin by Product. */
    public function grossMarginByCustomer(array $filters): array
    {
        $groups = $this->marginLines($filters)->groupBy(fn ($line) => (int) $line->customer_id);
        $names = app(PartyNames::class)->customers($groups->keys()->all());

        return $this->marginReport($groups, fn ($id) => $names[$id] ?? __('Unknown'), __('Customer'), $filters);
    }

    /** Revenue less estimated cost per cost centre (branch = cost centre). */
    public function grossMarginByCostCentre(array $filters): array
    {
        $groups = $this->marginLines($filters)->groupBy(fn ($line) => (int) ($line->cost_centre_id ?? 0));
        $centres = DB::table('cost_centres')->where('created_by', creatorId())
            ->whereIn('id', $groups->keys()->filter()->all())->get(['id', 'code', 'name'])->keyBy('id');

        return $this->marginReport($groups, function ($id) use ($centres) {
            $centre = $centres[$id] ?? null;

            return $centre ? trim($centre->code.' - '.$centre->name, ' -') : __('No cost centre');
        }, __('Cost Centre'), $filters);
    }

    /** Issued sales invoice lines with revenue in the company currency and an estimated cost. */
    private function marginLines(array $filters)
    {
        return DB::table('sales_invoice_items as it')
            ->join('sales_invoices as i', 'i.id', '=', 'it.invoice_id')
            ->leftJoin('product_service_items as p', 'p.id', '=', 'it.product_id')
            ->where('i.created_by', creatorId())
            ->whereIn('i.status', ['posted', 'partial', 'overdue', 'paid'])
            ->whereBetween('i.invoice_date', [$filters['from_date'], $filters['to_date']])
            ->selectRaw('i.customer_id, i.cost_centre_id, it.quantity, p.purchase_price,
                (it.quantity * it.unit_price - COALESCE(it.discount_amount, 0)) * COALESCE(NULLIF(i.exchange_rate, 0), 1) as revenue')
            ->get();
    }

    private function marginReport($groups, callable $label, string $heading, array $filters): array
    {
        $rows = [];
        $sum = ['revenue' => 0.0, 'cost' => 0.0, 'margin' => 0.0];
        foreach ($groups as $id => $lines) {
            $revenue = (float) $lines->sum('revenue');
            $cost = (float) $lines->sum(fn ($line) => (float) $line->quantity * (float) ($line->purchase_price ?? 0));
            $row = [
                'name' => $label($id),
                'revenue' => round($revenue, 2),
                'cost' => round($cost, 2),
                'margin' => round($revenue - $cost, 2),
                'margin_percent' => abs($revenue) >= 0.005 ? round(($revenue - $cost) / $revenue * 100, 1) : null,
            ];
            $rows[] = $row;
            foreach ($sum as $key => $value) {
                $sum[$key] += $row[$key];
            }
        }
        usort($rows, fn ($a, $b) => $b['revenue'] <=> $a['revenue']);
        $percent = abs($sum['revenue']) >= 0.005 ? round($sum['margin'] / $sum['revenue'] * 100, 1) : null;
        $rows[] = ['name' => __('Total')] + array_map(fn ($v) => round($v, 2), $sum) + ['margin_percent' => $percent, '_style' => 'total'];

        return [
            'columns' => [
                ['key' => 'name', 'label' => $heading, 'type' => 'text'],
                ['key' => 'revenue', 'label' => __('Revenue (excl. tax)'), 'type' => 'money'],
                ['key' => 'cost', 'label' => __('Estimated Cost'), 'type' => 'money'],
                ['key' => 'margin', 'label' => __('Gross Margin'), 'type' => 'money'],
                ['key' => 'margin_percent', 'label' => __('Margin %'), 'type' => 'percent'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Revenue'), 'value' => round($sum['revenue'], 2), 'type' => 'money'],
                ['label' => __('Gross Margin'), 'value' => round($sum['margin'], 2), 'type' => 'money'],
                ['label' => __('Margin %'), 'value' => $percent, 'type' => 'percent'],
            ],
            'notes' => [
                __('Same basis as Gross Margin by Product: cost = quantity sold x the item\'s current purchase price.'),
                __('Revenue is in the company currency, converted at each invoice\'s exchange rate. Sales invoices only.'),
            ] + $this->marginHistoryNote(),
        ];
    }

    /** E1d: with the cost history authoritative, the GL cost of sales no longer equals these purchase-price estimates. */
    private function marginHistoryNote(): array
    {
        return class_exists(\Workdo\ProductService\Services\StockCosting::class) && \Workdo\ProductService\Services\StockCosting::authoritative((int) creatorId())
            ? [__('The cost history is on: cost of sales in the GL uses the stored cost of each sale, so it can differ from this estimate.')] : [];
    }

    private function assets(): array
    {
        return DB::table('assets as a')
            ->leftJoin('assets_categories as c', 'c.id', '=', 'a.category_id')
            ->leftJoin('asset_locations as l', 'l.id', '=', 'a.location_id')
            ->leftJoin('asset_depreciations as d', function ($join) {
                // One row per asset: its latest depreciation setup.
                $join->on('d.asset_id', '=', 'a.id')
                    ->whereRaw('d.id = (SELECT MAX(d2.id) FROM asset_depreciations d2 WHERE d2.asset_id = a.id)');
            })
            ->where('a.created_by', creatorId())
            ->orderBy('c.name')->orderBy('a.name')
            ->get(['a.id', 'a.name', 'a.serial_code', 'a.purchase_date', 'a.quantity', 'a.unit_price', 'a.purchase_cost', 'a.cost_centre_id',
                'c.name as category', 'l.name as location',
                'd.id as depreciation_id', 'd.depreciation_method', 'd.useful_life_years', 'd.salvage_value', 'd.annual_depreciation',
                'd.accumulated_depreciation', 'd.book_value', 'd.depreciation_start_date', 'd.last_calculated_date'])
            ->all();
    }

    private function cost(object $asset): float
    {
        $cost = (float) $asset->purchase_cost;

        return $cost > 0 ? $cost : (float) $asset->unit_price * max((float) $asset->quantity, 1);
    }

    private function accumulatedAt(object $asset, Carbon $date): float
    {
        return $this->register->accumulatedAt($this->depreciationRecord($asset), $this->cost($asset), $date->copy()->endOfDay());
    }

    private function depreciationRecord(object $asset): AssetDepreciation
    {
        return (new AssetDepreciation())->setRawAttributes([
            'depreciation_method' => $asset->depreciation_method,
            'useful_life_years' => $asset->useful_life_years,
            'salvage_value' => $asset->salvage_value,
            'annual_depreciation' => $asset->annual_depreciation,
            'accumulated_depreciation' => $asset->accumulated_depreciation,
            'depreciation_start_date' => $asset->depreciation_start_date,
            'last_calculated_date' => $asset->last_calculated_date,
        ]);
    }

    /** Stock on hand with a unit cost: latest recorded stock cost, else purchase price. */
    private function stockOnHand(): array
    {
        $rows = DB::table('warehouse_stocks as s')
            ->join('product_service_items as p', 'p.id', '=', 's.product_id')
            ->leftJoin('warehouses as w', 'w.id', '=', 's.warehouse_id')
            ->where('p.created_by', creatorId())
            ->where('s.quantity', '>', 0)
            ->orderBy('p.name')
            ->get(['s.product_id', 's.quantity', 'p.name', 'p.sku', 'p.purchase_price', 'w.name as warehouse']);

        $latestCost = DB::table('stock_movements as m')
            ->where('m.created_by', creatorId())
            ->where('m.unit_cost', '>', 0)
            ->whereIn('m.id', function ($q) {
                $q->from('stock_movements')->where('created_by', creatorId())->where('unit_cost', '>', 0)
                    ->groupBy('product_id')->selectRaw('MAX(id)');
            })
            ->pluck('m.unit_cost', 'm.product_id');

        // Finance phase 2 E1d (PROVISIONAL, off unless switched on): with the cost history authoritative, stock is valued
        // at the company moving average. A product with units of unknown cost is labelled; one with no known cost is not
        // valued and says so, so an incomplete total is never shown as a complete one.
        $company = (int) creatorId();
        if (class_exists(\Workdo\ProductService\Services\StockCosting::class) && \Workdo\ProductService\Services\StockCosting::authoritative($company)) {
            $costing = DB::table('stock_costing_products')->where('created_by', $company)->get()->keyBy('product_id');

            return $rows->map(function ($row) use ($costing) {
                $c = $costing[$row->product_id] ?? null;
                $known = $c && (float) $c->known_quantity > 0;
                $unknown = $c ? max((float) $c->unknown_quantity, 0) : 0.0;

                return [
                    'product_id' => (int) $row->product_id,
                    'name' => $row->name,
                    'sku' => $row->sku,
                    'warehouse' => $row->warehouse ?? '',
                    'quantity' => (float) $row->quantity,
                    'unit_cost' => $known ? round((float) $c->known_value / (float) $c->known_quantity, 6) : 0.0,
                    'basis' => !$known ? __('Unknown cost (not valued)')
                        : ($unknown > 0 ? __('Cost history; :qty unit(s) Unknown (value incomplete)', ['qty' => round($unknown, 4)]) : __('Cost history (average)')),
                ];
            })->all();
        }

        return $rows->map(function ($row) use ($latestCost) {
            $recorded = isset($latestCost[$row->product_id]);

            return [
                'product_id' => (int) $row->product_id,
                'name' => $row->name,
                'sku' => $row->sku,
                'warehouse' => $row->warehouse ?? '',
                'quantity' => (float) $row->quantity,
                'unit_cost' => $recorded ? (float) $latestCost[$row->product_id] : (float) $row->purchase_price,
                'basis' => $recorded ? __('Latest stock cost') : __('Purchase price'),
            ];
        })->all();
    }

    /** Last date each product moved: stock movement, sale or purchase. */
    private function lastMovementDates(): array
    {
        $dates = [];
        $sources = [
            DB::table('stock_movements')->where('created_by', creatorId())->groupBy('product_id')
                ->selectRaw('product_id, MAX(COALESCE(movement_date, created_at)) as last_date')->get(),
            DB::table('sales_invoice_items as it')->join('sales_invoices as i', 'i.id', '=', 'it.invoice_id')
                ->where('i.created_by', creatorId())->where('i.status', '!=', 'draft')->groupBy('it.product_id')
                ->selectRaw('it.product_id, MAX(i.invoice_date) as last_date')->get(),
            DB::table('purchase_invoice_items as it')->join('purchase_invoices as i', 'i.id', '=', 'it.invoice_id')
                ->where('i.created_by', creatorId())->where('i.status', '!=', 'draft')->groupBy('it.product_id')
                ->selectRaw('it.product_id, MAX(i.invoice_date) as last_date')->get(),
        ];
        foreach ($sources as $source) {
            foreach ($source as $row) {
                $date = (string) $row->last_date;
                if ($row->product_id && ($dates[$row->product_id] ?? '') < $date) {
                    $dates[$row->product_id] = $date;
                }
            }
        }

        return $dates;
    }
}
