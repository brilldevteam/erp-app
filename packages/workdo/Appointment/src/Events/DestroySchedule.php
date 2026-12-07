<?php

namespace Workdo\Appointment\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Workdo\Appointment\Models\Schedule;

class DestroySchedule
{
    use Dispatchable;

    public function __construct(
        public Schedule $schedule
    ) {
    }
}
