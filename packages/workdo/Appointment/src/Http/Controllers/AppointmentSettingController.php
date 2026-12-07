<?php

namespace Workdo\Appointment\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

use Workdo\Appointment\Models\AppointmentSetting;
use Workdo\Appointment\Models\AppointmentHour;

use Workdo\Appointment\Http\Requests\StoreBrandSettingRequest;
use Workdo\Appointment\Http\Requests\StoreFaqSettingRequest;
use Workdo\Appointment\Http\Requests\StorePrivacyPolicyRequest;
use Workdo\Appointment\Http\Requests\StoreTermsConditionsRequest;
use Workdo\Appointment\Http\Requests\StoreAppointmentHoursRequest;

class AppointmentSettingController extends Controller
{
    // Brand Settings
    public function index()
    {
        if (Auth::user()->can('manage-appointment-brand-settings')) {
            $settings = AppointmentSetting::getAllByCompany();

            return Inertia::render('Appointment/SystemSetup/BrandSettings/Index', [
                'settings' => [
                    'logo_dark'  => $settings['logo_dark'] ?? '',
                    'favicon'    => $settings['favicon'] ?? '',
                    'titleText'  => $settings['title_text'] ?? '',
                    'footerText' => $settings['footer_text'] ?? '',
                ]
            ]);
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }

    public function update(StoreBrandSettingRequest $request)
    {
        if (Auth::user()->can('edit-appointment-brand-settings')) {
            $validated = $request->validated();
            $data      = $validated['settings'];

            AppointmentSetting::set('logo_dark', $data['logo_dark'] ?? null);
            AppointmentSetting::set('favicon', $data['favicon'] ?? null);
            AppointmentSetting::set('title_text', $data['titleText'] ?? null);
            AppointmentSetting::set('footer_text', $data['footerText'] ?? null);

            return redirect()->back()->with('success', __('The brand settings have been updated successfully.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }

    // FAQ Settings
    public function faqSettings()
    {
        if (Auth::user()->can('manage-appointment-faq-settings')) {
            $faqSettings = AppointmentSetting::get('faq_settings');

            $settings = $faqSettings ? json_decode($faqSettings, true) : [
                'faq_title'       => __('Frequently Asked Questions'),
                'faq_description' => __('Find answers to common questions about our appointment booking system.'),
                'faq_questions'   => [
                    ['title' => __('How do I book an appointment?'), 'description' => __('You can book an appointment through our online booking system.')]
                ]
            ];

            return Inertia::render('Appointment/SystemSetup/FAQSettings/Index', [
                'settings' => $settings
            ]);
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }

    public function updateFaq(StoreFaqSettingRequest $request)
    {
        if (Auth::user()->can('edit-appointment-faq-settings')) {
            $validated = $request->validated();

            AppointmentSetting::set('faq_settings', json_encode($validated['settings']));

            return redirect()->back()->with('success', __('The FAQ settings have been updated successfully.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }

    // Privacy Policy Settings
    public function privacySettings()
    {
        if (Auth::user()->can('manage-appointment-privacy-policy-settings')) {
            $privacySettings = AppointmentSetting::get('privacy_policy');

            $settings = $privacySettings ? json_decode($privacySettings, true) : [
                'content' => '<h2>Privacy Policy</h2><p>We protect your personal information in accordance with applicable privacy laws.</p>',
                'enabled' => true,
            ];

            return Inertia::render('Appointment/SystemSetup/PrivacyPolicy/Index', [
                'settings' => $settings
            ]);
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }

    public function updatePrivacy(StorePrivacyPolicyRequest $request)
    {
        if (Auth::user()->can('edit-appointment-privacy-policy-settings')) {
            $validated = $request->validated();

            AppointmentSetting::set('privacy_policy', json_encode($validated['settings']));

            return redirect()->back()->with('success', __('The privacy policy settings have been updated successfully.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }

    // Terms & Conditions Settings
    public function termsSettings()
    {
        if (Auth::user()->can('manage-appointment-terms-conditions-settings')) {
            $termsSettings = AppointmentSetting::get('terms_conditions');

            $settings = $termsSettings ? json_decode($termsSettings, true) : [
                'content' => '<h2>Terms and Conditions</h2><p>By using our appointment booking system, you agree to these terms and conditions.</p>',
                'enabled' => true,
            ];

            return Inertia::render('Appointment/SystemSetup/TermsConditions/Index', [
                'settings' => $settings
            ]);
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }

    public function updateTerms(StoreTermsConditionsRequest $request)
    {
        if (Auth::user()->can('edit-appointment-terms-conditions-settings')) {
            $validated = $request->validated();

            AppointmentSetting::set('terms_conditions', json_encode($validated['settings']));

            return redirect()->back()->with('success', __('The terms & conditions settings have been updated successfully.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }

    // Appointment Hours Settings
    public function appointmentHours()
    {
        if (Auth::user()->can('manage-appointment-hours-settings')) {
            $hours = AppointmentHour::where('created_by', creatorId())->get()->keyBy('day_name');

            return Inertia::render('Appointment/SystemSetup/AppointmentHours/Index', [
                'hours' => $hours,
            ]);
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }

    public function storeAppointmentHours(StoreAppointmentHoursRequest $request)
    {
        if (Auth::user()->can('edit-appointment-hours-settings')) {
            $validated = $request->validated();

            foreach ($validated['data'] as $dayName => $dayData) {
                AppointmentHour::updateOrCreate(
                    [
                        'day_name'   => $dayName,
                        'created_by' => creatorId(),
                    ],
                    [
                        'start_time' => !empty($dayData['add_day_off']) ? null : ($dayData['start_time'] ?: '09:00'),
                        'end_time'   => !empty($dayData['add_day_off']) ? null : ($dayData['end_time'] ?: '18:00'),
                        'day_off'    => !empty($dayData['add_day_off']),
                        'creator_id' => Auth::id(),
                    ]
                );
            }

            return redirect()->back()->with('success', __('The appointment hours have been saved successfully.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }
}
