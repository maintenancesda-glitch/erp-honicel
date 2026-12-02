<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuotationItem extends Model
{
    protected $fillable = [
        'quotation_id', 'product_id', 'description', 'product_category',
        'length_mm', 'width_mm', 'thickness_mm', 'cell_size_mm', 'cell_code', 'roll_width_mm',
        'core_paper_material_id', 'top_paper_material_id', 'bottom_paper_material_id', 'glue_material_id',
        'quantity', 'unit', 'component_per_set', 'side_a_mm', 'side_b_mm', 'waste_percentage',
        'est_core_weight_kg', 'est_skin_weight_kg', 'est_glue_weight_kg', 'est_total_weight_kg',
        'est_man_hours', 'est_lead_time_hours', 'est_hpp_per_pcs', 'margin_percentage',
        'selling_price_per_pcs', 'subtotal', 'calc_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'length_mm' => 'decimal:2',
            'width_mm' => 'decimal:2',
            'thickness_mm' => 'decimal:2',
            'cell_size_mm' => 'decimal:2',
            'roll_width_mm' => 'decimal:2',
            'quantity' => 'decimal:4',
            'component_per_set' => 'decimal:2',
            'side_a_mm' => 'decimal:2',
            'side_b_mm' => 'decimal:2',
            'waste_percentage' => 'decimal:2',
            'est_core_weight_kg' => 'decimal:4',
            'est_skin_weight_kg' => 'decimal:4',
            'est_glue_weight_kg' => 'decimal:4',
            'est_total_weight_kg' => 'decimal:4',
            'est_man_hours' => 'decimal:4',
            'est_lead_time_hours' => 'decimal:4',
            'est_hpp_per_pcs' => 'decimal:2',
            'margin_percentage' => 'decimal:2',
            'selling_price_per_pcs' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'calc_snapshot' => 'array',
        ];
    }

    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    public function corePaper(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'core_paper_material_id');
    }

    public function topPaper(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'top_paper_material_id');
    }

    public function bottomPaper(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'bottom_paper_material_id');
    }

    public function glue(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'glue_material_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
