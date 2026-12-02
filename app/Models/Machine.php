<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Machine extends Model
{
    protected $fillable = [
        'production_line_id', 'code', 'name', 'process_type',
        'capacity_per_hour', 'standard_sdm', 'is_active', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'capacity_per_hour' => 'decimal:4',
            'standard_sdm' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function productionLine(): BelongsTo
    {
        return $this->belongsTo(ProductionLine::class);
    }
}
