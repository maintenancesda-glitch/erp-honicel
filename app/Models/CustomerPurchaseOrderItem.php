<?php

namespace App\Models;

use App\Services\CustomerPurchaseOrderStatusService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerPurchaseOrderItem extends Model
{
    protected $fillable = [
        'customer_purchase_order_id', 'product_id', 'description', 'item_type', 'cell_code',
        'length_mm', 'width_mm', 'thickness_mm', 'quantity', 'delivered_quantity', 'unit',
        'stock_status', 'fulfillment_status', 'stock_available_qty', 'shortage_qty',
        'unit_price', 'subtotal',
    ];

    protected function casts(): array
    {
        return [
            'length_mm' => 'decimal:4',
            'width_mm' => 'decimal:4',
            'thickness_mm' => 'decimal:4',
            'quantity' => 'decimal:4',
            'delivered_quantity' => 'decimal:4',
            'stock_available_qty' => 'decimal:4',
            'shortage_qty' => 'decimal:4',
            'unit_price' => 'decimal:2',
            'subtotal' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $item) {
            $item->subtotal = round((float) $item->quantity * (float) $item->unit_price, 2);
        });

        static::saved(function (self $item) {
            $item->customerPurchaseOrder?->recalculateTotals();
            $item->syncStatus();
        });

        static::deleted(function (self $item) {
            $item->customerPurchaseOrder?->recalculateTotals();
            $item->syncStatus();
        });
    }

    public function customerPurchaseOrder(): BelongsTo
    {
        return $this->belongsTo(CustomerPurchaseOrder::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Item Sales Order yang lahir dari konversi PO ini (bisa lebih dari satu
     * bila PO pernah dipecah jadi beberapa SO).
     */
    public function salesOrderItems(): HasMany
    {
        return $this->hasMany(SalesOrderItem::class, 'customer_purchase_order_item_id');
    }

    /** Total qty yang sudah dihasilkan SPK untuk item ini. */
    public function producedQty(): float
    {
        if ($this->relationLoaded('salesOrderItems')) {
            return (float) $this->salesOrderItems->sum('produced_quantity');
        }

        return (float) $this->salesOrderItems()->sum('produced_quantity');
    }

    /** Sisa qty yang belum diproduksi untuk item ini. */
    public function remainingToProduceQty(): float
    {
        return max(0, (float) $this->quantity - $this->producedQty());
    }

    public function remainingQty(): float
    {
        return max(0, (float) $this->quantity - (float) $this->delivered_quantity);
    }

    /** Hitung ulang Status 1 & Status 2 untuk PO induk. */
    public function syncStatus(): void
    {
        if ($this->customerPurchaseOrder) {
            app(CustomerPurchaseOrderStatusService::class)->sync($this->customerPurchaseOrder);
        }
    }
}
