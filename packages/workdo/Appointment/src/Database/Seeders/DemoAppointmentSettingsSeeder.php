<?php

namespace Workdo\Appointment\Database\Seeders;

use Workdo\Appointment\Models\AppointmentSetting;
use Illuminate\Database\Seeder;

class DemoAppointmentSettingsSeeder extends Seeder
{
    public function run($userId): void
    {
        if (!empty($userId)) {
            if (AppointmentSetting::where('created_by', $userId)->exists()) {
                return;
            }

            $settings = [
                // ── Brand settings ────────────────────────────────────────────
                'title_text'       => 'MediBook',
                'footer_text'      => '© ' . date('Y') . ' MediBook. All rights reserved.',

                // ── FAQ settings ──────────────────────────────────────────────
                'faq_settings'     => json_encode([
                    'faq_title'       => 'Frequently Asked Questions',
                    'faq_description' => 'Find answers to common questions about booking and managing your appointments.',
                    'faq_questions'   => [
                        [
                            'title'       => 'How do I book an appointment?',
                            'description' => 'Select your preferred appointment type, choose an available date and time slot, fill in your personal details and any required questions, then submit the form. You will receive a confirmation with your unique appointment number.',
                        ],
                        [
                            'title'       => 'Can I reschedule my appointment?',
                            'description' => 'Yes. Use the appointment search page with your appointment number and email to locate your booking, then request a callback for a new time. Rescheduling is subject to slot availability.',
                        ],
                        [
                            'title'       => 'How do I cancel my appointment?',
                            'description' => 'You can cancel a pending or approved appointment from the appointment details page up to the scheduled time. Cancellations made less than 2 hours before may not be processed.',
                        ],
                        [
                            'title'       => 'Will I receive a reminder?',
                            'description' => 'Yes. A confirmation email is sent immediately after booking. Reminder emails are sent 24 hours and 1 hour before your scheduled appointment time.',
                        ],
                        [
                            'title'       => 'What is a callback request?',
                            'description' => 'A callback lets you request a follow-up appointment after a completed or approved session. Submit a callback from your appointment details page with your preferred date and time.',
                        ],
                        [
                            'title'       => 'How long will my appointment last?',
                            'description' => 'Duration depends on the appointment type selected. The estimated duration is shown on the booking page and in your confirmation email.',
                        ],
                        [
                            'title'       => 'Is my personal information secure?',
                            'description' => 'Yes. All personal data is encrypted and stored securely. We never share your information with third parties without your explicit consent.',
                        ],
                        [
                            'title'       => 'What should I bring to my appointment?',
                            'description' => 'Please bring a valid photo ID, your insurance card if applicable, any previous medical reports or prescriptions, and the confirmation email with your appointment number.',
                        ],
                    ],
                ]),

                // ── Privacy Policy ────────────────────────────────────────────
                'privacy_policy'   => json_encode([
                    'content' => '<h2>Privacy Policy</h2>
                        <h3>1. Information We Collect</h3>
                        <p>When you book an appointment we collect your name, email address, phone number, and any answers you provide to pre-booking questions. This information is used solely to manage your appointment.</p>

                        <h3>2. How We Use Your Information</h3>
                        <ul>
                        <li>To schedule, confirm, and manage your appointments</li>
                        <li>To send appointment confirmations and reminders</li>
                        <li>To process callback and rescheduling requests</li>
                        <li>To improve our booking service</li>
                        </ul>

                        <h3>3. Information Sharing</h3>
                        <p>We do not sell, trade, or transfer your personal information to third parties. Your data may be shared with the assigned healthcare professional solely for the purpose of your appointment.</p>

                        <h3>4. Data Retention</h3>
                        <p>Appointment records are retained for a minimum of 12 months for medical and administrative purposes, after which they are securely deleted unless required by law.</p>

                        <h3>5. Data Security</h3>
                        <p>We implement industry-standard encryption and access controls to protect your personal information against unauthorised access, alteration, or disclosure.</p>

                        <h3>6. Your Rights</h3>
                        <p>You have the right to access, correct, or request deletion of your personal data. Contact us at privacy@medibook.example.com to exercise these rights.</p>

                        <h3>7. Contact</h3>
                        <p>For any privacy-related questions please contact our Data Protection Officer at privacy@medibook.example.com.</p>',
                    'enabled' => true,
                ]),

                // ── Terms & Conditions ────────────────────────────────────────
                'terms_conditions' => json_encode([
                    'content' => '<h2>Terms and Conditions</h2>
                        <h3>1. Appointment Booking</h3>
                        <p>By booking an appointment through MediBook you confirm that all information provided is accurate and complete. Providing false information may result in cancellation of your appointment.</p>

                        <h3>2. Punctuality</h3>
                        <p>Please arrive or be available at least 5 minutes before your scheduled appointment time. Appointments may be forfeited if you are more than 10 minutes late without prior notice.</p>

                        <h3>3. Cancellation Policy</h3>
                        <p>Appointments may be cancelled up to 2 hours before the scheduled time at no charge. Late cancellations or no-shows may be subject to a cancellation fee at the discretion of the service provider.</p>

                        <h3>4. Rescheduling</h3>
                        <p>Rescheduling requests must be submitted at least 4 hours before the original appointment time and are subject to slot availability. Use the callback feature on your appointment details page.</p>

                        <h3>5. Paid Appointments</h3>
                        <p>For paid appointment types, payment is due at the time of booking unless otherwise stated. Refunds for cancellations made within the permitted window will be processed within 5–7 business days.</p>

                        <h3>6. Conduct</h3>
                        <p>All users are expected to communicate respectfully with healthcare professionals and administrative staff. Abusive behaviour may result in permanent suspension of booking privileges.</p>

                        <h3>7. Limitation of Liability</h3>
                        <p>MediBook acts as a scheduling platform only. We are not liable for the quality of medical services provided during appointments. Any medical advice given is the sole responsibility of the attending professional.</p>

                        <h3>8. Changes to Terms</h3>
                        <p>We reserve the right to update these terms at any time. Continued use of the booking system after changes constitutes acceptance of the revised terms.</p>',
                    'enabled' => true,
                ]),
            ];

            foreach ($settings as $key => $value) {
                AppointmentSetting::updateOrCreate(
                    ['key' => $key, 'created_by' => $userId],
                    ['value' => $value]
                );
            }
        }
    }
}
