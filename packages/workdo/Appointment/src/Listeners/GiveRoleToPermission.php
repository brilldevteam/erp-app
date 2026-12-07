<?php

namespace Workdo\Appointment\Listeners;

use App\Events\GivePermissionToRole;
use Workdo\Appointment\Helpers\AppointmentUtility;

class GiveRoleToPermission
{
    public function handle(GivePermissionToRole $event)
    {
        $role_id     = $event->role_id;
        $rolename    = $event->rolename;
        $user_module = $event->user_module ? explode(',', $event->user_module) : [];

        if (!empty($user_module) && in_array('Appointment', $user_module)) {
            AppointmentUtility::GivePermissionToRoles($role_id, $rolename);
        }
    }
}
