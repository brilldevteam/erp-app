<?php

namespace Workdo\Appointment\Http\Controllers;

use App\Models\User;
use Workdo\Appointment\Models\Appointment;
use Workdo\Appointment\Models\AppointmentCallback;
use Workdo\Appointment\Models\AppointmentHour;
use Workdo\Appointment\Models\Question;
use Workdo\Appointment\Models\Schedule;

use Workdo\Appointment\Http\Requests\StoreAppointmentRequest;
use Workdo\Appointment\Http\Requests\UpdateAppointmentRequest;

use Workdo\Appointment\Events\CreateAppointment;
use Workdo\Appointment\Events\UpdateAppointment;
use Workdo\Appointment\Events\DestroyAppointment;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class AppointmentController extends Controller
{
    public function activeForms()
    {
        if (Auth::user()->can('manage-appointments')) {
            $appointments = Appointment::query()
                ->withCount('schedules')
                ->where('enabled', true)
                ->where(function ($q) {
                    if (Auth::user()->can('manage-any-appointments')) {
                        $q->where('created_by', creatorId());
                    } elseif (Auth::user()->can('manage-own-appointments')) {
                        $q->where('creator_id', Auth::id());
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                })
                ->latest()
                ->get();

            $appointments->transform(function ($appointment) {
                $appointment->encrypted_id = $appointment->getEncryptedId();
                return $appointment;
            });

            return Inertia::render('Appointment/Appointments/ActiveForms', [
                'appointments' => $appointments,
                'allQuestions' => Question::where('created_by', creatorId())->get(['id', 'question_name']),
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function index()
    {
        if (Auth::user()->can('manage-appointments')) {
            $appointments = Appointment::query()
                ->withCount('schedules')
                ->where(function ($q) {
                    if (Auth::user()->can('manage-any-appointments')) {
                        $q->where('created_by', creatorId());
                    } elseif (Auth::user()->can('manage-own-appointments')) {
                        $q->where('creator_id', Auth::id());
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                })
                ->when(request('appointment_name'), function ($q) {
                    $q->where(function ($query) {
                        $query->where('appointment_name', 'like', '%' . request('appointment_name') . '%');
                    });
                })
                ->when(request('appointment_type') !== null && request('appointment_type') !== '', fn($q) => $q->where('appointment_type', request('appointment_type')))
                ->when(request('enabled') !== null && request('enabled') !== '', fn($q) => $q->where('enabled', request('enabled')))
                ->when(in_array(request('sort'), ['appointment_name', 'week_day', 'duration', 'appointment_type', 'schedules_count', 'enabled', 'created_at'], true), fn($q) => $q->orderBy(request('sort'), request('direction') === 'desc' ? 'desc' : 'asc'), fn($q) => $q->latest())
                ->paginate(request('per_page', 10))
                ->withQueryString();

            // Add encrypted_id to each appointment
            $appointments->getCollection()->transform(function ($appointment) {
                $appointment->encrypted_id = $appointment->getEncryptedId();
                return $appointment;
            });

            return Inertia::render('Appointment/Appointments/Index', [
                'appointments' => $appointments,
                'allQuestions' => Question::where('created_by', creatorId())->get(['id', 'question_name']),
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function create()
    {
        if (Auth::user()->can('create-appointments')) {
            $questions = Question::where('created_by', creatorId())
                ->where('enabled', true)
                ->get(['id', 'question_name', 'required_answer']);

            return Inertia::render('Appointment/Appointments/Create', [
                'questions' => $questions,
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreAppointmentRequest $request)
    {
        if (Auth::user()->can('create-appointments')) {
            $validated = $request->validated();

            $appointment                   = new Appointment();
            $appointment->appointment_name = $validated['appointment_name'];
            $appointment->appointment_type = $validated['appointment_type'];
            $appointment->week_day         = json_encode($validated['week_day']);
            $appointment->duration         = $validated['duration'];
            $appointment->phone_enabled    = $request->boolean('phone_enabled', false);
            $appointment->question_ids     = json_encode($validated['question_ids'] ?? []);
            $appointment->enabled          = $request->boolean('enabled', true);

            $appointment->creator_id = Auth::id();
            $appointment->created_by = creatorId();
            $appointment->save();

            // Dispatch event for packages to handle their fields
            CreateAppointment::dispatch($request, $appointment);

            $redirectTo = $request->input('redirect_to', 'index');
            $route      = $redirectTo === 'active' ? 'appointment.appointments.active-forms' : 'appointment.appointments.index';

            return redirect()->route($route)->with('success', __('The appointment has been created successfully.'));
        } else {
            $redirectTo = $request->input('redirect_to', 'index');
            $route      = $redirectTo === 'active' ? 'appointment.appointments.active-forms' : 'appointment.appointments.index';
            return redirect()->route($route)->with('error', __('Permission denied'));
        }
    }

    public function edit(Appointment $appointment)
    {
        if (Auth::user()->can('edit-appointments')) {
            $allowed = Appointment::where('id', $appointment->id)
                ->where(function ($q) {
                    if (Auth::user()->can('manage-any-appointments')) {
                        $q->where('created_by', creatorId());
                    } elseif (Auth::user()->can('manage-own-appointments')) {
                        $q->where('creator_id', Auth::id());
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                })
                ->exists();

            if (!$allowed) {
                $from  = request()->query('from');
                $route = $from === 'active-forms' ? 'appointment.appointments.active-forms' : 'appointment.appointments.index';
                return redirect()->route($route)->with('error', __('Permission denied'));
            }

            $questions = Question::where('created_by', creatorId())
                ->where('enabled', true)
                ->get(['id', 'question_name', 'required_answer']);

            return Inertia::render('Appointment/Appointments/Edit', [
                'appointment' => $appointment,
                'questions'   => $questions,
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateAppointmentRequest $request, Appointment $appointment)
    {
        if (Auth::user()->can('edit-appointments')) {
            $validated = $request->validated();

            $appointment->appointment_name = $validated['appointment_name'];
            $appointment->appointment_type = $validated['appointment_type'];
            $appointment->week_day         = json_encode($validated['week_day']);
            $appointment->duration         = $validated['duration'];
            $appointment->phone_enabled    = $request->boolean('phone_enabled', false);
            $appointment->question_ids     = json_encode($validated['question_ids'] ?? []);
            $appointment->enabled          = $request->boolean('enabled', true);
            $appointment->save();

            // Dispatch event for packages to handle their fields
            UpdateAppointment::dispatch($request, $appointment);

            $redirectTo = $request->input('redirect_to', 'index');
            $route      = $redirectTo === 'active' ? 'appointment.appointments.active-forms' : 'appointment.appointments.index';

            return redirect()->route($route)->with('success', __('The appointment details are updated successfully.'));
        } else {
            $redirectTo = $request->input('redirect_to', 'index');
            $route      = $redirectTo === 'active' ? 'appointment.appointments.active-forms' : 'appointment.appointments.index';
            return redirect()->route($route)->with('error', __('Permission denied'));
        }
    }

    public function destroy(Appointment $appointment)
    {
        if (Auth::user()->can('delete-appointments')) {
            DestroyAppointment::dispatch($appointment);

            $appointment->delete();

            return redirect()->back()->with('success', __('The appointment has been deleted.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }

    public function calendar()
    {
        if (Auth::user()->can('view-appointments-calendar')) {

            $schedules = Schedule::query()
                ->with(['appointment:id,appointment_name,appointment_type', 'user:id,name'])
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
                ->when(request('appointment_id'), fn($q) => $q->where('appointment_id', request('appointment_id')))
                ->orderBy('date')->orderBy('start_time')
                ->get(['id', 'unique_id', 'name', 'email', 'phone', 'date', 'start_time', 'end_time', 'status', 'questions', 'cancel_description', 'appointment_id', 'user_id'])
                ->map(fn($s) => [
                    'id'                 => $s->id,
                    'type'               => 'schedule',
                    'unique_id'          => $s->unique_id,
                    'name'               => $s->name,
                    'email'              => $s->email,
                    'phone'              => $s->phone ?? '',
                    'date'               => $s->date->toDateString(),
                    'start_time'         => $s->start_time,
                    'end_time'           => $s->end_time,
                    'status'             => $s->status,
                    'questions'          => $s->questions ?? '',
                    'cancel_description' => $s->cancel_description ?? '',
                    'reason'             => null,
                    'schedule_user_id'   => null,
                    'appointment_id'     => $s->appointment_id,
                    'appointment'        => $s->appointment ? ['id' => $s->appointment->id, 'appointment_name' => $s->appointment->appointment_name, 'appointment_type' => $s->appointment->appointment_type] : null,
                    'user'               => $s->user ? ['id' => $s->user->id, 'name' => $s->user->name] : null,
                ]);

            $callbacks = AppointmentCallback::query()
                ->with(['appointment:id,appointment_name,appointment_type', 'user:id,name', 'schedule:id,name,email,phone,user_id'])
                ->where(function ($q) {
                    if (Auth::user()->can('manage-any-appointment-callbacks')) {
                        $q->where('created_by', creatorId());
                    } elseif (Auth::user()->can('manage-own-appointment-callbacks')) {
                        $q->where('created_by', creatorId())
                            ->where(function ($query) {
                                $query->where('creator_id', Auth::id())
                                    ->orWhere('user_id', Auth::id());
                            });
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                })
                ->when(request('appointment_id'), fn($q) => $q->where('appointment_id', request('appointment_id')))
                ->orderBy('date')->orderBy('start_time')
                ->get(['id', 'schedule_id', 'unique_code', 'appointment_id', 'user_id', 'reason', 'date', 'start_time', 'end_time', 'status', 'cancel_description'])
                ->map(fn($c) => [
                    'id'                 => $c->id,
                    'type'               => 'callback',
                    'unique_id'          => $c->unique_code,
                    'name'               => $c->schedule?->name ?? '',
                    'email'              => $c->schedule?->email ?? '',
                    'phone'              => $c->schedule?->phone ?? '',
                    'date'               => $c->date->toDateString(),
                    'start_time'         => $c->start_time,
                    'end_time'           => $c->end_time,
                    'status'             => $c->status,
                    'questions'          => '',
                    'cancel_description' => $c->cancel_description ?? '',
                    'reason'             => $c->reason ?? '',
                    'schedule_user_id'   => $c->schedule?->user_id,
                    'appointment_id'     => $c->appointment_id,
                    'appointment'        => $c->appointment ? ['id' => $c->appointment->id, 'appointment_name' => $c->appointment->appointment_name, 'appointment_type' => $c->appointment->appointment_type] : null,
                    'user'               => $c->user ? ['id' => $c->user->id, 'name' => $c->user->name] : null,
                ]);

            $events = $schedules->concat($callbacks)
                ->sortBy([['date', 'asc'], ['start_time', 'asc']])
                ->values();

            $appointmentForms = Appointment::where('created_by', creatorId())
                ->get(['id', 'appointment_name']);

            $users = User::emp()
                ->where('created_by', creatorId())
                ->select('id', 'name')
                ->get();

            $workingHours = AppointmentHour::where('created_by', creatorId())
                ->get(['day_name', 'start_time', 'end_time', 'day_off'])
                ->mapWithKeys(fn($row) => [
                    $row->day_name => [
                        'start'   => (int) explode(':', (string) $row->start_time)[0],
                        'end'     => (int) explode(':', (string) $row->end_time)[0],
                        'day_off' => (bool) $row->day_off,
                    ],
                ]);

            return Inertia::render('Appointment/Appointments/Calendar', [
                'events'           => $events,
                'appointmentForms' => $appointmentForms,
                'users'            => $users,
                'workingHours'     => $workingHours,
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }
}
