<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesOrderItem extends Model
{
    protected $fillable = [
        'sales_order_id', 'customer_purchase_order_item_id', 'quotation_item_id', 'product_id', 'description', 'product_category',
        'length_mm', 'width_mm', 'thickness_mm', 'cell_size_mm', 'cell_code', 'roll_width_mm',
        'core_paper_material_id', 'top_paper_material_id', 'bottom_paper_material_id', 'glue_material_id',
        'quantity', 'delivered_quantity', 'produced_quantity', 'unit', 'component_per_set', 'side_a_mm', 'side_b_mm',
        'waste_percentage', 'unit_weight_kg', 'total_weight_kg', 'unit_price', 'subtotal', 'calc_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'length_mm' => 'decimal:2',
            'width_mm' => 'decimal:2',
            'thickness_mm' => 'decimal:2',
            'cell_size_mm' => 'decimal:2',
            'roll_width_mm' => 'decimal:2',
            'quantity' => 'decimal:4',
            'delivered_quantity' => 'decimal:4',
            'produced_quantity' => 'decimal:4',
            'component_per_set' => 'decimal:2',
            'side_a_mm' => 'decimal:2',
            'side_b_mm' => 'decimal:2',
            'waste_percentage' => 'decimal:2',
            'unit_weight_kg' => 'decimal:4',
            'total_weight_kg' => 'decimal:4',
            'unit_price' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'calc_snapshot' => 'array',
        ];
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function quotationItem(): BelongsTo
    {
        return $this->belongsTo(QuotationItem::class);
    }

    public function customerPurchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(CustomerPurchaseOrderItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }

    public function corePaper(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'core_paper_material_id');
    }

    public function topPaper(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'top_paper_material_id');
    }

    public function bottomPaper(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'bottom_paper_material_id');
    }

    public function glue(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'glue_material_id');
    }

    public function remainingQty(): float
    {
        return max(0, (float) $this->quantity - (float) $this->delivered_quantity);
    }

    /** Sisa qty yang belum diproduksi SPK (dipakai sebagai target SPK berikutnya). */
    public function remainingToProduceQty(): float
    {
        return max(0, (float) $this->quantity - (float) $this->produced_quantity);
    }
}
