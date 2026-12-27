<?php

namespace Workdo\Assets\Http\Controllers;

use Workdo\Assets\Http\Controllers\Concerns\FiltersAssetLists;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\Assets\Models\AssetAssignment;
use Workdo\Assets\Models\Asset;
use Workdo\Assets\Services\AssetDisposalService;
use App\Models\User;
use Workdo\Assets\Http\Requests\StoreAssetAssignmentRequest;
use Workdo\Assets\Http\Requests\UpdateAssetAssignmentRequest;
use Workdo\Assets\Http\Requests\ReturnAssetRequest;
use Workdo\Assets\Events\CreateAssetAssignment;
use Workdo\Assets\Events\UpdateAssetAssignment;
use Workdo\Assets\Events\DestroyAssetAssignment;
use Workdo\Assets\Events\ReturnAsset;

class AssetAssignmentController extends Controller
{
    use FiltersAssetLists;

    public function index()
    {
        $assetAssignments = AssetAssignment::query()
            ->with(['asset.category', 'user:id,name,email', 'assignedBy:id,name', 'returnedBy:id,name'])
            ->where(function($q) {
                if(Auth::user()->can('manage-asset-assignments')) {
                    if(Auth::user()->can('manage-any-asset-assignments')) {
                        $q->where('created_by', creatorId());
                    } elseif(Auth::user()->can('manage-own-asset-assignments')) {
                        $q->where('creator_id', Auth::id())->orWhere('user_id', Auth::id());
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                } else {
                    // Show only assignments for logged-in user
                    $q->where('user_id', Auth::id());
                }
            })
            ->when(request('asset_name'), fn($q) => $q->whereHas('asset', fn($sq) => $sq->where('name', 'like', '%' . request('asset_name') . '%')))
            ->when(request('user_name') && request('user_name') !== 'all', fn($q) => $q->where('user_id', request('user_name')))
            ->when(request('status') && request('status') !== 'all', fn($q) => $q->where('status', request('status')))
            ->when(request('condition') && request('condition') !== 'all', function($q) {
                $condition = request('condition');
                $status = request('status');
                
                // If filtering by returned status, check condition_on_return, otherwise check condition_on_assignment
                if ($status === 'returned') {
                    $q->where('condition_on_return', $condition);
                } elseif ($status === 'active' || $status === 'all' || !$status) {
                    $q->where('condition_on_assignment', $condition);
                } else {
                    // For other statuses or when status not selected, check both
                    $q->where(function($sq) use ($condition) {
                        $sq->where('condition_on_assignment', $condition)
                           ->orWhere('condition_on_return', $condition);
                    });
                }
            })
            ->tap(fn($q) => $this->filterDateRange($q, 'assigned_date'))
            ->tap(fn($q) => $this->sortList($q, ['assigned_date', 'expected_return_date', 'status', 'created_at']))
            ->paginate(request('per_page', 10))
            ->withQueryString();

        $statsQuery = AssetAssignment::query()->where(function($q) {
            if(Auth::user()->can('manage-asset-assignments')) {
                if(Auth::user()->can('manage-any-asset-assignments')) {
                    $q->where('created_by', creatorId());
                } elseif(Auth::user()->can('manage-own-asset-assignments')) {
                    $q->where('creator_id', Auth::id())->orWhere('user_id', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            } else {
                $q->where('user_id', Auth::id());
            }
        });

        $stats = [
            'total'    => (clone $statsQuery)->count(),
            'active'   => (clone $statsQuery)->where('status', 'active')->count(),
            'returned' => (clone $statsQuery)->where('status', 'returned')->count(),
            'overdue'  => (clone $statsQuery)->where('status', 'active')->where('expected_return_date', '<', now()->toDateString())->count(),
        ];

        return Inertia::render('Assets/AssetAssignments/Index', [
            'assetAssignments' => $assetAssignments,
            'stats'            => $stats,
        ]);
    }

    public function store(StoreAssetAssignmentRequest $request)
    {
        if(Auth::user()->can('create-asset-assignments')){
            $validated = $request->validated();

            if ($this->isAssigned((int) $validated['asset_id'])) {
                return back()->withErrors(['asset_id' => __('This asset is already assigned.')]);
            }
            if ($message = AssetDisposalService::blockMessage((int) $validated['asset_id'])) {
                return back()->withErrors(['asset_id' => $message]);
            }

            $assetAssignment = new AssetAssignment();
            $assetAssignment->asset_id = $validated['asset_id'];
            $assetAssignment->user_id = $validated['user_id'];
            $assetAssignment->assigned_date = $validated['assigned_date'];
            $assetAssignment->expected_return_date = $validated['expected_return_date'];
            $assetAssignment->condition_on_assignment = $validated['condition_on_assignment'];
            $assetAssignment->assignment_notes = $validated['assignment_notes'];
            $assetAssignment->assigned_by = Auth::id();
            $assetAssignment->creator_id = Auth::id();
            $assetAssignment->created_by = creatorId();
            $assetAssignment->save();

            CreateAssetAssignment::dispatch($request, $assetAssignment);

            return redirect()->route('assets.asset-assignments.index')->with('success', __('The asset assignment has been created successfully.'));
        }
        else{
            return redirect()->route('assets.asset-assignments.index')->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateAssetAssignmentRequest $request, AssetAssignment $assetAssignment)
    {
        if(Auth::user()->can('edit-asset-assignments')){
            $validated = $request->validated();

            if ((int) $validated['asset_id'] !== (int) $assetAssignment->asset_id && $this->isAssigned((int) $validated['asset_id'])) {
                return back()->withErrors(['asset_id' => __('This asset is already assigned.')]);
            }
            if ((int) $validated['asset_id'] !== (int) $assetAssignment->asset_id && ($message = AssetDisposalService::blockMessage((int) $validated['asset_id']))) {
                return back()->withErrors(['asset_id' => $message]);
            }

            $assetAssignment->asset_id = $validated['asset_id'];
            $assetAssignment->user_id = $validated['user_id'];
            $assetAssignment->assigned_date = $validated['assigned_date'];
            $assetAssignment->expected_return_date = $validated['expected_return_date'];
            $assetAssignment->condition_on_assignment = $validated['condition_on_assignment'];
            $assetAssignment->assignment_notes = $validated['assignment_notes'];
            $assetAssignment->save();

            UpdateAssetAssignment::dispatch($request, $assetAssignment);

            return back()->with('success', __('The asset assignment details are updated successfully.'));
        }
        else{
            return redirect()->route('assets.asset-assignments.index')->with('error', __('Permission denied'));
        }
    }

    public function destroy(AssetAssignment $assetAssignment)
    {
        if(Auth::user()->can('delete-asset-assignments')){
            DestroyAssetAssignment::dispatch($assetAssignment);

            $assetAssignment->delete();

            return back()->with('success', __('The asset assignment has been deleted.'));
        }
        else{
            return redirect()->route('assets.asset-assignments.index')->with('error', __('Permission denied'));
        }
    }

    public function returnAsset(ReturnAssetRequest $request, AssetAssignment $assetAssignment)
    {
        if(Auth::user()->can('return-assets')){
            $validated = $request->validated();

            if ($assetAssignment->status === 'returned') {
                return back()->with('error', __('This asset is already returned.'));
            }

            $assetAssignment->returned_date = $validated['returned_date'];
            $assetAssignment->condition_on_return = $validated['condition_on_return'];
            $assetAssignment->return_notes = $validated['return_notes'];
            $assetAssignment->returned_by = Auth::id();
            $assetAssignment->status = 'returned';
            $assetAssignment->save();

            ReturnAsset::dispatch($request, $assetAssignment);

            return back()->with('success', __('The asset has been returned successfully.'));
        }
        else{
            return redirect()->route('assets.asset-assignments.index')->with('error', __('Permission denied'));
        }
    }

    private function isAssigned(int $assetId): bool
    {
        return AssetAssignment::where('asset_id', $assetId)->where('status', 'active')->exists();
    }

    /** The pick lists hold the company's assets and user emails: only for people who work with assignments. */
    private function canUsePickLists(): bool
    {
        return Auth::user()->canAny(['manage-asset-assignments', 'create-asset-assignments', 'edit-asset-assignments']);
    }

    public function getAvailableAssets()
    {
        if (!$this->canUsePickLists()) {
            return response()->json([]);
        }

        $assets = Asset::where('created_by', creatorId())
            ->whereDoesntHave('assignments', function($q) {
                $q->where('status', 'active');
            })
            ->whereDoesntHave('activeDisposal')
            ->select('id', 'name', 'serial_code')
            ->get();

        return response()->json($assets);
    }

    public function getUsers()
    {
        if (!$this->canUsePickLists()) {
            return response()->json([]);
        }

        $users = User::where('created_by', creatorId())
            ->where('type', '!=', 'super admin')
            ->select('id', 'name', 'email')
            ->get();

        return response()->json($users);
    }
}
