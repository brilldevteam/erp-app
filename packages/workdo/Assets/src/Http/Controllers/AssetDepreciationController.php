<?php

namespace Workdo\Assets\Http\Controllers;

use App\Services\Audit\AuditTrail;
use Workdo\Assets\Http\Controllers\Concerns\FiltersAssetLists;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\Assets\Events\CreateAssetDepreciation;
use Workdo\Assets\Events\DestroyAssetDepreciation;
use Workdo\Assets\Events\UpdateAssetDepreciation;
use Workdo\Assets\Models\AssetDepreciation;
use Workdo\Assets\Models\Asset;
use Workdo\Assets\Services\AssetDisposalService;
use Workdo\Assets\Http\Requests\StoreAssetDepreciationRequest;
use Workdo\Assets\Http\Requests\UpdateAssetDepreciationRequest;
use Carbon\Carbon;

class AssetDepreciationController extends Controller
{
    use FiltersAssetLists;

    public function index()
    {
        if(Auth::user()->can('manage-asset-depreciation')){
            $baseQuery = AssetDepreciation::query()
                ->where(function($q) {
                    if(Auth::user()->can('manage-any-asset-depreciation')) {
                        $q->where('created_by', creatorId());
                    } elseif(Auth::user()->can('manage-own-asset-depreciation')) {
                        $q->where('creator_id', Auth::id());
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                });

            $depreciations = (clone $baseQuery)
                ->with(['asset'])
                ->when(request('asset_name'), function($q) {
                    $q->where(function($inner) {
                        $inner->whereHas('asset', fn($query) => $query->where('name', 'like', '%' . request('asset_name') . '%'))
                            ->orWhere('useful_life_years', 'like', '%' . request('asset_name') . '%')
                            ->orWhere('salvage_value', 'like', '%' . request('asset_name') . '%')
                            ->orWhere('annual_depreciation', 'like', '%' . request('asset_name') . '%')
                            ->orWhere('accumulated_depreciation', 'like', '%' . request('asset_name') . '%')
                            ->orWhere('book_value', 'like', '%' . request('asset_name') . '%');
                    });
                })
                ->when(request('asset_id') && request('asset_id') !== 'all', fn($q) => $q->where('asset_id', request('asset_id')))
                ->when(request('depreciation_method') && request('depreciation_method') !== 'all', fn($q) => $q->where('depreciation_method', request('depreciation_method')))
                ->when(request('status') && request('status') !== 'all', fn($q) => $q->where('is_fully_depreciated', request('status') === 'fully_depreciated'))
                ->tap(fn($q) => $this->filterDateRange($q, 'depreciation_start_date'))
                ->tap(fn($q) => $this->sortList($q, ['useful_life_years', 'salvage_value', 'annual_depreciation', 'accumulated_depreciation', 'book_value', 'depreciation_start_date', 'created_at']))
                ->paginate(request('per_page', 10))
                ->withQueryString();

            // KPI stats across ALL records (no filters)
            $allStats = (clone $baseQuery)->selectRaw('
                COUNT(*) as total,
                SUM(book_value) as total_book_value,
                SUM(annual_depreciation) as total_annual_depreciation,
                AVG(useful_life_years) as avg_useful_life,
                SUM(CASE WHEN is_fully_depreciated = 1 THEN 1 ELSE 0 END) as fully_depreciated
            ')->first();

            // Status breakdown for doughnut chart
            $statusBreakdown = [
                'active'    => (clone $baseQuery)->whereDoesntHave('asset.activeDisposal')->where('is_fully_depreciated', false)->where('accumulated_depreciation', 0)->count(),
                'partial'   => (clone $baseQuery)->whereDoesntHave('asset.activeDisposal')->where('is_fully_depreciated', false)->where('accumulated_depreciation', '>', 0)->count(),
                'fully_dep' => (clone $baseQuery)->whereDoesntHave('asset.activeDisposal')->where('is_fully_depreciated', true)->count(),
                'disposed'  => (clone $baseQuery)->whereHas('asset.activeDisposal')->count(),
            ];

            // Method breakdown for progress bars
            $methodBreakdown = (clone $baseQuery)
                ->selectRaw('depreciation_method, COUNT(*) as count')
                ->groupBy('depreciation_method')
                ->pluck('count', 'depreciation_method')
                ->toArray();

            $monthlyTrend = $this->monthlyTrend((clone $baseQuery)->get());

            $assets = Asset::where('created_by', creatorId())
                ->whereDoesntHave('activeDisposal')
                ->select('id', 'name', 'purchase_cost')
                ->get();

            return Inertia::render('Assets/AssetDepreciation/Index', [
                'depreciations'   => $depreciations,
                'assets'          => $assets,
                'kpiStats'        => [
                    'total'            => (int) ($allStats->total ?? 0),
                    'totalBookValue'   => (float) ($allStats->total_book_value ?? 0),
                    'totalAnnual'      => (float) ($allStats->total_annual_depreciation ?? 0),
                    'avgLife'          => (int) round($allStats->avg_useful_life ?? 0),
                    'fullyDep'         => (int) ($allStats->fully_depreciated ?? 0),
                ],
                'statusBreakdown' => $statusBreakdown,
                'methodBreakdown' => $methodBreakdown,
                'trendData'       => $monthlyTrend,
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    /**
     * This year's depreciation month by month, and the total so far at each month end, worked out the same way
     * as the saved figures. Months still to come stay empty.
     */
    private function monthlyTrend($records): array
    {
        $accumulatedAt = fn(Carbon $date) => $records->sum(function($record) use ($date) {
            $limit = max((float) $record->accumulated_depreciation + (float) $record->book_value - (float) $record->salvage_value, 0);
            $years = max($record->depreciation_start_date->diffInYears($date, false), 0);

            return min((float) $record->annual_depreciation * $years, $limit);
        });

        $now      = Carbon::now();
        $previous = $accumulatedAt($now->copy()->startOfYear());
        $trend    = [];
        for ($month = 1; $month <= 12; $month++) {
            $start = Carbon::create($now->year, $month, 1);
            $point = ['month' => $start->format('M'), 'monthly' => null, 'accumulated' => null];
            if ($start->lte($now)) {
                $total                = $accumulatedAt($start->copy()->endOfMonth()->min($now));
                $point['monthly']     = round($total - $previous, 2);
                $point['accumulated'] = round($total, 2);
                $previous             = $total;
            }
            $trend[] = $point;
        }

        return $trend;
    }

    public function store(StoreAssetDepreciationRequest $request)
    {
        if(Auth::user()->can('create-asset-depreciation')){
            $validated = $request->validated();
            if ($message = AssetDisposalService::blockMessage((int) $validated['asset_id']) ?? \Workdo\Assets\Services\DepreciationPosting::editBlockMessage((int) $validated['asset_id'])) {
                return back()->withErrors(['asset_id' => $message]);
            }
            $asset = Asset::where('created_by', creatorId())->findOrFail($validated['asset_id']);

            $depreciation = new AssetDepreciation();
            $depreciation->asset_id = $validated['asset_id'];
            $depreciation->depreciation_method = $validated['depreciation_method'];
            $depreciation->useful_life_years = $validated['useful_life_years'];
            $depreciation->salvage_value = $validated['salvage_value'];
            $depreciation->depreciation_start_date = $validated['depreciation_start_date'];
            $depreciation->notes = $validated['notes'];

            // Calculate depreciation
            $cost = $asset->purchase_cost ?? 0;
            $salvageValue = $validated['salvage_value'];
            $usefulLife = $validated['useful_life_years'];

            switch ($validated['depreciation_method']) {
                case 'straight_line':
                    $depreciation->annual_depreciation = ($cost - $salvageValue) / $usefulLife;
                    break;
                case 'declining_balance':
                    $rate = 2 / $usefulLife; // Double declining balance
                    $depreciation->annual_depreciation = $cost * $rate;
                    break;
                case 'sum_of_years':
                    $sumOfYears = ($usefulLife * ($usefulLife + 1)) / 2;
                    $depreciation->annual_depreciation = (($cost - $salvageValue) * $usefulLife) / $sumOfYears;
                    break;
            }

            // Calculate accumulated depreciation based on time elapsed
            $startDate = Carbon::parse($validated['depreciation_start_date']);
            $currentDate = Carbon::now();
            $yearsElapsed = $startDate->diffInYears($currentDate, false);
            
            if ($yearsElapsed > 0) {
                $accumulatedDepreciation = min($depreciation->annual_depreciation * $yearsElapsed, $cost - $salvageValue);
                $depreciation->accumulated_depreciation = $accumulatedDepreciation;
                $depreciation->book_value = max($cost - $accumulatedDepreciation, $salvageValue);
                $depreciation->is_fully_depreciated = $accumulatedDepreciation >= ($cost - $salvageValue);
            } else {
                $depreciation->accumulated_depreciation = 0;
                $depreciation->book_value = $cost;
                $depreciation->is_fully_depreciated = false;
            }
            
            $depreciation->last_calculated_date = $currentDate;
            $depreciation->creator_id = Auth::id();
            $depreciation->created_by = creatorId();
            app(AuditTrail::class)->created(fn () => tap($depreciation)->save());

            CreateAssetDepreciation::dispatch($request, $depreciation);

            return redirect()->route('assets.asset-depreciation.index')->with('success', __('The depreciation record has been created successfully.'));
        }
        else{
            return redirect()->route('assets.asset-depreciation.index')->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateAssetDepreciationRequest $request, AssetDepreciation $assetDepreciation)
    {
        if(Auth::user()->can('edit-asset-depreciation')){
            $validated = $request->validated();
            if ($message = AssetDisposalService::blockMessage($assetDepreciation->asset_id) ?? AssetDisposalService::blockMessage((int) $validated['asset_id'])
                ?? \Workdo\Assets\Services\DepreciationPosting::editBlockMessage((int) $assetDepreciation->asset_id)
                ?? \Workdo\Assets\Services\DepreciationPosting::editBlockMessage((int) $validated['asset_id'])) {
                return back()->with('error', $message);
            }
            $asset = Asset::where('created_by', creatorId())->findOrFail($validated['asset_id']);

            $assetDepreciation->asset_id = $validated['asset_id'];
            $assetDepreciation->depreciation_method = $validated['depreciation_method'];
            $assetDepreciation->useful_life_years = $validated['useful_life_years'];
            $assetDepreciation->salvage_value = $validated['salvage_value'];
            $assetDepreciation->depreciation_start_date = $validated['depreciation_start_date'];
            $assetDepreciation->notes = $validated['notes'];

            // Recalculate depreciation
            $cost = $asset->purchase_cost ?? 0;
            $salvageValue = $validated['salvage_value'];
            $usefulLife = $validated['useful_life_years'];

            switch ($validated['depreciation_method']) {
                case 'straight_line':
                    $assetDepreciation->annual_depreciation = ($cost - $salvageValue) / $usefulLife;
                    break;
                case 'declining_balance':
                    $rate = 2 / $usefulLife; // Double declining balance
                    $assetDepreciation->annual_depreciation = $cost * $rate;
                    break;
                case 'sum_of_years':
                    $sumOfYears = ($usefulLife * ($usefulLife + 1)) / 2;
                    $assetDepreciation->annual_depreciation = (($cost - $salvageValue) * $usefulLife) / $sumOfYears;
                    break;
            }

            // Recalculate accumulated depreciation based on time elapsed
            $startDate = Carbon::parse($validated['depreciation_start_date']);
            $currentDate = Carbon::now();
            $yearsElapsed = $startDate->diffInYears($currentDate, false);
            
            if ($yearsElapsed > 0) {
                $accumulatedDepreciation = min($assetDepreciation->annual_depreciation * $yearsElapsed, $cost - $salvageValue);
                $assetDepreciation->accumulated_depreciation = $accumulatedDepreciation;
                $assetDepreciation->book_value = max($cost - $accumulatedDepreciation, $salvageValue);
                $assetDepreciation->is_fully_depreciated = $accumulatedDepreciation >= ($cost - $salvageValue);
            } else {
                $assetDepreciation->accumulated_depreciation = 0;
                $assetDepreciation->book_value = $cost;
                $assetDepreciation->is_fully_depreciated = false;
            }
            
            $assetDepreciation->last_calculated_date = $currentDate;
            app(AuditTrail::class)->record($assetDepreciation, 'changed', fn () => $assetDepreciation->save());

            UpdateAssetDepreciation::dispatch($request, $assetDepreciation);

            return back()->with('success', __('The depreciation record details are updated successfully.'));
        }
        else{
            return redirect()->route('assets.asset-depreciation.index')->with('error', __('Permission denied'));
        }
    }

    public function destroy(AssetDepreciation $assetDepreciation)
    {
        if(Auth::user()->can('delete-asset-depreciation')){
            if ($message = AssetDisposalService::blockMessage($assetDepreciation->asset_id)) {
                return back()->with('error', $message);
            }
            if (\Illuminate\Support\Facades\DB::table('asset_depreciation_postings')->where('depreciation_id', $assetDepreciation->id)->exists()
                || ($message = \Workdo\Assets\Services\DepreciationPosting::editBlockMessage((int) $assetDepreciation->asset_id))) {
                return back()->with('error', $message ?? __('Depreciation has been posted from this schedule, so it cannot be deleted.'));
            }

            app(AuditTrail::class)->record($assetDepreciation, 'deleted', function () use ($assetDepreciation) {
                DestroyAssetDepreciation::dispatch($assetDepreciation);
                $assetDepreciation->delete();
            });
            return back()->with('success', __('The depreciation record has been deleted.'));
        }
        else{
            return redirect()->route('assets.asset-depreciation.index')->with('error', __('Permission denied'));
        }
    }
}
