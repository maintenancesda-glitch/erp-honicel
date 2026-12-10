<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoodsReceiptItem extends Model
{
    protected $fillable = [
        'goods_receipt_id', 'purchase_order_item_id', 'supplier_delivery_memo_item_id', 'qty_ordered', 'material_id',
        'quantity', 'qty_reject', 'discrepancy_type', 'discrepancy_reason',
        'weight_kg', 'unit_price', 'roll_code',
    ];

    protected function casts(): array
    {
        return [
            'qty_ordered' => 'decimal:4',
            'quantity' => 'decimal:4',
            'qty_reject' => 'decimal:4',
            'weight_kg' => 'decimal:4',
            'unit_price' => 'decimal:2',
        ];
    }

    public function goodsReceipt(): BelongsTo
    {
        return $this->belongsTo(GoodsReceipt::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    public function supplierDeliveryMemoItem(): BelongsTo
    {
        return $this->belongsTo(SupplierDeliveryMemoItem::class);
    }
}
