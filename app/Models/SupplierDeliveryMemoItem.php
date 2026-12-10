<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplierDeliveryMemoItem extends Model
{
    protected $fillable = [
        'supplier_delivery_memo_id', 'purchase_order_item_id', 'material_id', 'quantity', 'notes',
    ];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4'];
    }

    public function memo(): BelongsTo
    {
        return $this->belongsTo(SupplierDeliveryMemo::class, 'supplier_delivery_memo_id');
    }

    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function goodsReceiptItems(): HasMany
    {
        return $this->hasMany(GoodsReceiptItem::class);
    }

    /** Qty baik yang sudah diterima (hanya penerimaan POSTED). */
    public function receivedQuantity(): float
    {
        return (float) $this->goodsReceiptItems()
            ->whereHas('goodsReceipt', fn ($query) => $query->where('status', 'POSTED'))
            ->sum('quantity');
    }

    public function rejectedQuantity(): float
    {
        return (float) $this->goodsReceiptItems()
            ->whereHas('goodsReceipt', fn ($query) => $query->where('status', 'POSTED'))
            ->sum('qty_reject');
    }

    public function remainingQuantity(): float
    {
        return max(0, (float) $this->quantity - $this->receivedQuantity());
    }

    public function isFullyReceived(): bool
    {
        return $this->remainingQuantity() <= 0.0001;
    }
}
