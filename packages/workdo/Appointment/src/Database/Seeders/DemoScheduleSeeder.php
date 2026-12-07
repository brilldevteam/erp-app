<?php

namespace Workdo\Appointment\Database\Seeders;

use Workdo\Appointment\Models\Appointment;
use Workdo\Appointment\Models\AppointmentHour;
use Workdo\Appointment\Models\Question;
use Workdo\Appointment\Models\Schedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class DemoScheduleSeeder extends Seeder
{
    public function run($userId): void
    {
        if (!empty($userId)) {
            if (Schedule::where('created_by', $userId)->exists()) {
                return;
            }

            $appointments    = Appointment::where('created_by', $userId)->where('enabled', true)->get();
            $allAppointments = Appointment::where('created_by', $userId)->get();

            if ($appointments->isEmpty()) {
                $appointments = $allAppointments;
            }

            if ($appointments->isEmpty()) {
                return;
            }

            $appointmentHours = AppointmentHour::where('created_by', $userId)
                ->get()
                ->keyBy('day_name');

            $allQuestions = Question::where('created_by', $userId)
                ->get()
                ->keyBy('id');

            $staffUsers = User::emp()->where('created_by', $userId)->select('id', 'name')->get();

            $cancelReasons = [
                'Client requested reschedule due to a conflicting personal commitment.',
                'Appointment cancelled due to unexpected travel plans.',
                'Emergency situation arose requiring immediate attention.',
                'Client unavailable due to work obligations on the scheduled day.',
                'Technical difficulties prevented virtual appointment connection.',
                'Client requested cancellation — will rebook at a later date.',
                'Appointment rejected: slot no longer available after system update.',
                'Rejected due to incomplete pre-appointment information provided.',
            ];

            $clients = [
                ['name' => 'John Anderson', 'email' => 'john.anderson@example.com', 'phone' => '+12135550101'],
                ['name' => 'Sarah Mitchell', 'email' => 'sarah.mitchell@example.com', 'phone' => '+14045550102'],
                ['name' => 'Michael Chen', 'email' => 'michael.chen@example.com', 'phone' => '+22175550103'],
                ['name' => 'Emily Rodriguez', 'email' => 'emily.rodriguez@example.com', 'phone' => '+33145550104'],
                ['name' => 'David Thompson', 'email' => 'david.thompson@example.com', 'phone' => '+44207550105'],
                ['name' => 'Lisa Wang', 'email' => 'lisa.wang@example.com', 'phone' => '+49305550106'],
                ['name' => 'Robert Johnson', 'email' => 'robert.johnson@example.com', 'phone' => '+81335550107'],
                ['name' => 'Amanda Davis', 'email' => 'amanda.davis@example.com', 'phone' => '+86105550108'],
                ['name' => 'James Wilson', 'email' => 'james.wilson@example.com', 'phone' => '+55115550109'],
                ['name' => 'Jennifer Brown', 'email' => 'jennifer.brown@example.com', 'phone' => '+52555550110'],
                ['name' => 'Christopher Lee', 'email' => 'christopher.lee@example.com', 'phone' => '+61295550111'],
                ['name' => 'Michelle Garcia', 'email' => 'michelle.garcia@example.com', 'phone' => '+91805550112'],
                ['name' => 'Kevin Martinez', 'email' => 'kevin.martinez@example.com', 'phone' => '+12125550113'],
                ['name' => 'Rachel Taylor', 'email' => 'rachel.taylor@example.com', 'phone' => '+14155550114'],
                ['name' => 'Daniel White', 'email' => 'daniel.white@example.com', 'phone' => '+22175550115'],
                ['name' => 'Nicole Harris', 'email' => 'nicole.harris@example.com', 'phone' => '+33145550116'],
                ['name' => 'Andrew Clark', 'email' => 'andrew.clark@example.com', 'phone' => '+44207550117'],
                ['name' => 'Stephanie Lewis', 'email' => 'stephanie.lewis@example.com', 'phone' => '+49305550118'],
                ['name' => 'Matthew Walker', 'email' => 'matthew.walker@example.com', 'phone' => '+81335550119'],
                ['name' => 'Laura Hall', 'email' => 'laura.hall@example.com', 'phone' => '+86105550120'],
                ['name' => 'Ryan Allen', 'email' => 'ryan.allen@example.com', 'phone' => '+55115550121'],
                ['name' => 'Kimberly Young', 'email' => 'kimberly.young@example.com', 'phone' => '+52555550122'],
                ['name' => 'Brandon King', 'email' => 'brandon.king@example.com', 'phone' => '+61295550123'],
                ['name' => 'Megan Scott', 'email' => 'megan.scott@example.com', 'phone' => '+91805550124'],
                ['name' => 'Tyler Adams', 'email' => 'tyler.adams@example.com', 'phone' => '+12125550125'],
                ['name' => 'Samantha Baker', 'email' => 'samantha.baker@example.com', 'phone' => '+14155550126'],
                ['name' => 'Jonathan Green', 'email' => 'jonathan.green@example.com', 'phone' => '+22175550127'],
                ['name' => 'Ashley Nelson', 'email' => 'ashley.nelson@example.com', 'phone' => '+33145550128'],
                ['name' => 'Joshua Carter', 'email' => 'joshua.carter@example.com', 'phone' => '+44207550129'],
                ['name' => 'Brittany Mitchell', 'email' => 'brittany.mitchell@example.com', 'phone' => '+49305550130'],
            ];

            $buckets = [
                // ── Past (history) ────────────────────────────────────────────
                ['-6 months', 'complete', 4],
                ['-5 months +8 days', 'complete', 3],
                ['-5 months +20 days', 'reject', 2],
                ['-4 months +5 days', 'complete', 4],
                ['-4 months +18 days', 'cancel', 2],
                ['-3 months +3 days', 'complete', 3],
                ['-3 months +15 days', 'complete', 4],
                ['-3 months +25 days', 'reject', 2],
                ['-2 months +7 days', 'complete', 3],
                ['-2 months +20 days', 'cancel', 2],
                ['-1 month +5 days', 'complete', 4],
                ['-1 month +18 days', 'complete', 3],
                ['-20 days', 'reject', 2],
                ['-10 days', 'complete', 3],
                ['-3 days', 'complete', 2],
                // ── Current month ─────────────────────────────────────────────
                ['+2 days', 'pending', 3],
                ['+5 days', 'approved', 3],
                ['+8 days', 'pending', 2],
                ['+12 days', 'approved', 3],
                ['+15 days', 'pending', 2],
                ['+18 days', 'approved', 2],
                ['+22 days', 'pending', 3],
                ['+25 days', 'approved', 2],
                // ── Month +1 ──────────────────────────────────────────────────
                ['+1 month', 'pending', 3],
                ['+1 month +5 days', 'pending', 4],
                ['+1 month +10 days', 'approved', 2],
                ['+1 month +15 days', 'pending', 3],
                ['+1 month +20 days', 'pending', 4],
                ['+1 month +25 days', 'approved', 2],
                // ── Month +2 ──────────────────────────────────────────────────
                ['+2 months', 'pending', 3],
                ['+2 months +5 days', 'pending', 3],
                ['+2 months +12 days', 'pending', 4],
                ['+2 months +20 days', 'pending', 2],
                ['+2 months +25 days', 'pending', 3],
                // ── Month +3 ──────────────────────────────────────────────────
                ['+3 months', 'pending', 3],
                ['+3 months +8 days', 'pending', 4],
                ['+3 months +15 days', 'pending', 3],
                ['+3 months +22 days', 'pending', 2],
                // ── Month +4 ──────────────────────────────────────────────────
                ['+4 months +5 days', 'pending', 3],
                ['+4 months +15 days', 'pending', 4],
                ['+4 months +25 days', 'pending', 2],
                // ── Month +5 ──────────────────────────────────────────────────
                ['+5 months +5 days', 'pending', 3],
                ['+5 months +18 days', 'pending', 3],
                // ── Month +6 ──────────────────────────────────────────────────
                ['+6 months', 'pending', 2],
                ['+6 months +10 days', 'pending', 3],
            ];

            $usedSlots = [];

            $clientIdx = 0;

            foreach ($buckets as [$offset, $status, $count]) {
                $baseDate = $this->resolveDate($offset);
                $apptPool = $appointments->shuffle()->take(min($count, $appointments->count()));

                foreach ($apptPool as $appointment) {
                    $client = $clients[$clientIdx % count($clients)];
                    $clientIdx++;

                    $weekDays = is_array($appointment->week_day)
                        ? $appointment->week_day
                        : (json_decode($appointment->week_day, true) ?? []);

                    $validDate = null;
                    for ($i = 0; $i < 14; $i++) {
                        $candidate = $baseDate->copy()->addDays($i);
                        $dayKey    = strtolower($candidate->format('l'));

                        if (!in_array($dayKey, $weekDays)) {
                            continue;
                        }

                        $bh = $appointmentHours->get($dayKey);
                        if (!$bh || $bh->day_off) {
                            continue;
                        }

                        $validDate = $candidate;
                        break;
                    }

                    if (!$validDate) {
                        continue;
                    }

                    $dayKey   = strtolower($validDate->format('l'));
                    $bh       = $appointmentHours->get($dayKey);
                    $duration = max(15, (int) ($appointment->duration ?? 30));

                    $dayStart = Carbon::parse($bh->start_time);
                    $dayEnd   = Carbon::parse($bh->end_time);

                    // Build all slots for this day
                    $slots  = [];
                    $cursor = $dayStart->copy();
                    while ($cursor->copy()->addMinutes($duration)->lte($dayEnd)) {
                        $slots[] = $cursor->copy();
                        $cursor->addMinutes($duration);
                    }

                    if (empty($slots)) {
                        continue;
                    }

                    // Shuffle slots and pick the first one not already used
                    // by this appointment on this date — same logic as getBookedSlots()
                    shuffle($slots);
                    $startTime = null;
                    foreach ($slots as $slot) {
                        $slotKey = $validDate->format('Y-m-d') . ' ' . $slot->format('H:i');
                        if (!isset($usedSlots[$appointment->id][$slotKey])) {
                            $startTime                             = $slot;
                            $usedSlots[$appointment->id][$slotKey] = true;
                            break;
                        }
                    }

                    if (!$startTime) {
                        continue; // all slots taken for this appointment on this date
                    }

                    $endTime = $startTime->copy()->addMinutes($duration);

                    $questionAnswers = $this->buildAnswers($appointment, $allQuestions);

                    $scheduleUserId = in_array($status, ['approved', 'complete'])
                        ? ($staffUsers->isNotEmpty() ? $staffUsers->random()->id : null)
                        : null;

                    $cancelDesc = $status === 'cancel'
                        ? $cancelReasons[array_rand($cancelReasons)]
                        : null;

                    $phone = $appointment->phone_enabled
                        ? $client['phone']
                        : null;

                    Schedule::create([
                        'unique_id'          => 'SCH-' . strtoupper(uniqid()),
                        'user_id'            => $scheduleUserId,
                        'name'               => $client['name'],
                        'email'              => $client['email'],
                        'phone'              => $phone,
                        'date'               => $validDate->format('Y-m-d'),
                        'start_time'         => $startTime->format('H:i:s'),
                        'end_time'           => $endTime->format('H:i:s'),
                        'appointment_id'     => $appointment->id,
                        'questions'          => json_encode($questionAnswers),
                        'cancel_description' => $cancelDesc,
                        'status'             => $status,
                        'creator_id'         => $userId,
                        'created_by'         => $userId,
                    ]);
                }
            }
        }
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function resolveDate(string $offset): Carbon
    {
        $base = Carbon::now();
        preg_match_all('/([+-]\d+)\s*(month|months|day|days)/', $offset, $matches, PREG_SET_ORDER);
        foreach ($matches as $m) {
            $value = (int) $m[1];
            $unit  = str_contains($m[2], 'month') ? 'months' : 'days';
            $base  = $value > 0 ? $base->add($unit, $value) : $base->sub($unit, abs($value));
        }
        return $base;
    }

    private function buildAnswers(object $appointment, $allQuestions): array
    {
        $ids = is_array($appointment->question_ids)
            ? $appointment->question_ids
            : (json_decode($appointment->question_ids, true) ?? []);

        $answers  = [];
        $textPool = [
            'No specific concerns at this time.',
            'Mild discomfort for the past few days.',
            'Occasional headaches, nothing severe.',
            'Feeling generally well, routine check.',
            'Some fatigue and low energy recently.',
        ];

        foreach ($ids as $id) {
            $question = $allQuestions->get($id);
            if (!$question || !$question->enabled) {
                continue;
            }

            $options = json_decode($question->available_answers, true) ?? [];

            switch ($question->question_type) {
                case '0': // Radio — pick one option
                case '1': // Dropdown — pick one option
                    if (!empty($options)) {
                        $answers[$question->question_name] = $options[array_rand($options)];
                    }
                    break;

                case '2': // Text — free text answer
                    $answers[$question->question_name] = $textPool[array_rand($textPool)];
                    break;

                case '3': // Checkbox — pick 1–3 options
                    if (!empty($options)) {
                        $shuffled = $options;
                        shuffle($shuffled);
                        $picked                            = array_slice($shuffled, 0, rand(1, min(3, count($shuffled))));
                        $answers[$question->question_name] = implode(', ', $picked);
                    }
                    break;
            }
        }

        return $answers;
    }
}
