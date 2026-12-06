<?php

namespace Workdo\Hrm\Http\Controllers;

use Workdo\Hrm\Models\CompanyPolicy;
use Workdo\Hrm\Http\Requests\StoreCompanyPolicyRequest;
use Workdo\Hrm\Http\Requests\UpdateCompanyPolicyRequest;
use Workdo\Hrm\Models\Branch;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\Hrm\Events\CreateCompanyPolicy;
use Workdo\Hrm\Events\UpdateCompanyPolicy;
use Workdo\Hrm\Events\DestroyCompanyPolicy;

class CompanyPolicyController extends Controller
{
    public function index()
    {
        if (Auth::user()->can('manage-company-policies')) {
            $companyPolicies = CompanyPolicy::query()
                ->with(['branch'])
                ->where(function ($q) {
                    if (Auth::user()->can('manage-any-company-policies')) {
                        $q->where('created_by', creatorId());
                    } elseif (Auth::user()->can('manage-own-company-policies')) {
                        $q->where('creator_id', Auth::id());
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                })
                ->when(request('title'), function ($q) {
                    $q->where(function ($query) {
                        $query->where('title', 'like', '%' . request('title') . '%')
                            ->orWhere('description', 'like', '%' . request('title') . '%')
                            ->orWhereHas('branch', function ($subQuery) {
                                $subQuery->where('branch_name', 'like', '%' . request('title') . '%');
                            });
                    });
                })
                ->when(request('branch_id'), fn($q) => $q->where('branch_id', request('branch_id')))
                ->when(in_array(request('sort'), ['title', 'created_at'], true), fn($q) => $q->orderBy(request('sort'), request('direction') === 'desc' ? 'desc' : 'asc'), fn($q) => $q->latest())
                ->paginate(min(max((int) request('per_page', 10), 1), 100))
                ->withQueryString();

            return Inertia::render('Hrm/CompanyPolicies/Index', [
                'companyPolicies' => $companyPolicies,
                'branches' => Branch::where('created_by', creatorId())->select('id', 'branch_name')->get(),
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreCompanyPolicyRequest $request)
    {
        if (Auth::user()->can('create-company-policies')) {
            $validated = $request->validated();

            $companyPolicy = new CompanyPolicy();
            $companyPolicy->branch_id = $validated['branch_id'] ?? null;
            $companyPolicy->title = $validated['title'];
            $companyPolicy->description = $validated['description'] ?? null;
            
            if ($request->hasFile('attachment_file')) {
                $filenameWithExt = $request->file('attachment_file')->getClientOriginalName();
                $filename        = pathinfo($filenameWithExt, PATHINFO_FILENAME);
                $extension       = $request->file('attachment_file')->getClientOriginalExtension();
                $fileNameToStore = $filename . '_' . time() . '.' . $extension;

                $upload = upload_file($request, 'attachment_file', $fileNameToStore, 'company_policies');
                if($upload['flag'] == 1)
                {
                    $companyPolicy->attachment = $upload['url'];
                }
                else
                {
                    return redirect()->back()->with('error', $upload['msg']);
                }
            }
            
            $companyPolicy->creator_id = Auth::id();
            $companyPolicy->created_by = creatorId();
            $companyPolicy->save();

            CreateCompanyPolicy::dispatch($request, $companyPolicy);

            return redirect()->back()->with('success', __('The company policy has been created successfully.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateCompanyPolicyRequest $request, CompanyPolicy $companyPolicy)
    {
        if (Auth::user()->can('edit-company-policies') && $this->canAccessPolicy($companyPolicy)) {
            $validated = $request->validated();

            $companyPolicy->branch_id = $validated['branch_id'] ?? null;
            $companyPolicy->title = $validated['title'];
            $companyPolicy->description = $validated['description'] ?? null;
            
            if($request->hasFile('attachment_file')){
                $filenameWithExt = $request->file('attachment_file')->getClientOriginalName();
                $filename        = pathinfo($filenameWithExt, PATHINFO_FILENAME);
                $extension       = $request->file('attachment_file')->getClientOriginalExtension();
                $fileNameToStore = $filename . '_' . time() . '.' . $extension;

                $upload = upload_file($request, 'attachment_file', $fileNameToStore, 'company_policies');
                if($upload['flag'] == 1)
                {
                    if($companyPolicy->attachment){
                        delete_file($companyPolicy->attachment);
                    }
                    
                    $companyPolicy->attachment = $upload['url'];
                }
                else
                {
                    return redirect()->back()->with('error', $upload['msg']);
                }
            }
            
            $companyPolicy->save();

            UpdateCompanyPolicy::dispatch($request, $companyPolicy);

            return redirect()->back()->with('success', __('The company policy details are updated successfully.'));
        } else {
            return redirect()->route('hrm.company-policies.index')->with('error', __('Permission denied'));
        }
    }

    public function destroy(CompanyPolicy $companyPolicy)
    {
        if (Auth::user()->can('delete-company-policies') && $this->canAccessPolicy($companyPolicy)) {
            DestroyCompanyPolicy::dispatch($companyPolicy);
            
            if($companyPolicy->attachment){
                delete_file($companyPolicy->attachment);
            }
            
            $companyPolicy->delete();

            return redirect()->back()->with('success', __('The company policy has been deleted.'));
        } else {
            return redirect()->route('hrm.company-policies.index')->with('error', __('Permission denied'));
        }
    }

    private function canAccessPolicy(CompanyPolicy $companyPolicy): bool
    {
        if ((int) $companyPolicy->created_by !== (int) creatorId()) {
            return false;
        }

        return Auth::user()->can('manage-any-company-policies')
            || (Auth::user()->can('manage-own-company-policies') && (int) $companyPolicy->creator_id === (int) Auth::id());
    }
}
