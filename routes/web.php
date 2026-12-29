<?php

use App\Filament\Pages\BatchDetail;
use App\Http\Controllers\PdfController;
use App\Http\Controllers\ProductionLabelController;
use App\Models\ProductionLog;
use App\Services\QrCodeService;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect('/admin'));

Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/quotations/{quotation}/pdf', [PdfController::class, 'quotation'])->name('quotations.pdf');
    Route::get('/work-orders/{workOrder}/pdf', [PdfController::class, 'workOrder'])->name('work-orders.pdf');
    Route::get('/production-logs/{productionLog}/pdf', [PdfController::class, 'productionLog'])->name('production-logs.pdf');
    Route::get('/press-bs-forms/{pressBsForm}/pdf', [PdfController::class, 'pressBsForm'])->name('press-bs-forms.pdf');

    // Label QR batch 100 × 150 mm: halaman siap cetak + versi PDF ukuran label.
    Route::get('/production-logs/{productionLog}/label', [ProductionLabelController::class, 'show'])->name('production-logs.label');
    Route::get('/production-logs/{productionLog}/label.pdf', [ProductionLabelController::class, 'pdf'])->name('production-logs.label.pdf');

    // QR batch sebagai gambar: dipakai label stok dan bisa dicetak lewat <img>.
    Route::get('/production-logs/{productionLog}/qr.svg', function (ProductionLog $productionLog) {
        $url = BatchDetail::getUrl(['batchNumber' => $productionLog->batch_number]);

        return response(app(QrCodeService::class)->svg($url, size: 300, margin: 2))
            ->header('Content-Type', 'image/svg+xml');
    })->name('production-logs.qr');
    Route::get('/delivery-orders/{deliveryOrder}/pdf', [PdfController::class, 'deliveryOrder'])->name('delivery-orders.pdf');
    Route::get('/invoices/{invoice}/pdf', [PdfController::class, 'invoice'])->name('invoices.pdf');
    Route::get('/purchase-orders/{purchaseOrder}/pdf', [PdfController::class, 'purchaseOrder'])->name('purchase-orders.pdf');
    Route::get('/customer-purchase-orders/{customerPurchaseOrder}/pdf', [PdfController::class, 'customerPurchaseOrder'])->name('customer-purchase-orders.pdf');
    Route::get('/supplier-delivery-memos/{supplierDeliveryMemo}/pdf', [PdfController::class, 'supplierDeliveryMemo'])->name('supplier-delivery-memos.pdf');
});
