<?php

namespace Workdo\Appointment\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

use App\Models\EmailTemplate;
use App\Models\User;
use Workdo\Appointment\Models\Appointment;
use Workdo\Appointment\Models\AppointmentCallback;
use Workdo\Appointment\Models\AppointmentHour;
use Workdo\Appointment\Models\AppointmentSetting;
use Workdo\Appointment\Models\Question;
use Workdo\Appointment\Models\Schedule;

use Workdo\Appointment\Events\CreateAppointmentCallback;
use Workdo\Appointment\Events\CreateSchedule;

use Workdo\Appointment\Http\Requests\StoreScheduleRequest;
use Workdo\Appointment\Http\Requests\SearchAppointmentRequest;
use Workdo\Appointment\Http\Requests\StoreCallbackRequest;
use Workdo\Appointment\Http\Requests\CancelScheduleRequest;

class PublicController extends Controller
{
    /** Bookings in these statuses no longer hold their time slot ('cancel' is what a customer cancel saves). */
    private const FREE_SLOT_STATUSES = ['cancel', 'cancelled', 'reject'];

    /** A booking or callback of this appointment already overlaps the wanted time. */
    private function slotTaken(int $appointmentId, string $date, string $start, string $end): bool
    {
        foreach ([Schedule::class, AppointmentCallback::class] as $model) {
            $taken = $model::where('appointment_id', $appointmentId)
                ->whereDate('date', $date)
                ->whereNotIn('status', self::FREE_SLOT_STATUSES)
                ->where('start_time', '<', $end)
                ->where('end_time', '>', $start)
                ->exists();
            if ($taken) {
                return true;
            }
        }

        return false;
    }

    private function getUserIdFromRequest(Request $request): int
    {
        $userSlug = $request->route('userSlug');
        if ($userSlug) {
            try {
                $user = User::where('slug', $userSlug)->first();
                if ($user) {
                    return $user->id;
                }
            } catch (\Exception $e) {
                \Log::error('Database error in Appointment PublicController: ' . $e->getMessage());
                abort(500, 'Database error');
            }
        }

        abort(404, __('Appointment page not found'));
    }

    public function book(Request $request, $userSlug, $encryptedId)
    {
        $userId = $this->getUserIdFromRequest($request);

        $appointment = Appointment::findByEncryptedId($encryptedId);

        if (!$appointment || $appointment->created_by != $userId) {
            return Inertia::render('Appointment/Frontend/NotFound', [
                'title'            => __('Appointment Not Found'),
                'message'          => __('The appointment you are looking for could not be found or may have been removed.'),
                'showSearchButton' => true,
            ]);
        }

        if (!$appointment->enabled) {
            return Inertia::render('Appointment/Frontend/NotFound', [
                'title'            => __('Appointment Not Available'),
                'message'          => __('This appointment is currently not available for booking.'),
                'showSearchButton' => true,
            ]);
        }

        $questionIds = is_string($appointment->question_ids)
            ? json_decode($appointment->question_ids, true) ?? []
            : (is_array($appointment->question_ids) ? $appointment->question_ids : []);

        $questions = Question::whereIn('id', $questionIds)
            ->where('created_by', $userId)
            ->where('enabled', true)
            ->get(['id', 'question_name', 'question_type', 'available_answers', 'required_answer'])
            ->sortBy(fn($q) => array_search($q->id, $questionIds))
            ->values();

        $appointmentHours = AppointmentHour::where('created_by', $userId)
            ->get(['day_name', 'start_time', 'end_time', 'day_off']);

        $weekDays = is_string($appointment->week_day)
            ? json_decode($appointment->week_day, true) ?? []
            : (is_array($appointment->week_day) ? $appointment->week_day : []);

        return Inertia::render('Appointment/Frontend/Book', [
            'appointment'      => [
                'id'               => $appointment->id,
                'appointment_name' => $appointment->appointment_name,
                'appointment_type' => $appointment->appointment_type,
                'duration'         => $appointment->duration,
                'week_day'         => $weekDays,
                'phone_enable'     => $appointment->phone_enabled,
            ],
            'questions'        => $questions,
            'appointmentHours' => $appointmentHours,
            'encryptedId'      => $encryptedId,
        ]);
    }

    public function store(StoreScheduleRequest $request, $userSlug, $encryptedId)
    {
        $userId      = $this->getUserIdFromRequest($request);
        $appointment = Appointment::findByEncryptedId($encryptedId);

        if (!$appointment || $appointment->created_by != $userId) {
            abort(404, __('Appointment not found.'));
        }

        if (!$appointment->enabled) {
            return back()->withErrors(['start_time' => __('This appointment is currently not available for booking.')]);
        }

        try {
            $validated = $request->validated();

            $questionsWithNames = [];
            if (!empty($validated['questions'])) {
                foreach ($validated['questions'] as $questionId => $answer) {
                    $question = Question::where('created_by', $userId)->find($questionId);

                    $questionsWithNames[$question ? $question->question_name : 'Question ID: ' . $questionId] = $answer;
                }
            }

            $date      = date('Y-m-d', strtotime($validated['date']));
            $startTime = date('H:i:s', strtotime($validated['start_time']));
            $endTime   = date('H:i:s', strtotime($validated['end_time']));

            // The appointment row is locked so two people booking at the same moment cannot both get the slot.
            $schedule = DB::transaction(function () use ($appointment, $validated, $questionsWithNames, $date, $startTime, $endTime) {
                Appointment::whereKey($appointment->id)->lockForUpdate()->first();

                if ($this->slotTaken($appointment->id, $date, $startTime, $endTime)) {
                    return null;
                }

                $schedule                 = new Schedule();
                $schedule->unique_id      = 'SCH-' . strtoupper(Str::random(13));
                $schedule->name           = $validated['name'];
                $schedule->email          = $validated['email'];
                $schedule->phone          = $validated['phone'] ?? null;
                $schedule->date           = $date;
                $schedule->start_time     = $startTime;
                $schedule->end_time       = $endTime;
                $schedule->appointment_id = $appointment->id;
                $schedule->questions      = json_encode($questionsWithNames);
                $schedule->status         = 'pending';
                $schedule->creator_id     = $appointment->creator_id ?? null;
                $schedule->created_by     = $appointment->created_by ?? null;
                $schedule->save();

                return $schedule;
            });

            if (!$schedule) {
                return back()->withErrors(['start_time' => __('This time slot has just been booked. Please choose another time.')]);
            }

            $emailSent = false;
            if (company_setting('Appointment Booked', $appointment->created_by) == 'on') {
                $emailData = [
                    'appointment_name'       => $appointment->appointment_name,
                    'appointment_user_name'  => $schedule->name,
                    'appointment_user_email' => $schedule->email,
                    'appointment_date'       => Carbon::parse($schedule->date)->format('d-m-Y'),
                    'appointment_time'       => Carbon::parse($schedule->start_time)->format('g:i A') . ' - ' . Carbon::parse($schedule->end_time)->format('g:i A'),
                    'appointment_number'     => $schedule->unique_id,
                ];

                $result    = EmailTemplate::sendEmailTemplate('Appointment Booked', [$schedule->email], $emailData, $appointment->created_by);
                $emailSent = $result !== false;
            }

            CreateSchedule::dispatch($request, $schedule);

            $successMessage = $emailSent
                ? __('The appointment has been booked successfully! You will receive a confirmation email shortly.')
                : __('The appointment has been booked successfully!');

            return redirect()->route('appointment.public.success', [$userSlug, $schedule->unique_id])->with('success', $successMessage);
        } catch (\Exception $e) {
            report($e);
            return redirect()->back()->with('error', __('Failed to book appointment. Please try again.'));
        }
    }

    public function success(Request $request, $userSlug, $uniqueId)
    {
        $userId = $this->getUserIdFromRequest($request);

        $schedule = Schedule::where('unique_id', $uniqueId)
            ->where('created_by', $userId)
            ->with('appointment')
            ->first();

        if (!$schedule || !$schedule->appointment) {
            return Inertia::render('Appointment/Frontend/NotFound', [
                'title'            => __('Appointment Not Found'),
                'message'          => __('The appointment confirmation you are looking for could not be found.'),
                'showSearchButton' => true,
            ]);
        }

        return Inertia::render('Appointment/Frontend/Success', [
            'schedule' => [
                'id'          => $schedule->id,
                'unique_id'   => $schedule->unique_id,
                'name'        => $schedule->name,
                'email'       => $schedule->email,
                'phone'       => $schedule->phone,
                'date'        => $schedule->date,
                'start_time'  => $schedule->start_time,
                'end_time'    => $schedule->end_time,
                'appointment' => [
                    'appointment_name' => $schedule->appointment->appointment_name,
                    'encrypted_id'     => $schedule->appointment->getEncryptedId(),
                ],
            ],
        ]);
    }

    public function search(Request $request, $userSlug)
    {
        $this->getUserIdFromRequest($request);

        return Inertia::render('Appointment/Frontend/Search');
    }

    public function searchAppointment(SearchAppointmentRequest $request, $userSlug)
    {
        $userId = $this->getUserIdFromRequest($request);

        $validated = $request->validated();

        $schedule = Schedule::with('appointment')
            ->where('unique_id', $validated['appointment_number'])
            ->where('email', $validated['email'])
            ->where('created_by', $userId)
            ->first();

        if (!$schedule) {
            return back()->withErrors([
                'appointment_number' => __('Invalid appointment number and email combination. Please check your details and try again.'),
            ]);
        }

        return redirect()->route('appointment.public.details', [$userSlug, $schedule->unique_id]);
    }

    public function details(Request $request, $userSlug, $uniqueId)
    {
        $userId = $this->getUserIdFromRequest($request);

        $schedule = Schedule::where('unique_id', $uniqueId)
            ->where('created_by', $userId)
            ->with('appointment')
            ->first();

        if (!$schedule || !$schedule->appointment) {
            return Inertia::render('Appointment/Frontend/NotFound', [
                'title'            => __('Appointment Not Found'),
                'message'          => __('The appointment details you are looking for could not be found.'),
                'showSearchButton' => true,
            ]);
        }

        $appointmentHours = AppointmentHour::where('created_by', $userId)
            ->get(['day_name', 'start_time', 'end_time', 'day_off']);

        $callbacks = $schedule->callbacks()->latest()->get()->map(fn($c) => [
            'id'                 => $c->id,
            'date'               => $c->date,
            'start_time'         => $c->start_time,
            'end_time'           => $c->end_time,
            'reason'             => $c->reason,
            'status'             => $c->status,
            'cancel_description' => $c->cancel_description,
        ])->values();

        $appointment = $schedule->appointment;

        $weekDays = is_string($appointment->week_day)
            ? json_decode($appointment->week_day, true) ?? []
            : (is_array($appointment->week_day) ? $appointment->week_day : []);

        return Inertia::render('Appointment/Frontend/SearchResults', [
            'schedule'         => [
                'id'                 => $schedule->id,
                'unique_id'          => $schedule->unique_id,
                'name'               => $schedule->name,
                'email'              => $schedule->email,
                'phone'              => $schedule->phone,
                'date'               => $schedule->date,
                'start_time'         => $schedule->start_time,
                'end_time'           => $schedule->end_time,
                'status'             => $schedule->status,
                'cancel_description' => $schedule->cancel_description,
                'questions'          => $schedule->questions ? json_decode($schedule->questions, true) : [],
                'appointment'        => [
                    'id'               => $appointment->id,
                    'appointment_name' => $appointment->appointment_name,
                    'appointment_type' => $appointment->appointment_type,
                    'duration'         => $appointment->duration,
                    'week_day'         => $weekDays,
                    'encrypted_id'     => $appointment->getEncryptedId(),
                    'enabled'          => $appointment->enabled,
                ],
            ],
            'callbacks'        => $callbacks,
            'appointmentHours' => $appointmentHours,
        ]);
    }

    public function callback(StoreCallbackRequest $request, $userSlug, $uniqueId)
    {
        $userId = $this->getUserIdFromRequest($request);

        $schedule = Schedule::where('unique_id', $uniqueId)
            ->where('created_by', $userId)
            ->with('appointment')
            ->first();

        if (!$schedule) {
            return back()->with('error', __('Appointment not found. Cannot create callback.'));
        }

        if (!$schedule->appointment || !$schedule->appointment->enabled) {
            return back()->with('error', __('This appointment is no longer available for callback requests.'));
        }

        // Same rule as the page: after a completed booking, one open callback at a time.
        if ($schedule->status !== 'complete' || $schedule->callbacks()->whereIn('status', ['pending', 'approved'])->exists()) {
            return back()->with('error', __('This appointment is no longer available for callback requests.'));
        }

        try {
            $validated = $request->validated();

            if ($this->slotTaken($schedule->appointment_id, date('Y-m-d', strtotime($validated['date'])), date('H:i:s', strtotime($validated['start_time'])), date('H:i:s', strtotime($validated['end_time'])))) {
                return back()->withErrors(['start_time' => __('This time slot has just been booked. Please choose another time.')]);
            }

            $callback                 = new AppointmentCallback();
            $callback->schedule_id    = $schedule->id;
            $callback->unique_code    = $schedule->unique_id;
            $callback->appointment_id = $schedule->appointment_id;
            $callback->reason         = $validated['reason'];
            $callback->date           = $validated['date'];
            $callback->start_time     = $validated['start_time'];
            $callback->end_time       = $validated['end_time'];
            $callback->status         = 'pending';
            $callback->creator_id     = $schedule->creator_id;
            $callback->created_by     = $schedule->created_by;
            $callback->save();

            if (company_setting('Appointment Callback', $schedule->created_by) == 'on') {
                $emailData = [
                    'appointment_name'       => $schedule->appointment->appointment_name ?? 'Appointment',
                    'appointment_user_name'  => $schedule->name,
                    'appointment_user_email' => $schedule->email,
                    'callback_date'          => Carbon::parse($callback->date)->format('d-m-Y'),
                    'callback_time'          => Carbon::parse($callback->start_time)->format('g:i A') . ' - ' . Carbon::parse($callback->end_time)->format('g:i A'),
                    'callback_reason'        => $callback->reason,
                ];

                EmailTemplate::sendEmailTemplate('Appointment Callback', [$schedule->email], $emailData, $schedule->created_by);
            }

            CreateAppointmentCallback::dispatch($request, $callback);

            return redirect()->route('appointment.public.details', [$userSlug, $schedule->unique_id])->with('success', __('Your callback request has been submitted successfully.'));
        } catch (\Exception $e) {
            report($e);
            return redirect()->back()->with('error', __('Failed to create callback appointment. Please try again.'));
        }
    }

    public function cancelCallback(CancelScheduleRequest $request, $userSlug, $uniqueId, $callbackId)
    {
        $userId = $this->getUserIdFromRequest($request);

        // The booking number is required too: a callback ID alone can be guessed.
        $callback = AppointmentCallback::where('id', $callbackId)
            ->where('unique_code', $uniqueId)
            ->where('created_by', $userId)
            ->whereIn('status', ['pending', 'approved'])
            ->with(['schedule', 'appointment'])
            ->first();

        if (!$callback) {
            return back()->with('error', __('Callback appointment not found or cannot be cancelled.'));
        }

        $callback->update([
            'status'             => 'cancel',
            'cancel_description' => $request->validated()['reason'],
        ]);

        if (company_setting('Appointment Callback Status Update', $callback->created_by) == 'on') {
            $emailData = [
                'appointment_name'       => $callback->appointment->appointment_name ?? 'Appointment',
                'appointment_user_name'  => $callback->schedule?->name,
                'appointment_user_email' => $callback->schedule?->email,
                'callback_date'          => Carbon::parse($callback->date)->format('d-m-Y'),
                'callback_time'          => Carbon::parse($callback->start_time)->format('g:i A') . ' - ' . Carbon::parse($callback->end_time)->format('g:i A'),
                'callback_reason'        => $callback->reason,
                'callback_status'        => 'Cancelled',
            ];
            EmailTemplate::sendEmailTemplate('Appointment Callback Status Update', [$callback->schedule?->email], $emailData, $callback->created_by);
        }

        return back()->with('success', __('The callback appointment has been cancelled successfully.'));
    }

    public function cancel(CancelScheduleRequest $request, $userSlug, $uniqueId)
    {
        $userId = $this->getUserIdFromRequest($request);

        $schedule = Schedule::where('unique_id', $uniqueId)
            ->where('created_by', $userId)
            ->whereIn('status', ['pending', 'approved'])
            ->with('appointment')
            ->first();

        if (!$schedule) {
            return back()->with('error', __('Appointment not found or cannot be cancelled.'));
        }

        try {
            $validated = $request->validated();

            $schedule->update([
                'status'             => 'cancel',
                'cancel_description' => $validated['reason'],
            ]);

            if (company_setting('Appointment Status Update', $schedule->created_by) == 'on') {
                $emailData = [
                    'appointment_name'       => $schedule->appointment->appointment_name ?? 'Appointment',
                    'appointment_user_name'  => $schedule->name,
                    'appointment_user_email' => $schedule->email,
                    'appointment_date'       => Carbon::parse($schedule->date)->format('d-m-Y'),
                    'appointment_time'       => Carbon::parse($schedule->start_time)->format('g:i A') . ' - ' . Carbon::parse($schedule->end_time)->format('g:i A'),
                    'appointment_number'     => $schedule->unique_id,
                    'appointment_status'     => 'Cancelled',
                ];
                EmailTemplate::sendEmailTemplate('Appointment Status Update', [$schedule->email], $emailData, $schedule->created_by);
            }

            return back()->with('success', __('The appointment has been cancelled successfully.'));
        } catch (\Exception $e) {
            report($e);
            return back()->with('error', __('Failed to cancel appointment. Please try again.'));
        }
    }

    public function faq(Request $request, $userSlug)
    {
        $userId      = $this->getUserIdFromRequest($request);
        $faqSettings = AppointmentSetting::get('faq_settings', $userId);

        return Inertia::render('Appointment/Frontend/FAQ', [
            'faqSettings' => $faqSettings ? json_decode($faqSettings, true) : null,
        ]);
    }

    public function privacyPolicy(Request $request, $userSlug)
    {
        $userId          = $this->getUserIdFromRequest($request);
        $privacySettings = AppointmentSetting::get('privacy_policy', $userId);
        $decoded         = $privacySettings ? json_decode($privacySettings, true) : null;

        return Inertia::render('Appointment/Frontend/PrivacyPolicy', [
            'privacySettings' => [
                'content' => $decoded['content'] ?? null,
            ],
        ]);
    }

    public function termsConditions(Request $request, $userSlug)
    {
        $userId        = $this->getUserIdFromRequest($request);
        $termsSettings = AppointmentSetting::get('terms_conditions', $userId);
        $decoded       = $termsSettings ? json_decode($termsSettings, true) : null;

        return Inertia::render('Appointment/Frontend/TermsConditions', [
            'termsSettings' => [
                'content' => $decoded['content'] ?? null,
            ],
        ]);
    }

    public function getBookedSlots(Request $request, $userSlug, $encryptedId, $date)
    {
        $userId      = $this->getUserIdFromRequest($request);
        $appointment = Appointment::findByEncryptedId($encryptedId);

        if (!$appointment || $appointment->created_by != $userId) {
            return response()->json(['error' => 'Appointment not found'], 404);
        }

        if (validator(['date' => $date], ['date' => 'date_format:Y-m-d'])->fails()) {
            return response()->json(['bookedSlots' => []]);
        }

        $scheduleSlots = Schedule::where('appointment_id', $appointment->id)
            ->where('date', $date)
            ->whereNotIn('status', self::FREE_SLOT_STATUSES)
            ->get(['start_time', 'end_time'])
            ->map(fn($s) => date('H:i', strtotime($s->start_time)) . '-' . date('H:i', strtotime($s->end_time)));

        $callbackSlots = AppointmentCallback::where('appointment_id', $appointment->id)
            ->where('date', $date)
            ->whereNotIn('status', self::FREE_SLOT_STATUSES)
            ->get(['start_time', 'end_time'])
            ->map(fn($c) => date('H:i', strtotime($c->start_time)) . '-' . date('H:i', strtotime($c->end_time)));

        $bookedSlots = $scheduleSlots->concat($callbackSlots)->unique()->values()->toArray();

        return response()->json(['bookedSlots' => $bookedSlots]);
    }
}
