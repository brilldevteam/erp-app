<?php

namespace Workdo\Account\Listeners;

use Workdo\Account\Models\BankAccount;
use Workdo\Pos\Events\CreatePos;
use Workdo\Account\Services\JournalService;
use Workdo\Account\Services\BankTransactionsService;
use Workdo\Account\Models\ChartOfAccount;

class CreatePosListener
{
    protected $journalService;
    protected $bankTransactionsService;

    public function __construct(JournalService $journalService, BankTransactionsService $bankTransactionsService)
    {
        $this->journalService = $journalService;
        $this->bankTransactionsService = $bankTransactionsService;
    }

    public function handle(CreatePos $event)
    {
        if (Module_is_active('Account')) {

            $bankAccount = BankAccount::where('id', $event->posSale->bank_account_id)
                ->where('created_by', creatorId())
                ->first();

            if ($bankAccount) {
                $this->bankTransactionsService->createPosPayment($event->posSale, $bankAccount->id);
            }

            $this->journalService->createPosJournal($event->posSale);
            // Finance phase 2 E1d: with the cost history authoritative, the stock listener posts cost of sales after the stock leaves.
            if (!(class_exists(\Workdo\ProductService\Services\StockCosting::class) && \Workdo\ProductService\Services\StockCosting::authoritative((int) creatorId()))) {
                $this->journalService->createPosCOGSJournal($event->posSale);
            }
        }
    }
}
