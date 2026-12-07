<?php

namespace Workdo\Appointment\Database\Seeders;

use Workdo\Appointment\Models\AppointmentCallback;
use Workdo\Appointment\Models\AppointmentHour;
use Workdo\Appointment\Models\Schedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class DemoAppointmentCallbackSeeder extends Seeder
{
    public function run($userId): void
    {
        if (!empty($userId)) {
            if (AppointmentCallback::where('created_by', $userId)->exists()) {
                return;
            }

            $eligibleSchedules = Schedule::where('created_by', $userId)
                ->where('status', 'complete')
                ->orderBy('date')
                ->get();

            if ($eligibleSchedules->isEmpty()) {
                return;
            }

            $appointmentHours = AppointmentHour::where('created_by', $userId)
                ->get()
                ->keyBy('day_name');

            $staffUsers = User::emp()
                ->where('created_by', $userId)
                ->select('id', 'name')
                ->get();

            $callbackReasons = [
                'Need a follow-up to discuss test results and next steps in treatment.',
                'Client requested a second session to review the prescribed medication plan.',
                'Additional consultation needed to clarify post-appointment care instructions.',
                'Follow-up required to discuss specialist referral and further diagnostics.',
                'Client wants to review progress since last appointment and adjust treatment.',
                'Second session requested to address new symptoms that appeared after visit.',
                'Follow-up to discuss lab results and update the ongoing treatment plan.',
                'Client requested callback to ask questions about prescribed therapy routine.',
                'Additional session needed to complete the full assessment started earlier.',
                'Follow-up consultation to monitor recovery progress and adjust medication.',
                'Client needs clarification on dietary and lifestyle recommendations given.',
                'Callback requested to discuss insurance coverage for recommended procedures.',
            ];

            $cancelReasons = [
                'Client cancelled callback — personal emergency came up unexpectedly.',
                'Callback cancelled due to scheduling conflict on the requested date.',
                'Client no longer requires follow-up, condition has improved significantly.',
                'Cancelled due to transportation issues on the day of the callback.',
                'Client requested cancellation — will reschedule at a more convenient time.',
            ];

            $usedSlots = [];

            foreach ($eligibleSchedules as $schedule) {
                $scheduleDate = Carbon::parse($schedule->date);

                $callbackDefs = [['daysAfter' => rand(3, 10)]];

                if (rand(1, 100) <= 35) {
                    $callbackDefs[] = ['daysAfter' => rand(12, 25)];
                }

                foreach ($callbackDefs as $def) {
                    $callbackDate = $scheduleDate->copy()->addDays($def['daysAfter']);

                    $status = $this->resolveStatus($callbackDate);

                    $validDate = null;
                    for ($i = 0; $i < 14; $i++) {
                        $candidate = $callbackDate->copy()->addDays($i);
                        $dayKey    = strtolower($candidate->format('l'));
                        $bh        = $appointmentHours->get($dayKey);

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
                    $duration = max(15, (int) ($schedule->appointment?->duration ?? 30));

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

                    // Shuffle and pick first slot not already used by this
                    // appointment on this date — mirrors getBookedSlots() scope
                    shuffle($slots);
                    $startTime = null;
                    foreach ($slots as $slot) {
                        $slotKey = $validDate->format('Y-m-d') . ' ' . $slot->format('H:i');
                        if (!isset($usedSlots[$schedule->appointment_id][$slotKey])) {
                            $startTime                                      = $slot;
                            $usedSlots[$schedule->appointment_id][$slotKey] = true;
                            break;
                        }
                    }

                    if (!$startTime) {
                        continue; // all slots taken for this appointment on this date
                    }

                    $endTime = $startTime->copy()->addMinutes($duration);

                    $cbUserId = in_array($status, ['approved', 'complete'])
                        ? ($staffUsers->isNotEmpty() ? $staffUsers->random()->id : null)
                        : null;

                    $cancelDesc = $status === 'cancel'
                        ? $cancelReasons[array_rand($cancelReasons)]
                        : null;

                    AppointmentCallback::create([
                        'schedule_id'        => $schedule->id,
                        'unique_code'        => $schedule->unique_id,
                        'user_id'            => $cbUserId,
                        'appointment_id'     => $schedule->appointment_id,
                        'reason'             => $callbackReasons[array_rand($callbackReasons)],
                        'date'               => $validDate->format('Y-m-d'),
                        'start_time'         => $startTime->format('H:i:s'),
                        'end_time'           => $endTime->format('H:i:s'),
                        'status'             => $status,
                        'cancel_description' => $cancelDesc,
                        'creator_id'         => $userId,
                        'created_by'         => $userId,
                    ]);
                }
            }
        }
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function resolveStatus(Carbon $callbackDate): string
    {
        $now = Carbon::now();

        if ($callbackDate->lt($now)) {
            $pool = ['complete', 'complete', 'complete', 'reject', 'cancel'];
            return $pool[array_rand($pool)];
        }

        if ($callbackDate->lte($now->copy()->addDays(7))) {
            $pool = ['approved', 'approved', 'pending'];
            return $pool[array_rand($pool)];
        }

        return 'pending';
    }
}
