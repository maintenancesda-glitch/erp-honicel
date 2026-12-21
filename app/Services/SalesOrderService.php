<?php

namespace App\Services;

use App\Exceptions\DomainValidationException;
use App\Exceptions\DuplicateConversionException;
use App\Exceptions\InvalidStatusException;
use App\Models\CustomerPurchaseOrder;
use App\Models\CustomerPurchaseOrderItem;
use App\Models\Quotation;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use Illuminate\Support\Facades\DB;

class SalesOrderService
{
    /** Konversi Quotation yang diterima menjadi Sales Order beserta snapshot teknisnya. */
    public function createFromQuotation(Quotation $quotation): SalesOrder
    {
        return DB::transaction(function () use ($quotation) {
            $quotation->loadMissing('items');

            if ($quotation->status === 'CONVERTED' || $quotation->salesOrders()->exists()) {
                throw new DuplicateConversionException('Quotation ini sudah dikonversi menjadi Sales Order.');
            }

            if ($quotation->items->isEmpty()) {
                throw new DomainValidationException('Quotation belum memiliki item.');
            }

            $order = SalesOrder::create([
                'number' => app(DocumentNumberService::class)->generate('SO'),
                'customer_id' => $quotation->customer_id,
                'quotation_id' => $quotation->id,
                'order_date' => now()->toDateString(),
                'delivery_date' => now()->addDays(14)->toDateString(),
                'status' => 'CONFIRMED',
                'total' => $quotation->total,
                'notes' => $quotation->notes,
                'created_by' => auth()->id(),
            ]);

            foreach ($quotation->items as $item) {
                SalesOrderItem::create([
                    'sales_order_id' => $order->id,
                    'quotation_item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'description' => $item->description,
                    'product_category' => $item->product_category,
                    'length_mm' => $item->length_mm,
                    'width_mm' => $item->width_mm,
                    'thickness_mm' => $item->thickness_mm,
                    'cell_size_mm' => $item->cell_size_mm,
                    'cell_code' => $item->cell_code,
                    'roll_width_mm' => $item->roll_width_mm,
                    'core_paper_material_id' => $item->core_paper_material_id,
                    'top_paper_material_id' => $item->top_paper_material_id,
                    'bottom_paper_material_id' => $item->bottom_paper_material_id,
                    'glue_material_id' => $item->glue_material_id,
                    'quantity' => $item->quantity,
                    'unit' => $item->unit,
                    'component_per_set' => $item->component_per_set,
                    'side_a_mm' => $item->side_a_mm,
                    'side_b_mm' => $item->side_b_mm,
                    'waste_percentage' => $item->waste_percentage,
                    // est_total_weight_kg adalah berat untuk seluruh qty item, bukan per pcs.
                    'unit_weight_kg' => (float) $item->quantity > 0
                        ? round((float) $item->est_total_weight_kg / (float) $item->quantity, 4)
                        : (float) $item->est_total_weight_kg,
                    'total_weight_kg' => (float) $item->est_total_weight_kg,
                    'unit_price' => $item->selling_price_per_pcs,
                    'subtotal' => $item->subtotal,
                    'calc_snapshot' => $item->calc_snapshot,
                ]);
            }

            $quotation->update(['status' => 'CONVERTED']);

            return $order->refresh();
        });
    }

    /** Terbitkan Sales Order dari PO Customer yang masuk lewat modul Marketing. */
    public function createFromCustomerPurchaseOrder(CustomerPurchaseOrder $customerPurchaseOrder): SalesOrder
    {
        return DB::transaction(function () use ($customerPurchaseOrder) {
            $customerPurchaseOrder->loadMissing('items');

            if ($customerPurchaseOrder->status === 'CANCELLED') {
                throw new InvalidStatusException('PO Customer ini sudah dibatalkan.');
            }

            if ($customerPurchaseOrder->salesOrders()->exists()) {
                throw new DuplicateConversionException('PO Customer ini sudah dibuatkan Sales Order.');
            }

            if ($customerPurchaseOrder->items->isEmpty()) {
                throw new DomainValidationException('PO Customer belum memiliki item.');
            }

            $order = SalesOrder::create([
                'number' => app(DocumentNumberService::class)->generate('SO'),
                'customer_id' => $customerPurchaseOrder->customer_id,
                'customer_purchase_order_id' => $customerPurchaseOrder->id,
                'order_date' => now()->toDateString(),
                'delivery_date' => ($customerPurchaseOrder->requested_delivery_date ?? now()->addDays(14))->toDateString(),
                'status' => 'CONFIRMED',
                'total' => $customerPurchaseOrder->total,
                'notes' => $customerPurchaseOrder->notes,
                'created_by' => auth()->id(),
            ]);

            foreach ($customerPurchaseOrder->items as $item) {
                /** @var CustomerPurchaseOrderItem $item */
                SalesOrderItem::create([
                    'sales_order_id' => $order->id,
                    'customer_purchase_order_item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'description' => $item->description,
                    'product_category' => static::categoryForItemType($item->item_type),
                    'length_mm' => $item->length_mm,
                    'width_mm' => $item->width_mm,
                    'thickness_mm' => $item->thickness_mm,
                    'cell_code' => $item->cell_code,
                    'quantity' => $item->quantity,
                    'delivered_quantity' => 0,
                    'unit' => $item->unit,
                    'unit_price' => $item->unit_price,
                    'subtotal' => $item->subtotal,
                ]);
            }

            // Status operasional dihitung otomatis (produksi & pengiriman);
            // HOLD/CANCELLED tetap dipertahankan sebagai keputusan manual.
            app(CustomerPurchaseOrderStatusService::class)->syncAutoStatus($customerPurchaseOrder);

            return $order->refresh();
        });
    }

    private static function categoryForItemType(string $itemType): string
    {
        return match ($itemType) {
            'HONEYCOMB' => 'CORE',
            'CNC' => 'DIE_CUT',
            'PAPAN_KECIL' => 'PAPAN_KECIL',
            'SIKU' => 'EDGE_PROTECTOR',
            default => 'BOARD',
        };
    }
}
