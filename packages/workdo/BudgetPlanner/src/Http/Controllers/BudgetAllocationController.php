<?php

namespace Workdo\BudgetPlanner\Http\Controllers;

use App\Services\Audit\AuditTrail;
use Workdo\BudgetPlanner\Models\BudgetAllocation;
use Workdo\BudgetPlanner\Models\Budget;
use Workdo\BudgetPlanner\Http\Requests\StoreBudgetAllocationRequest;
use Workdo\BudgetPlanner\Http\Requests\UpdateBudgetAllocationRequest;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\BudgetPlanner\Events\CreateBudgetAllocation;
use Workdo\BudgetPlanner\Events\DestroyBudgetAllocation;
use Workdo\BudgetPlanner\Events\UpdateBudgetAllocation;

class BudgetAllocationController extends Controller
{
    public function index()
    {
        if(Auth::user()->can('manage-budget-allocations')){
            $budgetAllocations = BudgetAllocation::query()
                ->with(['budget', 'account'])
                ->where(function($q) {
                    if(Auth::user()->can('manage-any-budget-allocations')) {
                        $q->where('created_by', creatorId());
                    } elseif(Auth::user()->can('manage-own-budget-allocations')) {
                        $q->where('creator_id', Auth::id());
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                })
                ->when(request('search'), function($q) {
                    $search = request('search');
                    // Grouped: a bare OR would also return other companies' allocations.
                    $q->where(function($inner) use ($search) {
                        $inner->whereHas('budget', fn($query) => $query->where('budget_name', 'like', "%{$search}%"))
                            ->orWhereHas('account', fn($query) => $query->where('account_name', 'like', "%{$search}%"));
                    });
                })
                ->when(request('budget_id'), fn($q) => $q->where('budget_id', request('budget_id')))
                ->when(request('account_id'), fn($q) => $q->where('account_id', request('account_id')))
                ->when(in_array(request('sort'), ['budget_id', 'account_id', 'allocated_amount', 'spent_amount', 'remaining_amount', 'created_at'], true), fn($q) => $q->orderBy(request('sort'), request('direction') === 'desc' ? 'desc' : 'asc'), fn($q) => $q->latest())
                ->paginate(request('per_page', 10))
                ->withQueryString();

            $budgets = Budget::where('created_by', creatorId())
                ->whereIn('status', ['approved', 'active'])
                ->get();

            $accounts = ChartOfAccount::where('created_by', creatorId())
                ->where('is_active', true)
                ->whereBetween('account_code', ['5000', '5999'])
                ->select('id', 'account_code', 'account_name')
                ->orderBy('account_code')
                ->get();

            return Inertia::render('BudgetPlanner/BudgetAllocations/Index', [
                'budgetAllocations' => $budgetAllocations,
                'budgets' => $budgets,
                'accounts' => $accounts,
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreBudgetAllocationRequest $request)
    {
        if(Auth::user()->can('create-budget-allocations')){
            $validated = $request->validated();

            $budgetAllocation = new BudgetAllocation();
            $budgetAllocation->budget_id = $validated['budget_id'];
            $budgetAllocation->account_id = $validated['account_id'];
            $budgetAllocation->allocated_amount = $validated['allocated_amount'];
            $budgetAllocation->spent_amount = 0;
            $budgetAllocation->remaining_amount = $validated['allocated_amount'];
            $budgetAllocation->creator_id = Auth::id();
            $budgetAllocation->created_by = creatorId();

            // An allocation is a line of its budget, so the change is recorded on the budget.
            $budget = Budget::where('created_by', creatorId())->find($validated['budget_id']);
            app(AuditTrail::class)->record($budget, 'changed', function () use ($budget, $budgetAllocation) {
                $budgetAllocation->save();

                // Update budget total amount and status
                $budget->total_budget_amount = $budget->allocations()->sum('allocated_amount');

                // Auto-approve budget if it has allocations and is still draft
                if ($budget->allocations()->count() > 0 && $budget->status === 'draft') {
                    $budget->status = 'approved';
                }

                $budget->save();
            });

            CreateBudgetAllocation::dispatch($request, $budgetAllocation);

            return redirect()->route('budget-planner.budget-allocations.index')->with('success', __('The budget allocation has been created successfully.'));
        }
        else{
            return redirect()->route('budget-planner.budget-allocations.index')->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateBudgetAllocationRequest $request, BudgetAllocation $budget_allocation)
    {
        if(Auth::user()->can('edit-budget-allocations')){
            $validated = $request->validated();

            $previousBudgetId = $budget_allocation->budget_id;
            $budget_allocation->budget_id = $validated['budget_id'];
            $budget_allocation->account_id = $validated['account_id'];
            $budget_allocation->allocated_amount = $validated['allocated_amount'];
            $budget_allocation->remaining_amount = $validated['allocated_amount'] - $budget_allocation->spent_amount;

            // Update budget total amount, also of the budget it was moved out of
            $budgets = Budget::whereIn('id', [$budget_allocation->budget_id, $previousBudgetId])->orderBy('id')->get();
            $save = function () use ($budget_allocation, $budgets) {
                $budget_allocation->save();
                foreach ($budgets as $budget) {
                    $budget->total_budget_amount = $budget->allocations()->sum('allocated_amount');
                    $budget->save();
                }
            };
            // One record for each of the two budgets.
            foreach ($budgets as $budget) {
                $save = fn () => app(AuditTrail::class)->record($budget, 'changed', $save);
            }
            $save();

            UpdateBudgetAllocation::dispatch($request, $budget_allocation);

            return back()->with('success', __('The budget allocation details are updated successfully.'));
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function destroy(BudgetAllocation $budget_allocation)
    {
        if(Auth::user()->can('delete-budget-allocations')){
            $budget = Budget::find($budget_allocation->budget_id);
            app(AuditTrail::class)->record($budget, 'changed', function () use ($budget, $budget_allocation) {
                DestroyBudgetAllocation::dispatch($budget_allocation);

                $budget_allocation->delete();

                // Update budget total amount
                $budget->total_budget_amount = $budget->allocations()->sum('allocated_amount');
                $budget->save();
            });

            return back()->with('success', __('The budget allocation has been deleted.'));
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }
}
