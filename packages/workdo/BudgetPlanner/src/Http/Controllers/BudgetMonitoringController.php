<?php

namespace Workdo\BudgetPlanner\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Workdo\BudgetPlanner\Models\BudgetMonitoring;
use Illuminate\Support\Facades\Auth;

class BudgetMonitoringController extends Controller
{
    public function index()
    {
        if(Auth::user()->can('manage-budget-monitoring')){
            $budgetMonitorings = BudgetMonitoring::query()
                ->with(['budget'])
                ->where(function($q) {
                    if(Auth::user()->can('manage-own-budgets')) {
                        $q->whereHas('budget', fn($query) => $query->where('creator_id', Auth::id()));
                    }
                })
                ->when(request('search'), function($q) {
                    $search = request('search');
                    $q->whereHas('budget', fn($query) => $query->where('budget_name', 'like', "%{$search}%"));
                })
                ->when(request('sort'), fn($q) => $q->orderBy(request('sort'), request('direction', 'asc')), fn($q) => $q->orderBy('monitoring_date', 'desc'))
                ->paginate(request('per_page', 10))
                ->withQueryString();

            return Inertia::render('BudgetPlanner/BudgetMonitorings/Index', [
                'budgetMonitorings' => $budgetMonitorings
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }
}
