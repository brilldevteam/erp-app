<?php

namespace Workdo\RecurringInvoiceBill\Listeners;

use App\Events\UpdatePurchaseInvoice;
use Workdo\RecurringInvoiceBill\Services\RecurringScheduleService;

class UpdateRecurringPurchaseInvoiceListener
{
    public function __construct(private RecurringScheduleService $schedules)
    {
    }

    public function handle(UpdatePurchaseInvoice $event)
    {
        $this->schedules->save($event->request, $event->purchaseInvoice, 'purchase');
    }
}
