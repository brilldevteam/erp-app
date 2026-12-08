<?php

namespace Workdo\RecurringInvoiceBill\Listeners;

use App\Models\SalesInvoice;
use Workdo\RecurringInvoiceBill\Models\RecurringSalesPurchaseInvoice;
use Workdo\RecurringInvoiceBill\Services\RecurringScheduleService;

class InvoiceRecurringDataListener
{
    public function __construct(private RecurringScheduleService $schedules)
    {
    }

    public function handle($event)
    {
        $invoice = $event->invoice ?? null;
        if (!$invoice?->id || !$this->schedules->canUse((int) $invoice->created_by)) {
            return;
        }

        $schedule = RecurringSalesPurchaseInvoice::where('invoice_id', $invoice->id)
            ->where('invoice_type', $invoice instanceof SalesInvoice ? 'sales' : 'purchase')
            ->where('created_by', $invoice->created_by)
            ->first();

        // For the form only; never save this model after the event.
        $invoice->recurring_data = $schedule ? [
            'recurring_duration' => $schedule->recurring_duration,
            'cycles'             => $schedule->cycles >= RecurringScheduleService::UNLIMITED ? 1 : $schedule->cycles,
            'count'              => $schedule->count,
            'day_type'           => $schedule->day_type,
            'unlimited_cycles'   => $schedule->cycles >= RecurringScheduleService::UNLIMITED,
        ] : null;
    }
}
