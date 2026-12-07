<?php

namespace Workdo\Appointment\Helpers;

use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Workdo\Appointment\Models\AppointmentSetting;

class AppointmentUtility
{
    public static function defaultdata($company_id = null)
    {
        if (empty($company_id)) {
            return;
        }

        $defaultSettings = [
            'terms_conditions' => json_encode([
                'content' => '<h2>Terms and Conditions</h2>',
                'enabled' => true,
            ]),
            'privacy_policy'   => json_encode([
                'content' => '<h2>Privacy Policy</h2>',
                'enabled' => true,
            ]),
            'faq_settings'     => json_encode([
                'faq_title'       => 'Frequently Asked Questions',
                'faq_description' => 'Find answers to common questions about our appointment booking system.',
                'faq_questions'   => [
                    ['title' => 'How do I book an appointment?', 'description' => 'You can book an appointment through our online booking system.'],
                ],
            ]),
            'title_text'       => 'MeetSpace',
            'footer_text'      => '© 2025 WorkDo Dash. All rights reserved.',
        ];

        foreach ($defaultSettings as $key => $value) {
            if (!AppointmentSetting::where('key', $key)->where('created_by', $company_id)->exists()) {
                AppointmentSetting::insert([
                    'key'        => $key,
                    'value'      => $value,
                    'created_by' => $company_id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public static function GivePermissionToRoles($role_id = null, $rolename = null)
    {
        $staff_permissions = [
            'manage-appointment-dashboard',

            'manage-appointment',

            'view-appointments-calendar',

            'manage-schedules',
            'manage-own-schedules',
            'view-schedules',

            'manage-appointment-callbacks',
            'manage-own-appointment-callbacks',
            'view-appointment-callbacks',
        ];

        if ($rolename === 'staff') {
            $roles_v = Role::where('name', 'staff')->where('id', $role_id)->first();
            if ($roles_v) {
                foreach ($staff_permissions as $permission_name) {
                    $permission = Permission::where('name', $permission_name)->first();
                    if (!empty($permission) && !$roles_v->hasPermissionTo($permission_name)) {
                        $roles_v->givePermissionTo($permission);
                    }
                }
            }
        }
    }
}
