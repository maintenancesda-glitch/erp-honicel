<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryOrderItem extends Model
{
    protected $fillable = [
        'delivery_order_id', 'sales_order_item_id', 'product_id', 'description', 'quantity', 'weight_kg',
    ];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'weight_kg' => 'decimal:4'];
    }

    /** Total muatan surat jalan selalu mengikuti berat item yang tersimpan. */
    protected static function booted(): void
    {
        static::saved(fn (self $item) => $item->deliveryOrder?->syncTotalWeight());
        static::deleted(fn (self $item) => $item->deliveryOrder?->syncTotalWeight());
    }

    public function deliveryOrder(): BelongsTo
    {
        return $this->belongsTo(DeliveryOrder::class);
    }

    public function salesOrderItem(): BelongsTo
    {
        return $this->belongsTo(SalesOrderItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
