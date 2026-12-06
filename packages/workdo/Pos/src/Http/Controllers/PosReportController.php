<?php

namespace Workdo\Pos\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\Pos\Models\PosItem;
use Workdo\ProductService\Models\ProductServiceItem;
use App\Models\Warehouse;
use Carbon\Carbon;
use Workdo\Pos\Models\Pos;
use Workdo\Pos\Models\PosReturn;
use Workdo\Pos\Models\PosReturnItem;

class PosReportController extends Controller
{
    public function sales(Request $request)
    {
        if(Auth::user()->can('manage-pos-reports')){
            $creatorId = creatorId();

            $validated = $request->validate([
                'date_from' => 'nullable|date',
                'date_to' => 'nullable|date|after_or_equal:date_from',
                'warehouse_id' => 'nullable|integer',
            ]);

            // Default period: the current month up to today.
            $dateTo = Carbon::parse($validated['date_to'] ?? now())->endOfDay();
            $dateFrom = Carbon::parse($validated['date_from'] ?? $dateTo->copy()->startOfMonth())->startOfDay();
            $warehouseId = $validated['warehouse_id'] ?? null;

            $warehouses = Warehouse::where('created_by', $creatorId)->select('id', 'name')->orderBy('name')->get();
            if ($warehouseId && !$warehouses->contains('id', $warehouseId)) {
                $warehouseId = null;
            }

            // Net sales (after discount) per sale, dated by the sale date.
            $netSales = fn () => Pos::query()
                ->join('pos_payments', 'pos_payments.pos_id', '=', 'pos.id')
                ->where('pos.created_by', $creatorId)
                ->where('pos.status', 'completed')
                ->when($warehouseId, fn ($q) => $q->where('pos.warehouse_id', $warehouseId));

            $inPeriod = fn () => $netSales()->whereBetween('pos.pos_date', [$dateFrom->toDateString(), $dateTo->toDateString()]);

            $summaryRow = $inPeriod()
                ->selectRaw('COUNT(DISTINCT pos.id) as sales_count, COALESCE(SUM(pos_payments.amount),0) as gross, COALESCE(SUM(pos_payments.discount),0) as discount, COALESCE(SUM(pos_payments.discount_amount),0) as net')
                ->first();
            $summary = [
                'sales_count' => (int) $summaryRow->sales_count,
                'gross' => round((float) $summaryRow->gross, 2),
                'discount' => round((float) $summaryRow->discount, 2),
                'net' => round((float) $summaryRow->net, 2),
                'average' => $summaryRow->sales_count ? round((float) $summaryRow->net / $summaryRow->sales_count, 2) : 0,
            ];

            $salesData = Pos::where('pos.created_by', $creatorId)
                ->where('pos.status', 'completed')
                ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
                ->whereBetween('pos_date', [$dateFrom->toDateString(), $dateTo->toDateString()])
                ->with(['customer:id,name', 'warehouse:id,name', 'payment:pos_id,amount,discount,discount_amount'])
                ->orderByDesc('pos_date')
                ->orderByDesc('id')
                ->paginate(20)
                ->withQueryString();
            $salesData->getCollection()->transform(function ($sale) {
                $sale->total = (float) ($sale->payment->discount_amount ?? 0);
                $sale->sale_date = Carbon::parse($sale->pos_date ?? $sale->created_at)->toDateString();
                return $sale;
            });

            // Daily sales across the period (last 62 days of it at most).
            $dailyFrom = $dateFrom->copy()->max($dateTo->copy()->subDays(61)->startOfDay());
            $daily = $netSales()
                ->whereBetween('pos.pos_date', [$dailyFrom->toDateString(), $dateTo->toDateString()])
                ->selectRaw('DATE(pos.pos_date) as day, SUM(pos_payments.discount_amount) as sales, COUNT(DISTINCT pos.id) as count')
                ->groupBy('day')
                ->get()
                ->keyBy('day');
            $dailySales = [];
            for ($date = $dailyFrom->copy(); $date->lte($dateTo); $date->addDay()) {
                $row = $daily->get($date->toDateString());
                $dailySales[] = [
                    'date' => $date->format('M d'),
                    'sales' => round((float) ($row->sales ?? 0), 2),
                    'count' => (int) ($row->count ?? 0),
                ];
            }

            // Monthly sales for the 6 months ending with the period end.
            $monthsFrom = $dateTo->copy()->startOfMonth()->subMonths(5);
            $monthly = $netSales()
                ->whereBetween('pos.pos_date', [$monthsFrom->toDateString(), $dateTo->toDateString()])
                ->selectRaw("DATE_FORMAT(pos.pos_date, '%Y-%m') as ym, SUM(pos_payments.discount_amount) as sales, COUNT(DISTINCT pos.id) as count")
                ->groupBy('ym')
                ->get()
                ->keyBy('ym');
            $monthlySales = [];
            for ($i = 0; $i < 6; $i++) {
                $month = $monthsFrom->copy()->addMonths($i);
                $row = $monthly->get($month->format('Y-m'));
                $monthlySales[] = [
                    'month' => $month->format('M Y'),
                    'sales' => round((float) ($row->sales ?? 0), 2),
                    'count' => (int) ($row->count ?? 0),
                ];
            }

            // Sales per warehouse (cafe / outlet) in the period.
            $warehouseSales = $inPeriod()
                ->leftJoin('warehouses', 'warehouses.id', '=', 'pos.warehouse_id')
                ->selectRaw("COALESCE(warehouses.name, 'Unknown') as name, SUM(pos_payments.discount_amount) as sales, COUNT(DISTINCT pos.id) as count")
                ->groupBy('pos.warehouse_id', 'warehouses.name')
                ->orderByDesc('sales')
                ->get()
                ->map(fn ($row) => ['name' => $row->name, 'sales' => round((float) $row->sales, 2), 'count' => (int) $row->count])
                ->values();

            // Discount data - Top 10 products with discounts
            $discountData = PosItem::where('created_by', $creatorId)
                ->where('item_discount_amount', '>', 0)
                ->with('product')
                ->get()
                ->groupBy('product_id')
                ->map(function($items, $productId) {
                    $product = $items->first()->product;
                    return [
                        'product_name' => $product->name ?? 'Unknown',
                        'sku' => $product->sku ?? 'N/A',
                        'total_discount_given' => $items->sum('item_discount_amount'),
                        'total_revenue' => $items->sum('total_amount'),
                    ];
                })
                ->sortByDesc('total_discount_given')
                ->take(10)
                ->values();

            // Monthly discount trends
            $monthlyDiscounts = [];
            for ($i = 5; $i >= 0; $i--) {
                $date = Carbon::now()->subMonths($i);
                $discountAmount = PosItem::where('created_by', $creatorId)
                    ->whereYear('created_at', $date->year)
                    ->whereMonth('created_at', $date->month)
                    ->sum('item_discount_amount');
                $monthlyDiscounts[] = [
                    'month' => $date->format('M Y'),
                    'discount_amount' => $discountAmount,
                ];
            }

            // Return data - Top 10 products with returns
            $returnData = PosReturnItem::whereHas('posReturn', function($query) use ($creatorId) {
                    $query->where('created_by', $creatorId);
                })
                ->with('product')
                ->get()
                ->groupBy('product_id')
                ->map(function($items, $productId) {
                    $product = $items->first()->product;
                    $totalReturns = $items->sum('return_quantity');
                    $totalReturnAmount = $items->sum('total_amount');
                    
                    return [
                        'product_name' => $product->name ?? 'Unknown',
                        'sku' => $product->sku ?? 'N/A',
                        'total_returns' => $totalReturns,
                        'total_return_amount' => $totalReturnAmount,
                    ];
                })
                ->sortByDesc('total_return_amount')
                ->take(10)
                ->values();

            // Monthly return trends
            $monthlyReturns = [];
            for ($i = 5; $i >= 0; $i--) {
                $date = Carbon::now()->subMonths($i);
                $returnAmount = PosReturn::where('created_by', $creatorId)
                    ->whereYear('created_at', $date->year)
                    ->whereMonth('created_at', $date->month)
                    ->sum('total_amount');
                $returnCount = PosReturn::where('created_by', $creatorId)
                    ->whereYear('created_at', $date->year)
                    ->whereMonth('created_at', $date->month)
                    ->count();
                $monthlyReturns[] = [
                    'month' => $date->format('M Y'),
                    'return_amount' => $returnAmount,
                    'return_count' => $returnCount,
                ];
            }

            // Return statistics
            $totalReturns = PosReturn::where('created_by', $creatorId)->count();
            $totalReturnAmount = PosReturn::where('created_by', $creatorId)->sum('total_amount');

            $returnStats = [
                'total_returns' => $totalReturns,
                'total_return_amount' => $totalReturnAmount,
            ];

            return Inertia::render('Pos/Reports/Sales', [
                'salesData' => $salesData,
                'dailySales' => $dailySales,
                'monthlySales' => $monthlySales,
                'warehouseSales' => $warehouseSales,
                'summary' => $summary,
                'warehouses' => $warehouses,
                'filters' => [
                    'date_from' => $dateFrom->toDateString(),
                    'date_to' => $dateTo->toDateString(),
                    'warehouse_id' => $warehouseId ? (string) $warehouseId : '',
                ],
                'discountData' => $discountData,
                'monthlyDiscounts' => $monthlyDiscounts,
                'returnData' => $returnData,
                'monthlyReturns' => $monthlyReturns,
                'returnStats' => $returnStats,
            ]);
        }else{
            return redirect()->route('pos.index')->with('error', __('Permission denied'));
        }
    }

    public function products(Request $request)
    {
        if(Auth::user()->can('manage-pos-reports')){
            $creatorId = creatorId();

            // Get approved/completed returns grouped by product
            $returnData = PosReturnItem::whereHas('posReturn', function($query) use ($creatorId) {
                    $query->where('created_by', $creatorId)
                          ->whereIn('status', ['approved', 'completed']);
                })
                ->selectRaw('product_id, SUM(return_quantity) as total_return_quantity, SUM(total_amount) as total_return_amount')
                ->groupBy('product_id')
                ->get()
                ->keyBy('product_id');

            // Product performance data
            $productData = PosItem::where('created_by', $creatorId)
                ->whereHas('sale', fn ($q) => $q->where('status', 'completed'))
                ->with('product')
                ->get()
                ->groupBy('product_id')
                ->map(function($items, $productId) use ($returnData) {
                    $product = $items->first()->product;
                    if (!$product) {
                        return null;
                    }
                    $returns = $returnData->get($productId);
                    $returnQuantity = $returns ? (float) $returns->total_return_quantity : 0;
                    $returnAmount = $returns ? (float) $returns->total_return_amount : 0;

                    return [
                        'name' => $product->name,
                        'sku' => $product->sku,
                        'total_quantity' => max(0, $items->sum('quantity') - $returnQuantity),
                        'total_revenue' => max(0, $items->sum('total_amount') - $returnAmount),
                        'total_orders' => $items->pluck('pos_id')->unique()->count()
                    ];
                })
                ->filter()
                ->sortByDesc('total_revenue')
                ->values();

            return Inertia::render('Pos/Reports/Products', [
                'productData' => $productData,
            ]);
        }else{
            return redirect()->route('pos.index')->with('error', __('Permission denied'));
        }
    }

    /**
     * Cost of goods sold: what was sold, what raw materials that used, and what it cost, for a period.
     */
    public function cogs(Request $request)
    {
        if (!Auth::user()->can('manage-pos-reports')) {
            return redirect()->route('pos.index')->with('error', __('Permission denied'));
        }

        $creatorId = creatorId();
        $validated = $request->validate([
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
            'warehouse_id' => 'nullable|integer',
        ]);

        $dateTo = Carbon::parse($validated['date_to'] ?? now())->endOfDay();
        // Default period: today.
        $dateFrom = Carbon::parse($validated['date_from'] ?? $dateTo->copy())->startOfDay();

        $warehouses = Warehouse::where('created_by', $creatorId)->select('id', 'name')->orderBy('name')->get();
        $warehouseId = $validated['warehouse_id'] ?? null;
        if ($warehouseId && !$warehouses->contains('id', $warehouseId)) {
            $warehouseId = null;
        }

        $range = [$dateFrom->toDateString(), $dateTo->toDateString()];

        // Cost of each sale line. Sales made after the recipe existed have exact movements; older sales
        // are costed with today's recipe (or the item's purchase price when it has none).
        $lineMovementCost = \Workdo\ProductService\Models\StockMovement::query()
            ->where('created_by', $creatorId)
            ->where('movement_type', 'pos_sale')
            ->where('reference_type', 'pos')
            ->whereBetween('movement_date', $range)
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->groupBy('reference_id', 'source_product_id')
            ->selectRaw('reference_id, source_product_id, SUM(total_cost) as cost')
            ->get()
            ->mapWithKeys(fn ($m) => [$m->reference_id . ':' . $m->source_product_id => (float) $m->cost]);

        $recipes = app(\Workdo\ProductService\Services\RecipeStockService::class);
        $fallbackUnitCost = [];

        $lines = PosItem::query()
            ->join('pos', 'pos.id', '=', 'pos_items.pos_id')
            ->join('product_service_items as items', 'items.id', '=', 'pos_items.product_id')
            ->where('pos.created_by', $creatorId)
            ->where('pos.status', 'completed')
            ->whereBetween('pos.pos_date', $range)
            ->when($warehouseId, fn ($q) => $q->where('pos.warehouse_id', $warehouseId))
            ->get(['pos.id as pos_id', 'pos.pos_date', 'items.id', 'items.name', 'items.sku', 'items.purchase_price', 'pos_items.quantity', 'pos_items.subtotal']);

        $sold = $lines->groupBy('id')->map(function ($rows) use ($lineMovementCost, $recipes, &$fallbackUnitCost) {
            $first = $rows->first();
            $usesRecipe = false;
            $cost = 0.0;

            foreach ($rows as $row) {
                $key = $row->pos_id . ':' . $row->id;
                if ($lineMovementCost->has($key)) {
                    $cost += $lineMovementCost[$key];
                    $usesRecipe = true;
                    continue;
                }
                if (!array_key_exists($row->id, $fallbackUnitCost)) {
                    $recipe = $recipes->recipeFor($row->id);
                    $fallbackUnitCost[$row->id] = $recipe ? $recipes->costPerPortion($recipe) : (float) $row->purchase_price;
                }
                $cost += (float) $row->quantity * $fallbackUnitCost[$row->id];
            }

            $revenue = round((float) $rows->sum('subtotal'), 2);
            $cost = round($cost, 2); // profit and margin use the cost as it is shown, so the row always adds up

            return [
                'id' => $first->id,
                'name' => $first->name,
                'sku' => $first->sku,
                'orders' => $rows->pluck('pos_id')->unique()->count(),
                'last_sold' => Carbon::parse($rows->max('pos_date'))->toDateString(),
                'last_pos_id' => (int) $rows->max('pos_id'),
                'quantity' => (float) $rows->sum('quantity'),
                'revenue' => round($revenue, 2),
                'cost' => round($cost, 2),
                'profit' => round($revenue - $cost, 2),
                'margin_percent' => $revenue > 0 ? round(($revenue - $cost) / $revenue * 100, 1) : 0,
                'uses_recipe' => $usesRecipe || isset($fallbackUnitCost[$first->id]) && $recipes->recipeFor($first->id) !== null,
            ];
        })->sortByDesc('last_pos_id')->values(); // most recently sold first

        $revenue = round($sold->sum('revenue'), 2);
        $cogs = round($sold->sum('cost'), 2);

        return Inertia::render('Pos/Reports/Cogs', [
            'filters' => ['date_from' => $dateFrom->toDateString(), 'date_to' => $dateTo->toDateString(), 'warehouse_id' => $warehouseId],
            'warehouses' => $warehouses,
            'summary' => [
                'items_sold' => $sold->sum('quantity'),
                'revenue' => $revenue,
                'cogs' => $cogs,
                'gross_profit' => round($revenue - $cogs, 2),
                'margin_percent' => $revenue > 0 ? round(($revenue - $cogs) / $revenue * 100, 1) : 0,
            ],
            'sold' => $sold,
        ]);
    }

    /** Raw materials used by POS sales (through recipes) in a period, one row per material. */
    public function rawMaterials(Request $request)
    {
        if (!Auth::user()->can('manage-pos-reports')) {
            return redirect()->route('pos.index')->with('error', __('Permission denied'));
        }

        $creatorId = creatorId();
        $validated = $request->validate([
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
            'warehouse_id' => 'nullable|integer',
        ]);

        $dateTo = Carbon::parse($validated['date_to'] ?? now())->endOfDay();
        $dateFrom = Carbon::parse($validated['date_from'] ?? $dateTo->copy())->startOfDay(); // default period: today

        $warehouses = Warehouse::where('created_by', $creatorId)->select('id', 'name')->orderBy('name')->get();
        $warehouseId = $validated['warehouse_id'] ?? null;
        if ($warehouseId && !$warehouses->contains('id', $warehouseId)) {
            $warehouseId = null;
        }

        // Stock movements the completed POS sales created for raw materials.
        $movements = fn () => \Workdo\ProductService\Models\StockMovement::query()
            ->join('pos', 'pos.id', '=', 'stock_movements.reference_id')
            ->where('pos.status', 'completed')
            ->where('stock_movements.reference_type', 'pos')
            ->where('stock_movements.created_by', $creatorId)
            ->where('stock_movements.movement_type', 'pos_sale')
            ->whereBetween('stock_movements.movement_date', [$dateFrom->toDateString(), $dateTo->toDateString()])
            ->when($warehouseId, fn ($q) => $q->where('stock_movements.warehouse_id', $warehouseId));

        // Menu items each raw material went into.
        $usedIn = $movements()
            ->join('product_service_items as menu', 'menu.id', '=', 'stock_movements.source_product_id')
            ->select('stock_movements.product_id', 'menu.name')
            ->distinct()
            ->get()
            ->groupBy('product_id')
            ->map(fn ($rows) => $rows->pluck('name')->sort()->values());

        $materials = $movements()
            ->join('product_service_items as items', 'items.id', '=', 'stock_movements.product_id')
            ->leftJoin('product_service_units as units', 'units.id', '=', 'items.unit')
            ->groupBy('items.id', 'items.name', 'items.sku', 'units.unit_name')
            ->selectRaw('items.id, items.name, items.sku, units.unit_name as unit, COUNT(DISTINCT stock_movements.reference_id) as orders, MAX(stock_movements.movement_date) as last_used, SUM(-stock_movements.quantity) as quantity, SUM(stock_movements.total_cost) as cost')
            ->orderByDesc('cost')
            ->get()
            ->map(fn ($row) => [
                'id' => $row->id,
                'name' => $row->name,
                'sku' => $row->sku,
                'unit' => $row->unit,
                'orders' => (int) $row->orders,
                'last_used' => Carbon::parse($row->last_used)->toDateString(),
                'used_in' => $usedIn[$row->id] ?? [],
                'quantity' => round((float) $row->quantity, 4),
                'average_cost' => (float) $row->quantity > 0 ? round((float) $row->cost / (float) $row->quantity, 4) : 0,
                'cost' => round((float) $row->cost, 2),
            ]);

        $totalCost = round($materials->sum('cost'), 2);
        $top = $materials->first();

        return Inertia::render('Pos/Reports/RawMaterials', [
            'filters' => ['date_from' => $dateFrom->toDateString(), 'date_to' => $dateTo->toDateString(), 'warehouse_id' => $warehouseId],
            'warehouses' => $warehouses,
            'summary' => [
                'materials' => $materials->count(),
                'orders' => (int) $movements()->distinct()->count('stock_movements.reference_id'),
                'total_cost' => $totalCost,
                'top_name' => $top['name'] ?? null,
                'top_share' => $top && $totalCost > 0 ? round($top['cost'] / $totalCost * 100, 1) : 0,
            ],
            'materials' => $materials,
        ]);
    }

    public function customers(Request $request)
    {
        if(Auth::user()->can('manage-pos-reports')){
            $creatorId = creatorId();
            
            // Customer analysis data
            $customerData = PosItem::where('created_by', $creatorId)
                ->whereHas('sale', fn ($q) => $q->where('status', 'completed'))
                ->with('sale.customer')
                ->get()
                ->groupBy('sale.customer_id')
                ->map(function($items, $customerId) {
                    $customer = $items->first()->sale->customer;
                    $totalSpent = $items->sum('total_amount');
                    $orderCount = $items->pluck('pos_id')->unique()->count();
                    return [
                        'customer_id' => $customerId,
                        'customer' => ['name' => $customer->name ?? 'Walk-in'],
                        'total_orders' => $orderCount,
                        'total_spent' => $totalSpent,
                        'avg_order_value' => $orderCount > 0 ? $totalSpent / $orderCount : 0,
                        'last_order_date' => $items->max('created_at')
                    ];
                })
                ->sortByDesc('total_spent')
                ->take(20)
                ->values();

            return Inertia::render('Pos/Reports/Customers', [
                'customerData' => $customerData,
            ]);
        }else{
            return redirect()->route('pos.index')->with('error', __('Permission denied'));
        }
    }


}