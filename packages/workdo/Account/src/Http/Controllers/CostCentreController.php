<?php

namespace Workdo\Account\Http\Controllers;

use App\Services\Audit\AuditTrail;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\Account\Http\Requests\CostCentreRequest;
use Workdo\Account\Models\CostCentre;
use Workdo\Account\Services\DeletionGuard;

/** The company's list of cost centres, under Accounting > System Setup. */
class CostCentreController extends Controller
{
    public function index(Request $request)
    {
        if (!Auth::user()->can('manage-cost-centres')) {
            return back()->with('error', __('Permission denied'));
        }

        $search = trim((string) $request->query('search', ''));
        $costCentres = CostCentre::forCompany()
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('code', 'like', '%'.addcslashes($search, '%_\\').'%')
                ->orWhere('name', 'like', '%'.addcslashes($search, '%_\\').'%')))
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'description', 'is_active']);

        return Inertia::render('Account/SystemSetup/CostCentres/Index', [
            'costCentres' => $costCentres,
            'filters' => ['search' => $search],
        ]);
    }

    public function store(CostCentreRequest $request)
    {
        if (!Auth::user()->can('create-cost-centres')) {
            return redirect()->route('account.cost-centres.index')->with('error', __('Permission denied'));
        }

        $validated = $request->validated();
        $costCentre = new CostCentre([
            'code' => $validated['code'],
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);
        $costCentre->creator_id = Auth::id();
        $costCentre->created_by = creatorId();
        app(AuditTrail::class)->created(fn () => tap($costCentre)->save());

        return redirect()->route('account.cost-centres.index')->with('success', __('The cost centre has been created.'));
    }

    public function update(CostCentreRequest $request, CostCentre $costCentre)
    {
        if (!Auth::user()->can('edit-cost-centres')) {
            return redirect()->route('account.cost-centres.index')->with('error', __('Permission denied'));
        }
        $this->ensureOwnCompany($costCentre);

        $validated = $request->validated();
        $costCentre->code = $validated['code'];
        $costCentre->name = $validated['name'];
        $costCentre->description = $validated['description'] ?? null;
        $costCentre->is_active = $request->boolean('is_active', false);
        app(AuditTrail::class)->record($costCentre, 'changed', fn () => $costCentre->save());

        return back()->with('success', __('The cost centre has been updated.'));
    }

    public function destroy(CostCentre $costCentre)
    {
        if (!Auth::user()->can('delete-cost-centres')) {
            return redirect()->route('account.cost-centres.index')->with('error', __('Permission denied'));
        }
        $this->ensureOwnCompany($costCentre);

        if ($problem = app(DeletionGuard::class)->delete($costCentre)) {
            return back()->with('error', $problem);
        }

        return back()->with('success', __('The cost centre has been deleted.'));
    }

    /** The route middleware already refuses another company's record; this keeps the rule next to the code that relies on it. */
    private function ensureOwnCompany(CostCentre $costCentre): void
    {
        abort_unless((int) $costCentre->created_by === (int) creatorId(), 404);
    }
}
