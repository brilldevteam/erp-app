<?php

namespace Workdo\RecurringInvoiceBill\Listeners;

use App\Events\DestroySalesInvoice;
use Workdo\RecurringInvoiceBill\Services\RecurringScheduleService;

class DestroyRecurringSalesInvoiceListener
{
    public function __construct(private RecurringScheduleService $schedules)
    {
    }

    public function handle(DestroySalesInvoice $event)
    {
        $this->schedules->forget($event->salesInvoice, 'sales');
    }
}
