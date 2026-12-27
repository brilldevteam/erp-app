<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Workdo\HrAdvanced\Services\AuditLogger;
use Workdo\HrAdvanced\Services\Notifications\EmailDelivery;
use Workdo\HrAdvanced\Services\Notifications\NotificationSettings;
use Workdo\HrAdvanced\Services\Notifications\PushDelivery;

/**
 * Alert e-mail and push switches (permission manage-hra-money-settings, the closest existing one). E-mail and push are OFF until HR turns the master
 * switch on. Recipients are the users the in-app alert already goes to. The per kind switches count for both. Push is delivered to the devices each
 * user switched on (PushController).
 *
 * index GET  hra.notification-settings.index (/hr-advanced/notification-settings) -> Inertia 'HrAdvanced/NotificationSettings/Index'
 *   props: settings: {email_enabled, push_enabled, email_document_expiry, email_approval_waiting, email_approval_escalated, email_leave_due_back,
 *            email_leave_overdue, email_clearance_overdue, email_contract_ending: bool}, kinds: string[] (the per kind keys), push_available: bool (push library installed), permissions: {manage: true}
 * update PUT hra.notification-settings.update, body: any subset of the setting keys as true/false/1/0. Audit logged.
 * test   POST hra.notification-settings.test (throttled) sends a test e-mail to the signed-in user only; flashes success or error.
 */
class NotificationSettingsController extends HrAdvancedController
{
    public function index()
    {
        if (!$this->can('manage-hra-money-settings')) {
            return $this->denied();
        }

        return Inertia::render('HrAdvanced/NotificationSettings/Index', [
            'settings' => NotificationSettings::all($this->cid()),
            'kinds' => array_values(NotificationSettings::KINDS),
            'push_available' => PushDelivery::available(),
            'permissions' => ['manage' => true],
        ]);
    }

    public function update(Request $request)
    {
        if (!$this->can('manage-hra-money-settings')) {
            return $this->denied();
        }
        $rules = [];
        foreach (NotificationSettings::keys() as $key) {
            $rules[$key] = ['sometimes', 'boolean'];
        }
        $data = $request->validate($rules);
        $cid = $this->cid();
        DB::transaction(function () use ($cid, $data) {
            $old = NotificationSettings::all($cid);
            NotificationSettings::save($cid, $data, auth()->id());
            $new = NotificationSettings::all($cid);
            $changes = [];
            foreach ($new as $key => $value) {
                if ($old[$key] !== $value) {
                    $changes[$key] = [$old[$key], $value];
                }
            }
            if ($changes) {
                AuditLogger::record('hra_notification_settings', 0, $cid, null, $changes);
            }
        });

        return back()->with('success', __('The settings have been saved.'));
    }

    public function test()
    {
        if (!$this->can('manage-hra-money-settings')) {
            return $this->denied();
        }
        $result = EmailDelivery::sendTest($this->cid(), auth()->user());

        return match ($result) {
            'sent' => back()->with('success', __('A test e-mail has been sent to your address.')),
            'no_email' => back()->with('error', __('Your user has no valid e-mail address.')),
            'not_configured' => back()->with('error', __('The mail server is not set up yet. Ask the platform administrator.')),
            default => back()->with('error', __('The test e-mail could not be sent.')),
        };
    }
}
