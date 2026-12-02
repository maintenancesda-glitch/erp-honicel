<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Models\Concerns\LogsActivity;

class Material extends Model
{
    use HasFactory;
    use LogsActivity;

    protected $fillable = [
        'sku', 'name', 'category', 'paper_type', 'gsm', 'caliper_mm', 'd_alpha', 'k_factor',
        'roll_width_mm', 'unit_id', 'min_stock', 'last_purchase_price', 'avg_price', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'gsm' => 'decimal:2',
            'caliper_mm' => 'decimal:4',
            'd_alpha' => 'decimal:4',
            'k_factor' => 'decimal:5',
            'roll_width_mm' => 'decimal:2',
            'min_stock' => 'decimal:4',
            'last_purchase_price' => 'decimal:2',
            'avg_price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): \Spatie\Activitylog\Support\LogOptions
    {
        return \Spatie\Activitylog\Support\LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->useLogName('master_data');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function rolls(): HasMany
    {
        return $this->hasMany(MaterialRoll::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->morphMany(StockMovement::class, 'item', 'item_type', 'item_id');
    }

    /** Saldo stok (qty dasar) dari agregasi stock ledger. */
    public function stockQty(): float
    {
        return (float) StockMovement::query()
            ->where('item_type', 'MATERIAL')
            ->where('item_id', $this->id)
            ->whereIn('type', ['IN', 'ADJUSTMENT', 'PRODUCTION_OUTPUT'])
            ->sum('qty')
            - (float) StockMovement::query()
                ->where('item_type', 'MATERIAL')
                ->where('item_id', $this->id)
                ->whereIn('type', ['OUT', 'PRODUCTION_USE'])
                ->sum('qty');
    }

    public function stockWeightKg(): float
    {
        return (float) StockMovement::query()
            ->where('item_type', 'MATERIAL')
            ->where('item_id', $this->id)
            ->whereIn('type', ['IN', 'ADJUSTMENT', 'PRODUCTION_OUTPUT'])
            ->sum('weight_kg')
            - (float) StockMovement::query()
                ->where('item_type', 'MATERIAL')
                ->where('item_id', $this->id)
                ->whereIn('type', ['OUT', 'PRODUCTION_USE'])
                ->sum('weight_kg');
    }
}
