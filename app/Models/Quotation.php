<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;

class Quotation extends Model
{
    use LogsActivity;
    protected $fillable = [
        'number', 'customer_id', 'quote_date', 'valid_until', 'status',
        'subtotal', 'discount_percentage', 'tax_percentage', 'total', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'quote_date' => 'date',
            'valid_until' => 'date',
            'subtotal' => 'decimal:2',
            'discount_percentage' => 'decimal:2',
            'tax_percentage' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    public function getActivitylogOptions(): \Spatie\Activitylog\Support\LogOptions
    {
        return \Spatie\Activitylog\Support\LogOptions::defaults()
            ->logFillable()->logOnlyDirty()->useLogName('harga_penjualan');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuotationItem::class);
    }

    public function salesOrders(): HasMany
    {
        return $this->hasMany(SalesOrder::class);
    }

    /** Total berat seluruh item (kg) untuk ringkasan tonase penawaran. */
    public function totalWeightKg(): float
    {
        return (float) $this->items->sum(
            fn (QuotationItem $item) => (float) $item->est_total_weight_kg * (float) $item->quantity
        );
    }
}
