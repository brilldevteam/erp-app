<?php

namespace Workdo\Hrm\Http\Controllers;

use Workdo\Hrm\Models\Warning;
use Workdo\Hrm\Http\Requests\StoreWarningRequest;
use Workdo\Hrm\Http\Requests\UpdateWarningRequest;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use App\Models\User;
use Workdo\Hrm\Models\Employee;
use Workdo\Hrm\Models\WarningType;
use Workdo\Hrm\Events\CreateWarning;
use Workdo\Hrm\Events\DestroyWarning;
use Workdo\Hrm\Events\UpdateWarning;
use App\Models\EmailTemplate;

class WarningController extends Controller
{
    public function index()
    {
        if (Auth::user()->can('manage-warnings')) {
            $warnings = Warning::query()
                ->with(['employee', 'warningBy', 'warningType'])
                ->where(function ($q) {
                    if (Auth::user()->can('manage-any-warnings')) {
                        $q->where('created_by', creatorId());
                    } elseif (Auth::user()->can('manage-own-warnings')) {
                        $q->where('creator_id', Auth::id())->orWhere('employee_id', Auth::id())->where('status', '=', 'approved');
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                })
                ->when(request('subject'), function ($q) {
                    $q->where(function ($query) {
                        $query->where('subject', 'like', '%' . request('subject') . '%')
                            ->orWhereHas('employee', function ($employeeQuery) {
                                $employeeQuery->where('name', 'like', '%' . request('subject') . '%');
                            });
                    });
                })
                ->when(request('employee_id') && request('employee_id') !== 'all', fn($q) => $q->where('employee_id', request('employee_id')))
                ->when(in_array(request('status'), ['pending', 'approved', 'rejected'], true), fn($q) => $q->where('status', request('status')))
                ->when(in_array(request('severity'), ['Minor', 'Moderate', 'Major'], true), fn($q) => $q->where('severity', request('severity')))
                ->when(request('warning_type_id'), fn($q) => $q->where('warning_type_id', request('warning_type_id')))
                ->when(request('sort'), fn($q) => $q->orderBy(request('sort'), request('direction', 'asc')), fn($q) => $q->latest())
                ->paginate(request('per_page', 10))
                ->withQueryString();

            // Company-wide totals for the summary cards, limited exactly like the list above.
            $warningScope = Warning::query()->where(function ($q) {
                if (Auth::user()->can('manage-any-warnings')) {
                    $q->where('created_by', creatorId());
                } elseif (Auth::user()->can('manage-own-warnings')) {
                    $q->where('creator_id', Auth::id())->orWhere('employee_id', Auth::id())->where('status', '=', 'approved');
                } else {
                    $q->whereRaw('1 = 0');
                }
            });
            $summary = [
                'total' => (clone $warningScope)->count(),
                'pending' => (clone $warningScope)->where('status', 'pending')->count(),
                'major' => (clone $warningScope)->where('severity', 'Major')->count(),
                'this_year' => (clone $warningScope)->whereYear('warning_date', now()->year)->count(),
            ];

            return Inertia::render('Hrm/Warnings/Index', [
                'warnings' => $warnings,
                'summary' => $summary,
                'users' => $this->getFilteredEmployees(),
                'allUsers' => User::where('created_by', creatorId())->select('id', 'name')->get(),
                'warningtypes' => WarningType::where('created_by', creatorId())->select('id', 'warning_type_name')->get(),
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreWarningRequest $request)
    {
        if (Auth::user()->can('create-warnings')) {
            $validated = $request->validated();

            $warning = new Warning();
            $warning->subject = $validated['subject'];
            $warning->severity = $validated['severity'];
            $warning->warning_date = $validated['warning_date'];
            $warning->description = $validated['description'];
            
            if ($request->hasFile('document_file')) {
                $filenameWithExt = $request->file('document_file')->getClientOriginalName();
                $filename        = pathinfo($filenameWithExt, PATHINFO_FILENAME);
                $extension       = $request->file('document_file')->getClientOriginalExtension();
                $fileNameToStore = $filename . '_' . time() . '.' . $extension;

                $upload = upload_file($request, 'document_file', $fileNameToStore, 'warnings');
                if($upload['flag'] == 1)
                {
                    $warning->document = $upload['url'];
                }
                else
                {
                    return redirect()->back()->with('error', $upload['msg']);
                }
            }
            
            $warning->employee_id = $validated['employee_id'];
            $warning->warning_by = Auth::id();
            $warning->warning_type_id = $validated['warning_type_id'];

            $warning->creator_id = Auth::id();
            $warning->created_by = creatorId();
            $warning->save();

            CreateWarning::dispatch($request, $warning);

            return redirect()->route('hrm.warnings.index')->with('success', __('The warning has been created successfully.'));
        } else {
            return redirect()->route('hrm.warnings.index')->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateWarningRequest $request, Warning $warning)
    {
        if (Auth::user()->can('edit-warnings')) {
            $validated = $request->validated();

            $warning->subject = $validated['subject'];
            $warning->severity = $validated['severity'];
            $warning->warning_date = $validated['warning_date'];
            $warning->description = $validated['description'];
            
            if($request->hasFile('document_file')){
                $filenameWithExt = $request->file('document_file')->getClientOriginalName();
                $filename        = pathinfo($filenameWithExt, PATHINFO_FILENAME);
                $extension       = $request->file('document_file')->getClientOriginalExtension();
                $fileNameToStore = $filename . '_' . time() . '.' . $extension;

                $upload = upload_file($request, 'document_file', $fileNameToStore, 'warnings');
                if($upload['flag'] == 1)
                {
                    if($warning->document){
                        delete_file($warning->document);
                    }
                    
                    $warning->document = $upload['url'];
                }
                else
                {
                    return redirect()->back()->with('error', $upload['msg']);
                }
            }
            
            $warning->employee_id = $validated['employee_id'];
            $warning->warning_type_id = $validated['warning_type_id'];

            $warning->save();

            UpdateWarning::dispatch($request, $warning);

            return redirect()->back()->with('success', __('The warning details are updated successfully.'));
        } else {
            return redirect()->route('hrm.warnings.index')->with('error', __('Permission denied'));
        }
    }

    public function destroy(Warning $warning)
    {
        if (Auth::user()->can('delete-warnings')) {
            DestroyWarning::dispatch($warning);
            
            if($warning->document){
                delete_file($warning->document);
            }
            
            $warning->delete();

            return redirect()->back()->with('success', __('The warning has been deleted.'));
        } else {
            return redirect()->route('hrm.warnings.index')->with('error', __('Permission denied'));
        }
    }

    public function response(Warning $warning)
    {
        if (Auth::user()->can('manage-warning-response')) {
            $validated = request()->validate([
                'status' => 'required|in:pending,approved,rejected',
                'employee_response' => 'nullable|string',
            ]);

            $warning->status = $validated['status'];
            $warning->employee_response = $validated['employee_response'] ?? null;
            $warning->save();

            if(company_setting('Warning Approval') == 'on') {
                $emailData = [
                    'employee_name'      => $warning->employee->name ?? null,
                    'warning_type_name'  => $warning->warningType->warning_type_name ?? null,
                    'subject'            => $warning->subject ?? null,
                    'status'             => $warning->status ?? null,
                ]; 
                $message = EmailTemplate::sendEmailTemplate('Warning Approval', [$warning->employee->email ?? null], $emailData);
                if($message['is_success'] == false && !empty($message['error'])) {
                    return back()
                        ->with('success', __('The warning status has been updated successfully.'))
                        ->with('error', $message['error']);
                }
            }

            return back()->with('success', __('The warning status has been updated successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    private function getFilteredEmployees()
    {
        $employeeQuery = Employee::where('created_by', creatorId());

        if (Auth::user()->can('manage-own-warnings') && !Auth::user()->can('manage-any-warnings')) {
            $employeeQuery->where(function ($q) {
                $q->where('creator_id', Auth::id())->orWhere('user_id', Auth::id());
            });
        }

        return User::emp([], ['hr'])->where('created_by', creatorId())
            ->whereIn('id', $employeeQuery->pluck('user_id'))
            ->select('id', 'name')->get();
    }
}
