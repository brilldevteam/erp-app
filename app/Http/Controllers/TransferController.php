<?php

namespace App\Http\Controllers;

use App\Services\Audit\AuditTrail;
use App\Models\Transfer;
use App\Models\Warehouse;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Models\WarehouseStock;
use App\Http\Requests\StoreTransferRequest;
use App\Events\CreateTransfer;
use App\Events\DestroyTransfer;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class TransferController extends Controller
{
    public function index()
    {
        if(Auth::user()->can('manage-transfers')){
            // Same visibility for the list and the summary boxes.
            $scope = function($q) {
                if(Auth::user()->can('manage-any-transfers')) {
                    $q->where('created_by', creatorId());
                } elseif(Auth::user()->can('manage-own-transfers')) {
                    $q->where('creator_id', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            };
            $search = trim((string) (request('search') ?: request('product_name')));
            $sort = in_array(request('sort'), ['date', 'quantity', 'created_at'], true) ? request('sort') : null;
            $direction = strtolower((string) request('direction', 'desc')) === 'asc' ? 'asc' : 'desc';
            $dates = request('date_range') ? explode(' - ', request('date_range')) : [];

            $transfers = Transfer::query()
                ->with(['fromWarehouse:id,name', 'toWarehouse:id,name', 'product:id,name,sku,unit'])
                ->where($scope)
                ->when($search !== '', function($q) use ($search) {
                    $q->whereHas('product', function($query) use ($search) {
                        $query->where(fn($query) => $query->where('name', 'like', '%' . $search . '%')->orWhere('sku', 'like', '%' . $search . '%'));
                    });
                })
                ->when(request('from_warehouse'), function($q) {
                    $q->where('from_warehouse', request('from_warehouse'));
                })
                ->when(request('to_warehouse'), function($q) {
                    $q->where('to_warehouse', request('to_warehouse'));
                })
                ->when(count($dates) === 2, fn($q) => $q->whereBetween('date', [$dates[0], $dates[1]]))
                ->when($sort, fn($q) => $q->orderBy($sort, $direction)->orderBy('id', $direction), fn($q) => $q->latest()->orderByDesc('id'))
                ->paginate(request('per_page', 10))
                ->withQueryString();

            $month = [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()];
            $thisMonth = fn () => Transfer::query()->where($scope)->whereBetween('date', $month);
            $summary = [
                'total' => Transfer::query()->where($scope)->count(),
                'this_month' => $thisMonth()->count(),
                'units_this_month' => (float) $thisMonth()->sum('quantity'),
                'products_this_month' => $thisMonth()->distinct()->count('product_id'),
            ];

            $warehouses = Warehouse::where('created_by', creatorId())->where('is_active', true)->get(['id', 'name']);
            $products = ProductServiceItem::where('created_by', creatorId())->get(['id', 'name', 'sku']);
            $warehouseStocks = WarehouseStock::with('product:id,name,sku')
                ->whereHas('product', function($q) {
                    $q->where('created_by', creatorId());
                })
                ->where('quantity', '>', 0)
                ->get();

            return Inertia::render('Transfers/Index', [
                'transfers' => $transfers,
                'warehouses' => $warehouses,
                'products' => $products,
                'warehouseStocks' => $warehouseStocks,
                'summary' => $summary,
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function create()
    {
        // Modal-based create, no separate page needed
        return back();
    }

    public function store(StoreTransferRequest $request)
    {
        if(Auth::user()->can('create-transfers')){
            $validated = $request->validated();

            // Save the transfer, move the stock and post the journal together:
            // if any step fails (for example a missing account), nothing is kept,
            // so trying again never moves the stock twice.
            try {
                app(AuditTrail::class)->created(function () use ($request, $validated) {
                    $transfer = new Transfer();
                    $transfer->from_warehouse = $validated['from_warehouse'];
                    $transfer->to_warehouse = $validated['to_warehouse'];
                    $transfer->product_id = $validated['product_id'];
                    $transfer->quantity = $validated['quantity'];
                    $transfer->date = $validated['date'];
                    $transfer->creator_id = Auth::id();
                    $transfer->created_by = creatorId();
                    $transfer->save();

                    // Decrease from source warehouse
                    $fromStock = WarehouseStock::where('product_id', $validated['product_id'])
                        ->where('warehouse_id', $validated['from_warehouse'])
                        ->lockForUpdate()
                        ->first();

                    if ($fromStock) {
                        $fromStock->quantity = max(0, $fromStock->quantity - $validated['quantity']);
                        $fromStock->save();
                    }

                    // Increase in destination warehouse
                    $toStock = WarehouseStock::where('product_id', $validated['product_id'])
                        ->where('warehouse_id', $validated['to_warehouse'])
                        ->lockForUpdate()
                        ->first()
                        ?? WarehouseStock::create([
                            'product_id' => $validated['product_id'],
                            'warehouse_id' => $validated['to_warehouse'],
                            'quantity' => 0,
                        ]);
                    $toStock->quantity += $validated['quantity'];
                    $toStock->save();

                    // Finance phase 2 E1a (PROVISIONAL, shadow): the units and their value move warehouse; the average does not change.
                    app(\Workdo\ProductService\Services\StockCosting::class)->transfer((int) $transfer->created_by, (int) $transfer->product_id,
                        (int) $transfer->from_warehouse, (int) $transfer->to_warehouse, (float) $transfer->quantity, (int) $transfer->id, (string) $transfer->date);

                    // Dispatch event for packages to handle their fields (posts the journal)
                    CreateTransfer::dispatch($request, $transfer);

                    return $transfer;
                });
            } catch (\Throwable $e) {
                report($e);
                return back()->with('error', $this->failureMessage($e, __('The transfer could not be saved. Nothing was changed.')));
            }

            return back()->with('success', __('The transfer has been created successfully.'));
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function show(Transfer $transfer)
    {
        if(Auth::user()->can('view-transfers')){
            $transfer->load(['fromWarehouse', 'toWarehouse', 'product']);

            return Inertia::render('Transfers/Show', [
                'transfer' => $transfer,
            ]);
        }
        return back()->with('error', __('Permission denied'));
    }

    public function destroy(Transfer $transfer)
    {
        if(Auth::user()->can('delete-transfers')){
            // Put the stock back, reverse the journal and delete the transfer together.
            try {
                app(AuditTrail::class)->record($transfer, 'deleted', function () use ($transfer) {
                    // A second click must not put the stock back twice.
                    if (!Transfer::whereKey($transfer->id)->lockForUpdate()->exists()) {
                        throw new \RuntimeException(__('This transfer is already deleted.'));
                    }

                    // Add back to source warehouse
                    $fromStock = WarehouseStock::where('product_id', $transfer->product_id)
                        ->where('warehouse_id', $transfer->from_warehouse)
                        ->lockForUpdate()
                        ->first()
                        ?? WarehouseStock::create([
                            'product_id' => $transfer->product_id,
                            'warehouse_id' => $transfer->from_warehouse,
                            'quantity' => 0,
                        ]);
                    $fromStock->quantity += $transfer->quantity;
                    $fromStock->save();

                    // Remove from destination warehouse
                    $toStock = WarehouseStock::where('product_id', $transfer->product_id)
                        ->where('warehouse_id', $transfer->to_warehouse)
                        ->lockForUpdate()
                        ->first();

                    if ($toStock) {
                        $toStock->quantity = max(0, $toStock->quantity - $transfer->quantity);
                        $toStock->save();
                    }

                    app(\Workdo\ProductService\Services\StockCosting::class)->reverseSource((int) $transfer->created_by, 'transfer', (int) $transfer->id, now()->toDateString(), 'Transfer deleted');
                    DestroyTransfer::dispatch($transfer);

                    $transfer->delete();
                });
            } catch (\Throwable $e) {
                report($e);
                return back()->with('error', $this->failureMessage($e, __('The transfer could not be deleted. Nothing was changed.')));
            }

            return back()->with('success', __('The transfer has been deleted.'));
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    /**
     * Plain reason for the person (such as a missing account); database errors stay hidden.
     */
    private function failureMessage(\Throwable $e, string $fallback): string
    {
        if ($e instanceof \Illuminate\Database\QueryException || $e instanceof \PDOException || $e->getMessage() === '') {
            return $fallback;
        }

        return $fallback . ' ' . $e->getMessage();
    }
}
