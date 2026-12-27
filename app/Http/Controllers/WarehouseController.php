<?php

namespace App\Http\Controllers;

use App\Services\Audit\AuditTrail;
use App\Models\Warehouse;
use App\Http\Requests\StoreWarehouseRequest;
use App\Http\Requests\UpdateWarehouseRequest;
use App\Events\CreateWarehouse;
use App\Events\DestroyWarehouse;
use App\Events\UpdateWarehouse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class WarehouseController extends Controller
{
    public function index()
    {
        if(Auth::user()->can('manage-warehouses')){
            // Same visibility for the list and the summary boxes.
            $scope = function($q) {
                if(Auth::user()->can('manage-any-warehouses')) {
                    $q->where('created_by', creatorId());
                } elseif(Auth::user()->can('manage-own-warehouses')) {
                    $q->where('creator_id', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            };
            $search = trim((string) (request('search') ?: request('name')));
            $sort = in_array(request('sort'), ['name', 'city', 'created_at', 'stock_products_count'], true) ? request('sort') : null;
            $direction = strtolower((string) request('direction', 'asc')) === 'desc' ? 'desc' : 'asc';

            $warehouses = Warehouse::query()
                ->where($scope)
                // Products in stock and total units held, for each warehouse.
                ->withCount(['stocks as stock_products_count' => fn($q) => $q->where('quantity', '>', 0)])
                ->withSum(['stocks as stock_units' => fn($q) => $q->where('quantity', '>', 0)], 'quantity')
                ->when($search !== '', fn($q) => $q->where(fn($q) => $q->where('name', 'like', '%' . $search . '%')
                    ->orWhere('address', 'like', '%' . $search . '%')
                    ->orWhere('city', 'like', '%' . $search . '%')
                    ->orWhere('phone', 'like', '%' . $search . '%')
                    ->orWhere('email', 'like', '%' . $search . '%')))
                ->when(request('city'), fn($q) => $q->where('city', request('city')))
                ->when(in_array((string) request('is_active'), ['0', '1'], true), fn($q) => $q->where('is_active', request('is_active')))
                ->when($sort, fn($q) => $q->orderBy($sort, $direction)->orderBy('id', $direction), fn($q) => $q->latest()->orderByDesc('id'))
                ->paginate(request('per_page', 10))
                ->withQueryString();

            $all = fn () => Warehouse::query()->where($scope);
            $summary = [
                'total' => $all()->count(),
                'active' => $all()->where('is_active', true)->count(),
                'inactive' => $all()->where('is_active', false)->count(),
                'with_stock' => $all()->whereHas('stocks', fn($q) => $q->where('quantity', '>', 0))->count(),
            ];
            $cities = $all()->whereNotNull('city')->where('city', '!=', '')->distinct()->orderBy('city')->pluck('city');

            return Inertia::render('warehouses/index', [
                'warehouses' => $warehouses,
                'summary' => $summary,
                'cities' => $cities,
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreWarehouseRequest $request)
    {
        if(Auth::user()->can('create-warehouses')){
            $validated = $request->validated();
            $isQuotationContext = $request->query('return_to') === 'quotation';
            $validated['is_active'] = $isQuotationContext
                ? true
                : $request->boolean('is_active', true);

            $warehouse = new Warehouse();
            $warehouse->name = $validated['name'];
            $warehouse->address = $validated['address'];
            $warehouse->city = $validated['city'];
            $warehouse->zip_code = $validated['zip_code'];
            $warehouse->phone = $validated['phone'];
            $warehouse->email = $validated['email'];
            $warehouse->is_active = $validated['is_active'];
            $warehouse->creator_id = Auth::id();
            $warehouse->created_by = creatorId();
            app(AuditTrail::class)->created(fn () => tap($warehouse)->save());

            // Dispatch event for packages to handle their fields
            CreateWarehouse::dispatch($request, $warehouse);

            if ($isQuotationContext) {
                return back()
                    ->with('success', __('The warehouse has been created successfully.'))
                    ->with('createdWarehouse', $warehouse->only(['id', 'name', 'address']));
            }

            return redirect()->route('warehouses.index')->with('success', __('The warehouse has been created successfully.'));
        }
        else{
            return redirect()->route('warehouses.index')->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateWarehouseRequest $request, Warehouse $warehouse)
    {
        if(Auth::user()->can('edit-warehouses')){
            $validated = $request->validated();
            $validated['is_active'] = $request->boolean('is_active', true);

            $warehouse->name = $validated['name'];
            $warehouse->address = $validated['address'];
            $warehouse->city = $validated['city'];
            $warehouse->zip_code = $validated['zip_code'];
            $warehouse->phone = $validated['phone'];
            $warehouse->email = $validated['email'];
            $warehouse->is_active = $validated['is_active'];
            app(AuditTrail::class)->record($warehouse, 'changed', fn () => $warehouse->save());

            // Dispatch event for packages to handle their fields
            UpdateWarehouse::dispatch($request, $warehouse);

            return back()->with('success', __('The warehouse details are updated successfully.'));
        }
        else{
            return redirect()->route('warehouses.index')->with('error', __('Permission denied'));
        }
    }

    public function destroy(Warehouse $warehouse)
    {
        if(Auth::user()->can('delete-warehouses')){
            $problem = app(\Workdo\Account\Services\DeletionGuard::class)
                ->delete($warehouse, fn () => DestroyWarehouse::dispatch($warehouse));
            if ($problem) {
                return back()->with('error', $problem);
            }

            return back()->with('success', __('The warehouse has been deleted.'));
        }
        else{
            return redirect()->route('warehouses.index')->with('error', __('Permission denied'));
        }
    }
}
