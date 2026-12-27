<?php
use Illuminate\Support\Facades\Route;
use Workdo\PurchaseOrder\Http\Controllers\PurchaseOrderController;
use Workdo\PurchaseOrder\Http\Controllers\GoodsReceiptController;
use Workdo\PurchaseOrder\Http\Controllers\GoodsReceiptSettingsController;
use Workdo\PurchaseOrder\Http\Controllers\GrniAccrualController;
Route::middleware(['web','auth','verified','PlanModuleCheck:PurchaseOrder'])->group(function(){
 Route::resource('purchase-orders',PurchaseOrderController::class)->parameters(['purchase-orders'=>'purchaseOrder']);
 Route::post('purchase-orders/{purchaseOrder}/workflow/{action}',[PurchaseOrderController::class,'workflow'])->name('purchase-orders.workflow');
 Route::get('purchase-orders/{purchaseOrder}/print',[PurchaseOrderController::class,'print'])->name('purchase-orders.print');
 Route::get('purchase-orders/{purchaseOrder}/convert',[PurchaseOrderController::class,'conversion'])->name('purchase-orders.conversion');
 Route::post('purchase-orders/{purchaseOrder}/convert',[PurchaseOrderController::class,'convert'])->name('purchase-orders.convert');
 Route::get('purchase-orders/{purchaseOrder}/attachments/{attachment}',[PurchaseOrderController::class,'downloadAttachment'])->name('purchase-orders.attachments.download');
 Route::delete('purchase-orders/{purchaseOrder}/attachments/{attachment}',[PurchaseOrderController::class,'destroyAttachment'])->name('purchase-orders.attachments.destroy');
 Route::get('goods-receipts',[GoodsReceiptController::class,'index'])->name('goods-receipts.index');
 Route::get('goods-receipts/settings',[GoodsReceiptSettingsController::class,'edit'])->name('goods-receipts.settings');
 Route::put('goods-receipts/settings',[GoodsReceiptSettingsController::class,'update'])->name('goods-receipts.settings.update');
 Route::get('goods-receipts/accrual',[GrniAccrualController::class,'index'])->name('goods-receipts.accrual');
 Route::post('goods-receipts/accrual',[GrniAccrualController::class,'store'])->name('goods-receipts.accrual.store');
 Route::post('goods-receipts/accrual/{run}/cancel',[GrniAccrualController::class,'cancel'])->whereNumber('run')->name('goods-receipts.accrual.cancel');
 Route::get('purchase-orders/{purchaseOrder}/goods-receipts/create',[GoodsReceiptController::class,'create'])->name('goods-receipts.create');
 Route::post('purchase-orders/{purchaseOrder}/goods-receipts',[GoodsReceiptController::class,'store'])->name('goods-receipts.store');
 Route::get('goods-receipts/{goodsReceipt}',[GoodsReceiptController::class,'show'])->name('goods-receipts.show');
 Route::post('goods-receipts/{goodsReceipt}/receive',[GoodsReceiptController::class,'receive'])->name('goods-receipts.receive');
 Route::post('goods-receipts/{goodsReceipt}/cancel',[GoodsReceiptController::class,'cancel'])->name('goods-receipts.cancel');
 Route::delete('goods-receipts/{goodsReceipt}',[GoodsReceiptController::class,'destroy'])->name('goods-receipts.destroy');
 Route::get('goods-receipts/{goodsReceipt}/return',[GoodsReceiptController::class,'createReturn'])->name('goods-receipts.return.create');
 Route::post('goods-receipts/{goodsReceipt}/return',[GoodsReceiptController::class,'storeReturn'])->name('goods-receipts.return.store');
});
