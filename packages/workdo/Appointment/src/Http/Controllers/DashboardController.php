<?php

namespace Workdo\Appointment\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

use Workdo\Appointment\Models\Appointment;
use Workdo\Appointment\Models\AppointmentCallback;
use Workdo\Appointment\Models\Question;
use Workdo\Appointment\Models\Schedule;

class DashboardController extends Controller
{
    public function index()
    {
        if (Auth::user()->can('manage-appointment-dashboard')) {
            $user = Auth::user();

            switch ($user->type) {
                case 'company':
                    return $this->companyDashboard();
                default:
                    return $this->userDashboard();
            }
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    private function companyDashboard()
    {
        $createdBy = creatorId();

        // Appointment stats
        $totalAppointments       = Appointment::where('created_by', $createdBy)->count();
        $activeAppointmentsCount = Appointment::where('created_by', $createdBy)->where('enabled', true)->count();

        // Schedule stats
        $scheduleBase      = fn() => Schedule::whereHas('appointment', fn($q) => $q->where('created_by', $createdBy));
        $totalSchedules    = $scheduleBase()->count();
        $approvedSchedules = $scheduleBase()->where('status', 'approved')->count();
        $rejectedSchedules = $scheduleBase()->where('status', 'reject')->count();
        $pendingSchedules  = $scheduleBase()->where('status', 'pending')->count();
        $completeSchedules = $scheduleBase()->where('status', 'complete')->count();
        $cancelSchedules   = $scheduleBase()->where('status', 'cancel')->count();
        $todaySchedules    = $scheduleBase()->whereDate('date', today())->count();
        $thisWeekSchedules = $scheduleBase()->whereBetween('date', [now()->startOfWeek(), now()->endOfWeek()])->count();

        // Callback stats
        $callbackBase      = fn() => AppointmentCallback::whereHas('appointment', fn($q) => $q->where('created_by', $createdBy));
        $totalCallbacks    = $callbackBase()->count();
        $pendingCallbacks  = $callbackBase()->where('status', 'pending')->count();
        $approvedCallbacks = $callbackBase()->where('status', 'approved')->count();
        $completeCallbacks = $callbackBase()->where('status', 'complete')->count();
        $rejectedCallbacks = $callbackBase()->where('status', 'reject')->count();
        $cancelCallbacks   = $callbackBase()->where('status', 'cancel')->count();
        $todayCallbacks    = $callbackBase()->whereDate('date', today())->count();
        $thisWeekCallbacks = $callbackBase()->whereBetween('date', [now()->startOfWeek(), now()->endOfWeek()])->count();

        // Question stats
        $totalQuestions  = Question::where('created_by', $createdBy)->count();
        $activeQuestions = Question::where('created_by', $createdBy)->where('enabled', true)->count();

        // Active appointments for slider
        $activeAppointments = Appointment::where('created_by', $createdBy)
            ->where('enabled', true)
            ->withCount('schedules')
            ->latest()
            ->get()
            ->map(fn($a) => [
                'id'               => $a->id,
                'appointment_name' => $a->appointment_name,
                'appointment_type' => $a->appointment_type,
                'schedules_count'  => $a->schedules_count,
                'encrypted_id'     => $a->getEncryptedId(),
                'week_day'         => $a->week_day,
                'duration'         => $a->duration,
            ]);

        // Recent schedules
        $recentSchedules = $scheduleBase()
            ->with('appointment')
            ->latest()
            ->take(8)
            ->get()
            ->map(fn($s) => [
                'id'          => $s->id,
                'unique_id'   => $s->unique_id,
                'name'        => $s->name,
                'date'        => $s->date,
                'start_time'  => $s->start_time,
                'end_time'    => $s->end_time,
                'status'      => $s->status,
                'appointment' => ['appointment_name' => $s->appointment->appointment_name ?? '-'],
            ]);

        // Recent callbacks
        $recentCallbacks = $callbackBase()
            ->with('appointment', 'schedule')
            ->latest()
            ->take(8)
            ->get()
            ->map(fn($c) => [
                'id'          => $c->id,
                'unique_id'   => $c->unique_code,
                'date'        => $c->date,
                'start_time'  => $c->start_time,
                'end_time'    => $c->end_time,
                'status'      => $c->status,
                'appointment' => ['appointment_name' => $c->appointment->appointment_name ?? '-'],
                'schedule'    => ['name' => $c->schedule->name ?? '-'],
            ]);

        return Inertia::render('Appointment/Dashboard/Index', [
            'stats'               => [
                'total_appointments'  => $totalAppointments,
                'active_appointments' => $activeAppointmentsCount,

                'total_schedules'     => $totalSchedules,
                'today_schedules'     => $todaySchedules,
                'this_week_schedules' => $thisWeekSchedules,

                'total_callbacks'     => $totalCallbacks,
                'today_callbacks'     => $todayCallbacks,
                'this_week_callbacks' => $thisWeekCallbacks,

                'total_questions'     => $totalQuestions,
                'active_questions'    => $activeQuestions,
            ],
            'active_appointments' => $activeAppointments,
            'recent_schedules'    => $recentSchedules,
            'recent_callbacks'    => $recentCallbacks,
            'chart_data'          => [
                'schedules' => [
                    'complete' => $completeSchedules,
                    'approved' => $approvedSchedules,
                    'pending'  => $pendingSchedules,
                    'rejected' => $rejectedSchedules,
                    'cancel'   => $cancelSchedules,
                ],
                'callbacks' => [
                    'complete' => $completeCallbacks,
                    'approved' => $approvedCallbacks,
                    'pending'  => $pendingCallbacks,
                    'rejected' => $rejectedCallbacks,
                    'cancel'   => $cancelCallbacks,
                ],
            ],
        ]);
    }

    private function userDashboard()
    {
        $user   = Auth::user();
        $userId = $user->id;

        $assignedSchedules = Schedule::where('created_by', creatorId())
            ->where(function ($q) use ($userId) {
                $q->where('user_id', $userId)
                    ->orWhere('creator_id', $userId);
            })
            ->pluck('id');

        $assignedSchedulesCount = $assignedSchedules->count();
        $approvedSchedules      = Schedule::whereIn('id', $assignedSchedules)->where('status', 'approved')->count();
        $completedSchedules     = Schedule::whereIn('id', $assignedSchedules)->where('status', 'complete')->count();
        $todaySchedules         = Schedule::whereIn('id', $assignedSchedules)->whereDate('date', today())->count();
        $thisWeekSchedules      = Schedule::whereIn('id', $assignedSchedules)->whereBetween('date', [now()->startOfWeek(), now()->endOfWeek()])->count();

        // Callbacks assigned to this user
        $assignedCallbacks = AppointmentCallback::where('created_by', creatorId())
            ->where(function ($q) use ($userId) {
                $q->where('user_id', $userId)
                    ->orWhere('creator_id', $userId);
            })
            ->pluck('id');

        $assignedCallbacksCount = $assignedCallbacks->count();
        $approvedCallbacks      = AppointmentCallback::whereIn('id', $assignedCallbacks)->where('status', 'approved')->count();
        $completedCallbacks     = AppointmentCallback::whereIn('id', $assignedCallbacks)->where('status', 'complete')->count();
        $todayCallbacks         = AppointmentCallback::whereIn('id', $assignedCallbacks)->whereDate('date', today())->count();
        $thisWeekCallbacks      = AppointmentCallback::whereIn('id', $assignedCallbacks)->whereBetween('date', [now()->startOfWeek(), now()->endOfWeek()])->count();

        // Recent schedules — exclude pending & reject
        $recentSchedules = Schedule::whereIn('id', $assignedSchedules)
            ->whereNotIn('status', ['pending', 'reject'])
            ->with('appointment')
            ->latest()
            ->take(8)
            ->get()
            ->map(fn($s) => [
                'id'          => $s->id,
                'unique_id'   => $s->unique_id,
                'name'        => $s->name,
                'date'        => $s->date,
                'start_time'  => $s->start_time,
                'end_time'    => $s->end_time,
                'status'      => $s->status,
                'appointment' => ['appointment_name' => $s->appointment->appointment_name ?? '-'],
            ]);

        // Recent callbacks — exclude pending & reject
        $recentCallbacks = AppointmentCallback::whereIn('id', $assignedCallbacks)
            ->whereNotIn('status', ['pending', 'reject'])
            ->with('appointment', 'schedule')
            ->latest()
            ->take(8)
            ->get()
            ->map(fn($c) => [
                'id'          => $c->id,
                'unique_id'   => $c->unique_code,
                'date'        => $c->date,
                'start_time'  => $c->start_time,
                'end_time'    => $c->end_time,
                'status'      => $c->status,
                'appointment' => ['appointment_name' => $c->appointment->appointment_name ?? '-'],
                'schedule'    => ['name' => $c->schedule->name ?? '-'],
            ])->values();

        return Inertia::render('Appointment/Dashboard/UserDashboard', [
            'stats'            => [
                'assigned_schedules'  => $assignedSchedulesCount,
                'approved_schedules'  => $approvedSchedules,
                'completed_schedules' => $completedSchedules,
                'today_schedules'     => $todaySchedules,
                'this_week_schedules' => $thisWeekSchedules,

                'assigned_callbacks'  => $assignedCallbacksCount,
                'approved_callbacks'  => $approvedCallbacks,
                'completed_callbacks' => $completedCallbacks,
                'today_callbacks'     => $todayCallbacks,
                'this_week_callbacks' => $thisWeekCallbacks,
            ],
            'recent_schedules' => $recentSchedules,
            'recent_callbacks' => $recentCallbacks,
        ]);
    }
}
