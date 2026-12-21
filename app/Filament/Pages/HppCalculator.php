<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\ExportsReportTables;
use App\Filament\Concerns\HasNoPeriodFilter;
use App\Models\Material;
use App\Services\HoneycombCalculatorService;
use App\Services\ProductionCostService;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class HppCalculator extends Page
{
    use ExportsReportTables;
    use HasNoPeriodFilter;

    protected static ?string $navigationIcon = 'heroicon-o-calculator';

    protected static ?string $navigationGroup = 'Penjualan';

    protected static ?string $navigationLabel = 'Kalkulator Simulasi HPP';

    protected static ?string $title = 'Kalkulator Simulasi HPP & Kapasitas';

    protected static string $view = 'filament.pages.hpp-calculator';

    public string $productCategory = 'BOARD';

    public string $cellCode = 'BL';

    // Sengaja tanpa tipe (bukan float): Livewire meng-unset properti bertipe saat input
    // dikosongkan, sehingga akses berikutnya melempar PropertyNotFoundException.
    public $lengthMm = 2000;

    public $widthMm = 1200;

    public $thicknessMm = 20;

    public $rollWidthMm = 1300;

    public $quantity = 500;

    public string $unit = 'PCS';

    public $componentPerSet = 6;

    public $sideAMm = 50;

    public $sideBMm = 50;

    public $wastePercentage = 10;

    public $marginPercentage = 25;

    public $taxPercentage = 11;

    public ?int $corePaperId = null;

    public ?int $topPaperId = null;

    public ?int $bottomPaperId = null;

    public ?int $glueId = null;

    public $corePaperPrice = 7750;

    public $linerPaperPrice = 8500;

    public $gluePrice = 20000;

    public $laborRate = 35000;

    public $opexPerHour = 285000;

    public $capexPerHour = 425000;

    public $shippingCost = 0;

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

    /**
     * Baca angka yang diketik operator, termasuk desimal berkoma ("20,5")
     * maupun format ribuan ("1.250,75").
     */
    private function toNumber(mixed $value): float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $text = trim((string) $value);

        if ($text === '') {
            return 0.0;
        }

        if (str_contains($text, ',') && str_contains($text, '.')) {
            $text = str_replace('.', '', $text);
        }

        $text = str_replace(',', '.', $text);

        return (float) preg_replace('/[^0-9.\-]/', '', $text);
    }

    public function updated(string $property): void
    {
        try {
            // Satuan mengikuti kategori produk (sama seperti form quotation):
            // Honeycomb Core per m², Paper Pallet per set, lainnya per pcs.
            if ($property === 'productCategory') {
                $this->unit = match ($this->productCategory) {
                    'CORE' => 'M2',
                    'PALLET' => 'SET',
                    default => 'PCS',
                };
            }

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
            'length_mm' => $this->toNumber($this->lengthMm),
            'width_mm' => $this->toNumber($this->widthMm),
            'thickness_mm' => $this->toNumber($this->thicknessMm),
            'roll_width_mm' => (float) $this->rollWidthMm,
            'cell_code' => $this->cellCode,
            'core_paper' => $map($paper($this->corePaperId)),
            'top_paper' => $map($paper($this->topPaperId)),
            'bottom_paper' => $map($paper($this->bottomPaperId)),
            'quantity' => (float) $this->quantity,
            'unit' => $this->unit,
            // Komponen/set hanya relevan untuk pallet (Lini Assembling).
            'component_per_set' => $this->productCategory === 'PALLET' ? (float) $this->componentPerSet : 1.0,
            'side_a_mm' => (float) $this->sideAMm,
            'side_b_mm' => (float) $this->sideBMm,
            'waste_percentage' => (float) $this->wastePercentage,
        ];

        try {
            $calc = app(HoneycombCalculatorService::class)->calculate($spec);
            $cost = app(ProductionCostService::class)->calculate($calc, [
                'core_paper_price' => (float) $this->corePaperPrice,
                'liner_paper_price' => (float) $this->linerPaperPrice,
                'glue_price' => (float) $this->gluePrice,
                'labor_rate_per_hour' => (float) $this->laborRate,
                'opex_machine_per_hour' => (float) $this->opexPerHour,
                'capex_machine_per_hour' => (float) $this->capexPerHour,
                'margin_percentage' => (float) $this->marginPercentage,
                'tax_percentage' => (float) $this->taxPercentage,
                'shipping_cost' => (float) $this->shippingCost,
            ]);

            return ['calc' => $calc, 'cost' => $cost];
        } catch (\Throwable $e) {
            report($e);
            Log::error('HPP calculator failed', [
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

    /** Unduh simulasi HPP dengan parameter yang sedang diketik di halaman. */
    public function exportExcel(): BinaryFileResponse
    {
        [$headings, $rows] = $this->exportTable();

        return $this->downloadExcel('Kalkulator Simulasi HPP', $headings, $rows, $this->exportFilename('kalkulator-hpp'));
    }

    public function exportPdf(): BinaryFileResponse
    {
        [$headings, $rows] = $this->exportTable();

        return $this->downloadPdf(
            'Kalkulator Simulasi HPP',
            $headings,
            $rows,
            $this->exportFilename('kalkulator-hpp'),
            'Simulasi harga jual & HPP memakai parameter, harga kertas, lem, dan biaya mesin yang sedang aktif di halaman; tidak mengubah master material atau harga penjualan.',
        );
    }

    /** @return array{0: array<int, string>, 1: array<int, array<int, mixed>>} */
    protected function exportTable(): array
    {
        $headings = ['Bagian', 'Item', 'Nilai'];

        $result = $this->result;
        $calc = $result['calc'] ?? [];
        $cost = $result['cost'] ?? [];

        $rp = fn ($value) => 'Rp '.number_format((float) $value, 0, ',', '.');
        $num = fn ($value, int $decimals = 2) => number_format((float) $value, $decimals, ',', '.');

        $rows = [];
        $add = function (string $bagian, string $item, string $nilai) use (&$rows) {
            $rows[] = [$bagian, $item, $nilai];
        };

        $add('Spesifikasi', 'Kategori produk', (string) $this->productCategory);
        $add('Spesifikasi', 'Kode cell', (string) $this->cellCode);
        $add('Spesifikasi', 'Panjang × Lebar × Tebal (mm)',
            $num((float) $this->toNumber($this->lengthMm), 0).' × '.$num((float) $this->toNumber($this->widthMm), 0)
            .' × '.$num((float) $this->toNumber($this->thicknessMm), 1));
        $add('Spesifikasi', 'Lebar roll (mm)', $num((float) $this->rollWidthMm, 0));
        $add('Spesifikasi', 'Quantity', $num((float) $this->toNumber($this->quantity), 0).' '.(string) $this->unit);
        if ($this->productCategory === 'PALLET') {
            $add('Spesifikasi', 'Komponen per set', $num((float) $this->componentPerSet, 0));
        }
        $add('Spesifikasi', 'Sisi A × Sisi B (mm)',
            $num((float) $this->toNumber($this->sideAMm), 0).' × '.$num((float) $this->toNumber($this->sideBMm), 0));
        $add('Spesifikasi', 'Waste (%)', $num((float) $this->toNumber($this->wastePercentage), 0));

        $add('Harga & Biaya', 'Harga kertas core (Rp/kg)', $rp($this->corePaperPrice));
        $add('Harga & Biaya', 'Harga liner (Rp/kg)', $rp($this->linerPaperPrice));
        $add('Harga & Biaya', 'Harga lem (Rp/kg)', $rp($this->gluePrice));
        $add('Harga & Biaya', 'Upah tenaga kerja (Rp/jam)', $rp($this->laborRate));
        $add('Harga & Biaya', 'OPEX mesin (Rp/jam)', $rp($this->opexPerHour));
        $add('Harga & Biaya', 'CAPEX mesin (Rp/jam)', $rp($this->capexPerHour));
        $add('Harga & Biaya', 'Margin (%)', $num((float) $this->toNumber($this->marginPercentage), 0));
        $add('Harga & Biaya', 'Pajak / PPN (%)', $num((float) $this->toNumber($this->taxPercentage), 0));
        $add('Harga & Biaya', 'Ongkos kirim', $rp($this->shippingCost));

        if (isset($cost['error'])) {
            $add('Peringatan', 'Kalkulator gagal menghitung', (string) $cost['error']);
        }

        $unitLabel = (string) ($cost['unit_label'] ?? $this->unit);
        $add('Harga Jual & HPP', 'Harga jual per '.$unitLabel, $rp($cost['selling_price_per_unit'] ?? 0));
        $add('Harga Jual & HPP', 'Harga jual + PPN per '.$unitLabel, $rp($cost['selling_price_inc_tax'] ?? 0));
        $add('Harga Jual & HPP', 'HPP per '.$unitLabel, $rp($cost['hpp_per_unit'] ?? 0));
        $add('Harga Jual & HPP', 'HPP per kg', $rp($cost['hpp_per_kg'] ?? 0));
        $add('Harga Jual & HPP', 'Total penawaran (sebelum pajak)', $rp($cost['total_order_ex_tax'] ?? 0));
        $add('Harga Jual & HPP', 'Profit', $rp($cost['total_profit'] ?? 0));
        if (isset($cost['hpp_per_pallet'])) {
            $add('Harga Jual & HPP', 'HPP per pallet', $rp($cost['hpp_per_pallet']));
            $add('Harga Jual & HPP', 'Harga jual per pallet', $rp($cost['selling_price_per_pallet'] ?? 0));
        }

        $add('Berat & Material', 'Berat core (kg)', $num($calc['core_paper_net_kg'] ?? 0, 4));
        $add('Berat & Material', 'Berat skin (kg)', $num($calc['skin_paper_net_kg'] ?? 0, 4));
        $add('Berat & Material', 'Berat lem (kg)', $num($calc['glue_net_kg'] ?? 0, 4));
        $add('Berat & Material', 'Lem per m² (kg)', $num($calc['glue_kg_per_m2'] ?? 0, 4));
        $add('Berat & Material', 'Total berat per unit (kg)', $num($calc['total_net_fg_kg'] ?? 0, 4));
        $add('Berat & Material', 'Berat bruto termasuk waste (kg)', $num($calc['total_gross_material_kg'] ?? 0, 2));
        $add('Berat & Material', 'Total waste (kg)', $num($calc['waste_kg'] ?? 0, 2));
        $add('Berat & Material', 'Luas papan per order (m²)', $num($calc['target_area_m2'] ?? 0, 2));
        $add('Berat & Material', 'Luas bahan per order (m²)', $num($calc['material_area_m2'] ?? $calc['target_area_m2'] ?? 0, 2));

        $add('Struktur HPP', 'Kertas core', $rp($cost['cost_core_paper'] ?? 0));
        $add('Struktur HPP', 'Kertas skin', $rp($cost['cost_liner_paper'] ?? 0));
        $add('Struktur HPP', 'Lem', $rp($cost['cost_glue'] ?? 0));
        $add('Struktur HPP', 'Tenaga kerja langsung', $rp($cost['cost_direct_labor'] ?? 0));
        $add('Struktur HPP', 'OPEX mesin', $rp($cost['cost_opex_machine'] ?? 0));
        $add('Struktur HPP', 'Packing palet + overhead', $rp(($cost['cost_pallet'] ?? 0) + ($cost['cost_indirect_opex'] ?? 0)));
        $add('Struktur HPP', 'Subtotal OPEX', $rp($cost['total_opex'] ?? 0));
        $add('Struktur HPP', 'CAPEX / depresiasi mesin', $rp($cost['total_capex'] ?? 0));
        $add('Struktur HPP', 'TOTAL HPP', $rp($cost['total_hpp'] ?? 0));

        $add('Kapasitas & Lead Time', 'Total lead time (jam)', $num($calc['total_lead_hours'] ?? 0, 2));
        $add('Kapasitas & Lead Time', 'Estimasi hari kerja', $num($calc['lead_days'] ?? 0, 0));
        $add('Kapasitas & Lead Time', 'Total SDM', $num($calc['total_sdm'] ?? 0, 0));
        $add('Kapasitas & Lead Time', 'Total man-hours', $num($calc['total_man_hours'] ?? 0, 2));
        $add('Kapasitas & Lead Time', 'Jumlah layer', $num($calc['layers_rounded'] ?? 0, 0));
        $add('Kapasitas & Lead Time', 'Status palet', (string) ($calc['pallet_status'] ?? '—'));
        $add('Kapasitas & Lead Time', 'Lebar jadi ECK W_out (mm)', $num($calc['geometry']['width_out_mm'] ?? 0, 2));
        $add('Kapasitas & Lead Time', 'Susut ekspansi (%)', $num($calc['geometry']['shrink_pct'] ?? 0, 1));
        $add('Kapasitas & Lead Time', 'Berat total order (kg)', $num($calc['total_net_fg_kg'] ?? 0, 2));

        return [$headings, $rows];
    }
}
