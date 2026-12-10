<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    protected $fillable = [
        'number', 'supplier_id', 'order_date', 'expected_date', 'status', 'total', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return ['order_date' => 'date', 'expected_date' => 'date', 'total' => 'decimal:2'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function goodsReceipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class);
    }

    public function supplierDeliveryMemos(): HasMany
    {
        return $this->hasMany(SupplierDeliveryMemo::class);
    }

    public function isClosed(): bool
    {
        return $this->status === 'CLOSED';
    }

    /** Sisa qty yang belum diterima untuk seluruh item PO. */
    public function remainingQuantity(): float
    {
        return (float) $this->items->sum(
            fn (PurchaseOrderItem $item) => max(0, (float) $item->quantity - (float) $item->received_quantity)
        );
    }
}
