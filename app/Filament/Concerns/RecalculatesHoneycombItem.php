<?php

namespace App\Filament\Concerns;

use App\Models\Material;
use App\Services\HoneycombCalculatorService;
use App\Services\ProductionCostService;
use Filament\Forms\Get;
use Filament\Forms\Set;

trait RecalculatesHoneycombItem
{
    /**
     * Hitung ulang snapshot berat, man-hours, HPP, dan harga jual setiap
     * input teknis berubah (reactive form Filament).
     */
    protected static function recalculateItem(Get $get, Set $set): void
    {
        $quantity = (float) ($get('quantity') ?: 0);
        $length = (float) ($get('length_mm') ?: 0);
        $width = (float) ($get('width_mm') ?: 0);
        $thickness = (float) ($get('thickness_mm') ?: 0);

        if ($quantity <= 0 || $length <= 0 || $width <= 0 || $thickness <= 0) {
            return;
        }

        $paper = fn (?int $id) => $id ? Material::find($id) : null;

        $core = $paper($get('core_paper_material_id'));
        $top = $paper($get('top_paper_material_id'));
        $bottom = $paper($get('bottom_paper_material_id'));

        $spec = [
            'product_type' => $get('product_category') ?: 'BOARD',
            'length_mm' => $length,
            'width_mm' => $width,
            'thickness_mm' => $thickness,
            'roll_width_mm' => (float) ($get('roll_width_mm') ?: ($core?->roll_width_mm ?: 1300)),
            'cell_code' => $get('cell_code'),
            'cell_size_mm' => $get('cell_size_mm'),
            'core_paper' => $core ? [
                'gsm' => (float) $core->gsm,
                'caliper_mm' => (float) $core->caliper_mm,
                'd_alpha' => (float) $core->d_alpha,
                'k_factor' => (float) $core->k_factor,
            ] : [],
            'top_paper' => $top ? [
                'gsm' => (float) $top->gsm,
                'caliper_mm' => (float) $top->caliper_mm,
                'd_alpha' => (float) $top->d_alpha,
                'k_factor' => (float) $top->k_factor,
            ] : [],
            'bottom_paper' => $bottom ? [
                'gsm' => (float) $bottom->gsm,
                'caliper_mm' => (float) $bottom->caliper_mm,
                'd_alpha' => (float) $bottom->d_alpha,
                'k_factor' => (float) $bottom->k_factor,
            ] : [],
            'quantity' => $quantity,
            'unit' => $get('unit') ?: 'PCS',
            'component_per_set' => (float) ($get('component_per_set') ?: 1),
            'side_a_mm' => (float) ($get('side_a_mm') ?: 50),
            'side_b_mm' => (float) ($get('side_b_mm') ?: 50),
            'waste_percentage' => (float) ($get('waste_percentage') ?: 10),
        ];

        try {
            $calc = app(HoneycombCalculatorService::class)->calculate($spec);
            $cost = app(ProductionCostService::class)->calculate($calc, [
                'margin_percentage' => (float) ($get('margin_percentage') ?: 25),
                'core_paper_price' => (float) ($core?->avg_price ?: 7750),
                'liner_paper_price' => (float) ($top?->avg_price ?: 8500),
                'glue_price' => (float) ($paper($get('glue_material_id'))?->avg_price ?: 20000),
            ]);

            $set('est_core_weight_kg', $calc['core_paper_net_kg']);
            $set('est_skin_weight_kg', $calc['skin_paper_net_kg']);
            $set('est_glue_weight_kg', $calc['glue_net_kg']);
            $set('est_total_weight_kg', $calc['total_net_fg_kg']);
            $set('est_man_hours', $calc['total_man_hours']);
            $set('est_lead_time_hours', $calc['total_lead_hours']);
            $set('est_hpp_per_pcs', $cost['hpp_per_unit']);
            $set('selling_price_per_pcs', $cost['selling_price_per_unit']);
            $set('subtotal', round($cost['selling_price_per_unit'] * $quantity, 2));
            $set('calc_snapshot', $calc + ['cost' => $cost]);
        } catch (\Throwable $e) {
            report($e);
            \Illuminate\Support\Facades\Log::error('Quotation item recalculation failed', [
                'error' => $e->getMessage(),
            ]);
            \Illuminate\Support\Facades\Notification::make()->title('Kalkulasi gagal')->body($e->getMessage())->danger()->send();
        }
    }

    protected static function updateQuotationTotals(Get $get, Set $set): void
    {
        try {
            $items = $get('items') ?? [];
            $subtotal = collect($items)->sum(fn ($item) => (float) ($item['subtotal'] ?? 0));
            $discount = (float) ($get('discount_percentage') ?: 0);
            $tax = (float) ($get('tax_percentage') ?: 0);

            $set('subtotal', round($subtotal, 2));
            $set('total', round($subtotal * (1 - $discount / 100) * (1 + $tax / 100), 2));
        } catch (\Throwable $e) {
            report($e);
            \Illuminate\Support\Facades\Log::error('Quotation totals update failed', [
                'error' => $e->getMessage(),
            ]);
            \Illuminate\Support\Facades\Notification::make()->title('Gagal update totals')->body($e->getMessage())->danger()->send();
        }
    }
}
