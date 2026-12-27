<?php

namespace Workdo\ProductService\Http\Controllers;

use App\Models\Warehouse;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Models\StockMovement;
use Workdo\ProductService\Services\StockAdjustmentService;

class StockMovementController extends Controller
{
    /** Every recorded stock change: sale deductions, voids, manual adjustments and goods receipts/returns. */
    public function index(Request $request)
    {
        if (!Auth::user()->can('manage-stock')) {
            return back()->with('error', __('Permission denied'));
        }

        $creatorId = creatorId();
        $validated = $request->validate([
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
            'warehouse_id' => 'nullable|integer',
            'type' => 'nullable|string|in:all,pos_sale,pos_void,adjustment,goods_receipt,goods_return',
            'search' => 'nullable|string|max:100',
            'sort' => 'nullable|in:newest,cost,quantity',
            'direction' => 'nullable|in:asc,desc',
            'per_page' => 'nullable|integer|min:5|max:100',
        ]);

        $dateTo = Carbon::parse($validated['date_to'] ?? now())->toDateString();
        $dateFrom = Carbon::parse($validated['date_from'] ?? now()->subDays(6))->toDateString();
        $type = $validated['type'] ?? 'all';
        $sort = $validated['sort'] ?? 'newest';
        $direction = $validated['direction'] ?? 'desc';

        // Everything the filters allow, before the type tab narrows it down (the summary and tab counts use this).
        $filtered = fn () => StockMovement::query()
            ->join('product_service_items as items', 'items.id', '=', 'stock_movements.product_id')
            ->leftJoin('pos', function ($join) {
                $join->on('pos.id', '=', 'stock_movements.reference_id')->where('stock_movements.reference_type', '=', 'pos');
            })
            ->where('stock_movements.created_by', $creatorId)
            ->whereBetween('stock_movements.movement_date', [$dateFrom, $dateTo])
            ->when($validated['warehouse_id'] ?? null, fn ($q, $w) => $q->where('stock_movements.warehouse_id', $w))
            ->when($validated['search'] ?? null, fn ($q, $s) => $q->where(function ($x) use ($s) {
                $x->where('items.name', 'like', "%{$s}%")->orWhere('items.sku', 'like', "%{$s}%")->orWhere('pos.sale_number', 'like', "%{$s}%")
                    ->orWhere('stock_movements.notes', 'like', "%{$s}%");
            }));

        $counts = $filtered()
            ->selectRaw('stock_movements.movement_type as type, COUNT(*) as n, SUM(stock_movements.total_cost) as cost')
            ->groupBy('stock_movements.movement_type')
            ->get()
            ->keyBy('type');
        $summary = [
            'total' => (int) $counts->sum('n'),
            'sold' => (int) ($counts['pos_sale']->n ?? 0),
            // Net of voided sales, so it agrees with the COGS report.
            'sold_cost' => round((float) ($counts['pos_sale']->cost ?? 0) - (float) ($counts['pos_void']->cost ?? 0), 2),
            'voided' => (int) ($counts['pos_void']->n ?? 0),
            'adjustments' => (int) ($counts['adjustment']->n ?? 0),
            'receipts' => (int) ($counts['goods_receipt']->n ?? 0) + (int) ($counts['goods_return']->n ?? 0),
        ];

        $orderColumn = match ($sort) {
            'cost' => 'stock_movements.total_cost',
            'quantity' => 'stock_movements.quantity',
            default => 'stock_movements.id',
        };

        $movements = $filtered()
            ->leftJoin('product_service_units as units', 'units.id', '=', 'items.unit')
            ->leftJoin('warehouses', 'warehouses.id', '=', 'stock_movements.warehouse_id')
            ->leftJoin('product_service_items as menu', 'menu.id', '=', 'stock_movements.source_product_id')
            ->when($type !== 'all', fn ($q) => $q->where('stock_movements.movement_type', $type))
            ->orderBy($orderColumn, $direction)
            ->orderByDesc('stock_movements.id')
            ->select([
                'stock_movements.id', 'stock_movements.movement_date', 'stock_movements.created_at', 'stock_movements.movement_type',
                'stock_movements.reason', 'stock_movements.notes', 'stock_movements.quantity', 'stock_movements.unit_cost',
                'stock_movements.total_cost', 'stock_movements.reference_id',
                'items.name as item', 'items.sku', 'units.unit_name as unit',
                'warehouses.name as warehouse', 'pos.sale_number', 'pos.id as sale_id', 'menu.name as menu_item',
                'stock_movements.source_quantity',
            ])
            ->paginate($validated['per_page'] ?? 15)
            ->withQueryString()
            // The stored date as written (Y-m-d). Serialised as a date cast it became a UTC time, and the
            // page showed the day before in time zones ahead of UTC.
            ->through(fn (StockMovement $movement) => ['movement_date' => $movement->movement_date?->toDateString()] + $movement->toArray());

        return Inertia::render('ProductService/Stock/Movements', [
            'movements' => $movements,
            'summary' => $summary,
            'filters' => [
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'warehouse_id' => $validated['warehouse_id'] ?? '',
                'type' => $type,
                'search' => $validated['search'] ?? '',
                'sort' => $sort,
                'direction' => $direction,
            ],
            'warehouses' => Warehouse::where('created_by', $creatorId)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** Manual change to a stock quantity: more, less, or "set to the counted quantity". */
    public function adjust(Request $request, StockAdjustmentService $adjustments)
    {
        if (!Auth::user()->can('create-stock')) {
            return back()->with('error', __('Permission denied'));
        }

        $validated = $request->validate([
            'product_id' => 'required|integer',
            'warehouse_id' => 'required|integer',
            'type' => 'required|in:' . implode(',', StockAdjustmentService::TYPES),
            'quantity' => 'required|numeric|min:0',
            'reason' => 'required|string|in:' . implode(',', StockAdjustmentService::REASONS),
            'notes' => 'nullable|string|max:500',
            'date' => 'nullable|date',
        ]);

        $product = ProductServiceItem::where('created_by', creatorId())->findOrFail($validated['product_id']);
        Warehouse::where('created_by', creatorId())->findOrFail($validated['warehouse_id']);

        try {
            $adjustments->adjust(
                $product,
                (int) $validated['warehouse_id'],
                $validated['type'],
                (float) $validated['quantity'],
                $validated['reason'],
                $validated['notes'] ?? null,
                $validated['date'] ?? null,
            );
        } catch (\RuntimeException $e) {
            return back()->withErrors(['quantity' => $e->getMessage()]);
        }

        return back()->with('success', __('Stock adjusted.'));
    }
}
