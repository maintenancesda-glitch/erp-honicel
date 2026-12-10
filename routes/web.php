<?php

use App\Http\Controllers\PdfController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect('/admin'));

Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/quotations/{quotation}/pdf', [PdfController::class, 'quotation'])->name('quotations.pdf');
    Route::get('/work-orders/{workOrder}/pdf', [PdfController::class, 'workOrder'])->name('work-orders.pdf');
    Route::get('/production-logs/{productionLog}/pdf', [PdfController::class, 'productionLog'])->name('production-logs.pdf');
    Route::get('/delivery-orders/{deliveryOrder}/pdf', [PdfController::class, 'deliveryOrder'])->name('delivery-orders.pdf');
    Route::get('/invoices/{invoice}/pdf', [PdfController::class, 'invoice'])->name('invoices.pdf');
    Route::get('/purchase-orders/{purchaseOrder}/pdf', [PdfController::class, 'purchaseOrder'])->name('purchase-orders.pdf');
    Route::get('/customer-purchase-orders/{customerPurchaseOrder}/pdf', [PdfController::class, 'customerPurchaseOrder'])->name('customer-purchase-orders.pdf');
    Route::get('/supplier-delivery-memos/{supplierDeliveryMemo}/pdf', [PdfController::class, 'supplierDeliveryMemo'])->name('supplier-delivery-memos.pdf');
});