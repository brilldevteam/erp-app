<?php

namespace Workdo\RecurringInvoiceBill\Listeners;

use App\Events\CreatePurchaseInvoice;
use Workdo\RecurringInvoiceBill\Services\RecurringScheduleService;

class CreateRecurringPurchaseInvoiceListener
{
    public function __construct(private RecurringScheduleService $schedules)
    {
    }

    public function handle(CreatePurchaseInvoice $event)
    {
        $this->schedules->save($event->request, $event->purchaseInvoice, 'purchase');
    }
}
