<?php

namespace Workdo\Appointment\Http\Controllers;

use App\Models\EmailTemplate;
use App\Models\User;
use Workdo\Appointment\Models\Appointment;
use Workdo\Appointment\Models\AppointmentCallback;

use Workdo\Appointment\Http\Requests\UpdateScheduleStatusRequest;
use Workdo\Appointment\Events\AppointmentCallbackStatus;
use Workdo\Appointment\Events\DestroyAppointmentCallback;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Carbon;
use Inertia\Inertia;

class AppointmentCallbackController extends Controller
{
    public function index()
    {
        if (Auth::user()->can('manage-appointment-callbacks')) {
            $callbacks = AppointmentCallback::query()
                ->with(['schedule:id,name,email,phone,user_id', 'appointment', 'user'])
                ->where(function ($q) {
                    if (Auth::user()->can('manage-any-appointment-callbacks')) {
                        $q->where('created_by', creatorId());
                    } elseif (Auth::user()->can('manage-own-appointment-callbacks')) {
                        $q->where('creator_id', Auth::id())
                            ->orWhere('user_id', Auth::id());
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                })
                ->when(request('name'), function ($q) {
                    $search = request('name');
                    $q->whereHas('schedule', function ($query) use ($search) {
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
                ->when(in_array(request('sort'), ['unique_code', 'date', 'status', 'created_at'], true), fn($q) => $q->orderBy(request('sort'), request('direction') === 'desc' ? 'desc' : 'asc'), fn($q) => $q->latest())
                ->paginate(request('per_page', 10))
                ->withQueryString();

            $appointmentForms = Appointment::where('created_by', creatorId())
                ->select('id', 'appointment_name')
                ->get();

            $users = User::emp()
                ->where('created_by', creatorId())
                ->select('id', 'name')
                ->get();

            return Inertia::render('Appointment/AppointmentCallbacks/Index', [
                'callbacks'        => $callbacks,
                'appointmentForms' => $appointmentForms,
                'users'            => $users,
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    private function sendStatusEmail(AppointmentCallback $callback, string $status): void
    {
        if (company_setting('Appointment Callback Status Update', $callback->created_by) == 'on') {
            $emailData = [
                'appointment_name'       => $callback->appointment->appointment_name ?? 'Appointment',
                'appointment_user_name'  => $callback->schedule?->name,
                'appointment_user_email' => $callback->schedule?->email,
                'callback_date'          => Carbon::parse($callback->date)->format('d-m-Y'),
                'callback_time'          => Carbon::parse($callback->start_time)->format('g:i A') . ' - ' . Carbon::parse($callback->end_time)->format('g:i A'),
                'callback_reason'        => $callback->reason,
                'callback_status'        => $status,
            ];

            EmailTemplate::sendEmailTemplate('Appointment Callback Status Update', [$callback->schedule?->email], $emailData, $callback->created_by);
        }
    }

    public function approve(UpdateScheduleStatusRequest $request, AppointmentCallback $callback)
    {
        if (Auth::user()->can('appointment-callbacks-actions')) {
            $validated = $request->validated();

            $callback->update([
                'status'  => 'approved',
                'user_id' => $validated['user_id'] ?? $callback->schedule?->user_id,
            ]);

            $this->sendStatusEmail($callback, 'Approved');

            AppointmentCallbackStatus::dispatch($callback);

            return redirect()->back()->with('success', __('The callback has been approved successfully.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }

    public function reject(AppointmentCallback $callback)
    {
        if (Auth::user()->can('appointment-callbacks-actions')) {
            $callback->update(['status' => 'reject']);

            $this->sendStatusEmail($callback, 'Rejected');

            AppointmentCallbackStatus::dispatch($callback);

            return redirect()->back()->with('success', __('The callback has been rejected successfully.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }

    public function complete(AppointmentCallback $callback)
    {
        if (Auth::user()->can('appointment-callbacks-actions')) {
            $callback->update(['status' => 'complete']);

            $this->sendStatusEmail($callback, 'Completed');

            AppointmentCallbackStatus::dispatch($callback);

            return redirect()->back()->with('success', __('The callback has been completed successfully.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }

    public function destroy(AppointmentCallback $callback)
    {
        if (Auth::user()->can('delete-appointment-callbacks')) {
            DestroyAppointmentCallback::dispatch($callback);

            $callback->delete();

            return redirect()->back()->with('success', __('The callback has been deleted.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }
}
