<?php

namespace Workdo\HrAdvanced\Listeners;

use App\Events\DefaultData;
use Workdo\HrAdvanced\Models\HrAdvancedUtility;

class DataDefault
{
    public function handle(DefaultData $event)
    {
        $user_module = $event->user_module ? explode(',', $event->user_module) : [];
        if (in_array('HrAdvanced', $user_module)) {
            HrAdvancedUtility::defaultdata($event->company_id);
        }
    }
}
