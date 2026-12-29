<?php

namespace App\Http\Controllers;

use App\Models\CustomerPurchaseOrder;
use App\Models\DeliveryOrder;
use App\Models\Invoice;
use App\Models\PressBsForm;
use App\Models\ProductionLog;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Models\SupplierDeliveryMemo;
use App\Models\WorkOrder;
use Barryvdh\DomPDF\Facade\Pdf;

class PdfController extends Controller
{
    private function filename(string $prefix, string $number): string
    {
        return $prefix.'-'.str_replace(['/', '\\'], '-', $number).'.pdf';
    }

    public function quotation(Quotation $quotation)
    {
        $quotation->load('customer', 'items');

        return Pdf::loadView('pdf.quotation', compact('quotation'))
            ->setPaper('a4', 'portrait')
            ->stream($this->filename('Quotation', $quotation->number));
    }

    public function workOrder(WorkOrder $workOrder)
    {
        $workOrder->load('salesOrderItem.salesOrder.customer', 'productionLine', 'materials.material', 'product');

        return Pdf::loadView('pdf.work-order', compact('workOrder'))
            ->setPaper('a4', 'portrait')
            ->stream($this->filename('SPK', $workOrder->number));
    }

    public function productionLog(ProductionLog $productionLog)
    {
        $productionLog->load('workOrder.productionLine');

        return Pdf::loadView('pdf.production-log', ['log' => $productionLog])
            ->setPaper('a4', 'portrait')
            ->stream($this->filename('LaporanProduksi', $productionLog->workOrder?->number ?? 'log-'.$productionLog->id));
    }

    /**
     * Form Press BS — dokumen pengisian manual operator (bobot tiap bal).
     */
    public function pressBsForm(PressBsForm $pressBsForm)
    {
        return Pdf::loadView('pdf.press-bs-form', ['form' => $pressBsForm])
            ->setPaper('a4', 'portrait')
            ->stream($this->filename(
                'FormPressBS',
                $pressBsForm->log_date?->format('Y-m-d').'-'.$pressBsForm->machine_name
            ));
    }

    public function deliveryOrder(DeliveryOrder $deliveryOrder)
    {
        $deliveryOrder->load('customer', 'salesOrder', 'items');

        return Pdf::loadView('pdf.delivery-order', compact('deliveryOrder'))
            ->setPaper('a4', 'portrait')
            ->stream($this->filename('SuratJalan', $deliveryOrder->number));
    }

    public function invoice(Invoice $invoice)
    {
        $invoice->load('customer', 'deliveryOrder.items');

        return Pdf::loadView('pdf.invoice', compact('invoice'))
            ->setPaper('a4', 'portrait')
            ->stream($this->filename('Invoice', $invoice->number));
    }

    public function purchaseOrder(PurchaseOrder $purchaseOrder)
    {
        $purchaseOrder->load('supplier', 'items.material');

        return Pdf::loadView('pdf.purchase-order', compact('purchaseOrder'))
            ->setPaper('a4', 'portrait')
            ->stream($this->filename('PO', $purchaseOrder->number));
    }

    public function supplierDeliveryMemo(SupplierDeliveryMemo $supplierDeliveryMemo)
    {
        $supplierDeliveryMemo->load('supplier', 'purchaseOrder', 'items.material', 'items.purchaseOrderItem');

        return Pdf::loadView('pdf.supplier-delivery-memo', compact('supplierDeliveryMemo'))
            ->setPaper('a4', 'portrait')
            ->stream($this->filename('MemoPengiriman', $supplierDeliveryMemo->number));
    }

    public function customerPurchaseOrder(CustomerPurchaseOrder $customerPurchaseOrder)
    {
        $customerPurchaseOrder->load('customer', 'items.product');

        return Pdf::loadView('pdf.customer-purchase-order', compact('customerPurchaseOrder'))
            ->setPaper('a4', 'portrait')
            ->stream($this->filename('PO-Customer', $customerPurchaseOrder->number));
    }
}
