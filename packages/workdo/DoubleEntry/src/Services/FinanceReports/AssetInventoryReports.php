<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AssetInventoryReports
{
    public function __construct(private LedgerHelper $ledger, private PartyNames $parties)
    {
    }

    /** Every asset with cost, accumulated depreciation, net book value, location and custodian. */
    public function fixedAssetRegister(array $filters): array
    {
        $assets = $this->assets();
        $custodians = DB::table('asset_assignments')
            ->where('created_by', creatorId())
            ->whereNull('returned_date')
            ->whereIn('status', ['active', 'overdue'])
            ->orderBy('assigned_date')
            ->pluck('user_id', 'asset_id');
        $names = $this->parties->users($custodians->values()->all());

        $rows = [];
        $sum = ['cost' => 0.0, 'accumulated' => 0.0, 'nbv' => 0.0];
        foreach ($assets as $asset) {
            $cost = $this->cost($asset);
            $accumulated = $asset->depreciation_id ? (float) $asset->accumulated_depreciation : 0.0;
            $nbv = $asset->depreciation_id ? (float) $asset->book_value : $cost;
            $line = [
                'asset' => $asset->name,
                'serial' => $asset->serial_code,
                'category' => $asset->category ?? '',
                'location' => $asset->location ?? '',
                'custodian' => isset($custodians[$asset->id]) ? ($names[$custodians[$asset->id]] ?? '') : '',
                'purchase_date' => substr((string) $asset->purchase_date, 0, 10),
                'method' => $asset->depreciation_method ? ucwords(str_replace('_', ' ', $asset->depreciation_method)) : __('Not set'),
                'life' => $asset->useful_life_years,
                'cost' => round($cost, 2),
                'accumulated' => round($accumulated, 2),
                'nbv' => round($nbv, 2),
                'as_at' => $asset->last_calculated_date ? substr((string) $asset->last_calculated_date, 0, 10) : '',
            ];
            $rows[] = $line;
            foreach ($sum as $key => $value) {
                $sum[$key] += $line[$key];
            }
        }
        $rows[] = ['asset' => __('Total')] + array_map(fn ($v) => round($v, 2), $sum) + ['_style' => 'total'];

        return [
            'columns' => [
                ['key' => 'asset', 'label' => __('Asset'), 'type' => 'text'],
                ['key' => 'serial', 'label' => __('Serial / Code'), 'type' => 'text'],
                ['key' => 'category', 'label' => __('Category'), 'type' => 'text'],
                ['key' => 'location', 'label' => __('Location'), 'type' => 'text'],
                ['key' => 'custodian', 'label' => __('Custodian'), 'type' => 'text'],
                ['key' => 'purchase_date', 'label' => __('Purchase Date'), 'type' => 'date'],
                ['key' => 'method', 'label' => __('Method'), 'type' => 'text'],
                ['key' => 'life', 'label' => __('Life (years)'), 'type' => 'number'],
                ['key' => 'cost', 'label' => __('Cost'), 'type' => 'money'],
                ['key' => 'accumulated', 'label' => __('Accumulated Depreciation'), 'type' => 'money'],
                ['key' => 'nbv', 'label' => __('Net Book Value'), 'type' => 'money'],
                ['key' => 'as_at', 'label' => __('Depreciation As At'), 'type' => 'date'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Assets'), 'value' => count($assets), 'type' => 'number'],
                ['label' => __('Total Cost'), 'value' => round($sum['cost'], 2), 'type' => 'money'],
                ['label' => __('Accumulated Depreciation'), 'value' => round($sum['accumulated'], 2), 'type' => 'money'],
                ['label' => __('Net Book Value'), 'value' => round($sum['nbv'], 2), 'type' => 'money'],
            ],
            'notes' => [__('Depreciation figures are as stored on each asset (see "Depreciation As At"). Assets without a depreciation setup show their cost as net book value.')],
        ];
    }

    /**
     * Depreciation charge per asset for a period, grouped by category.
     * Each asset's stored accumulated depreciation is rolled forward or back at its annual rate,
     * never below zero and never beyond cost less salvage value.
     */
    public function depreciationSchedule(array $filters): array
    {
        $from = Carbon::parse($filters['from_date']);
        $to = Carbon::parse($filters['to_date']);
        $dayBefore = $from->copy()->subDay();

        $byCategory = [];
        foreach ($this->assets() as $asset) {
            if (!$asset->depreciation_id) {
                continue;
            }
            $opening = $this->accumulatedAt($asset, $dayBefore);
            $closing = $this->accumulatedAt($asset, $to);
            $byCategory[$asset->category ?: __('Uncategorised')][] = [
                'asset' => $asset->name,
                'method' => ucwords(str_replace('_', ' ', (string) $asset->depreciation_method)),
                'start' => substr((string) $asset->depreciation_start_date, 0, 10),
                'life' => $asset->useful_life_years,
                'cost' => round($this->cost($asset), 2),
                'annual' => round((float) $asset->annual_depreciation, 2),
                'opening' => round($opening, 2),
                'charge' => round($closing - $opening, 2),
                'closing' => round($closing, 2),
                'nbv' => round($this->cost($asset) - $closing, 2),
            ];
        }

        ksort($byCategory);
        $rows = [];
        $keys = ['cost', 'annual', 'opening', 'charge', 'closing', 'nbv'];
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

        $booked = 0.0;
        foreach ($this->ledger->movements($from->toDateString(), $to->toDateString()) as $id => $movement) {
            $account = $this->ledger->account($id);
            if ($account && $account['category'] === 'expenses' && stripos($account['name'], 'depreciation') !== false) {
                $booked += $movement;
            }
        }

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
                ['key' => 'closing', 'label' => __('Closing Accumulated'), 'type' => 'money'],
                ['key' => 'nbv', 'label' => __('Net Book Value'), 'type' => 'money'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Charge for Period (schedule)'), 'value' => round($grand['charge'], 2), 'type' => 'money'],
                ['label' => __('Depreciation Booked in GL'), 'value' => round($booked, 2), 'type' => 'money'],
                ['label' => __('Difference'), 'value' => round($grand['charge'] - $booked, 2), 'type' => 'money', 'warning' => abs($grand['charge'] - $booked) >= 0.01],
            ],
            'notes' => [
                __('The charge is worked out day by day from each asset\'s annual charge, starting from the depreciation stored on the asset.'),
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

        $control = $this->ledger->accountByCode('1200');
        $gl = $control ? round($this->ledger->balancesAsOf(now()->toDateString())[$control['id']] ?? 0, 2) : null;

        $summary = [
            ['label' => __('Items in Stock'), 'value' => count($stock), 'type' => 'number'],
            ['label' => __('Stock Value'), 'value' => round($total, 2), 'type' => 'money'],
        ];
        if ($gl !== null) {
            $summary[] = ['label' => __('GL').' '.$control['label'], 'value' => $gl, 'type' => 'money'];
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
            'notes' => [__('Unit cost = the latest recorded stock cost for the item, or its purchase price when no stock cost is recorded.')],
        ];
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
                SUM(it.quantity) as quantity, SUM(it.quantity * it.unit_price - COALESCE(it.discount_amount, 0)) as revenue')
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
            $rows[] = $line;
            foreach ($sum as $key => $value) {
                $sum[$key] += $line[$key];
            }
        }
        usort($rows, fn ($a, $b) => $b['revenue'] <=> $a['revenue']);
        $rows[] = ['item' => __('Total')] + array_map(fn ($v) => round($v, 2), $sum)
            + ['margin_percent' => abs($sum['revenue']) >= 0.005 ? round($sum['margin'] / $sum['revenue'] * 100, 1) : null, '_style' => 'total'];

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
            ],
        ];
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
            ->get(['a.id', 'a.name', 'a.serial_code', 'a.purchase_date', 'a.quantity', 'a.unit_price', 'a.purchase_cost',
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
        $start = $asset->depreciation_start_date ? Carbon::parse($asset->depreciation_start_date) : null;
        if (!$start || $date->lt($start)) {
            return 0.0;
        }
        $limit = max($this->cost($asset) - (float) $asset->salvage_value, 0);
        $anchor = $asset->last_calculated_date ? Carbon::parse($asset->last_calculated_date) : $start;
        $anchorValue = $asset->last_calculated_date ? (float) $asset->accumulated_depreciation : 0.0;
        $value = $anchorValue + (float) $asset->annual_depreciation * ($anchor->diffInDays($date, false) / 365);

        return min(max($value, 0), $limit);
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
