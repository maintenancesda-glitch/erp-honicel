<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductionLine extends Model
{
    protected $fillable = [
        'code', 'name', 'process_type', 'speed_min', 'speed_avg', 'speed_max',
        'efficiency_pct', 'hours_per_day', 'standard_sdm', 'opex_per_hour',
        'capex_per_hour', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'speed_min' => 'decimal:2',
            'speed_avg' => 'decimal:2',
            'speed_max' => 'decimal:2',
            'efficiency_pct' => 'decimal:2',
            'hours_per_day' => 'decimal:2',
            'standard_sdm' => 'integer',
            'opex_per_hour' => 'decimal:2',
            'capex_per_hour' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function machines(): HasMany
    {
        return $this->hasMany(Machine::class);
    }

    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }
}
