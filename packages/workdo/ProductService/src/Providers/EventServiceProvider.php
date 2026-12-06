<?php

namespace Workdo\ProductService\Providers;

use App\Events\PostPurchaseInvoice;
use App\Events\ApprovePurchaseReturn;
use App\Events\CompleteSalesReturn;
use App\Events\PostSalesInvoice;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Workdo\Pos\Events\CreatePos;
use Workdo\Pos\Events\CompletePosReturn;
use Workdo\ProductService\Listeners\PostPurchaseInvoiceListener;
use Workdo\ProductService\Listeners\ApprovePurchaseReturnListener;
use Workdo\ProductService\Listeners\CompleteSalesReturnListener;
use Workdo\ProductService\Listeners\PosCreateListener;
use Workdo\ProductService\Listeners\CompletePosReturnListener;
use Workdo\ProductService\Listeners\ConvertSalesRetainerListener;
use Workdo\ProductService\Listeners\PostSalesInvoiceListener;
use Workdo\ProductService\Listeners\RepairPartCreateListener;
use Workdo\ProductService\Listeners\CompleteCmmsWorkOrderListener;
use Workdo\ProductService\Listeners\CompleteMobileServiceRepairListener;
use Workdo\RepairManagementSystem\Events\UpdateRepairOrderSteps;
use Workdo\Retainer\Events\ConvertSalesRetainer;
use Workdo\CMMS\Events\CompleteWorkOrderTask;
use Workdo\MobileServiceManagement\Events\EndMobileServiceRepair;

class EventServiceProvider extends ServiceProvider
{
    protected $listen = [
        PostPurchaseInvoice::class => [
            PostPurchaseInvoiceListener::class,
        ],
        PostSalesInvoice::class => [
            PostSalesInvoiceListener::class,
        ],
        ApprovePurchaseReturn::class => [
            ApprovePurchaseReturnListener::class,
        ],
        CompleteSalesReturn::class => [
            CompleteSalesReturnListener::class,
        ],
        CreatePos::class => [
            PosCreateListener::class,
        ],
        CompletePosReturn::class => [
            CompletePosReturnListener::class,
        ],
        ConvertSalesRetainer::class => [
            ConvertSalesRetainerListener::class,
        ],
        UpdateRepairOrderSteps::class => [
            RepairPartCreateListener::class,
        ],
        CompleteWorkOrderTask::class => [
            CompleteCmmsWorkOrderListener::class,
        ],
        EndMobileServiceRepair::class => [
            CompleteMobileServiceRepairListener::class,
        ],
    ];
}
