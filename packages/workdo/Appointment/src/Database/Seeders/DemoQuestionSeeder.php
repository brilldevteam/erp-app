<?php

namespace Workdo\Appointment\Database\Seeders;

use Workdo\Appointment\Models\Question;
use Illuminate\Database\Seeder;

class DemoQuestionSeeder extends Seeder
{
    public function run($userId): void
    {
        if (!empty($userId)) {
            if (Question::where('created_by', $userId)->exists()) {
                return;
            }

            $questions = [
                [
                    'question_name'     => 'Reason for your visit',
                    'question_type'     => '1',
                    'available_answers' => json_encode(['New Patient Consultation', 'Follow-up Visit', 'Routine Check-up', 'Vaccination', 'Lab Result Review']),
                    'required_answer'   => true,
                    'enabled'           => true
                ],
                [
                    'question_name'     => 'Is this your first visit?',
                    'question_type'     => '0',
                    'available_answers' => json_encode(['Yes', 'No']),
                    'required_answer'   => true,
                    'enabled'           => true
                ],
                [
                    'question_name'     => 'Current symptoms or health concerns',
                    'question_type'     => '2',
                    'available_answers' => json_encode([]),
                    'required_answer'   => false,
                    'enabled'           => true
                ],
                [
                    'question_name'     => 'Do you have any chronic conditions?',
                    'question_type'     => '3',
                    'available_answers' => json_encode(['Diabetes', 'Hypertension', 'Asthma', 'Heart Disease', 'Thyroid Disorder', 'None']),
                    'required_answer'   => false,
                    'enabled'           => true
                ],
                [
                    'question_name'     => 'Do you have health insurance?',
                    'question_type'     => '0',
                    'available_answers' => json_encode(['Yes', 'No', 'Not Sure']),
                    'required_answer'   => true,
                    'enabled'           => false
                ],
                [
                    'question_name'     => 'Preferred appointment time',
                    'question_type'     => '1',
                    'available_answers' => json_encode(['Morning (8am-12pm)', 'Afternoon (12pm-4pm)', 'Evening (4pm-7pm)']),
                    'required_answer'   => true,
                    'enabled'           => true
                ],
                [
                    'question_name'     => 'Known allergies (medications, food, other)',
                    'question_type'     => '2',
                    'available_answers' => json_encode([]),
                    'required_answer'   => false,
                    'enabled'           => true
                ],
                [
                    'question_name'     => 'How would you like to be contacted?',
                    'question_type'     => '3',
                    'available_answers' => json_encode(['Email', 'SMS', 'Phone Call', 'WhatsApp']),
                    'required_answer'   => false,
                    'enabled'           => false
                ],
                [
                    'question_name'     => 'Are you currently taking any medications?',
                    'question_type'     => '0',
                    'available_answers' => json_encode(['Yes', 'No']),
                    'required_answer'   => true,
                    'enabled'           => true
                ],
                [
                    'question_name'     => 'How did you hear about us?',
                    'question_type'     => '1',
                    'available_answers' => json_encode(['Google Search', 'Social Media', 'Friend or Family', 'Doctor Referral', 'Advertisement']),
                    'required_answer'   => false,
                    'enabled'           => true
                ],
                [
                    'question_name'     => 'Emergency contact name and phone number',
                    'question_type'     => '2',
                    'available_answers' => json_encode([]),
                    'required_answer'   => true,
                    'enabled'           => true
                ],
                [
                    'question_name'     => 'Which services are you interested in?',
                    'question_type'     => '3',
                    'available_answers' => json_encode(['General Consultation', 'Lab Tests', 'Vaccination', 'Physiotherapy', 'Specialist Referral']),
                    'required_answer'   => false,
                    'enabled'           => true
                ],
                [
                    'question_name'     => 'Have you been referred by another doctor?',
                    'question_type'     => '0',
                    'available_answers' => json_encode(['Yes', 'No']),
                    'required_answer'   => false,
                    'enabled'           => false
                ],
                [
                    'question_name'     => 'Preferred language for consultation',
                    'question_type'     => '1',
                    'available_answers' => json_encode(['English', 'Spanish', 'French', 'Arabic', 'Hindi', 'Other']),
                    'required_answer'   => false,
                    'enabled'           => true
                ],
                [
                    'question_name'     => 'Previous diagnosis or medical history',
                    'question_type'     => '2',
                    'available_answers' => json_encode([]),
                    'required_answer'   => false,
                    'enabled'           => false
                ],
                [
                    'question_name'     => 'Do you experience any of the following?',
                    'question_type'     => '3',
                    'available_answers' => json_encode(['Fatigue', 'Dizziness', 'Chest Pain', 'Shortness of Breath', 'Nausea', 'None of the above']),
                    'required_answer'   => false,
                    'enabled'           => true
                ],
                [
                    'question_name'     => 'Do you require accessibility assistance?',
                    'question_type'     => '0',
                    'available_answers' => json_encode(['Wheelchair Access', 'Sign Language Interpreter', 'No Assistance Needed']),
                    'required_answer'   => false,
                    'enabled'           => true
                ],
                [
                    'question_name'     => 'Which documents will you bring?',
                    'question_type'     => '3',
                    'available_answers' => json_encode(['Insurance Card', 'Previous Prescriptions', 'Lab Reports', 'ID Proof', 'Referral Letter']),
                    'required_answer'   => false,
                    'enabled'           => false
                ],
                [
                    'question_name'     => 'Additional notes for the doctor',
                    'question_type'     => '2',
                    'available_answers' => json_encode([]),
                    'required_answer'   => false,
                    'enabled'           => true
                ],
            ];

            foreach ($questions as $questionData) {
                Question::create(array_merge($questionData, [
                    'creator_id' => $userId,
                    'created_by' => $userId,
                ]));
            }
        }
    }
}
