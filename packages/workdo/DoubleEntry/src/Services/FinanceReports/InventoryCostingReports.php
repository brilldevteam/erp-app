<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Workdo\ProductService\Services\StockCosting;

/**
 * Finance phase 2 E1a/E1b (PROVISIONAL, shadow mode): compares the cost history with the stock on hand and with GL 1200.
 * Diagnostics only: no other report or journal uses the cost history yet. Unknown units are shown with their quantity
 * and no value; money totals are known values only.
 */
class InventoryCostingReports
{
    /** Stock writers that do not record costs (plan section 12.5). Their products show a difference. */
    public const NOT_COVERED = ['Zoho migration (historical data, no costs)'];

    public function __construct(private LedgerHelper $ledger)
    {
    }

    public function diagnostics(array $filters): array
    {
        $company = (int) creatorId();
        if (!StockCosting::enabled($company)) {
            return ['columns' => [['key' => 'product', 'label' => __('Product'), 'type' => 'text']], 'rows' => [], 'summary' => [],
                'notes' => [__('Inventory costing is switched off for this company. A user with the right to manage inventory costing can switch it on on the Stock Counts page.')]];
        }
        $products = DB::table('product_service_items')->where('created_by', $company)->where('type', 'product')->orderBy('name')->get(['id', 'name', 'sku']);
        $stock = DB::table('warehouse_stocks')->whereIn('product_id', $products->pluck('id'))->groupBy('product_id')->selectRaw('product_id, SUM(quantity) as qty')->pluck('qty', 'product_id');
        $costing = Schema::hasTable('stock_costing_products')
            ? DB::table('stock_costing_products')->where('created_by', $company)->get()->keyBy('product_id') : collect();
        $rows = [];
        $knownValue = 0.0;
        $unknownUnits = 0.0;
        $differences = 0;
        foreach ($products as $product) {
            $c = $costing->get($product->id);
            $onHand = round((float) ($stock[$product->id] ?? 0), 4);
            $known = round((float) ($c->known_quantity ?? 0), 4);
            $unknown = round((float) ($c->unknown_quantity ?? 0), 4);
            $value = round((float) ($c->known_value ?? 0), 2);
            $difference = round($onHand - $known - $unknown, 4);
            if (!$c && abs($onHand) < 0.00001) {
                continue;
            }
            $knownValue += $value;
            $unknownUnits += $unknown;
            $differences += abs($difference) >= 0.00001 ? 1 : 0;
            $rows[] = [
                'product' => $product->name.($product->sku ? ' ('.$product->sku.')' : ''), 'on_hand' => $onHand, 'known_quantity' => $known, 'unknown_quantity' => $unknown,
                'difference' => $difference, 'average_cost' => $known > 0 ? round($value / $known, 4) : null, 'known_value' => $value,
                '_style' => abs($difference) >= 0.00001 ? 'warning' : null,
            ];
        }
        // Finance phase 2 E1b: stock per warehouse less net history per warehouse, so a missed movement shows up.
        $layerQty = DB::table('stock_valuation_layers')->where('created_by', $company)->whereNotNull('warehouse_id')
            ->groupBy('product_id', 'warehouse_id')->selectRaw('product_id, warehouse_id, SUM(quantity) as qty')->get()
            ->mapWithKeys(fn ($r) => [$r->product_id.':'.$r->warehouse_id => (float) $r->qty]);
        $names = $products->keyBy('id');
        $warehouses = DB::table('warehouses')->where('created_by', $company)->pluck('name', 'id');
        $warehouseRows = [];
        foreach (DB::table('warehouse_stocks')->whereIn('product_id', $products->pluck('id'))->get(['product_id', 'warehouse_id', 'quantity']) as $ws) {
            $gap = round((float) $ws->quantity - ($layerQty[$ws->product_id.':'.$ws->warehouse_id] ?? 0), 4);
            if (abs($gap) >= 0.00001) {
                $warehouseRows[] = ['product' => ($warehouses[$ws->warehouse_id] ?? '#'.$ws->warehouse_id).': '.($names[$ws->product_id]->name ?? ''), 'difference' => $gap, '_style' => 'warning'];
            }
        }
        $diagnostic = fn (string $event) => DB::table('stock_valuation_layers')->where('created_by', $company)->where('event', $event)->whereNull('compensated_at');
        $heldTrueUp = round((float) DB::table('stock_valuation_layers')->where('created_by', $company)->where('event', 'true_up')->whereNull('compensated_at')->sum('value'), 2);
        $soldTrueUp = round((float) $diagnostic('true_up_sold')->sum('value'), 2);
        $unmatched = (int) $diagnostic('true_up_unmatched')->count();
        $untraceable = (int) $diagnostic('credit_cogs')->whereNull('value')->count();

        $inventory = $this->ledger->accountByCode('1200');
        $gl = $inventory ? round((float) ($this->ledger->balancesAsOf(now()->toDateString())[$inventory['id']] ?? 0), 2) : null;
        $rows[] = ['product' => __('Known values only'), 'unknown_quantity' => round($unknownUnits, 4), 'known_value' => round($knownValue, 2), '_style' => 'total'];
        $rows[] = ['product' => __('GL 1200 Inventory balance today'), 'known_value' => $gl, '_style' => 'subtotal'];
        $rows[] = ['product' => __('Known cost history less GL 1200 (not explained yet: history starts when costing is switched on)'), 'known_value' => $gl === null ? null : round($knownValue - $gl, 2), '_style' => 'warning'];
        if ($warehouseRows) {
            $rows[] = ['product' => __('By warehouse: opening history not loaded yet, or a missing movement'), '_style' => 'subtotal'];
            array_push($rows, ...$warehouseRows);
        }

        return [
            'columns' => [
                ['key' => 'product', 'label' => __('Product'), 'type' => 'text'],
                ['key' => 'on_hand', 'label' => __('On hand'), 'type' => 'number'],
                ['key' => 'known_quantity', 'label' => __('Units with a known cost'), 'type' => 'number'],
                ['key' => 'unknown_quantity', 'label' => __('Units with unknown cost'), 'type' => 'number'],
                ['key' => 'difference', 'label' => __('On hand not in the cost history'), 'type' => 'number'],
                ['key' => 'average_cost', 'label' => __('Average cost'), 'type' => 'money'],
                ['key' => 'known_value', 'label' => __('Known value'), 'type' => 'money'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Known value'), 'value' => round($knownValue, 2), 'type' => 'money'],
                ['label' => __('Units with unknown cost'), 'value' => round($unknownUnits, 4), 'type' => 'number', 'warning' => $unknownUnits > 0],
                ['label' => __('Products with stock outside the cost history'), 'value' => $differences, 'type' => 'number', 'warning' => $differences > 0],
                ['label' => __('Warehouse lines with stock outside the cost history'), 'value' => count($warehouseRows), 'type' => 'number', 'warning' => count($warehouseRows) > 0],
                ['label' => __('Bill price true-up on units held (in known value)'), 'value' => $heldTrueUp, 'type' => 'money'],
                ['label' => __('Bill price true-up on units already sold (not posted)'), 'value' => $soldTrueUp, 'type' => 'money', 'warning' => abs($soldTrueUp) > 0],
                ['label' => __('Bill matches without a costed receipt line'), 'value' => $unmatched, 'type' => 'number', 'warning' => $unmatched > 0],
                ['label' => __('Credit note lines without an original cost'), 'value' => $untraceable, 'type' => 'number', 'warning' => $untraceable > 0],
            ],
            'notes' => [
                __('Provisional (Shakir #42), shadow mode: each stock change is recorded with its cost (moving average per product for the company). Inventory Valuation, the other reports and the journals do not use it yet.'),
                __('Stock that was on hand before costing was switched on has no history until the opening valuation (stage E1c), so it shows as "on hand not in the cost history".'),
                __('Not recording costs yet: :list.', ['list' => implode(', ', array_map(fn ($w) => __($w), self::NOT_COVERED))]),
                __('A zero difference means the quantities agree; it does not prove the costs are right. The true-up on units already sold and credit note costs are recorded for the later posting stage and change no value here.'),
            ],
        ];
    }
}
