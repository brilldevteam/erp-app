<?php

namespace Workdo\Hrm\Http\Controllers;

use Workdo\Hrm\Models\Termination;
use Workdo\Hrm\Http\Requests\StoreTerminationRequest;
use Workdo\Hrm\Http\Requests\UpdateTerminationRequest;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use App\Models\User;
use Illuminate\Http\Request;
use Workdo\Hrm\Models\Employee;
use Workdo\Hrm\Models\TerminationType;
use Workdo\Hrm\Events\CreateTermination;
use Workdo\Hrm\Events\DestroyTermination;
use Workdo\Hrm\Events\UpdateTermination;
use Workdo\Hrm\Events\UpdateTerminationStatus;

class TerminationController extends Controller
{
    public function index()
    {
        if (Auth::user()->can('manage-terminations')) {
            $terminations = Termination::query()
                ->with(['employee', 'terminationType', 'approvedBy:id,name'])
                ->where(function ($q) {
                    if (Auth::user()->can('manage-any-terminations')) {
                        $q->where('created_by', creatorId());
                    } elseif (Auth::user()->can('manage-own-terminations')) {
                        $q->where('creator_id', Auth::id())->orWhere('employee_id', Auth::id())->where('status','approved');
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                })
                ->when(request('name'), function ($q) {
                    $q->whereHas('employee', function ($query) {
                        $query->where('name', 'like', '%' . request('name') . '%');
                    });
                })
                ->when(request('employee_id') && request('employee_id') !== 'all', fn($q) => $q->where('employee_id', request('employee_id')))
                ->when(request('status') && request('status') !== '', fn($q) => $q->where('status', request('status')))
                ->when(request('termination_type_id'), fn($q) => $q->where('termination_type_id', request('termination_type_id')))
                ->when(request('sort'), fn($q) => $q->orderBy(request('sort'), request('direction', 'asc')), fn($q) => $q->latest())
                ->paginate(request('per_page', 10))
                ->withQueryString();

            // Company-wide totals for the summary cards, limited exactly like the list above.
            $terminationScope = Termination::query()->where(function ($q) {
                if (Auth::user()->can('manage-any-terminations')) {
                    $q->where('created_by', creatorId());
                } elseif (Auth::user()->can('manage-own-terminations')) {
                    $q->where('creator_id', Auth::id())->orWhere('employee_id', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            });
            $today = now()->toDateString();
            $summary = [
                'total' => (clone $terminationScope)->count(),
                'pending' => (clone $terminationScope)->where('status', 'pending')->count(),
                'leaving_soon' => (clone $terminationScope)->where('status', 'approved')->whereDate('termination_date', '>=', $today)->whereDate('termination_date', '<=', now()->addDays(30)->toDateString())->count(),
                'approved_this_year' => (clone $terminationScope)->where('status', 'approved')->whereYear('termination_date', now()->year)->count(),
            ];

            return Inertia::render('Hrm/Terminations/Index', [
                'terminations' => $terminations,
                'summary' => $summary,
                'users' => $this->getFilteredEmployees(),
                'terminationtypes' => TerminationType::where('created_by', creatorId())->select('id', 'termination_type')->get(),
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreTerminationRequest $request)
    {
        if (Auth::user()->can('create-terminations')) {
            $validated = $request->validated();
            
            // Check if employee already has an approved termination
            $existingTermination = Termination::where('employee_id', $validated['employee_id'])
                ->where('status', 'approved')
                ->first();
            if ($existingTermination) {
                return redirect()->route('hrm.terminations.index')
                    ->with('error', __('This employee already has an approved termination.'));
            }

            $termination = new Termination();
            $termination->notice_date = $validated['notice_date'];
            $termination->termination_date = $validated['termination_date'];
            $termination->reason = $validated['reason'];
            $termination->description = $validated['description'];
            
            if ($request->hasFile('document_file')) {
                $filenameWithExt = $request->file('document_file')->getClientOriginalName();
                $filename        = pathinfo($filenameWithExt, PATHINFO_FILENAME);
                $extension       = $request->file('document_file')->getClientOriginalExtension();
                $fileNameToStore = $filename . '_' . time() . '.' . $extension;

                $upload = upload_file($request, 'document_file', $fileNameToStore, 'terminations');
                if($upload['flag'] == 1)
                {
                    $termination->document = $upload['url'];
                }
                else
                {
                    return redirect()->back()->with('error', $upload['msg']);
                }
            }
            
            $termination->employee_id = $validated['employee_id'];
            $termination->termination_type_id = $validated['termination_type_id'];
            $termination->status = 'pending';
            $termination->creator_id = Auth::id();
            $termination->created_by = creatorId();
            $termination->save();

            CreateTermination::dispatch($request, $termination);

            return redirect()->route('hrm.terminations.index')->with('success', __('The termination has been created successfully.'));
        } else {
            return redirect()->route('hrm.terminations.index')->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateTerminationRequest $request, Termination $termination)
    {
        if (Auth::user()->can('edit-terminations')) {
            $validated = $request->validated();
            
            // Check if employee already has an approved termination (excluding current one)
            $existingTermination = Termination::where('employee_id', $validated['employee_id'])
                ->where('status', 'approved')
                ->where('id', '!=', $termination->id)
                ->first();
            
            if ($existingTermination) {
                return redirect()->back()
                    ->with('error', __('This employee already has an approved termination.'));
            }

            $termination->notice_date = $validated['notice_date'];
            $termination->termination_date = $validated['termination_date'];
            $termination->reason = $validated['reason'];
            $termination->description = $validated['description'];
            
            if($request->hasFile('document_file')){
                $filenameWithExt = $request->file('document_file')->getClientOriginalName();
                $filename        = pathinfo($filenameWithExt, PATHINFO_FILENAME);
                $extension       = $request->file('document_file')->getClientOriginalExtension();
                $fileNameToStore = $filename . '_' . time() . '.' . $extension;

                $upload = upload_file($request, 'document_file', $fileNameToStore, 'terminations');
                if($upload['flag'] == 1)
                {
                    if($termination->document){
                        delete_file($termination->document);
                    }
                    
                    $termination->document = $upload['url'];
                }
                else
                {
                    return redirect()->back()->with('error', $upload['msg']);
                }
            }
            
            if ($termination->status !== 'approved') {
                $termination->employee_id = $validated['employee_id'];
            }
            $termination->termination_type_id = $validated['termination_type_id'];

            $termination->save();

            UpdateTermination::dispatch($request, $termination);

            return redirect()->back()->with('success', __('The termination details are updated successfully.'));
        } else {
            return redirect()->route('hrm.terminations.index')->with('error', __('Permission denied'));
        }
    }

    public function destroy(Termination $termination)
    {
        if (Auth::user()->can('delete-terminations')) {
            DestroyTermination::dispatch($termination);
            
            if($termination->document){
                delete_file($termination->document);
            }
            
            $termination->delete();

            return redirect()->back()->with('success', __('The termination has been deleted.'));
        } else {
            return redirect()->route('hrm.terminations.index')->with('error', __('Permission denied'));
        }
    }

    public function updateStatus(Request $request, Termination $termination)
    {
        if (Auth::user()->can('manage-termination-status')) {
            $validated = $request->validate([
                'status' => 'required|in:pending,approved,rejected'
            ]);

            $termination->status = $validated['status'];
            $termination->approved_by = Auth::id();
            $termination->save();
            
            UpdateTerminationStatus::dispatch($request, $termination);

            return redirect()->back()->with('success', __('The termination status has been updated successfully.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }    
    private function getFilteredEmployees()
    {
        $employeeQuery = Employee::where('created_by', creatorId());

        if (Auth::user()->can('manage-own-terminations') && !Auth::user()->can('manage-any-terminations')) {
            $employeeQuery->where(function ($q) {
                $q->where('creator_id', Auth::id())->orWhere('user_id', Auth::id());
            });
        }

        $employeeIds = $employeeQuery->pluck('user_id');
        $employeesWithTermination = Termination::whereIn('employee_id', $employeeIds)
            ->distinct()
            ->pluck('employee_id');

        return User::emp([], ['hr'])->where('created_by', creatorId())
            ->whereIn('id', $employeeIds)
            ->whereNotIn('id', $employeesWithTermination)
            ->select('id', 'name')->get();
    }
}
