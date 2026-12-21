<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DeliveryOrder extends Model
{
    protected $fillable = [
        'number', 'sales_order_id', 'customer_purchase_order_id', 'customer_id', 'delivery_date', 'vehicle_number',
        'vehicle_type', 'driver_name', 'total_weight_kg', 'status', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return ['delivery_date' => 'date', 'total_weight_kg' => 'decimal:4'];
    }

    /** Hitung ulang total muatan dari berat item yang tersimpan. */
    public function syncTotalWeight(): void
    {
        $total = round((float) $this->items()->sum('weight_kg'), 4);

        if (abs((float) $this->total_weight_kg - $total) > 0.00005) {
            $this->forceFill(['total_weight_kg' => $total])->saveQuietly();
        }
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function customerPurchaseOrder(): BelongsTo
    {
        return $this->belongsTo(CustomerPurchaseOrder::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(DeliveryOrderItem::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
