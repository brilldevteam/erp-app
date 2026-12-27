<?php

namespace Workdo\Assets\Http\Controllers;

use App\Services\Audit\AuditTrail;
use Workdo\Assets\Http\Controllers\Concerns\FiltersAssetLists;
use Workdo\Assets\Models\Asset;
use Workdo\Assets\Models\AssetDepreciation;
use Workdo\Assets\Http\Requests\StoreAssetRequest;
use Workdo\Assets\Http\Requests\UpdateAssetRequest;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\Assets\Models\AssetsCategory;
use Workdo\Assets\Models\Category;
use Illuminate\Http\Request;
use Workdo\Assets\Events\CreateAsset;
use Workdo\Assets\Events\DestroyAsset;
use Workdo\Assets\Events\UpdateAsset;
use Workdo\Assets\Models\AssetLocation;
use Workdo\Assets\Services\AssetDisposalService;

class AssetController extends Controller
{
    use FiltersAssetLists;

    public function index()
    {
        if(Auth::user()->can('manage-assets')){
            $baseQuery = Asset::query()->where(function($q) {
                if(Auth::user()->can('manage-any-assets')) {
                    $q->where('created_by', creatorId());
                } elseif(Auth::user()->can('manage-own-assets')) {
                    $q->where('creator_id', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            });

            // Sold or scrapped assets stay in the list but are not counted as held.
            $heldQuery = (clone $baseQuery)->whereDoesntHave('activeDisposal');
            $totalAssets = (clone $heldQuery)->count();
            $underMaintenance = (clone $heldQuery)->whereHas('maintenance', fn($q) => $q->whereIn('status', ['scheduled', 'in_progress']))->count();
            $availableAssets = $totalAssets - $underMaintenance;
            $totalPurchaseCost = (clone $heldQuery)->sum('purchase_cost');

            $assets = (clone $baseQuery)
                ->with(['category', 'location', 'vendor:id,company_name', 'activeDisposal:id,active_asset_id,disposal_date,disposal_type,proceeds,reason'])
                ->when(request('name'), function($q) {
                    $search = '%' . request('name') . '%';
                    $q->where(function($query) use ($search) {
                        $query->where('name', 'like', $search)
                            ->orWhere('serial_code', 'like', $search)
                            ->orWhere('quantity', 'like', $search)
                            ->orWhere('unit_price', 'like', $search)
                            ->orWhere('purchase_cost', 'like', $search)
                            ->orWhereHas('location', fn($location) => $location->where('name', 'like', $search))
                            ->orWhereHas('category', fn($category) => $category->where('name', 'like', $search));
                    });
                })
                ->when(request('category_id') && request('category_id') !== 'all', fn($q) => $q->where('category_id', request('category_id')))
                ->when(request('location_id') && request('location_id') !== 'all', fn($q) => $q->where('location_id', request('location_id')))
                ->tap(fn($q) => $this->filterDateRange($q, 'purchase_date'))
                ->when(
                    request('sort'),
                    fn($q) => $this->sortList($q, [
                        'name', 'purchase_date', 'serial_code', 'quantity', 'unit_price', 'purchase_cost',
                        'category.name' => AssetsCategory::select('name')->whereColumn('assets_categories.id', 'assets.category_id'),
                    ]),
                    fn($q) => $q->orderByDesc('purchase_date')->orderByDesc('id')
                )
                ->paginate(request('per_page', 10))
                ->withQueryString();

            return Inertia::render('Assets/Assets/Index', [
                'assets' => $assets,
                'categories' => AssetsCategory::where('created_by', creatorId())->select('id', 'name')->get(),
                'locations' => AssetLocation::where('created_by', creatorId())->where('is_active', true)->select('id', 'name', 'code')->get(),
                // Suppliers come from the company's vendors (Account module).
                'vendors' => Module_is_active('Account') ? \Workdo\Account\Models\Vendor::where('created_by', creatorId())->orderBy('company_name')->get(['id', 'vendor_code', 'company_name']) : [],
                // Optional cost centre per asset, for depreciation by cost centre. Inactive ones stay listed only where already used.
                'costCentres' => Module_is_active('Account') ? \Workdo\Account\Services\CostCentres::options(null, $assets->getCollection()->pluck('cost_centre_id')->filter()->all()) : [],
                'summary' => [
                    'totalAssets' => $totalAssets,
                    'availableAssets' => $availableAssets,
                    'underMaintenance' => $underMaintenance,
                    'totalPurchaseCost' => $totalPurchaseCost,
                ],
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreAssetRequest $request)
    {
        if(Auth::user()->can('create-assets')){
            $validated = $request->validated();

            $asset = new Asset();
            $asset->name = $validated['name'];
            $asset->purchase_date = $validated['purchase_date'];
            $asset->supported_date = $validated['supported_date'];
            $asset->serial_code = $validated['serial_code'];
            $asset->quantity = $validated['quantity'];
            $asset->unit_price = $validated['unit_price'];
            $asset->purchase_cost = $validated['purchase_cost'];
            $asset->warranty_period = $validated['warranty_period'];
            $asset->location_id = $validated['location_id'];
            $asset->description = $validated['description'];
            $asset->image = $validated['image'] ? basename($validated['image']) : null;
            $asset->category_id = $validated['category_id'];
            $asset->vendor_id = $validated['vendor_id'] ?? null;
            $asset->purchase_voucher_no = $validated['purchase_voucher_no'] ?? null;
            $asset->cost_centre_id = Module_is_active('Account') ? \Workdo\Account\Services\CostCentres::resolve($validated['cost_centre_id'] ?? null) : null;

            $asset->creator_id = Auth::id();
            $asset->created_by = creatorId();
            app(AuditTrail::class)->created(fn () => tap($asset)->save());

            CreateAsset::dispatch($request, $asset);

            return redirect()->route('assets.assets.index')->with('success', __('The asset has been created successfully.'));
        }
        else{
            return redirect()->route('assets.assets.index')->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateAssetRequest $request, Asset $asset)
    {
        if(Auth::user()->can('edit-assets')){
            $validated = $request->validated();
            if ($message = AssetDisposalService::blockMessage($asset->id)) {
                return back()->with('error', $message);
            }
            // Posted depreciation froze these inputs (G2): reverse the posted months before changing them.
            $newCentre = array_key_exists('cost_centre_id', $validated) ? ($validated['cost_centre_id'] ? (int) $validated['cost_centre_id'] : null) : ($asset->cost_centre_id ? (int) $asset->cost_centre_id : null);
            $changesPosted = round((float) $validated['purchase_cost'], 2) !== round((float) $asset->purchase_cost, 2)
                || (int) $validated['category_id'] !== (int) $asset->category_id
                || $newCentre !== ($asset->cost_centre_id ? (int) $asset->cost_centre_id : null);
            if ($changesPosted && ($message = \Workdo\Assets\Services\DepreciationPosting::editBlockMessage((int) $asset->id))) {
                return back()->with('error', $message);
            }

            $asset->name = $validated['name'];
            $asset->purchase_date = $validated['purchase_date'];
            $asset->supported_date = $validated['supported_date'];
            $asset->serial_code = $validated['serial_code'];
            $asset->quantity = $validated['quantity'];
            $asset->unit_price = $validated['unit_price'];
            $asset->purchase_cost = $validated['purchase_cost'];
            $asset->warranty_period = $validated['warranty_period'];
            $asset->location_id = $validated['location_id'];
            $asset->description = $validated['description'];
            $asset->image = $validated['image'] ? basename($validated['image']) : null;
            $asset->category_id = $validated['category_id'];
            $asset->vendor_id = $validated['vendor_id'] ?? null;
            $asset->purchase_voucher_no = $validated['purchase_voucher_no'] ?? null;
            $asset->cost_centre_id = Module_is_active('Account') ? \Workdo\Account\Services\CostCentres::resolve($validated['cost_centre_id'] ?? null, $asset->getOriginal('cost_centre_id') ? (int) $asset->getOriginal('cost_centre_id') : null) : $asset->cost_centre_id;

            app(AuditTrail::class)->record($asset, 'changed', fn () => $asset->save());

            UpdateAsset::dispatch($request, $asset);

            return redirect()->back()->with('success', __('The asset details are updated successfully.'));
        }
        else{
            return redirect()->route('assets.assets.index')->with('error', __('Permission denied'));
        }
    }

    public function destroy(Asset $asset)
    {
        if(Auth::user()->can('delete-assets')){
            if ($message = AssetDisposalService::blockMessage($asset->id)) {
                return back()->with('error', $message);
            }
            if (\Workdo\Assets\Services\DepreciationPosting::hasHistory((int) $asset->id)) {
                return back()->with('error', __('Depreciation has been posted for this asset, so it cannot be deleted. Dispose of it instead.'));
            }

            app(AuditTrail::class)->record($asset, 'deleted', function () use ($asset) {
                DestroyAsset::dispatch($asset);

                // The database would delete these by itself, without a record.
                foreach ([...AssetDepreciation::where('asset_id', $asset->id)->get(), ...$asset->disposals()->get()] as $part) {
                    app(AuditTrail::class)->record($part, 'deleted', fn () => $part->delete());
                }
                $asset->delete();
            });

            return redirect()->back()->with('success', __('The asset has been deleted.'));
        }
        else{
            return redirect()->route('assets.assets.index')->with('error', __('Permission denied'));
        }
    }
}
