<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CoreCellFactor extends Model
{
    protected $fillable = [
        'code', 'cell_size_mm', 'b_factor', 'f_factor', 'alpha_deg',
        'paper_gsm', 'core_density_factor', 'pipe_label', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'cell_size_mm' => 'decimal:2',
            'b_factor' => 'decimal:4',
            'f_factor' => 'decimal:4',
            'alpha_deg' => 'decimal:2',
            'paper_gsm' => 'decimal:2',
            'core_density_factor' => 'decimal:4',
            'is_active' => 'boolean',
        ];
    }
}
