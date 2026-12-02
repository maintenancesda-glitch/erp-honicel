<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MaterialRoll extends Model
{
    protected $fillable = [
        'material_id', 'roll_code', 'initial_weight_kg', 'current_weight_kg', 'width_mm', 'status',
    ];

    protected function casts(): array
    {
        return [
            'initial_weight_kg' => 'decimal:4',
            'current_weight_kg' => 'decimal:4',
            'width_mm' => 'decimal:2',
        ];
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'roll_id');
    }
}
