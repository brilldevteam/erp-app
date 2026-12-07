<?php

namespace Workdo\Appointment\Database\Seeders;

use Workdo\Appointment\Models\Appointment;
use Workdo\Appointment\Models\Question;
use Illuminate\Database\Seeder;

class DemoAppointmentSeeder extends Seeder
{
    public function run($userId): void
    {
        if (!empty($userId)) {
            if (Appointment::where('created_by', $userId)->exists()) {
                return;
            }

            $activeQuestions = Question::where('created_by', $userId)
                ->where('enabled', true)
                ->orderBy('id')
                ->pluck('id')
                ->toArray();

            if (empty($activeQuestions)) {
                return;
            }

            $q = function (array $offsets) use ($activeQuestions): array {
                $ids = [];
                foreach ($offsets as $offset) {
                    if (isset($activeQuestions[$offset])) {
                        $ids[] = $activeQuestions[$offset];
                    }
                }
                return $ids;
            };

            $appointments = [
                [
                    'appointment_name' => 'General Physician Consultation',
                    'appointment_type' => '0',
                    'week_day'         => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'],
                    'duration'         => 30,
                    'phone_enabled'    => true,
                    'question_ids'     => $q([0, 1, 6, 8, 2, 3, 5, 13]),
                    'enabled'          => true,
                ],
                [
                    'appointment_name' => 'New Patient Intake Screening',
                    'appointment_type' => '1',
                    'week_day'         => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'],
                    'duration'         => 15,
                    'phone_enabled'    => true,
                    'question_ids'     => $q([1, 0, 6, 8, 9, 10, 12, 13]),
                    'enabled'          => true,
                ],
                [
                    'appointment_name' => 'Cardiology Specialist Review',
                    'appointment_type' => '0',
                    'week_day'         => ['tuesday', 'thursday'],
                    'duration'         => 45,
                    'phone_enabled'    => false,
                    'question_ids'     => $q([6, 8, 3, 11, 5, 2, 13]),
                    'enabled'          => false,
                ],
                [
                    'appointment_name' => 'Annual Wellness Check-up',
                    'appointment_type' => '1',
                    'week_day'         => ['tuesday', 'thursday', 'saturday'],
                    'duration'         => 45,
                    'phone_enabled'    => false,
                    'question_ids'     => $q([0, 1, 6, 8, 3, 2, 11, 5, 13]),
                    'enabled'          => true,
                ],
                [
                    'appointment_name' => 'Dermatology Skin Assessment',
                    'appointment_type' => '0',
                    'week_day'         => ['monday', 'wednesday', 'friday'],
                    'duration'         => 30,
                    'phone_enabled'    => false,
                    'question_ids'     => $q([6, 8, 2, 11, 5, 13]),
                    'enabled'          => false,
                ],
                [
                    'appointment_name' => 'Mental Health Consultation',
                    'appointment_type' => '1',
                    'week_day'         => ['wednesday', 'friday'],
                    'duration'         => 60,
                    'phone_enabled'    => false,
                    'question_ids'     => $q([0, 6, 8, 11, 2, 10, 12, 13]),
                    'enabled'          => false,
                ],
                [
                    'appointment_name' => 'Physiotherapy Session',
                    'appointment_type' => '0',
                    'week_day'         => ['monday', 'wednesday', 'friday', 'saturday'],
                    'duration'         => 60,
                    'phone_enabled'    => true,
                    'question_ids'     => $q([0, 6, 8, 9, 2, 12, 13]),
                    'enabled'          => false,
                ],
                [
                    'appointment_name' => 'Vaccination & Immunization',
                    'appointment_type' => '1',
                    'week_day'         => ['monday', 'thursday', 'saturday'],
                    'duration'         => 15,
                    'phone_enabled'    => true,
                    'question_ids'     => $q([1, 0, 6, 8, 3, 5]),
                    'enabled'          => true,
                ],
                [
                    'appointment_name' => 'Orthopedic Follow-up',
                    'appointment_type' => '0',
                    'week_day'         => ['tuesday', 'friday'],
                    'duration'         => 30,
                    'phone_enabled'    => true,
                    'question_ids'     => $q([6, 8, 2, 3, 11, 13]),
                    'enabled'          => false,
                ],
                [
                    'appointment_name' => 'Pediatric Well-Child Visit',
                    'appointment_type' => '1',
                    'week_day'         => ['monday', 'tuesday', 'wednesday', 'thursday'],
                    'duration'         => 30,
                    'phone_enabled'    => true,
                    'question_ids'     => $q([1, 0, 6, 8, 5, 3, 12, 13]),
                    'enabled'          => false,
                ],
                [
                    'appointment_name' => 'Nutritional Counselling',
                    'appointment_type' => '0',
                    'week_day'         => ['wednesday', 'saturday'],
                    'duration'         => 45,
                    'phone_enabled'    => false,
                    'question_ids'     => $q([0, 6, 8, 3, 2, 13]),
                    'enabled'          => false,
                ],
                [
                    'appointment_name' => 'Pre-Surgery Assessment',
                    'appointment_type' => '0',
                    'week_day'         => ['monday', 'thursday'],
                    'duration'         => 60,
                    'phone_enabled'    => true,
                    'question_ids'     => $q([6, 8, 5, 3, 11, 2, 10, 13]),
                    'enabled'          => false,
                ],
            ];

            foreach ($appointments as $apt) {
                Appointment::create([
                    'appointment_name' => $apt['appointment_name'],
                    'appointment_type' => $apt['appointment_type'],
                    'week_day'         => json_encode($apt['week_day']),
                    'duration'         => $apt['duration'],
                    'phone_enabled'    => $apt['phone_enabled'],
                    'question_ids'     => json_encode($apt['question_ids']),
                    'enabled'          => $apt['enabled'],
                    'creator_id'       => $userId,
                    'created_by'       => $userId,
                ]);
            }
        }
    }
}
