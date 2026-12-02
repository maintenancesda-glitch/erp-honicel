<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerPurchaseOrder extends Model
{
    protected $fillable = [
        'number', 'customer_id', 'order_date', 'requested_delivery_date', 'status', 'total',
        'stock_status', 'fulfillment_status',
        'sales_name', 'pic_name', 'pic_phone', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'requested_delivery_date' => 'date',
            'total' => 'decimal:2',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(CustomerPurchaseOrderItem::class);
    }

    public function salesOrders(): HasMany
    {
        return $this->hasMany(SalesOrder::class);
    }

    public function deliveryOrders(): HasMany
    {
        return $this->hasMany(DeliveryOrder::class);
    }

    public function isClosed(): bool
    {
        return $this->fulfillment_status === 'CLOSED';
    }

    public function stockStatusLabel(): string
    {
        return match ($this->stock_status) {
            'FG' => 'FG — Stok Gudang Mencukupi',
            'PRODUKSI' => 'PRODUKSI — Kekurangan, Antrean Produksi',
            default => 'Belum dihitung',
        };
    }

    public function statusTooltip(): string
    {
        return 'Status 1: '.$this->stockStatusLabel();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Total kuantitas PO dari seluruh item (satuan mengikuti item). */
    public function totalQuantity(): float
    {
        return (float) $this->items->sum('quantity');
    }

    public function deliveredQuantity(): float
    {
        return (float) $this->items->sum('delivered_quantity');
    }

    public function remainingQuantity(): float
    {
        return max(0, $this->totalQuantity() - $this->deliveredQuantity());
    }

    public function deliveryProgress(): float
    {
        $total = $this->totalQuantity();

        return $total > 0 ? min(100, round($this->deliveredQuantity() / $total * 100, 1)) : 0.0;
    }

    /** Hitung ulang total dari subtotal item; dipanggil otomatis saat item berubah. */
    public function recalculateTotals(): void
    {
        $this->total = round((float) $this->items()->sum('subtotal'), 2);
        $this->saveQuietly();
    }
}
