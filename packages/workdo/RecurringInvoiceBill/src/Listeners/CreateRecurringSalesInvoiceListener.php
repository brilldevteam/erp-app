<?php

namespace Workdo\RecurringInvoiceBill\Listeners;

use App\Events\CreateSalesInvoice;
use Workdo\RecurringInvoiceBill\Services\RecurringScheduleService;

class CreateRecurringSalesInvoiceListener
{
    public function __construct(private RecurringScheduleService $schedules)
    {
    }

    public function handle(CreateSalesInvoice $event)
    {
        $this->schedules->save($event->request, $event->salesInvoice, 'sales');
    }
}
