<?php

namespace App\Services;

use App\Models\CoreCellFactor;

/**
 * Mesin kalkulasi fisik honeycomb paper.
 *
 * Seluruh rumus diturunkan dari docs/legacy-prototype.html (Kalkulator Mesin ECK,
 * Sheet 1-6): ekspansi geometri hexagonal (Bitzer / Gibson & Ashby), kebutuhan
 * kertas & lem per stasiun, deteksi layer/palet, nested cutting, siku, serta
 * jam mesin dan man-hours.
 */
class HoneycombCalculatorService
{
    private const PROCESS_NAMES = [
        'ECK' => 'Mesin ECK (Core)',
        'LAMINATING' => 'Mesin Laminating',
        'CUTTING' => 'Potong Papan Kecil / CNC',
        'ASSEMBLING' => 'Stasiun Assembling',
        'ANGLEBOARD' => 'Mesin Siku (Angleboard)',
    ];

    public function __construct(private array $config = [])
    {
        $this->config = $config ?: config('honeycomb', []);
    }

    /**
     * Hitung spesifikasi teknis satu produk.
     *
     * @param  array  $input  Dimensi, material, kuantitas & parameter simulasi.
     */
    public function calculate(array $input): array
    {
        $type = strtoupper($input['product_type'] ?? 'BOARD');
        $isHoneycomb = in_array($type, ['CORE', 'HONEYCOMB'], true);
        $isSiku = in_array($type, ['EDGE_PROTECTOR', 'ANGLEBOARD', 'SIKU'], true);
        $isAssembling = in_array($type, ['PALLET', 'ASSEMBLING', 'DIE_CUT', 'PAPAN_KECIL'], true);
        $isLaminated = ! $isHoneycomb && ! $isSiku;

        $sim = array_merge($this->config['sim_params'] ?? [], $input['sim'] ?? []);
        $wastePercentage = (float) ($input['waste_percentage'] ?? $this->config['waste_percentage'] ?? 10);
        $wasteRate = max(0, $wastePercentage) / 100;

        $lengthMm = max(1, (float) ($input['length_mm'] ?? 1000));
        $widthMm = max(1, (float) ($input['width_mm'] ?? 1000));
        $thicknessMm = max(0.1, (float) ($input['thickness_mm'] ?? 20));
        $rollWidthMm = max(100, (float) ($input['roll_width_mm'] ?? 1300));
        $quantity = max(0, (float) ($input['quantity'] ?? 0));
        $defaultUnit = $isHoneycomb ? 'M2' : (in_array($type, ['PALLET', 'ASSEMBLING'], true) ? 'SET' : 'PCS');
        $unit = strtoupper($input['unit'] ?? $defaultUnit);
        $componentPerSet = max(1, (float) ($input['component_per_set'] ?? 1));

        $cell = $this->resolveCell($input);
        $corePaper = $this->normalizePaper($input['core_paper'] ?? []);
        $topPaper = $isHoneycomb || $isSiku
            ? ['gsm' => 0.0, 'caliper_mm' => 0.0]
            : $this->normalizePaper($input['top_paper'] ?? []);
        $bottomPaper = $isHoneycomb || $isSiku
            ? ['gsm' => 0.0, 'caliper_mm' => 0.0]
            : $this->normalizePaper($input['bottom_paper'] ?? []);

        $geometry = $this->geometry($cell, $corePaper, $rollWidthMm, $thicknessMm);

        $targetAreaM2 = $this->targetArea(
            $type, $unit, $quantity, $geometry['area_per_layer_m2'], $geometry['width_out_mm'],
            $lengthMm, $widthMm, $thicknessMm
        );

        // Lebar jadi ECK (W_out) adalah lebar maksimum papan yang bisa dilaminating.
        // Bila lebar papan lebih besar, papan harus disambung beberapa jalur.
        $boardLayout = $this->boardLayout(
            $widthMm, $lengthMm, $quantity, $geometry, $corePaper, $isLaminated, $isAssembling
        );

        // Luas bahan yang benar-benar dilaminating (lebar W_out × jalur), termasuk trim.
        $productionAreaM2 = ($boardLayout['is_flat_board'] && $widthMm > 0)
            ? $targetAreaM2 * ($boardLayout['laminating_width_mm'] / $widthMm)
            : $targetAreaM2;

        $layersExact = $geometry['area_per_layer_m2'] > 0
            ? $productionAreaM2 / $geometry['area_per_layer_m2']
            : 0.0;
        $layersRounded = (int) ceil($layersExact);
        $layersPerPallet = max(1, (int) floor(800 / max(1, $thicknessMm)));
        $fullPallets = intdiv($layersRounded, $layersPerPallet);
        $remainLayers = $layersRounded % $layersPerPallet;
        $remainingQty = max(0, $quantity);

        $areaPaperPerLayer = $geometry['strips_count'] * ($rollWidthMm / 1000) * ($thicknessMm / 1000);
        $eckPaperNet = ($areaPaperPerLayer * $layersRounded * $corePaper['gsm']) / 1000;

        // Lem inti dihitung dari luas area pengeleman per m² core (pitch cell &
        // lebar garis lem), sehingga cell lebih kecil memakai lem lebih banyak.
        $coreGlue = $this->coreGlueApplication($cell, $thicknessMm);
        $producedCoreAreaM2 = $layersRounded * $geometry['area_per_layer_m2'];
        $eckGlueNet = $coreGlue['kg_per_m2'] * $producedCoreAreaM2;

        $eckPaperGross = $eckPaperNet * (1 + $wasteRate);
        $eckGlueGross = $eckGlueNet * (1 + $wasteRate);

        // Compound waste laminating untuk produk papan (core dari ECK ikut terbuang 10% lagi).
        $compoundMultiplier = $isLaminated ? (1 + $wasteRate) : 1.0;

        // --- Stasiun Laminating ---
        $lamPaperNet = 0.0;
        $lamGlueNet = 0.0;
        $lamPaperGross = 0.0;
        $lamGlueGross = 0.0;
        $lamLengthM = 0.0;
        $lamSpeed = 0.0;
        $lamHours = 0.0;

        if ($isLaminated) {
            $lamPaperNet = $productionAreaM2 * (($topPaper['gsm'] + $bottomPaper['gsm']) / 1000);
            $lamPaperGross = $lamPaperNet * (1 + $wasteRate);
            $lamGlueNet = ($eckPaperNet + $eckGlueNet) * 0.25;
            $lamGlueGross = $lamGlueNet * (1 + $wasteRate);

            $boardWidthM = $geometry['width_out_mm'] / 1000;
            $lamLengthM = $boardWidthM > 0 ? ($productionAreaM2 / $boardWidthM) * (1 + $wasteRate) : 0;
            $lamSpeed = round(max(
                (float) $sim['lam_speed_min'],
                min(
                    (float) $sim['lam_speed_max'],
                    (float) $sim['lam_speed_avg'] - ($thicknessMm - 20) * 0.15
                )
            ), 1);
            $lamEffectiveCapacity = $lamSpeed * ((float) $sim['lam_eff'] / 100);
            $lamHours = ($lamLengthM / max(0.1, $lamEffectiveCapacity)) / 60
                / max(1, (float) $sim['lam_lines']);
        }

        // --- Stasiun Potong / CNC / Assembling ---
        $cutting = [
            'master_board_length_mm' => 2440,
            'yield_per_master_board' => 1,
            'master_boards_needed' => 0,
            'knife_count' => 1,
            'passes' => 1,
            'offcut_width_mm' => 0,
            'offcut_length_mm' => 0,
            'offcut_area_m2' => 0.0,
            'offcut_weight_kg' => 0.0,
            'speed' => (float) $sim['pot_speed_base'],
            'distance_m' => 0.0,
            'hours_total' => 0.0,
            'hours_wall' => 0.0,
        ];
        $assemblyHours = 0.0;
        $assemblyGlueNet = 0.0;
        $assemblyCapacityPerHour = 0.0;

        if ($isAssembling && $remainingQty > 0) {
            $cutting = $this->nestedCutting(
                $type, $targetAreaM2, $quantity, $componentPerSet, $lengthMm, $widthMm,
                $thicknessMm, $geometry['width_out_mm'], $wasteRate, $sim,
                $eckPaperGross * $compoundMultiplier + $eckGlueGross * $compoundMultiplier + $lamPaperGross + $lamGlueGross
            );

            if ($type === 'PALLET' || $type === 'ASSEMBLING') {
                $assemblyCapacityPerHour = (60 / max(0.5, (float) $sim['asm_time_per_set']))
                    * max(1, (float) $sim['asm_lines'])
                    * ((float) $sim['asm_eff'] / 100);
                $assemblyHours = $quantity / max(0.1, $assemblyCapacityPerHour);
                $assemblyGlueNet = ($eckPaperNet + $eckGlueNet) * 0.05;
            }
        }

        // --- Stasiun Siku / Angleboard ---
        $sikuCapacity = 0.0;
        $siku = [
            'chip_width_mm' => 0.0,
            'linear_width_mm' => 0.0,
            'plies' => 0,
            'chip_kg' => 0.0,
            'skin_kg' => 0.0,
            'glue_kg' => 0.0,
            'length_m' => 0.0,
            'speed' => 0.0,
            'hours' => 0.0,
        ];

        if ($isSiku && $remainingQty > 0) {
            $sides = $this->sikuMaterialWidths(
                (float) ($input['side_a_mm'] ?? 50),
                (float) ($input['side_b_mm'] ?? 50)
            );
            $lengthPerPcsM = $lengthMm / 1000;
            $netLengthM = $lengthPerPcsM * $quantity;
            $siku['length_m'] = $netLengthM * (1 + $wasteRate);
            $siku['chip_width_mm'] = $sides['chip_mm'];
            $siku['linear_width_mm'] = $sides['linear_mm'];

            $chipPaper = $this->normalizePaper($input['core_paper'] ?? []);
            $skinPaper = $this->normalizePaper($input['top_paper'] ?? []);
            $glueLayerPerPly = 0.06;
            $siku['plies'] = (int) max(1, round(
                ($thicknessMm - $skinPaper['caliper_mm']) / ($chipPaper['caliper_mm'] + $glueLayerPerPly)
            ));

            $chipAreaM2 = ($sides['chip_mm'] / 1000) * $netLengthM * $siku['plies'];
            $skinAreaM2 = ($sides['linear_mm'] / 1000) * $netLengthM;
            $chipNet = ($chipAreaM2 * $chipPaper['gsm']) / 1000;
            $skinNet = ($skinAreaM2 * $skinPaper['gsm']) / 1000;
            $sikuGlueNet = ($chipNet + $skinNet) * (0.15 / 0.85);

            $siku['chip_kg'] = $chipNet * (1 + $wasteRate);
            $siku['skin_kg'] = $skinNet * (1 + $wasteRate);
            $siku['glue_kg'] = $sikuGlueNet * (1 + $wasteRate);

            $rawSikuSpeed = (float) $sim['siku_speed_min']
                + (($lengthMm - 500) / (2000 - 500)) * ((float) $sim['siku_speed_max'] - (float) $sim['siku_speed_min'])
                - max(0, $thicknessMm - 4.5) * 0.5;
            $siku['speed'] = round(max(
                (float) $sim['siku_speed_min'],
                min((float) $sim['siku_speed_max'], $rawSikuSpeed)
            ), 1);
            $sikuCapacity = $siku['speed'] * ((float) $sim['siku_eff'] / 100);
            $siku['hours'] = ($siku['length_m'] / max(0.1, $sikuCapacity)) / 60
                / max(1, (float) $sim['siku_lines']);
        }

        // --- Rekap routing & SDM ---
        $stations = [];
        $prepHours = 0.25;

        if (! $isSiku) {
            $eckSpeed = $this->eckSpeed($thicknessMm, $corePaper['caliper_mm'], $sim);
            $eckEffectiveCapacity = $eckSpeed * ((float) $sim['eck_eff'] / 100);
            $totalPlies = (int) ceil($layersRounded * $geometry['strips_count'] * (1 + $wasteRate));
            $totalCuts = (int) ceil($totalPlies / max(1, (float) $sim['eck_rolls']));
            $eckHours = ($remainingQty <= 0 || $targetAreaM2 <= 0)
                ? 0.0
                : ($totalCuts / max(1.0, $eckEffectiveCapacity)) / 60;

            $stations[] = $this->station('ECK', $eckHours + ($isHoneycomb ? $prepHours : $prepHours * 0.5), (int) $sim['eck_sdm'], 1.0, 1.0, [
                'speed' => $eckSpeed, 'speed_unit' => 'strip/menit',
                'capacity' => round($eckEffectiveCapacity, 1), 'capacity_unit' => 'potong/jam',
                'lines' => max(1, (int) $sim['eck_rolls']),
                'extra' => number_format($totalPlies, 0, ',', '.').' ply → '.number_format($totalCuts, 0, ',', '.').' potong',
            ]);
        }

        if ($isLaminated) {
            $stations[] = $this->station('LAMINATING', $lamHours + $prepHours * 0.5, (int) $sim['lam_sdm'], 0.95, 0.90, [
                'speed' => $lamSpeed, 'speed_unit' => 'm/menit',
                'capacity' => round($lamEffectiveCapacity, 1), 'capacity_unit' => 'm/jam',
                'lines' => max(1, (int) $sim['lam_lines']),
                'extra' => 'Lari '.number_format($lamLengthM, 0, ',', '.').' m @ lebar '
                    .number_format($boardLayout['laminating_width_mm'], 0, ',', '.').' mm',
            ]);
        }

        if ($isAssembling) {
            $stations[] = $this->station('CUTTING', $cutting['hours_wall'] + $prepHours * 0.3, (int) $sim['pot_sdm'], 0.45, 0.40, [
                'speed' => $cutting['speed'], 'speed_unit' => 'm/menit',
                'capacity' => round($cutting['speed'] * ((float) $sim['pot_eff'] / 100), 1), 'capacity_unit' => 'm/jam',
                'lines' => max(1, (int) $sim['pot_machines']),
                'extra' => number_format($cutting['master_boards_needed'], 0, ',', '.').' papan induk',
            ]);
        }

        if ($type === 'PALLET' || $type === 'ASSEMBLING') {
            $stations[] = $this->station('ASSEMBLING', $assemblyHours + $prepHours * 0.3, (int) $sim['asm_sdm'], 0.25, 0.15, [
                'speed' => null, 'speed_unit' => null,
                'capacity' => round($assemblyCapacityPerHour, 1), 'capacity_unit' => 'set/jam',
                'lines' => max(1, (int) $sim['asm_lines']),
                'extra' => $componentPerSet.' komponen/set',
            ]);
        }

        if ($isSiku) {
            $stations[] = $this->station('ANGLEBOARD', $siku['hours'] + $prepHours, (int) $sim['siku_sdm'], 0.70, 0.65, [
                'speed' => $siku['speed'], 'speed_unit' => 'm/menit',
                'capacity' => round($sikuCapacity, 1), 'capacity_unit' => 'm/jam',
                'lines' => max(1, (int) $sim['siku_lines']),
                'extra' => number_format($siku['length_m'], 0, ',', '.').' m',
            ]);
        }

        $totalLeadHours = array_sum(array_column($stations, 'hours'));
        $totalManHours = array_sum(array_map(fn ($s) => $s['hours'] * $s['sdm'], $stations));

        // --- Rekap material (net & bruto) ---
        if ($isSiku) {
            $coreNet = $siku['chip_kg'] / (1 + $wasteRate);
            $skinNet = $siku['skin_kg'] / (1 + $wasteRate);
            $glueNet = $siku['glue_kg'] / (1 + $wasteRate);
            $coreGross = $siku['chip_kg'];
            $skinGross = $siku['skin_kg'];
            $glueGross = $siku['glue_kg'];
        } else {
            $coreNet = $eckPaperNet;
            $coreGross = $eckPaperNet * (1 + $wasteRate) * $compoundMultiplier;
            $skinNet = $lamPaperNet;
            $skinGross = $lamPaperGross;
            $glueNet = $eckGlueNet + $lamGlueNet + $assemblyGlueNet;
            $glueGross = ($eckGlueNet * (1 + $wasteRate) * $compoundMultiplier)
                + (($lamGlueNet + $assemblyGlueNet) * (1 + $wasteRate));
        }

        $totalNetFgKg = $coreNet + $skinNet + $glueNet;
        $totalGrossMaterialKg = $coreGross + $skinGross + $glueGross;
        $wasteKg = max(0, $totalGrossMaterialKg - $totalNetFgKg);
        $offcutWeightKg = $isAssembling ? $cutting['offcut_weight_kg'] : 0.0;

        $packing = $this->palletPacking([
            'product_type' => $type,
            // Core ECK dipacking per layer, bukan per m2, sehingga jumlah layer
            // hasil konversi area yang dipakai untuk menghitung palet.
            'quantity' => $quantity,
            'layers' => $type === 'CORE' ? $layersRounded : null,
            'length_mm' => $lengthMm,
            'width_mm' => $widthMm,
            'thickness_mm' => $thicknessMm,
            'side_a_mm' => (float) ($input['side_a_mm'] ?? 50),
            'side_b_mm' => (float) ($input['side_b_mm'] ?? 50),
            'unit' => $unit,
        ]);

        return [
            'input' => [
                'product_type' => $type,
                'length_mm' => $lengthMm,
                'width_mm' => $widthMm,
                'thickness_mm' => $thicknessMm,
                'roll_width_mm' => $rollWidthMm,
                'quantity' => $quantity,
                'unit' => $unit,
                'component_per_set' => $componentPerSet,
                'waste_percentage' => $wastePercentage,
                'cell_code' => $cell['code'],
                'cell_size_mm' => $cell['cell_size_mm'],
            ],
            'cell' => $cell,
            'paper' => $corePaper,
            'geometry' => $geometry,
            'target_area_m2' => round($targetAreaM2, 4),
            'material_area_m2' => round($productionAreaM2, 4),
            'board_layout' => $boardLayout,
            'layers_exact' => round($layersExact, 4),
            'layers_rounded' => $layersRounded,
            'layers_per_pallet' => $layersPerPallet,
            'full_pallets' => $fullPallets,
            'remaining_layers' => $remainLayers,
            'pallet_status' => static::palletStatusText($fullPallets, $remainLayers, $layersPerPallet, 'layer'),
            'pallets_total' => max(1, (int) ceil($layersRounded / $layersPerPallet)),
            'stack_height_mm' => round(min($layersRounded, $layersPerPallet) * $thicknessMm, 1),
            'area_paper_per_layer_m2' => round($areaPaperPerLayer, 4),
            'core_paper_net_kg' => round($coreNet, 4),
            'skin_paper_net_kg' => round($skinNet, 4),
            'glue_net_kg' => round($glueNet, 4),
            'glue_kg_per_m2' => round((float) $coreGlue['kg_per_m2'], 4),
            'glue_application' => $coreGlue,
            'total_net_fg_kg' => round($totalNetFgKg, 4),
            'core_paper_gross_kg' => round($coreGross, 4),
            'skin_paper_gross_kg' => round($skinGross, 4),
            'glue_gross_kg' => round($glueGross, 4),
            'total_gross_material_kg' => round($totalGrossMaterialKg, 4),
            'waste_kg' => round($wasteKg + $offcutWeightKg, 4),
            'offcut_weight_kg' => round($offcutWeightKg, 4),
            'eck' => [
                'speed' => $eckSpeed ?? 0,
                'total_plies' => $totalPlies ?? 0,
                'total_cuts' => $totalCuts ?? 0,
                'hours' => round($stations[0]['hours'] ?? 0, 4),
            ],
            'laminating' => [
                'speed' => $lamSpeed,
                'length_m' => round($lamLengthM, 2),
                'paper_net_kg' => round($lamPaperNet, 4),
                'paper_gross_kg' => round($lamPaperGross, 4),
                'glue_net_kg' => round($lamGlueNet, 4),
                'glue_gross_kg' => round($lamGlueGross, 4),
                'hours' => round($lamHours, 4),
            ],
            'cutting' => $cutting,
            'assembly' => [
                'component_per_set' => $componentPerSet,
                'hours' => round($assemblyHours, 4),
                'glue_net_kg' => round($assemblyGlueNet, 4),
            ],
            'siku' => $siku,
            'stations' => $stations,
            'total_lead_hours' => round($totalLeadHours, 4),
            'lead_days' => max(0.1, round($totalLeadHours / 8, 2)),
            'total_man_hours' => round($totalManHours, 4),
            'total_sdm' => array_sum(array_column($stations, 'sdm')),
            'packing' => $packing,
            'material_requirements' => $this->materialRequirements(
                $isSiku, $coreGross, $skinGross, $glueGross
            ),
        ];
    }

    /** Daftar kebutuhan material (kg) untuk SPK. */
    private function materialRequirements(bool $isSiku, float $core, float $skin, float $glue): array
    {
        $requirements = [
            ['role' => 'CORE_PAPER', 'label' => $isSiku ? 'Kertas Chip' : 'Kertas Core/Medium', 'weight_kg' => round($core, 4)],
        ];

        if ($skin > 0) {
            $requirements[] = ['role' => 'SKIN_PAPER', 'label' => 'Kertas Liner/Skin', 'weight_kg' => round($skin, 4)];
        }

        $requirements[] = ['role' => 'GLUE', 'label' => 'Lem', 'weight_kg' => round($glue, 4)];

        return $requirements;
    }

    private function station(string $process, float $hours, int $sdm, float $opexFactor, float $capexFactor, array $detail = []): array
    {
        return array_merge([
            'process' => $process,
            'name' => self::PROCESS_NAMES[$process] ?? $process,
            'hours' => round(max(0, $hours), 4),
            'sdm' => max(1, $sdm),
            'opex_factor' => $opexFactor,
            'capex_factor' => $capexFactor,
            'speed' => null,
            'speed_unit' => null,
            'capacity' => null,
            'capacity_unit' => null,
            'lines' => null,
            'extra' => null,
        ], $detail);
    }

    /**
     * Kesesuaian lebar produk dengan lebar jadi ECK (W_out).
     *
     * Mesin ECK hanya menghasilkan lembaran selebar W_out (lebar roll × faktor
     * ekspansi × k_factor kertas). Papan yang lebih lebar harus disambung
     * beberapa jalur, sehingga lebar laminating = jalur × W_out dan menyisakan
     * trim di tepi.
     */
    private function boardLayout(
        float $widthMm, float $lengthMm, float $quantity, array $geometry,
        array $paper, bool $isLaminated, bool $isAssembling
    ): array {
        $eckWidthMm = max(0.1, (float) $geometry['width_out_mm']);
        $isFlatBoard = $isLaminated && ! $isAssembling;
        $lanes = $isFlatBoard ? max(1, (int) ceil($widthMm / $eckWidthMm)) : 1;
        $laminatingWidthMm = $isFlatBoard ? $lanes * $eckWidthMm : $eckWidthMm;
        $trimWidthMm = $isFlatBoard ? max(0, $laminatingWidthMm - $widthMm) : 0.0;
        $trimAreaM2 = $isFlatBoard ? $quantity * ($lengthMm / 1000) * ($trimWidthMm / 1000) : 0.0;
        $fits = $widthMm <= $eckWidthMm + 0.5;

        $ratio = (float) $geometry['expansion_ratio'] * ((float) ($paper['k_factor'] ?: 1));
        $requiredRollMm = $isLaminated && $ratio > 0 ? (int) ceil($widthMm / $ratio) : 0;

        $message = null;

        if ($isLaminated && ! $fits) {
            $message = 'Lebar papan '.number_format($widthMm, 0, ',', '.').' mm melebihi lebar jadi ECK '
                .number_format($eckWidthMm, 1, ',', '.').' mm. '
                .($isFlatBoard
                    ? 'Papan harus disambung '.$lanes.' jalur (lebar laminating '
                        .number_format($laminatingWidthMm, 0, ',', '.').' mm, trim '
                        .number_format($trimWidthMm, 0, ',', '.').' mm/lembar), atau pakai lebar roll minimal '
                        .number_format($requiredRollMm, 0, ',', '.').' mm.'
                    : 'Periksa dimensi komponen atau pakai lebar roll minimal '
                        .number_format($requiredRollMm, 0, ',', '.').' mm.');
        }

        return [
            'is_flat_board' => $isFlatBoard,
            'fits' => $fits,
            'eck_width_mm' => round($eckWidthMm, 2),
            'product_width_mm' => round($widthMm, 2),
            'required_roll_mm' => $requiredRollMm,
            'lanes' => $lanes,
            'laminating_width_mm' => round($laminatingWidthMm, 2),
            'trim_width_mm' => round($trimWidthMm, 2),
            'trim_area_m2' => round($trimAreaM2, 4),
            'message' => $message,
        ];
    }

    private function geometry(array $cell, array $paper, float $rollWidthMm, float $thicknessMm): array
    {
        $kLoft = 1.15;
        $caliper = $paper['caliper_mm'] > 0 ? $paper['caliper_mm'] : 0.225;
        $thicknessUnexpanded = $caliper * $kLoft;
        $alpha = deg2rad($cell['alpha_deg'] + $paper['d_alpha']);
        $periodHalf = $cell['b_factor'] + $cell['f_factor'];
        $expansionRatio = $periodHalf > 0
            ? ($cell['b_factor'] + $cell['f_factor'] * cos($alpha)) / $periodHalf
            : 1.0;

        $widthOut = $rollWidthMm * $expansionRatio * ($paper['k_factor'] ?: 1);
        $expansionFactorL = $thicknessUnexpanded > 0
            ? ($cell['f_factor'] * sin($alpha)) / $thicknessUnexpanded
            : 0.0;

        return [
            'effective_alpha_deg' => round($cell['alpha_deg'] + $paper['d_alpha'], 2),
            'expansion_ratio' => round($expansionRatio, 4),
            'width_out_mm' => round($widthOut, 2),
            'width_out_rounded_mm' => (int) round($widthOut),
            'shrink_pct' => round((($rollWidthMm - $widthOut) / $rollWidthMm) * 100, 2),
            'strips_count' => round(1000 / max(0.0001, $thicknessUnexpanded), 2),
            'expansion_factor_l' => round($expansionFactorL, 4),
            'cut_length_m' => round($expansionFactorL, 4),
            'area_per_layer_m2' => round(($widthOut / 1000) * $expansionFactorL, 4),
            'target_thickness_mm' => $thicknessMm,
        ];
    }

    private function eckSpeed(float $thicknessMm, float $caliperMm, array $sim): float
    {
        $raw = (float) $sim['eck_speed_avg']
            - ($thicknessMm - 20) * 4
            - (($caliperMm ?: 0.225) - 0.225) * 200;

        return round(max((float) $sim['eck_speed_min'], min((float) $sim['eck_speed_max'], $raw)));
    }

    private function targetArea(
        string $type, string $unit, float $quantity, float $areaPerLayer,
        float $widthOutMm, float $lengthMm, float $widthMm, float $thicknessMm
    ): float {
        if ($quantity <= 0) {
            return 0.0;
        }

        $boardArea = ($lengthMm / 1000) * ($widthMm / 1000);

        return match (true) {
            $type === 'CORE' => match ($unit) {
                'METER' => $quantity * ($widthOutMm / 1000),
                'LAYER' => $quantity * $areaPerLayer,
                'PALLET' => $quantity * max(1, (int) floor(800 / max(1, $thicknessMm))) * $areaPerLayer,
                default => $quantity,
            },
            in_array($type, ['BOARD', 'PALLET', 'DIE_CUT', 'PAPAN_KECIL', 'EDGE_PROTECTOR'], true) => match ($unit) {
                'METER' => $quantity * ($lengthMm / 1000),
                'PALLET' => $boardArea * $quantity * max(1, (int) floor(1000 / max(1, $thicknessMm))),
                default => $boardArea * $quantity,
            },
            default => $quantity,
        };
    }

    /**
     * Rencana potong satu papan induk: kolom, baris, pisau, pass, dan jarak
     * lintasan. Dipakai kalkulator HPP dan perhitungan OEE mesin Potong agar
     * keduanya memakai angka yang sama (sheet 5 workbook PPIC).
     *
     * @return array{master_board_length_mm: float, across_mm: float, along_mm: float, cols_across: int, rows_along: int, yield: int, knives: int, pass_across: int, pass_along: int, passes: int, distance_per_board_m: float, speed: float}
     */
    public static function cuttingPlan(
        float $widthOutMm, float $pieceLengthMm, float $pieceWidthMm, float $thicknessMm, array $sim
    ): array {
        $widthOutMm = max(1.0, $widthOutMm);
        $pieceLength = max(1.0, $pieceLengthMm);
        $pieceWidth = max(1.0, $pieceWidthMm);

        $lanesW = (int) floor($widthOutMm / $pieceWidth);
        $lanesL = (int) floor($widthOutMm / $pieceLength);
        $orientationNormal = ($lanesW * $pieceWidth) >= ($lanesL * $pieceLength);
        $across = $orientationNormal ? $pieceWidth : $pieceLength;
        $along = $orientationNormal ? $pieceLength : $pieceWidth;
        $colsAcross = max(1, (int) floor($widthOutMm / $across));

        $minLam = (float) ($sim['pot_min_board_length_mm'] ?? 1200);
        $maxLam = (float) ($sim['pot_max_board_length_mm'] ?? 3600);
        $targetLam = (float) ($sim['pot_target_board_length_mm'] ?? 2440);
        $rowsTarget = max((int) ceil($minLam / $along), (int) round($targetLam / $along));
        $rowsAlong = max(1, min((int) floor($maxLam / $along), $rowsTarget));

        $masterBoardLength = $rowsAlong * $along;
        $yield = max(1, $colsAcross * $rowsAlong);

        $cutsAcross = max(0, $colsAcross - 1);
        $cutsAlong = max(0, $rowsAlong - 1);
        $maxKnives = (int) ($sim['pot_max_knives'] ?? 9);
        $knives = (int) min($maxKnives, max(1, max($cutsAcross, $cutsAlong)));
        $passAcross = $cutsAcross > 0 ? (int) ceil($cutsAcross / $knives) : 0;
        $passAlong = $cutsAlong > 0 ? (int) ceil($cutsAlong / $knives) : 0;
        $passes = max(1, $passAcross + $passAlong);

        $distancePerBoard = ($passAcross * ($masterBoardLength / 1000))
            + ($passAlong * ($widthOutMm / 1000));

        $speed = round(max(6, min(25,
            (float) ($sim['pot_speed_base'] ?? 15) - ($knives - 1) * 0.4 - max(0, $thicknessMm - 20) * 0.15
        )), 1);

        return [
            'master_board_length_mm' => (float) $masterBoardLength,
            'across_mm' => (float) $across,
            'along_mm' => (float) $along,
            'cols_across' => $colsAcross,
            'rows_along' => $rowsAlong,
            'yield' => $yield,
            'knives' => $knives,
            'pass_across' => $passAcross,
            'pass_along' => $passAlong,
            'passes' => $passes,
            'distance_per_board_m' => (float) $distancePerBoard,
            'speed' => (float) $speed,
        ];
    }

    private function nestedCutting(
        string $type, float $targetAreaM2, float $quantity, float $componentPerSet,
        float $lengthMm, float $widthMm, float $thicknessMm, float $widthOutMm,
        float $wasteRate, array $sim, float $totalMaterialKg
    ): array {
        $qtyCut = ($type === 'PALLET' || $type === 'ASSEMBLING')
            ? $quantity * $componentPerSet
            : $quantity;
        $pieceLength = $lengthMm;
        $pieceWidth = $widthMm;
        $wasteRate = $wasteRate ?: 0.10;

        $plan = self::cuttingPlan($widthOutMm, $pieceLength, $pieceWidth, $thicknessMm, $sim);

        $masterBoardLength = $plan['master_board_length_mm'];
        $colsAcross = $plan['cols_across'];
        $rowsAlong = $plan['rows_along'];
        $across = $plan['across_mm'];
        $along = $plan['along_mm'];
        $yield = $plan['yield'];
        $knives = $plan['knives'];
        $passes = $plan['passes'];
        $masterBoardsNeeded = (int) ceil(($qtyCut / $yield) * (1 + $wasteRate));

        $distanceM = $masterBoardsNeeded * $plan['distance_per_board_m'];
        $speed = $plan['speed'];
        $effectiveCapacity = $speed * ((float) $sim['pot_eff'] / 100);
        $handlingMinutes = $masterBoardsNeeded * (float) $sim['pot_handling'];
        $hoursTotal = (($distanceM / max(0.1, $effectiveCapacity)) + $handlingMinutes) / 60;
        $hoursWall = $hoursTotal / max(1, (float) $sim['pot_machines']);

        $offcutWidth = max(0, (int) round($widthOutMm - $colsAcross * $across));
        $offcutLength = max(0, (int) round($masterBoardLength - $rowsAlong * $along));
        $masterArea = ($masterBoardLength / 1000) * ($widthOutMm / 1000);
        $usedArea = $yield * ($lengthMm / 1000) * ($widthMm / 1000);
        $offcutArea = round($masterBoardsNeeded * max(0, $masterArea - $usedArea), 2);
        $offcutWeight = ($masterBoardsNeeded > 0 && $masterArea > 0 && $targetAreaM2 > 0)
            ? round($offcutArea * ($totalMaterialKg / ($masterBoardsNeeded * $masterArea)))
            : 0.0;

        return [
            'master_board_length_mm' => $masterBoardLength,
            'yield_per_master_board' => $yield,
            'master_boards_needed' => $masterBoardsNeeded,
            'knife_count' => $knives,
            'passes' => $passes,
            'offcut_width_mm' => $offcutWidth,
            'offcut_length_mm' => $offcutLength,
            'offcut_area_m2' => $offcutArea,
            'offcut_weight_kg' => $offcutWeight,
            'speed' => $speed,
            'distance_m' => round($distanceM),
            'hours_total' => round($hoursTotal, 4),
            'hours_wall' => round($hoursWall, 4),
        ];
    }

    /** @return array{chip_mm: float, linear_mm: float} */
    public function sikuMaterialWidths(float $sideA, float $sideB): array
    {
        $a = max(1, $sideA);
        $b = max(1, $sideB);

        foreach ($this->config['siku_widths'] ?? [] as $row) {
            if (($row['a'] == $a && $row['b'] == $b) || ($row['a'] == $b && $row['b'] == $a)) {
                return ['chip_mm' => (float) $row['chip'], 'linear_mm' => (float) $row['linear']];
            }
        }

        $sum = $a + $b;

        return [
            'chip_mm' => (float) max(10, ($sum % 10 === 0 && (($sum / 10) % 2 === 0)) ? ($sum - 8) : ($sum - 10)),
            'linear_mm' => (float) round(2 * $sum),
        ];
    }

    /** Packing standar: palet 1200 x 1000 mm (max 1000 mm), ECK max 800 mm. */
    public function palletPacking(array $input): array
    {
        $type = strtoupper($input['product_type'] ?? 'BOARD');
        $qty = max(0, (float) ($input['quantity'] ?? 0));
        $pallet = $this->config['pallet'] ?? [];
        $palletLength = (float) ($pallet['length_mm'] ?? 1200);
        $palletWidth = (float) ($pallet['width_mm'] ?? 1000);
        $maxHeight = (float) ($pallet['max_height_mm'] ?? 1000);

        if ($type === 'CORE') {
            $thickness = max(1, (float) ($input['thickness_mm'] ?? 18.5));
            $maxLayers = max(1, (int) floor(($pallet['eck_max_height_mm'] ?? 800) / $thickness));
            // `layers` = jumlah layer hasil konversi (m2/layer, layer, palet).
            // Fallback ke kuantitas mentah bila pemanggil belum mengonversi.
            $layers = isset($input['layers']) && $input['layers'] !== null
                ? (int) ceil((float) $input['layers'])
                : (int) ceil($qty);
            $full = intdiv($layers, $maxLayers);
            $remain = $layers % $maxLayers;
            $total = $layers > 0 ? (int) ceil($layers / $maxLayers) : 0;
            $height = round(min($layers, $maxLayers) * $thickness, 1);

            return [
                'pallet_size' => 'Standard Palet ECK (Max H 800 mm)',
                'columns_per_layer' => 1,
                'max_layers' => $maxLayers,
                'max_per_pallet' => $maxLayers,
                'full_pallets' => $full,
                'remaining_units' => $remain,
                'total_pallets' => $total,
                'height_actual_mm' => $height,
                'max_height_mm' => 800,
                'is_oversize' => false,
                'unit_label' => 'layer',
                'status' => static::palletStatusText($full, $remain, $maxLayers, 'layer'),
            ];
        }

        $length = max(1, (float) ($input['length_mm'] ?? 1000));
        $width = max(1, (float) ($input['width_mm'] ?? 1000));
        $thickness = max(0.5, (float) ($input['thickness_mm'] ?? 20));
        $unitLabel = strtoupper($input['unit'] ?? 'PCS') === 'SET' ? 'Set' : 'Pcs';

        if ($type === 'EDGE_PROTECTOR') {
            $sideA = max(1, (float) ($input['side_a_mm'] ?? 50));
            $sideB = max(1, (float) ($input['side_b_mm'] ?? 50));
            $width = max($sideA, $sideB);
            $thickness = max(1, $thickness * 1.35);
            $unitLabel = 'Pcs';
        }

        $option1 = (int) floor($palletLength / $length) * (int) floor($palletWidth / $width);
        $option2 = (int) floor($palletLength / $width) * (int) floor($palletWidth / $length);
        $columns = max($option1, $option2);
        $isOversize = $columns === 0;
        $effectiveColumns = $isOversize ? 1 : $columns;

        $maxLayers = max(1, (int) floor($maxHeight / $thickness));
        $maxPerPallet = max(1, $effectiveColumns * $maxLayers);

        $qtyInt = (int) ceil($qty);
        $full = intdiv($qtyInt, $maxPerPallet);
        $remain = $qtyInt % $maxPerPallet;
        $total = $qtyInt > 0 ? (int) ceil($qtyInt / $maxPerPallet) : 0;
        $layersNeeded = $qtyInt > 0
            ? min($maxLayers, (int) ceil(min($qtyInt, $maxPerPallet) / $effectiveColumns))
            : 0;

        return [
            'pallet_size' => $isOversize ? 'Palet Panjang/Besar (Batas Tinggi 1000 mm)' : '1200 x 1000 x 1000 mm',
            'columns_per_layer' => $effectiveColumns,
            'max_layers' => $maxLayers,
            'max_per_pallet' => $maxPerPallet,
            'full_pallets' => $full,
            'remaining_units' => $remain,
            'total_pallets' => $total,
            'height_actual_mm' => round($layersNeeded * $thickness, 1),
            'max_height_mm' => $maxHeight,
            'is_oversize' => $isOversize,
            'unit_label' => $unitLabel,
            'status' => $qtyInt <= 0
                ? "0 palet (isi {$maxPerPallet} {$unitLabel}/palet)"
                : ($remain === 0
                    ? "{$full} palet pas (0 {$unitLabel} lebih)"
                    : "{$full} palet lebih {$remain} {$unitLabel}"),
        ];
    }

    /**
     * Teks status palet: palet penuh + sisa layer/unit. Palet yang belum penuh
     * tetap dihitung sebagai 1 palet supaya jumlah palet tidak terbaca nol.
     */
    public static function palletStatusText(int $fullPallets, int $remain, int $perPallet, string $unit = 'layer'): string
    {
        $perPallet = max(1, $perPallet);

        if ($fullPallets <= 0 && $remain <= 0) {
            return '0 palet';
        }

        if ($remain === 0) {
            return "{$fullPallets} palet pas (0 {$unit} lebih)";
        }

        if ($fullPallets === 0) {
            return "1 palet ({$remain} dari {$perPallet} {$unit})";
        }

        return "{$fullPallets} palet lebih {$remain} {$unit}";
    }

    /**
     * Kebutuhan lem inti per m² core dari geometri cell.
     *
     * Panjang garis lem per m² core = faktor_hex × tebal / pitch². Luas area
     * pengeleman = panjang garis × lebar garis (rasio lebar terhadap pitch),
     * lalu dikonversi ke kg memakai gramatur lem basah. Hasilnya kg/m² core.
     */
    public function coreGlueApplication(array $cell, float $thicknessMm): array
    {
        $glue = $this->config['glue_application'] ?? [];
        $spreadGsm = max(0, (float) ($glue['core_spread_gsm'] ?? 150));
        $lineRatio = max(0.01, (float) ($glue['glue_line_width_ratio'] ?? 0.20));
        $lineFactor = max(1, (float) ($glue['glue_line_factor'] ?? 2.31));

        $pitchMm = max(0.1, (float) $cell['cell_size_mm']);
        $lineWidthMm = $pitchMm * $lineRatio;
        $pitchM = $pitchMm / 1000;
        $thicknessM = max(0.001, $thicknessMm / 1000);

        $glueLineLengthPerM2 = $lineFactor * $thicknessM / ($pitchM * $pitchM);
        $bondedAreaPerM2 = $glueLineLengthPerM2 * ($lineWidthMm / 1000);
        $kgPerM2 = $bondedAreaPerM2 * ($spreadGsm / 1000);

        return [
            'pitch_mm' => round($pitchMm, 2),
            'glue_line_width_mm' => round($lineWidthMm, 2),
            'glue_line_length_m_per_m2' => round($glueLineLengthPerM2, 2),
            'bonded_area_m2_per_m2' => round($bondedAreaPerM2, 4),
            'spread_gsm' => $spreadGsm,
            'kg_per_m2' => round($kgPerM2, 4),
        ];
    }

    /**
     * Resolusi cell: ukuran cell yang diketik manual -> tabel core_cell_factors
     * -> config. Bila `cell_size_mm` berbeda nyata dari kode cell, ukuran yang
     * diketik menang (dipetakan ke cell terdekat) supaya harga ikut berubah.
     */
    public function resolveCell(array $input): array
    {
        $code = $input['cell_code'] ?? null;
        $size = isset($input['cell_size_mm']) && (float) $input['cell_size_mm'] > 0
            ? (float) $input['cell_size_mm']
            : null;

        $resolved = $this->cellFromDatabase($code) ?? $this->cellFromConfig($code);

        if ($size && (! $resolved || abs($resolved['cell_size_mm'] - $size) > 0.5)) {
            $resolved = $this->cellBySize($size) ?? $resolved;
        }

        $resolved ??= $this->cellBySize($size) ?? $this->cellFromConfig('BL') ?? [
            'code' => 'BL', 'cell_size_mm' => 15.0, 'b_factor' => 6.66, 'f_factor' => 10.31,
            'alpha_deg' => 59.5, 'pipe_label' => 'PIPA-2 (Medium Cell)',
        ];

        return [
            'code' => $resolved['code'],
            'cell_size_mm' => (float) $resolved['cell_size_mm'],
            'b_factor' => (float) $resolved['b_factor'],
            'f_factor' => (float) $resolved['f_factor'],
            'alpha_deg' => (float) $resolved['alpha_deg'],
            'pipe_label' => $resolved['pipe_label'] ?? null,
        ];
    }

    private function cellFromDatabase(?string $code): ?array
    {
        if (! $code) {
            return null;
        }

        try {
            $factor = CoreCellFactor::query()->where('code', $code)->first();
        } catch (\Throwable) {
            // Tabel belum tersedia (mis. saat unit test murni) -> pakai config.
            return null;
        }

        return $factor ? [
            'code' => $factor->code,
            'cell_size_mm' => (float) $factor->cell_size_mm,
            'b_factor' => (float) $factor->b_factor,
            'f_factor' => (float) $factor->f_factor,
            'alpha_deg' => (float) $factor->alpha_deg,
            'pipe_label' => $factor->pipe_label,
        ] : null;
    }

    private function cellFromConfig(?string $code): ?array
    {
        $fallback = $code ? ($this->config['cells'][$code] ?? null) : null;

        return $fallback ? [
            'code' => $fallback['code'],
            'cell_size_mm' => (float) $fallback['cell_size_mm'],
            'b_factor' => (float) $fallback['b'],
            'f_factor' => (float) $fallback['f'],
            'alpha_deg' => (float) $fallback['alpha'],
            'pipe_label' => $fallback['pipe'] ?? null,
        ] : null;
    }

    /** Cell dengan ukuran terdekat (toleransi 0,5 mm) dari master/ config. */
    private function cellBySize(?float $size): ?array
    {
        if (! $size) {
            return null;
        }

        try {
            $factor = CoreCellFactor::query()
                ->orderByRaw('ABS(cell_size_mm - ?)', [$size])
                ->first();

            if ($factor && abs((float) $factor->cell_size_mm - $size) <= 2.0) {
                return [
                    'code' => $factor->code,
                    'cell_size_mm' => (float) $factor->cell_size_mm,
                    'b_factor' => (float) $factor->b_factor,
                    'f_factor' => (float) $factor->f_factor,
                    'alpha_deg' => (float) $factor->alpha_deg,
                    'pipe_label' => $factor->pipe_label,
                ];
            }
        } catch (\Throwable) {
            // Tabel belum tersedia -> cari di config.
        }

        $cells = collect($this->config['cells'] ?? [])
            ->sortBy(fn ($cell) => abs((float) $cell['cell_size_mm'] - $size));
        $nearest = $cells->first();

        if (! $nearest || abs((float) $nearest['cell_size_mm'] - $size) > 2.0) {
            return null;
        }

        return [
            'code' => $nearest['code'],
            'cell_size_mm' => (float) $nearest['cell_size_mm'],
            'b_factor' => (float) $nearest['b'],
            'f_factor' => (float) $nearest['f'],
            'alpha_deg' => (float) $nearest['alpha'],
            'pipe_label' => $nearest['pipe'] ?? null,
        ];
    }

    private function normalizePaper(array $paper): array
    {
        return [
            'gsm' => (float) ($paper['gsm'] ?? 0),
            'caliper_mm' => (float) ($paper['caliper_mm'] ?? 0.225),
            'd_alpha' => (float) ($paper['d_alpha'] ?? 0),
            'k_factor' => (float) ($paper['k_factor'] ?? 1),
        ];
    }
}
