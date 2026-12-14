<?php

namespace App\Services;

/**
 * Menyusun struktur HPP (OPEX + CAPEX) dari hasil HoneycombCalculatorService.
 * Mengikuti computeFullProductCosting() pada prototipe, termasuk pembagian
 * biaya tenaga kerja langsung, OPEX mesin, CAPEX/depresiasi, dan margin harga jual.
 */
class ProductionCostService
{
    public function __construct(private HoneycombCalculatorService $calculator)
    {
    }

    public function calculate(array $calc, array $params = []): array
    {
        $defaults = config('honeycomb.cost_params', []);
        $p = array_merge($defaults, $params);

        $qty = max(0.01, (float) ($calc['input']['quantity'] ?? 1));
        $type = $calc['input']['product_type'] ?? 'BOARD';
        $isHoneycomb = $type === 'CORE';
        $isSiku = $type === 'EDGE_PROTECTOR';
        $isAssembling = in_array($type, ['PALLET', 'DIE_CUT', 'PAPAN_KECIL'], true);

        $coreGross = (float) $calc['core_paper_gross_kg'];
        $linerGross = (float) $calc['skin_paper_gross_kg'];
        $glueGross = (float) $calc['glue_gross_kg'];
        $coreNet = (float) $calc['core_paper_net_kg'];
        $linerNet = (float) $calc['skin_paper_net_kg'];
        $glueNet = (float) $calc['glue_net_kg'];
        $totalNetFg = (float) $calc['total_net_fg_kg'];

        $corePrice = (float) ($p['core_paper_price'] ?? 0);
        $linerPrice = (float) ($p['liner_paper_price'] ?? 0);
        $gluePrice = (float) ($p['glue_price'] ?? 0);
        $laborRate = (float) ($p['labor_rate_per_hour'] ?? 0);
        $opexRate = (float) ($p['opex_machine_per_hour'] ?? 0);
        $capexRate = (float) ($p['capex_machine_per_hour'] ?? 0);
        $indirectPct = (float) ($p['indirect_opex_percentage'] ?? 0) / 100;
        $palletCost = (float) ($p['pallet_cost'] ?? 0);
        $marginPct = min(0.95, max(0, (float) ($p['margin_percentage'] ?? 25) / 100));
        $taxPct = max(0, (float) ($p['tax_percentage'] ?? 11) / 100);
        $shipping = max(0, (float) ($p['shipping_cost'] ?? 0));
        $eurRate = max(100, (float) ($p['eur_rate'] ?? 20000));

        $costCorePaper = $coreGross * $corePrice;
        $costLinerPaper = $linerGross * $linerPrice;
        $costGlue = $glueGross * $gluePrice;
        $costPallet = (float) ($calc['packing']['total_pallets'] ?? 1) * $palletCost;

        $totalManHours = (float) $calc['total_man_hours'];
        $costDirectLabor = $totalManHours * $laborRate;

        $costOpexMachine = 0.0;
        $costCapexMachine = 0.0;
        foreach ($calc['stations'] as $station) {
            $costOpexMachine += (float) $station['hours'] * $opexRate * (float) $station['opex_factor'];
            $costCapexMachine += (float) $station['hours'] * $capexRate * (float) $station['capex_factor'];
        }

        $costIndirectOpex = ($costDirectLabor + $costOpexMachine) * $indirectPct;
        $totalOpex = $costCorePaper + $costLinerPaper + $costGlue + $costPallet
            + $costDirectLabor + $costOpexMachine + $costIndirectOpex;
        $totalCapex = $costCapexMachine;
        $totalHpp = $totalOpex + $totalCapex;

        $wasteKg = max(0, $coreGross - $coreNet) + max(0, $linerGross - $linerNet) + max(0, $glueGross - $glueNet);
        $wasteCost = max(0, $coreGross - $coreNet) * $corePrice
            + max(0, $linerGross - $linerNet) * $linerPrice
            + max(0, $glueGross - $glueNet) * $gluePrice;

        $areaM2 = $isSiku
            ? ((float) $calc['input']['length_mm'] / 1000)
                * (((float) ($calc['input']['side_a_mm'] ?? 50) + (float) ($calc['input']['side_b_mm'] ?? 50) + 2) / 1000)
                * $qty
            : (float) $calc['target_area_m2'];

        // Gunakan unit yang dipilih dari input kalkulator, atau fallback ke default berdasarkan tipe
        $selectedUnit = (float) $calc['input']['quantity'] > 0 && isset($calc['input']['unit']) && $calc['input']['unit']
            ? strtoupper($calc['input']['unit'])
            : null;

        $unitLabel = match (true) {
            $isHoneycomb && in_array($selectedUnit, ['M2', 'METER', 'LAYER'], true) => 'm²',
            $isHoneycomb && $selectedUnit === 'PCS' => 'PCS',
            $isHoneycomb && $selectedUnit === 'SET' => 'SET',
            $type === 'PALLET' => 'Set',
            default => 'Pcs',
        };

        $hppPerUnit = $totalHpp / $qty;
        $hppPerM2 = $areaM2 > 0 ? $totalHpp / $areaM2 : $hppPerUnit;
        $hppPerKg = $totalNetFg > 0 ? $totalHpp / $totalNetFg : $hppPerUnit;

        $shippingPerUnit = $shipping / $qty;
        $sellingPricePerUnit = ($hppPerUnit / max(0.05, 1 - $marginPct)) + $shippingPerUnit;
        $sellingPriceIncTax = $sellingPricePerUnit * (1 + $taxPct);
        $sellingPerM2 = $areaM2 > 0
            ? ($hppPerM2 / max(0.05, 1 - $marginPct)) + ($shipping / $areaM2)
            : $sellingPricePerUnit;
        $sellingPerKg = $totalNetFg > 0
            ? ($hppPerKg / max(0.05, 1 - $marginPct)) + ($shipping / $totalNetFg)
            : $sellingPricePerUnit;

        $totalOrderExTax = $sellingPricePerUnit * $qty;
        $totalOrderIncTax = $sellingPriceIncTax * $qty;
        $totalProfit = $totalOrderExTax - $totalHpp - $shipping;
        // Calculate pcs per pallet for honeycomb board (1 meter height)
        $thicknessMm = max(0.1, (float) ($calc['thickness_mm'] ?? 20));
        $palletHeightMm = 1000; // 1 meter
        $pcsPerPallet = $palletHeightMm / $thicknessMm;
        $pcsPerPalletInt = max(1, (int) floor($pcsPerPallet)); // whole pieces per pallet

        // HPP and selling price per pallet = per-unit values × pcs per pallet
        $hppPerPallet = $hppPerUnit * $pcsPerPalletInt;
        $sellingPricePerUnit = ($hppPerUnit / max(0.05, 1 - $marginPct)) + ($shipping / $qty);
        $sellingPricePerPallet = $sellingPricePerUnit * $pcsPerPalletInt;

        $pallets = max(1, (int) ($calc['packing']['total_pallets'] ?? 1));

        return [
            'quantity' => $qty,
            'unit_label' => $unitLabel,
            'area_m2' => round($areaM2, 4),
            'total_net_fg_kg' => round($totalNetFg, 4),
            'total_gross_material_kg' => (float) $calc['total_gross_material_kg'],
            'waste_kg' => round($wasteKg + (float) ($calc['offcut_weight_kg'] ?? 0), 4),
            'waste_cost' => round($wasteCost, 2),
            'cost_core_paper' => round($costCorePaper, 2),
            'cost_liner_paper' => round($costLinerPaper, 2),
            'cost_glue' => round($costGlue, 2),
            'cost_pallet' => round($costPallet, 2),
            'cost_direct_labor' => round($costDirectLabor, 2),
            'cost_opex_machine' => round($costOpexMachine, 2),
            'cost_indirect_opex' => round($costIndirectOpex, 2),
            'total_opex' => round($totalOpex, 2),
            'total_capex' => round($totalCapex, 2),
            'total_hpp' => round($totalHpp, 2),
            'hpp_per_unit' => round($hppPerUnit, 2),
            'hpp_per_m2' => round($hppPerM2, 2),
            'hpp_per_kg' => round($hppPerKg, 2),
            'hpp_per_pallet' => round($hppPerPallet, 2),
            'selling_price_per_unit' => round($sellingPricePerUnit, 2),
            'selling_price_inc_tax' => round($sellingPriceIncTax, 2),
            'selling_price_per_m2' => round($sellingPerM2, 2),
            'selling_price_per_kg' => round($sellingPerKg, 2),
            'selling_price_per_pallet' => round($sellingPricePerPallet, 2),
            'selling_price_per_pallet_direct' => round($sellingPricePerUnit * $pcsPerPalletInt, 2),
            'total_order_ex_tax' => round($totalOrderExTax, 2),
            'total_order_inc_tax' => round($totalOrderIncTax, 2),
            'total_profit' => round($totalProfit, 2),
            'profit_margin_pct' => round($marginPct * 100, 2),
            'tax_pct' => round($taxPct * 100, 2),
            'shipping_cost' => round($shipping, 2),
            'eur_rate' => $eurRate,
            'selling_price_eur' => round($sellingPricePerUnit / $eurRate, 3),
            'total_man_hours' => $totalManHours,
            'total_lead_hours' => (float) $calc['total_lead_hours'],
            'total_sdm' => (int) $calc['total_sdm'],
            'pallets_total' => $pallets,
            'packing_status' => $calc['packing']['status'] ?? '',
            'stations' => $calc['stations'],
            'pcs_per_pallet' => $pcsPerPalletInt,
        ];
    }

    /** Konversi baris QuotationItem menjadi input kalkulator. */
    public static function specFromQuotationItem($item): array
    {
        $type = match ($item->product_category) {
            'CORE' => 'CORE',
            'PALLET' => 'PALLET',
            'EDGE_PROTECTOR' => 'EDGE_PROTECTOR',
            'DIE_CUT' => 'DIE_CUT',
            'PAPAN_KECIL' => 'PAPAN_KECIL',
            default => 'BOARD',
        };

        $paper = fn ($material) => $material ? [
            'gsm' => (float) $material->gsm,
            'caliper_mm' => (float) $material->caliper_mm,
            'd_alpha' => (float) $material->d_alpha,
            'k_factor' => (float) $material->k_factor,
        ] : [];

        return [
            'product_type' => $type,
            'length_mm' => (float) $item->length_mm,
            'width_mm' => (float) $item->width_mm,
            'thickness_mm' => (float) $item->thickness_mm,
            'roll_width_mm' => (float) ($item->roll_width_mm ?: 1300),
            'cell_code' => $item->cell_code,
            'cell_size_mm' => $item->cell_size_mm,
            'core_paper' => $paper($item->corePaper),
            'top_paper' => $paper($item->topPaper),
            'bottom_paper' => $paper($item->bottomPaper),
            'quantity' => (float) $item->quantity,
            'unit' => strtoupper($item->unit),
            'component_per_set' => (float) $item->component_per_set,
            'side_a_mm' => (float) $item->side_a_mm,
            'side_b_mm' => (float) $item->side_b_mm,
            'waste_percentage' => (float) $item->waste_percentage,
        ];
    }
}
