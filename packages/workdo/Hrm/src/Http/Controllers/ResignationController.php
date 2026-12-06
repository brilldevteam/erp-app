<?php

namespace Workdo\Hrm\Http\Controllers;

use App\Models\User;
use Workdo\Hrm\Models\Resignation;
use Workdo\Hrm\Http\Requests\StoreResignationRequest;
use Workdo\Hrm\Http\Requests\UpdateResignationRequest;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Workdo\Hrm\Events\UpdateResignationStatus;
use Workdo\Hrm\Events\CreateResignation;
use Workdo\Hrm\Events\UpdateResignation;
use Workdo\Hrm\Events\DestroyResignation;
use Workdo\Hrm\Models\Employee;
use App\Models\EmailTemplate;

class ResignationController extends Controller
{
    public function index()
    {
        if (Auth::user()->can('manage-resignations')) {
            $resignations = Resignation::with([
                'employee:id,name',
                'approvedBy:id,name'
            ])->where(function ($q) {
                if (Auth::user()->can('manage-any-resignations')) {
                    $q->where('resignations.created_by', creatorId());
                } elseif (Auth::user()->can('manage-own-resignations')) {
                    $q->where('resignations.creator_id', Auth::id())->orWhere('resignations.employee_id', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            })
                ->when(request('name'), function ($q) {
                    $q->whereHas('employee', function ($query) {
                        $query->where('name', 'like', '%' . request('name') . '%');
                    });
                })
                ->when(request('employee_id'), fn($q) => $q->where('resignations.employee_id', request('employee_id')))
                ->when(request('status') && request('status') !== '', fn($q) => $q->where('resignations.status', request('status')))

                ->when(request('sort'), function($q) {
                    if (request('sort') === 'employee_id') {
                        $q->join('users', 'resignations.employee_id', '=', 'users.id')
                          ->orderBy('users.name', request('direction', 'asc'))
                          ->select('resignations.*');
                    } else {
                        $q->orderBy(request('sort'), request('direction', 'asc'));
                    }
                }, fn($q) => $q->latest())
                ->paginate(request('per_page', 10))
                ->withQueryString();

            // Company-wide totals for the summary cards, limited exactly like the list above.
            $resignationScope = Resignation::query()->where(function ($q) {
                if (Auth::user()->can('manage-any-resignations')) {
                    $q->where('resignations.created_by', creatorId());
                } elseif (Auth::user()->can('manage-own-resignations')) {
                    $q->where('resignations.creator_id', Auth::id())->orWhere('resignations.employee_id', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            });
            $today = now()->toDateString();
            $summary = [
                'total' => (clone $resignationScope)->count(),
                'pending' => (clone $resignationScope)->where('status', 'pending')->count(),
                'leaving_soon' => (clone $resignationScope)->where('status', 'accepted')->whereDate('last_working_date', '>=', $today)->whereDate('last_working_date', '<=', now()->addDays(30)->toDateString())->count(),
                'accepted_this_year' => (clone $resignationScope)->where('status', 'accepted')->whereYear('last_working_date', now()->year)->count(),
            ];

            return Inertia::render('Hrm/Resignations/Index', [
                'resignations' => $resignations,
                'summary' => $summary,
                'employees' => $this->getFilteredEmployees(),
                'users' => User::where('created_by', creatorId())->select('id', 'name')->get(),
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreResignationRequest $request)
    {
        if (Auth::user()->can('create-resignations')) {
            $validated = $request->validated();
            
            // Check if employee already has an approved resignation
            $existingResignation = Resignation::where('employee_id', $validated['employee_id'])
                ->where('status', 'accepted')
                ->first();
            if ($existingResignation) {
                return redirect()->route('hrm.resignations.index')
                    ->with('error', __('This employee already has an approved resignation.'));
            }
            
            $resignation = new Resignation();
            $resignation->employee_id = $validated['employee_id'];
            $resignation->last_working_date = $validated['last_working_date'];
            $resignation->reason = $validated['reason'];
            $resignation->description = $validated['description'];
            
            if ($request->hasFile('document_file')) {
                $filenameWithExt = $request->file('document_file')->getClientOriginalName();
                $filename        = pathinfo($filenameWithExt, PATHINFO_FILENAME);
                $extension       = $request->file('document_file')->getClientOriginalExtension();
                $fileNameToStore = $filename . '_' . time() . '.' . $extension;

                $upload = upload_file($request, 'document_file', $fileNameToStore, 'resignations');
                if($upload['flag'] == 1)
                {
                    $resignation->document = $upload['url'];
                }
                else
                {
                    return redirect()->back()->with('error', $upload['msg']);
                }
            }

            $resignation->creator_id = Auth::id();
            $resignation->created_by = creatorId();
            $resignation->save();

            CreateResignation::dispatch($request, $resignation);

            return redirect()->route('hrm.resignations.index')->with('success', __('The resignation has been created successfully.'));
        } else {
            return redirect()->route('hrm.resignations.index')->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateResignationRequest $request, Resignation $resignation)
    {
        if (Auth::user()->can('edit-resignations')) {
            $validated = $request->validated();
            
            // Check if employee already has an approved resignation (excluding current one)
            $existingResignation = Resignation::where('employee_id', $validated['employee_id'])
                ->where('status', 'accepted')
                ->where('id', '!=', $resignation->id)
                ->first();
            
            if ($existingResignation) {
                return redirect()->back()
                    ->with('error', __('This employee already has an approved resignation.'));
            }

            $resignation->employee_id = $validated['employee_id'];
            $resignation->last_working_date = $validated['last_working_date'];
            $resignation->reason = $validated['reason'];
            $resignation->description = $validated['description'];
            
            if($request->hasFile('document_file')){
                $filenameWithExt = $request->file('document_file')->getClientOriginalName();
                $filename        = pathinfo($filenameWithExt, PATHINFO_FILENAME);
                $extension       = $request->file('document_file')->getClientOriginalExtension();
                $fileNameToStore = $filename . '_' . time() . '.' . $extension;

                $upload = upload_file($request, 'document_file', $fileNameToStore, 'resignations');
                if($upload['flag'] == 1)
                {
                    if($resignation->document){
                        delete_file($resignation->document);
                    }
                    
                    $resignation->document = $upload['url'];
                }
                else
                {
                    return redirect()->back()->with('error', $upload['msg']);
                }
            }

            $resignation->save();

            UpdateResignation::dispatch($request, $resignation);

            return redirect()->back()->with('success', __('The resignation details are updated successfully.'));
        } else {
            return redirect()->route('hrm.resignations.index')->with('error', __('Permission denied'));
        }
    }

    public function destroy(Resignation $resignation)
    {
        if (Auth::user()->can('delete-resignations')) {
            DestroyResignation::dispatch($resignation);
            
            if($resignation->document){
                delete_file($resignation->document);
            }
            
            $resignation->delete();

            return redirect()->back()->with('success', __('The resignation has been deleted.'));
        } else {
            return redirect()->route('hrm.resignations.index')->with('error', __('Permission denied'));
        }
    }

    public function updateStatus(Request $request, Resignation $resignation, $status)
    {
        if (Auth::user()->can('manage-resignation-status')) {
            $resignation->status = $status;
            $resignation->approved_by = Auth::id();
            $resignation->save();
            UpdateResignationStatus::dispatch($request, $resignation);
            if(company_setting('Resignations Status') == 'on') {
                $emailData = [
                    'employee_name'      => $resignation->employee->name ?? null,
                    'last_working_date'  => $resignation->last_working_date ? \Carbon\Carbon::parse($resignation->last_working_date)->format('Y-m-d') : null,
                    'reason'             => $resignation->reason ?? null,
                    'status'             => $resignation->status ?? null,
                ]; 
                $message = EmailTemplate::sendEmailTemplate('Resignations Status', [$resignation->employee->email ?? null], $emailData);
                if($message['is_success'] == false && !empty($message['error'])) {
                    return back()
                        ->with('success', __('The resignation status has been updated successfully.'))
                        ->with('error', $message['error']);
                }
            }

            return redirect()->back()->with('success', __('The resignation status has been updated successfully.'));
        } else {
            return redirect()->route('hrm.resignations.index')->with('error', __('Permission denied'));
        }
    }

    private function getFilteredEmployees()
    {
        $employeeQuery = Employee::where('created_by', creatorId());

        if (Auth::user()->can('manage-own-resignations') && !Auth::user()->can('manage-any-resignations')) {
            $employeeQuery->where(function ($q) {
                $q->where('creator_id', Auth::id())->orWhere('user_id', Auth::id());
            });
        }

        $employeeIds = $employeeQuery->pluck('user_id');
        $employeesWithResignation = Resignation::whereIn('employee_id', $employeeIds)
            ->distinct()
            ->pluck('employee_id');

        return User::emp([], ['hr'])->where('created_by', creatorId())
            ->whereIn('id', $employeeIds)
            ->whereNotIn('id', $employeesWithResignation)
            ->select('id', 'name')->get();
    }
}
