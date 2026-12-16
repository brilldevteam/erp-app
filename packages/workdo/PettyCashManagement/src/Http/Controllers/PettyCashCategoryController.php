<?php

namespace Workdo\PettyCashManagement\Http\Controllers;

use App\Services\Audit\AuditTrail;
use Workdo\PettyCashManagement\Models\PettyCashCategory;
use Workdo\PettyCashManagement\Models\PettyCashReimbursement;
use Workdo\PettyCashManagement\Models\PettyCashRequest;
use Workdo\PettyCashManagement\Http\Requests\StorePettyCashCategoryRequest;
use Workdo\PettyCashManagement\Http\Requests\UpdatePettyCashCategoryRequest;
use Workdo\PettyCashManagement\Events\CreatePettyCashCategory;
use Workdo\PettyCashManagement\Events\UpdatePettyCashCategory;
use Workdo\PettyCashManagement\Events\DestroyPettyCashCategory;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;


class PettyCashCategoryController extends Controller
{
    public function index()
    {
        if(Auth::user()->can('manage-petty-cash-categories')){
            $pettycashcategories = PettyCashCategory::query()
                ->with('account:id,account_code,account_name')
                ->where(function($q) {
                    if(Auth::user()->can('manage-any-petty-cash-categories')) {
                        $q->where('created_by', creatorId());
                    } elseif(Auth::user()->can('manage-own-petty-cash-categories')) {
                        $q->where('creator_id', Auth::id());
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                })
                ->when(request('name'), function($q) {
                    $q->where('name', 'like', '%' . request('name') . '%');
                })
                ->when(in_array(request('sort'), ['name', 'created_at'], true), fn($q) => $q->orderBy(request('sort'), request('direction') === 'desc' ? 'desc' : 'asc'), fn($q) => $q->latest())
                ->paginate(request('per_page', 10))
                ->withQueryString();

            return Inertia::render('PettyCashManagement/PettyCashCategories/Index', [
                'pettycashcategories' => $pettycashcategories,
                'expenseAccounts'     => PettyCashCategory::expenseAccountOptions(),
            ]);
        }
        else{
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StorePettyCashCategoryRequest $request)
    {
        if(Auth::user()->can('create-petty-cash-categories')){
            $validated = $request->validated();

            $pettycashcategory       = new PettyCashCategory();
            $pettycashcategory->name = $validated['name'];
            $pettycashcategory->account_id = $validated['account_id'] ?? null;

            $pettycashcategory->creator_id = Auth::id();
            $pettycashcategory->created_by = creatorId();
            app(AuditTrail::class)->created(fn () => tap($pettycashcategory)->save());

            CreatePettyCashCategory::dispatch($request, $pettycashcategory);

            return redirect()->route('petty-cash-management.petty-cash-categories.index')->with('success', __('The category has been created successfully.'));
        }
        else{
            return redirect()->route('petty-cash-management.petty-cash-categories.index')->with('error', __('Permission denied'));
        }
    }

    public function update(UpdatePettyCashCategoryRequest $request, PettyCashCategory $pettycashcategory)
    {
        if(Auth::user()->can('edit-petty-cash-categories')){
            if (!$pettycashcategory->isOpenTo(Auth::user())) {
                return redirect()->back()->with('error', __('Permission denied'));
            }
            $validated = $request->validated();

            $pettycashcategory->name = $validated['name'];
            $pettycashcategory->account_id = $validated['account_id'] ?? null;
            app(AuditTrail::class)->record($pettycashcategory, 'changed', fn () => $pettycashcategory->save());

            UpdatePettyCashCategory::dispatch($request, $pettycashcategory);

            return redirect()->back()->with('success', __('The category details are updated successfully.'));
        }
        else{
            return redirect()->route('petty-cash-management.petty-cash-categories.index')->with('error', __('Permission denied'));
        }
    }

    public function destroy(PettyCashCategory $pettycashcategory)
    {
        if(Auth::user()->can('delete-petty-cash-categories')){
            if (!$pettycashcategory->isOpenTo(Auth::user())) {
                return redirect()->back()->with('error', __('Permission denied'));
            }
            // Deleting it would leave these records without a category.
            if (PettyCashRequest::where('categorie_id', $pettycashcategory->id)->exists() || PettyCashReimbursement::where('category_id', $pettycashcategory->id)->exists()) {
                return redirect()->back()->with('error', __('This category is used by petty cash requests or reimbursements and cannot be deleted.'));
            }

            app(AuditTrail::class)->record($pettycashcategory, 'deleted', function () use ($pettycashcategory) {
                DestroyPettyCashCategory::dispatch($pettycashcategory);
                $pettycashcategory->delete();
            });

            return redirect()->back()->with('success', __('The category has been deleted.'));
        }
        else{
            return redirect()->route('petty-cash-management.petty-cash-categories.index')->with('error', __('Permission denied'));
        }
    }
}
