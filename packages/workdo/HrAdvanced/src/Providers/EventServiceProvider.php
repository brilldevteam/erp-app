<?php

namespace Workdo\HrAdvanced\Providers;

use App\Events\DefaultData;
use App\Events\GivePermissionToRole;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Workdo\HrAdvanced\Listeners\DataDefault;
use Workdo\HrAdvanced\Listeners\GiveRoleToPermission;
use Workdo\HrAdvanced\Listeners\HrmLeaveListener;
use Workdo\Hrm\Events\CreateLeaveApplication;
use Workdo\Hrm\Events\UpdateLeaveStatus;

class EventServiceProvider extends ServiceProvider
{
    protected $listen = [
        DefaultData::class => [
            DataDefault::class,
        ],
        GivePermissionToRole::class => [
            GiveRoleToPermission::class,
        ],
        CreateLeaveApplication::class => [
            [HrmLeaveListener::class, 'handleCreated'],
        ],
        UpdateLeaveStatus::class => [
            [HrmLeaveListener::class, 'handleStatus'],
        ],
    ];
}
