<?php

namespace Workdo\Account\Listeners;

use Workdo\Account\Services\JournalService;
use Workdo\Retainer\Events\ConvertSalesRetainer;

class ConvertSalesRetainerListener
{
    protected $journalService;

    public function __construct(JournalService $journalService)
    {
        $this->journalService = $journalService;
    }

    public function handle(ConvertSalesRetainer $event)
    {
        if (Module_is_active('Account')) {
            // The same journals as posting a normal invoice.
            if ($event->invoice->type === 'service') {
                $this->journalService->createServiceInvoiceJournal($event->invoice);
            } else {
                $this->journalService->createSalesInvoiceJournal($event->invoice);
                $this->journalService->createSalesCOGSJournal($event->invoice);
            }
            $this->journalService->createSalesRetainerToInvoiceJournal($event->retainer);
        }
    }
}
