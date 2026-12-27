<?php

namespace Workdo\HrAdvanced\Listeners;

use Workdo\HrAdvanced\Models\HrAdvancedUtility;

class GiveRoleToPermission
{
    public function handle($event)
    {
        $user_module = $event->user_module ? explode(',', $event->user_module) : [];
        if (in_array('HrAdvanced', $user_module)) {
            HrAdvancedUtility::GivePermissionToRoles($event->role_id, $event->rolename);
        }
    }
}
