<?php

namespace App\Filament\Pages;

use App\Models\Material;
use App\Services\HoneycombCalculatorService;
use App\Services\ProductionCostService;
use Filament\Pages\Page;

class HppCalculator extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-calculator';

    protected static ?string $navigationGroup = 'Penjualan';

    protected static ?string $navigationLabel = 'Kalkulator Simulasi HPP';

    protected static ?string $title = 'Kalkulator Simulasi HPP & Kapasitas';

    protected static string $view = 'filament.pages.hpp-calculator';

    public string $productCategory = 'BOARD';

    public string $cellCode = 'BL';

    public float $lengthMm = 2000;

    public float $widthMm = 1200;

    public float $thicknessMm = 20;

    public float $rollWidthMm = 1300;

    public float $quantity = 500;

    public string $unit = 'PCS';

    public float $componentPerSet = 6;

    public float $sideAMm = 50;

    public float $sideBMm = 50;

    public float $wastePercentage = 10;

    public float $marginPercentage = 25;

    public float $taxPercentage = 11;

    public ?int $corePaperId = null;

    public ?int $topPaperId = null;

    public ?int $bottomPaperId = null;

    public ?int $glueId = null;

    public float $corePaperPrice = 7750;

    public float $linerPaperPrice = 8500;

    public float $gluePrice = 20000;

    public float $laborRate = 35000;

    public float $opexPerHour = 285000;

    public float $capexPerHour = 425000;

    public float $shippingCost = 0;

    public function mount(): void
    {
        try {
            $this->corePaperId = Material::query()->where('paper_type', 'MEDIUM')->where('gsm', 140)->value('id')
                ?? Material::query()->where('category', 'PAPER_ROLL')->value('id');
            $this->topPaperId = Material::query()->where('paper_type', 'KRAFT')->where('gsm', 200)->value('id')
                ?? Material::query()->where('category', 'PAPER_ROLL')->value('id');
            $this->bottomPaperId = $this->topPaperId;
            $this->glueId = Material::query()->where('category', 'GLUE')->value('id');
        } catch (\Throwable $e) {
            report($e);
            $this->corePaperId = null;
            $this->topPaperId = null;
            $this->bottomPaperId = null;
            $this->glueId = null;
        }
    }

    public function updated(string $property): void
    {
        try {
            if ($property === 'corePaperId' && $this->corePaperId) {
                $material = Material::find($this->corePaperId);
                if ($material) {
                    $this->corePaperPrice = (float) ($material->avg_price ?: 7750);
                    if ($material->roll_width_mm) {
                        $this->rollWidthMm = (float) $material->roll_width_mm;
                    }
                }
            }

            if ($property === 'topPaperId' && $this->topPaperId) {
                $material = Material::find($this->topPaperId);
                if ($material && $material->avg_price) {
                    $this->linerPaperPrice = (float) $material->avg_price;
                }
            }

            if ($property === 'glueId' && $this->glueId) {
                $material = Material::find($this->glueId);
                if ($material && $material->avg_price) {
                    $this->gluePrice = (float) $material->avg_price;
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

    }

    public function getResultProperty(): array
    {
        $paper = fn (?int $id) => $id ? Material::find($id) : null;
        $map = fn (?Material $material) => $material ? [
            'gsm' => (float) $material->gsm,
            'caliper_mm' => (float) $material->caliper_mm,
            'd_alpha' => (float) $material->d_alpha,
            'k_factor' => (float) $material->k_factor,
        ] : [];

        $spec = [
            'product_type' => $this->productCategory,
            'length_mm' => $this->lengthMm,
            'width_mm' => $this->widthMm,
            'thickness_mm' => $this->thicknessMm,
            'roll_width_mm' => $this->rollWidthMm,
            'cell_code' => $this->cellCode,
            'core_paper' => $map($paper($this->corePaperId)),
            'top_paper' => $map($paper($this->topPaperId)),
            'bottom_paper' => $map($paper($this->bottomPaperId)),
            'quantity' => $this->quantity,
            'unit' => $this->unit,
            'component_per_set' => $this->componentPerSet,
            'side_a_mm' => $this->sideAMm,
            'side_b_mm' => $this->sideBMm,
            'waste_percentage' => $this->wastePercentage,
        ];

        try {
            $calc = app(HoneycombCalculatorService::class)->calculate($spec);
            $cost = app(ProductionCostService::class)->calculate($calc, [
                'core_paper_price' => $this->corePaperPrice,
                'liner_paper_price' => $this->linerPaperPrice,
                'glue_price' => $this->gluePrice,
                'labor_rate_per_hour' => $this->laborRate,
                'opex_machine_per_hour' => $this->opexPerHour,
                'capex_machine_per_hour' => $this->capexPerHour,
                'margin_percentage' => $this->marginPercentage,
                'tax_percentage' => $this->taxPercentage,
                'shipping_cost' => $this->shippingCost,
            ]);

            return ['calc' => $calc, 'cost' => $cost];
        } catch (\Throwable $e) {
            report($e);
            \Illuminate\Support\Facades\Log::error('HPP calculator failed', [
                'error' => $e->getMessage(),
            ]);

            return [
                'calc' => [],
                'cost' => [
                    'error' => $e->getMessage(),
                    'unit_label' => 'Pcs',
                    'selling_price_per_unit' => 0,
                    'selling_price_inc_tax' => 0,
                    'hpp_per_unit' => 0,
                    'hpp_per_kg' => 0,
                    'total_order_ex_tax' => 0,
                    'total_profit' => 0,
                    'total_hpp' => 0,
                    'total_opex' => 0,
                    'total_capex' => 0,
                    'cost_core_paper' => 0,
                    'cost_liner_paper' => 0,
                    'cost_glue' => 0,
                    'cost_direct_labor' => 0,
                    'cost_opex_machine' => 0,
                    'cost_pallet' => 0,
                    'cost_indirect_opex' => 0,
                    'total_net_fg_kg' => 0,
                    'total_man_hours' => 0,
                    'total_lead_hours' => 0,
                    'total_sdm' => 0,
                    'pallets_total' => 0,
                    'packing' => ['status' => ''],
                    'stations' => [],
                    'core_paper_gross_kg' => 0,
                    'skin_paper_gross_kg' => 0,
                    'glue_gross_kg' => 0,
                ],
            ];
        }
    }

    public function getPaperOptionsProperty()
    {
        return Material::query()->where('category', 'PAPER_ROLL')->orderBy('name')
            ->get()->mapWithKeys(fn (Material $m) => [$m->id => $m->name.' — '.$m->gsm.' GSM']);
    }

    public function getGlueOptionsProperty()
    {
        return Material::query()->where('category', 'GLUE')->orderBy('name')->pluck('name', 'id');
    }

    public function getCellOptionsProperty(): array
    {
        return collect(config('honeycomb.cells'))
            ->mapWithKeys(fn ($cell) => [$cell['code'] => "{$cell['code']} — {$cell['cell_size_mm']} mm"])
            ->all();
    }
}
