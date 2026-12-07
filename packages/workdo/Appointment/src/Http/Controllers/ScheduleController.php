<?php

namespace Workdo\Appointment\Http\Controllers;

use App\Models\EmailTemplate;
use App\Models\User;
use Workdo\Appointment\Models\Appointment;
use Workdo\Appointment\Models\Schedule;

use Workdo\Appointment\Http\Requests\UpdateScheduleStatusRequest;

use Workdo\Appointment\Events\AppointmentStatus;
use Workdo\Appointment\Events\DestroySchedule;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

class ScheduleController extends Controller
{
    public function index()
    {
        if (Auth::user()->can('manage-schedules')) {
            $schedules = Schedule::query()
                ->with(['appointment', 'user'])
                ->where(function ($q) {
                    if (Auth::user()->can('manage-any-schedules')) {
                        $q->where('created_by', creatorId());
                    } elseif (Auth::user()->can('manage-own-schedules')) {
                        $q->where('created_by', creatorId())
                            ->where(function ($query) {
                                $query->where('creator_id', Auth::id())
                                    ->orWhere('user_id', Auth::id());
                            });
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                })
                ->when(request('name'), function ($q) {
                    $search = request('name');
                    $q->where(function ($query) use ($search) {
                        $query->where('name', 'like', '%' . $search . '%')
                            ->orWhere('email', 'like', '%' . $search . '%')
                            ->orWhere('unique_id', 'like', '%' . $search . '%');
                    });
                })
                ->when(request('status'), fn($q) => $q->where('status', request('status')))
                ->when(request('appointment_id'), fn($q) => $q->where('appointment_id', request('appointment_id')))
                ->when(request('date_from') && request('date_to'), fn($q) => $q->whereBetween('date', [request('date_from'), request('date_to')]))
                ->when(request('date_from') && !request('date_to'), fn($q) => $q->whereDate('date', '>=', request('date_from')))
                ->when(!request('date_from') && request('date_to'), fn($q) => $q->whereDate('date', '<=', request('date_to')))
                ->when(in_array(request('sort'), ['unique_id', 'name', 'date', 'status', 'created_at'], true), fn($q) => $q->orderBy(request('sort'), request('direction') === 'desc' ? 'desc' : 'asc'), fn($q) => $q->latest())
                ->paginate(request('per_page', 10))
                ->withQueryString();

            $users = User::emp()
                ->where('created_by', creatorId())
                ->select('id', 'name')
                ->get();

            $appointmentForms = Appointment::where('created_by', creatorId())
                ->select('id', 'appointment_name')
                ->get();

            return Inertia::render('Appointment/Schedules/Index', [
                'schedules'        => $schedules,
                'users'            => $users,
                'appointmentForms' => $appointmentForms,
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    private function sendStatusEmail(Schedule $schedule, string $status): void
    {
        if (company_setting('Appointment Status Update', $schedule->created_by) == 'on') {
            $emailData = [
                'appointment_name'       => $schedule->appointment->appointment_name ?? 'Appointment',
                'appointment_user_name'  => $schedule->name,
                'appointment_user_email' => $schedule->email,
                'appointment_date'       => Carbon::parse($schedule->date)->format('d-m-Y'),
                'appointment_time'       => Carbon::parse($schedule->start_time)->format('g:i A') . ' - ' . Carbon::parse($schedule->end_time)->format('g:i A'),
                'appointment_number'     => $schedule->unique_id,
                'appointment_status'     => $status,
            ];

            EmailTemplate::sendEmailTemplate('Appointment Status Update', [$schedule->email], $emailData, $schedule->created_by);
        }
    }

    public function approve(UpdateScheduleStatusRequest $request, Schedule $schedule)
    {
        if (Auth::user()->can('schedule-actions')) {
            $validated = $request->validated();

            $schedule->update([
                'status'  => 'approved',
                'user_id' => $validated['user_id'] ?? $schedule->user_id,
            ]);

            $this->sendStatusEmail($schedule, 'Approved');

            AppointmentStatus::dispatch($request, $schedule);

            return redirect()->back()->with('success', __('The schedule has been approved successfully.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }

    public function reject(UpdateScheduleStatusRequest $request, Schedule $schedule)
    {
        if (Auth::user()->can('schedule-actions')) {
            $schedule->update(['status' => 'reject']);

            $this->sendStatusEmail($schedule, 'Rejected');

            AppointmentStatus::dispatch($request, $schedule);

            return redirect()->back()->with('success', __('The schedule has been rejected successfully.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }

    public function complete(UpdateScheduleStatusRequest $request, Schedule $schedule)
    {
        if (Auth::user()->can('schedule-actions')) {
            $schedule->update(['status' => 'complete']);

            $this->sendStatusEmail($schedule, 'Completed');

            AppointmentStatus::dispatch($request, $schedule);

            return redirect()->back()->with('success', __('The schedule has been completed successfully.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }

    public function destroy(Schedule $schedule)
    {
        if (Auth::user()->can('delete-schedules')) {
            DestroySchedule::dispatch($schedule);

            $schedule->delete();

            return redirect()->back()->with('success', __('The schedule has been deleted.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }
}
