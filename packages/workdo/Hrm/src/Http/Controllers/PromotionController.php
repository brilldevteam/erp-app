<?php

namespace Workdo\Hrm\Http\Controllers;

use App\Services\Audit\AuditTrail;
use App\Models\User;
use Workdo\Hrm\Models\Promotion;
use Workdo\Hrm\Http\Requests\StorePromotionRequest;
use Workdo\Hrm\Http\Requests\UpdatePromotionRequest;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\Hrm\Models\Branch;
use Workdo\Hrm\Models\Department;
use Workdo\Hrm\Models\Designation;
use Workdo\Hrm\Models\Employee;
use Workdo\Hrm\Events\CreatePromotion;
use Workdo\Hrm\Events\DestroyPromotion;
use Workdo\Hrm\Events\UpdatePromotion;
use App\Models\EmailTemplate;

class PromotionController extends Controller
{
    public function index()
    {
        if (Auth::user()->can('manage-promotions')) {
            $promotions = Promotion::with([
                'employee:id,name,avatar',
                'previousBranch:id,branch_name',
                'previousDepartment:id,department_name',
                'previousDesignation:id,designation_name',
                'currentBranch:id,branch_name',
                'currentDepartment:id,department_name',
                'currentDesignation:id,designation_name',
                'approvedBy:id,name'
            ])->where(function ($q) {
                if (Auth::user()->can('manage-any-promotions')) {
                    $q->where('created_by', creatorId());
                } elseif (Auth::user()->can('manage-own-promotions')) {
                    $q->where('creator_id', Auth::id())->orWhere('employee_id', Auth::id())->where('status', 'approved');
                } else {
                    $q->whereRaw('1 = 0');
                }
            })
                ->when(request('name'), function ($q) {
                    $q->whereHas('employee', function ($query) {
                        $query->where('name', 'like', '%' . request('name') . '%');
                    });
                })
                ->when(request('employee_id'), fn($q) => $q->where('employee_id', request('employee_id')))
                ->when(request('previous_branch_id'), fn($q) => $q->where('previous_branch_id', request('previous_branch_id')))
                ->when(request('current_branch_id'), fn($q) => $q->where('current_branch_id', request('current_branch_id')))
                ->when(request('status'), fn($q) => $q->where('status', request('status')))

                ->when(request('sort'), fn($q) => $q->orderBy(request('sort'), request('direction', 'asc')), fn($q) => $q->latest())
                ->paginate(in_array((int) request('per_page'), [12, 16, 32, 64]) ? (int) request('per_page') : 8)
                ->withQueryString();

            // Company-wide totals for the summary cards, limited exactly like the list above.
            $promotionScope = Promotion::query()->where(function ($q) {
                if (Auth::user()->can('manage-any-promotions')) {
                    $q->where('created_by', creatorId());
                } elseif (Auth::user()->can('manage-own-promotions')) {
                    $q->where('creator_id', Auth::id())->orWhere('employee_id', Auth::id())->where('status', 'approved');
                } else {
                    $q->whereRaw('1 = 0');
                }
            });
            $summary = [
                'total' => (clone $promotionScope)->count(),
                'pending' => (clone $promotionScope)->where('status', 'pending')->count(),
                'approved_this_year' => (clone $promotionScope)->where('status', 'approved')->whereYear('effective_date', now()->year)->count(),
                'employees_promoted' => (clone $promotionScope)->where('status', 'approved')->distinct()->count('employee_id'),
            ];

            return Inertia::render('Hrm/Promotions/Index', [
                'promotions' => $promotions,
                'summary' => $summary,
                'employees' => $this->getFilteredEmployees(),
                'branches' => Branch::where('created_by', creatorId())->select('id', 'branch_name')->get(),
                'departments' => Department::where('created_by', creatorId())->select('id', 'department_name', 'branch_id')->get(),
                'designations' => Designation::where('created_by', creatorId())->select('id', 'designation_name', 'department_id')->get(),
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StorePromotionRequest $request)
    {
        if (Auth::user()->can('create-promotions')) {
            $validated = $request->validated();

            // Get employee's current position from Employee table
            $employee = Employee::where('user_id', $validated['employee_id'])->first();

            $promotion = new Promotion();
            $promotion->employee_id = $validated['employee_id'];
            $promotion->previous_branch_id = $employee ? $employee->branch_id : null;
            $promotion->previous_department_id = $employee ? $employee->department_id : null;
            $promotion->previous_designation_id = $employee ? $employee->designation_id : null;
            $promotion->current_branch_id = $validated['current_branch_id'];
            $promotion->current_department_id = $validated['current_department_id'];
            $promotion->current_designation_id = $validated['current_designation_id'];
            $promotion->effective_date = $validated['effective_date'];
            $promotion->reason = $validated['reason'];
            
            if ($request->hasFile('document_file')) {
                $filenameWithExt = $request->file('document_file')->getClientOriginalName();
                $filename        = pathinfo($filenameWithExt, PATHINFO_FILENAME);
                $extension       = $request->file('document_file')->getClientOriginalExtension();
                $fileNameToStore = $filename . '_' . time() . '.' . $extension;

                $upload = upload_file($request, 'document_file', $fileNameToStore, 'promotions');
                if($upload['flag'] == 1)
                {
                    $promotion->document = $upload['url'];
                }
                else
                {
                    return redirect()->back()->with('error', $upload['msg']);
                }
            }

            $promotion->creator_id = Auth::id();
            $promotion->created_by = creatorId();
            // Update employee table with new position
            $save = function () use ($promotion, $employee, $validated) {
                $promotion->save();
                $employee?->forceFill([
                    'branch_id' => $validated['current_branch_id'],
                    'department_id' => $validated['current_department_id'],
                    'designation_id' => $validated['current_designation_id'],
                ])->save();
            };
            $employee ? app(AuditTrail::class)->record($employee, 'promoted', $save) : $save();
            CreatePromotion::dispatch($request, $promotion);

            return redirect()->route('hrm.promotions.index')->with('success', __('The promotion has been created successfully.'));
        } else {
            return redirect()->route('hrm.promotions.index')->with('error', __('Permission denied'));
        }
    }

    public function update(UpdatePromotionRequest $request, Promotion $promotion)
    {
        if (Auth::user()->can('edit-promotions')) {
            $validated = $request->validated();

            // Get employee's current position from Employee table for previous data
            $employee = Employee::where('user_id', $validated['employee_id'])->first();

            $promotion->employee_id = $validated['employee_id'];
            $promotion->previous_branch_id = $employee ? $employee->branch_id : null;
            $promotion->previous_department_id = $employee ? $employee->department_id : null;
            $promotion->previous_designation_id = $employee ? $employee->designation_id : null;
            $promotion->current_branch_id = $validated['current_branch_id'];
            $promotion->current_department_id = $validated['current_department_id'];
            $promotion->current_designation_id = $validated['current_designation_id'];
            $promotion->effective_date = $validated['effective_date'];
            $promotion->reason = $validated['reason'];
            
            if($request->hasFile('document_file')){
                $filenameWithExt = $request->file('document_file')->getClientOriginalName();
                $filename        = pathinfo($filenameWithExt, PATHINFO_FILENAME);
                $extension       = $request->file('document_file')->getClientOriginalExtension();
                $fileNameToStore = $filename . '_' . time() . '.' . $extension;

                $upload = upload_file($request, 'document_file', $fileNameToStore, 'promotions');
                if($upload['flag'] == 1)
                {
                    if($promotion->document){
                        delete_file($promotion->document);
                    }
                    
                    $promotion->document = $upload['url'];
                }
                else
                {
                    return redirect()->back()->with('error', $upload['msg']);
                }
            }

            // Update employee table with new position
            $save = function () use ($promotion, $employee, $validated) {
                $promotion->save();
                $employee?->forceFill([
                    'branch_id' => $validated['current_branch_id'],
                    'department_id' => $validated['current_department_id'],
                    'designation_id' => $validated['current_designation_id'],
                ])->save();
            };
            $employee ? app(AuditTrail::class)->record($employee, 'promoted', $save) : $save();
            UpdatePromotion::dispatch($request, $promotion);
            return redirect()->back()->with('success', __('The promotion details are updated successfully.'));
        } else {
            return redirect()->route('hrm.promotions.index')->with('error', __('Permission denied'));
        }
    }

    public function destroy(Promotion $promotion)
    {
        if (Auth::user()->can('delete-promotions')) {
            DestroyPromotion::dispatch($promotion);
            
            if($promotion->document){
                delete_file($promotion->document);
            }
            
            $promotion->delete();

            return redirect()->back()->with('success', __('The promotion has been deleted.'));
        } else {
            return redirect()->route('hrm.promotions.index')->with('error', __('Permission denied'));
        }
    }

    public function updateStatus(Promotion $promotion)
    {
        if (Auth::user()->can('manage-promotions-status')) {
            $validated = request()->validate([
                'status' => 'required|in:pending,approved,rejected'
            ]);

            $promotion->status = $validated['status'];

            $promotion->load(['employee', 'previousBranch', 'previousDepartment', 'previousDesignation', 'currentBranch', 'currentDepartment', 'currentDesignation']);

            if(company_setting('Promotions Approval') == 'on') {
                $emailData = [
                    'employee_name'             => $promotion->employee->name ?? null,
                    'previous_branch_name'      => $promotion->previousBranch->branch_name ?? null,
                    'previous_department_name'  => $promotion->previousDepartment->department_name ?? null,
                    'previous_designation_name' => $promotion->previousDesignation->designation_name ?? null,
                    'current_branch_name'       => $promotion->currentBranch->branch_name ?? null,
                    'current_department_name'   => $promotion->currentDepartment->department_name ?? null,
                    'current_designation_name'  => $promotion->currentDesignation->designation_name ?? null,
                    'effective_date'            => $promotion->effective_date ? $promotion->effective_date->format('Y-m-d') : null,
                    'reason'                    => $promotion->reason ?? null,
                ]; 
              
                $message = EmailTemplate::sendEmailTemplate('Promotions Approval', [$promotion->employee->email ?? null], $emailData);
                if($message['is_success'] == false && !empty($message['error'])) {
                    return back()
                        ->with('success', __('The promotion status has been updated successfully.'))
                        ->with('error', $message['error']);
                }
            }
            $promotion->approved_by = Auth::id();  
            $promotion->save();

            return redirect()->back()->with('success', __('The promotion status has been updated successfully.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }

   private function getFilteredEmployees()
    {
        $employeeQuery = Employee::where('created_by', creatorId());

        if (Auth::user()->can('manage-own-promotions') && !Auth::user()->can('manage-any-promotions')) {
            $employeeQuery->where(function ($q) {
                $q->where('creator_id', Auth::id())->orWhere('user_id', Auth::id());
            });
        }

        return User::emp([], ['hr'])->where('created_by', creatorId())
            ->whereIn('id', $employeeQuery->pluck('user_id'))
            ->select('id', 'name')->get();
    }
}
