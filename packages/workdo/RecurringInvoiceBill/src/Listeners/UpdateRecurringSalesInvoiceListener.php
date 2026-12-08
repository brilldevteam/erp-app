<?php

namespace Workdo\RecurringInvoiceBill\Listeners;

use App\Events\UpdateSalesInvoice;
use Workdo\RecurringInvoiceBill\Services\RecurringScheduleService;

class UpdateRecurringSalesInvoiceListener
{
    public function __construct(private RecurringScheduleService $schedules)
    {
    }

    public function handle(UpdateSalesInvoice $event)
    {
        $this->schedules->save($event->request, $event->salesInvoice, 'sales');
    }
}
