<?php

namespace Workdo\Account\Listeners;

use App\Events\PostSalesInvoice;
use Workdo\Account\Services\JournalService;

class PostSalesInvoiceListener
{
    protected $journalService;

    public function __construct(JournalService $journalService)
    {
        $this->journalService = $journalService;
    }

    public function handle(PostSalesInvoice $event)
    {
       if(Module_is_active('Account'))
       {
           if ($event->salesInvoice->type === 'product') {
               $this->journalService->createSalesInvoiceJournal($event->salesInvoice);
               // Finance phase 2 E1d: with the cost history authoritative, the stock listener posts cost of sales after the stock leaves.
               if (!(class_exists(\Workdo\ProductService\Services\StockCosting::class) && \Workdo\ProductService\Services\StockCosting::authoritative((int) creatorId()))) {
                   $this->journalService->createSalesCOGSJournal($event->salesInvoice);
               }
           } else {
               $this->journalService->createServiceInvoiceJournal($event->salesInvoice);
           }
       }
    }
}
