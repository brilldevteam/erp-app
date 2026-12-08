<?php

namespace Workdo\RecurringInvoiceBill\Console;

use Illuminate\Console\Command;
use Workdo\RecurringInvoiceBill\Models\RecurringSalesPurchaseInvoice;
use Workdo\RecurringInvoiceBill\Services\RecurringScheduleService;

class RecurringSalesPurchaseCommand extends Command
{
    protected $signature    = 'recurring:sales-purchase-invoices';
    protected $description  = 'Generate recurring sales and purchase invoices';

    public function handle(RecurringScheduleService $schedules)
    {
        $superadmin = getAdminAllSetting();
        if (empty($superadmin['recurring_sales_purchase_invoices']) || $superadmin['recurring_sales_purchase_invoices'] !== 'on') {
            return;
        }

        $due = RecurringSalesPurchaseInvoice::where('modify_date', '<=', date('Y-m-d'))
            ->where('pending_cycle', '>', 0)
            ->get(['id', 'created_by']);

        foreach ($due->groupBy('created_by') as $companyId => $companySchedules) {
            if (!$schedules->companyCanRun((int) $companyId)) {
                continue;
            }

            foreach ($companySchedules as $schedule) {
                try {
                    $schedules->generate($schedule->id);
                } catch (\Throwable $e) {
                    // One bad invoice must not stop the others.
                    report($e);
                }
            }
        }
    }
}
