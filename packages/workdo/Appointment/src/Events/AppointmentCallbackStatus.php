<?php

namespace Workdo\Appointment\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Workdo\Appointment\Models\AppointmentCallback;

class AppointmentCallbackStatus
{
    use Dispatchable;

    public function __construct(
        public AppointmentCallback $callback
    ) {
    }
}
