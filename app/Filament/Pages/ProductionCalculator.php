<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\HasReportAccess;
use App\Services\HoneycombCalculatorService;
use Filament\Pages\Page;

/**
 * Kalkulator produksi pelengkap modul Manager (P4):
 * 1. Packing palet standar 1200 x 1000 x 1000 mm (ECK max 800 mm).
 * 2. Mesin Siku & Slitting: lebar slit chip/linear, tebal dari jumlah lapisan,
 *    kebutuhan kertas, lead time, dan simulasi potong roll jumbo.
 * 3. Optimizer lebar roll 2D/4D: bandingkan seluruh lebar roll standar,
 *    hitung jalur papan, trim terbuang, dan efisiensi.
 *
 * Semua rumus memakai HoneycombCalculatorService yang sudah dipakai kalkulator
 * HPP, jadi angka di sini sama dengan angka SPK.
 */
class ProductionCalculator extends Page
{
    use HasReportAccess;

    protected static ?string $navigationIcon = 'heroicon-o-beaker';

    protected static ?string $navigationGroup = 'Perencanaan & Produksi';

    protected static ?string $navigationLabel = 'Kalkulator Produksi';

    protected static ?int $navigationSort = 15;

    protected static ?string $title = 'Kalkulator Packing Palet, Siku & Optimizer Roll';

    protected static string $view = 'filament.pages.production-calculator';

    /**
     * Acuan kertas standar (gramatur, ketebalan, d alpha, faktor k) mengikuti
     * PAPER_MASTER di prototipe. Dipakai untuk menghitung tebal siku dan
     * susut ekspansi honeycomb.
     *
     * @var array<string, array{gsm: float, caliper_mm: float, d_alpha: float, k_factor: float}>
     */
    public const PAPERS = [
        'Chipboard 300 GSM' => ['gsm' => 300, 'caliper_mm' => 0.420, 'd_alpha' => -1.55, 'k_factor' => 0.995],
        'Chipboard 350 GSM' => ['gsm' => 350, 'caliper_mm' => 0.490, 'd_alpha' => -1.65, 'k_factor' => 0.995],
        'Chipboard 400 GSM' => ['gsm' => 400, 'caliper_mm' => 0.560, 'd_alpha' => -1.80, 'k_factor' => 0.995],
        'Chipboard 425 GSM' => ['gsm' => 425, 'caliper_mm' => 0.600, 'd_alpha' => -1.90, 'k_factor' => 0.995],
        'Chipboard 450 GSM' => ['gsm' => 450, 'caliper_mm' => 0.640, 'd_alpha' => -2.00, 'k_factor' => 0.996],
        'Chipboard 500 GSM' => ['gsm' => 500, 'caliper_mm' => 0.710, 'd_alpha' => -2.05, 'k_factor' => 0.996],
        'Chipboard 600 GSM' => ['gsm' => 600, 'caliper_mm' => 0.850, 'd_alpha' => -2.10, 'k_factor' => 0.996],
        'Kraft 125 GSM' => ['gsm' => 125, 'caliper_mm' => 0.190, 'd_alpha' => 0.00, 'k_factor' => 0.985],
        'Kraft 140 GSM' => ['gsm' => 140, 'caliper_mm' => 0.210, 'd_alpha' => -0.50, 'k_factor' => 0.988],
        'Kraft 150 GSM' => ['gsm' => 150, 'caliper_mm' => 0.220, 'd_alpha' => -0.60, 'k_factor' => 0.989],
        'Kraft 175 GSM' => ['gsm' => 175, 'caliper_mm' => 0.260, 'd_alpha' => -1.20, 'k_factor' => 0.992],
        'Kraft 200 GSM' => ['gsm' => 200, 'caliper_mm' => 0.300, 'd_alpha' => -1.50, 'k_factor' => 0.994],
        'Kraft 250 GSM' => ['gsm' => 250, 'caliper_mm' => 0.365, 'd_alpha' => -1.70, 'k_factor' => 0.995],
        'Medium 105 GSM' => ['gsm' => 105, 'caliper_mm' => 0.170, 'd_alpha' => 0.75, 'k_factor' => 0.985],
        'Medium 125 GSM' => ['gsm' => 125, 'caliper_mm' => 0.205, 'd_alpha' => 0.25, 'k_factor' => 0.990],
        'Medium 140 GSM' => ['gsm' => 140, 'caliper_mm' => 0.225, 'd_alpha' => -0.20, 'k_factor' => 0.993],
        'Medium 150 GSM' => ['gsm' => 150, 'caliper_mm' => 0.240, 'd_alpha' => -0.40, 'k_factor' => 0.994],
        'Medium 175 GSM' => ['gsm' => 175, 'caliper_mm' => 0.280, 'd_alpha' => -0.80, 'k_factor' => 0.995],
        'Medium 200 GSM' => ['gsm' => 200, 'caliper_mm' => 0.315, 'd_alpha' => -1.10, 'k_factor' => 0.996],
    ];

    /** Lebar roll standar untuk optimizer (mm). */
    public const ROLL_WIDTHS = [1000, 1250, 1300, 1600, 1800, 2000];

    // Properti sengaja tanpa tipe agar Livewire tidak error saat input dikosongkan.

    // --- Packing palet ---
    public $palletType = 'BOARD';

    public $palletQty = 500;

    public $palletLength = 1200;

    public $palletWidth = 1000;

    public $palletThickness = 20;

    public $palletSideA = 50;

    public $palletSideB = 50;

    // --- Siku & slitting ---
    public $sikuSideA = 50;

    public $sikuSideB = 50;

    public $sikuLength = 1000;

    public $sikuQty = 2000;

    public $sikuPlies = 7;

    public string $sikuChipPaper = 'Chipboard 450 GSM';

    public string $sikuLinearPaper = 'Kraft 150 GSM';

    public $sikuJumbo = 1600;

    public $sikuLines = 1;

    public $sikuEff = 80;

    public $sikuHours = 8;

    // --- Optimizer roll ---
    public $optLength = 2440;

    public $optWidth = 1220;

    public $optThickness = 20;

    public string $optCell = 'BL';

    public $optQty = 500;

    public string $optCorePaper = 'Medium 140 GSM';

    /** @return array<string, string> */
    public function getPalletTypeOptionsProperty(): array
    {
        return [
            'BOARD' => 'Papan Besar',
            'PAPAN_KECIL' => 'Papan Kecil (Potong/CNC)',
            'EDGE_PROTECTOR' => 'Siku (Angleboard)',
            'PALLET' => 'Assembling / Paper Pallet',
            'CORE' => 'Honeycomb Core (ECK)',
        ];
    }

    /** @return array<string, string> */
    public function getPaperOptionsProperty(): array
    {
        return collect(self::PAPERS)->map(fn (array $paper, string $name) => $name)->all();
    }

    /** @return array<string, string> */
    public function getCellOptionsProperty(): array
    {
        return [
            'AAA' => 'AAA (6 mm)',
            'AA' => 'AA (8 mm)',
            'AL' => 'AL (10 mm)',
            'AB' => 'AB (12 mm)',
            'BL' => 'BL (15 mm)',
            'CL' => 'CL (21 mm)',
            'DL' => 'DL (25 mm)',
            'EL' => 'EL (30 mm)',
            'FL' => 'FL (40 mm)',
        ];
    }

    /**
     * Hasil kalkulator packing palet.
     *
     * @return array<string, mixed>
     */
    public function getPalletResultProperty(): array
    {
        $type = (string) ($this->palletType ?: 'BOARD');
        $qty = max(0.0, (float) $this->palletQty);
        $input = [
            'product_type' => $type,
            'quantity' => $qty,
            'length_mm' => max(1.0, (float) $this->palletLength),
            'width_mm' => max(1.0, (float) $this->palletWidth),
            'thickness_mm' => max(0.5, (float) $this->palletThickness),
            'side_a_mm' => max(1.0, (float) $this->palletSideA),
            'side_b_mm' => max(1.0, (float) $this->palletSideB),
            'unit' => $type === 'PALLET' ? 'SET' : 'PCS',
        ];

        if ($type === 'CORE') {
            // Honeycomb dihitung per layer, dan batas tinggi paletnya 800 mm.
            $input['layers'] = (int) ceil($qty);
        }

        $result = app(HoneycombCalculatorService::class)->palletPacking($input);
        $result['type_label'] = $this->palletTypeOptions[$type] ?? $type;
        $result['qty'] = $qty;

        return $result;
    }

    /**
     * Hasil kalkulator Mesin Siku & Slitting.
     *
     * @return array<string, mixed>
     */
    public function getSikuResultProperty(): array
    {
        $service = app(HoneycombCalculatorService::class);

        $a = max(1.0, (float) $this->sikuSideA);
        $b = max(1.0, (float) $this->sikuSideB);
        $length = max(1.0, (float) $this->sikuLength);
        $qty = max(1.0, (float) $this->sikuQty);
        $plies = max(1, (int) $this->sikuPlies);
        $jumbo = max(100.0, (float) $this->sikuJumbo);
        $lines = max(1, (int) $this->sikuLines);
        $eff = max(10.0, min(100.0, (float) $this->sikuEff));
        $hoursPerDay = max(1.0, min(24.0, (float) $this->sikuHours));

        $chip = self::PAPERS[$this->sikuChipPaper] ?? self::PAPERS['Chipboard 450 GSM'];
        $linear = self::PAPERS[$this->sikuLinearPaper] ?? self::PAPERS['Kraft 150 GSM'];

        $widths = $service->sikuMaterialWidths($a, $b);
        $thickness = round($plies * ($chip['caliper_mm'] + 0.06) + 2 * $linear['caliper_mm'], 2);

        $result = $service->calculate([
            'product_type' => 'EDGE_PROTECTOR',
            'length_mm' => $length,
            'width_mm' => max($a, $b),
            'thickness_mm' => $thickness,
            'quantity' => $qty,
            'unit' => 'PCS',
            'side_a_mm' => $a,
            'side_b_mm' => $b,
            'core_paper' => $chip,
            'top_paper' => $linear,
            'waste_percentage' => 10,
            'sim' => [
                'siku_lines' => $lines,
                'siku_eff' => $eff,
                'siku_hours_day' => $hoursPerDay,
            ],
        ]);

        $siku = $result['siku'];
        $hours = (float) $siku['hours'];

        return [
            'chip_mm' => $widths['chip_mm'],
            'linear_mm' => $widths['linear_mm'],
            'thickness_mm' => $thickness,
            'plies' => $plies,
            'chip_kg' => (float) $siku['chip_kg'],
            'skin_kg' => (float) $siku['skin_kg'],
            'glue_kg' => (float) $siku['glue_kg'],
            'length_m' => (float) $siku['length_m'],
            'speed_m_per_min' => (float) $siku['speed'],
            'hours' => $hours,
            'days' => $hoursPerDay > 0 ? $hours / $hoursPerDay : null,
            'chip_cuts_per_jumbo' => (int) floor($jumbo / $widths['chip_mm']),
            'chip_trim_mm' => round($jumbo - floor($jumbo / $widths['chip_mm']) * $widths['chip_mm'], 2),
            'linear_cuts_per_jumbo' => (int) floor($jumbo / $widths['linear_mm']),
            'linear_trim_mm' => round($jumbo - floor($jumbo / $widths['linear_mm']) * $widths['linear_mm'], 2),
            'jumbo_mm' => $jumbo,
            'lines' => $lines,
            'eff' => $eff,
            'hours_per_day' => $hoursPerDay,
        ];
    }

    /**
     * Hasil optimizer lebar roll: perbandingan semua lebar roll standar.
     *
     * @return array{rows: array<int, array<string, mixed>>, best: ?array<string, mixed>, volume_m3: float}
     */
    public function getOptimizerResultProperty(): array
    {
        $service = app(HoneycombCalculatorService::class);
        $length = max(1.0, (float) $this->optLength);
        $width = max(1.0, (float) $this->optWidth);
        $thickness = max(0.5, (float) $this->optThickness);
        $qty = max(1.0, (float) $this->optQty);
        $cell = isset($this->cellOptions[$this->optCell]) ? $this->optCell : 'BL';
        $paper = self::PAPERS[$this->optCorePaper] ?? self::PAPERS['Medium 140 GSM'];

        $rows = [];

        foreach (self::ROLL_WIDTHS as $rollWidth) {
            $result = $service->calculate([
                'product_type' => 'BOARD',
                'length_mm' => $length,
                'width_mm' => $width,
                'thickness_mm' => $thickness,
                'roll_width_mm' => $rollWidth,
                'quantity' => $qty,
                'unit' => 'PCS',
                'cell_code' => $cell,
                'core_paper' => $paper,
                'waste_percentage' => 10,
            ]);

            $widthOut = (float) $result['geometry']['width_out_mm'];

            // Normal: lebar papan melintang di W_out. Putar 90°: panjang papan melintang.
            $lanesNormal = (int) floor($widthOut / $width);
            $lanesRotated = (int) floor($widthOut / $length);

            $trimNormal = $lanesNormal > 0 ? $widthOut - $lanesNormal * $width : null;
            $trimRotated = $lanesRotated > 0 ? $widthOut - $lanesRotated * $length : null;

            $useRotated = $lanesRotated > 0
                && ($lanesNormal === 0 || ($trimNormal !== null && $trimRotated !== null && $trimRotated < $trimNormal));

            $lanes = $useRotated ? $lanesRotated : $lanesNormal;
            $trimMm = $useRotated ? $trimRotated : $trimNormal;
            $usedMm = $lanes > 0 ? $widthOut - (float) $trimMm : 0.0;

            $rows[] = [
                'roll_mm' => $rollWidth,
                'width_out_mm' => $widthOut,
                'shrink_pct' => (float) $result['geometry']['shrink_pct'],
                'lanes' => $lanes,
                'orientation' => $lanes <= 0 ? 'Tidak muat' : ($useRotated ? 'Putar 90°' : 'Normal'),
                'used_mm' => round($usedMm, 1),
                'trim_mm' => $trimMm === null ? null : round((float) $trimMm, 1),
                'trim_pct' => $trimMm === null || $widthOut <= 0 ? null : round(((float) $trimMm / $widthOut) * 100, 1),
                'eff_pct' => $widthOut > 0 ? round(min(99.9, ($usedMm / $widthOut) * 100), 1) : 0.0,
                'lead_hours' => (float) $result['total_lead_hours'],
            ];
        }

        $valid = array_values(array_filter($rows, fn (array $row) => $row['lanes'] > 0));
        $best = null;

        if ($valid !== []) {
            usort($valid, fn (array $a, array $b) => [$b['eff_pct'], -($b['trim_mm'] ?? PHP_INT_MAX)] <=> [$a['eff_pct'], -($a['trim_mm'] ?? PHP_INT_MAX)]);
            $best = $valid[0];
        }

        $volumeM3 = ($length / 1000) * ($width / 1000) * ($thickness / 1000) * $qty;

        return ['rows' => $rows, 'best' => $best, 'volume_m3' => $volumeM3];
    }
}
