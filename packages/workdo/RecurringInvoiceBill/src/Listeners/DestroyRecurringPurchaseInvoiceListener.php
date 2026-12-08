<?php

namespace Workdo\RecurringInvoiceBill\Listeners;

use App\Events\DestroyPurchaseInvoice;
use Workdo\RecurringInvoiceBill\Services\RecurringScheduleService;

class DestroyRecurringPurchaseInvoiceListener
{
    public function __construct(private RecurringScheduleService $schedules)
    {
    }

    public function handle(DestroyPurchaseInvoice $event)
    {
        $this->schedules->forget($event->purchaseInvoice, 'purchase');
    }
}
