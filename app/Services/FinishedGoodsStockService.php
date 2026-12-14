<?php

namespace App\Services;

use App\Models\ProductionLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Stok barang jadi dihitung langsung dari laporan produksi berstatus POSTED.
 *
 * Tidak memakai master Product: satu baris stok mewakili satu spesifikasi
 * hasil mesin (ukuran + cell), sehingga SKU dan deskripsi mengikuti apa yang
 * benar-benar dilaporkan operator, bukan daftar produk template.
 */
class FinishedGoodsStockService
{
    /** Kategori stok per jenis mesin: [kode, label]. */
    public const PROCESS_CATEGORY = [
        'ECK' => ['CORE', 'Honeycomb Core'],
        'LAMINATING' => ['BOARD', 'Honeycomb Board'],
        'CUTTING' => ['PAPAN_KECIL', 'Papan Potong Kecil'],
        'CNC' => ['DIE_CUT', 'Panel CNC / Die-Cut'],
        'ASSEMBLING' => ['PALLET', 'Pallet Rakitan'],
        'ANGLEBOARD' => ['EDGE_PROTECTOR', 'Edge Protector'],
        'SLITTING' => ['CORE', 'Kertas Slit'],
        'PRESS' => ['PALLET', 'Paper Pallet'],
    ];

    /**
     * @return Collection<int, array{sku:string,name:string,category:string,category_label:string,unit:string,qty:float,weight_kg:float,logs:int,machines:string,last_date:?string}>
     */
    public function rows(?CarbonImmutable $start = null, ?CarbonImmutable $end = null): Collection
    {
        $logs = ProductionLog::query()
            ->with(['workOrder.productionLine'])
            ->where('status', 'POSTED')
            ->where('good_qty', '>', 0)
            ->when($start && $end, fn ($query) => $query->whereBetween('log_date', [
                $start->toDateString(), $end->toDateString(),
            ]))
            ->orderBy('log_date')
            ->get();

        $oee = app(OeeService::class);

        return $logs
            ->flatMap(fn (ProductionLog $log) => $this->expand($log, $oee))
            ->groupBy('sku')
            ->map(function (Collection $items): array {
                $first = $items->first();

                return [
                    'sku' => $first['sku'],
                    'name' => $first['name'],
                    'category' => $first['category'],
                    'category_label' => $first['category_label'],
                    'unit' => $first['unit'],
                    'qty' => (float) $items->sum('qty'),
                    'weight_kg' => (float) $items->sum('weight_kg'),
                    'logs' => $items->count(),
                    'machines' => $items->pluck('machine')->filter()->unique()->implode(', '),
                    'last_date' => $items->max('log_date'),
                ];
            })
            ->sortBy([['category', 'asc'], ['name', 'asc']])
            ->values();
    }

    /**
     * Baris stok yang dihasilkan satu laporan produksi (satu batch).
     * Dipakai halaman detail batch agar SKU-nya sama persis dengan halaman stok.
     *
     * @return Collection<int, array>
     */
    public function rowsFor(ProductionLog $log): Collection
    {
        return collect($this->expand($log, app(OeeService::class)));
    }

    /**
     * Satu laporan bisa menghasilkan beberapa baris (mis. Slitting per lebar potong).
     *
     * @return array<int, array>
     */
    protected function expand(ProductionLog $log, OeeService $oee): array
    {
        $process = $log->workOrder?->productionLine?->process_type
            ?: $oee->processTypeFromName((string) $log->machine_name);

        $data = (array) ($log->machine_data ?? []);
        [$category, $categoryLabel] = self::PROCESS_CATEGORY[$process] ?? ['BOARD', 'Hasil Produksi'];
        $unit = OeeService::UNIT_LABELS[$process] ?? 'Pcs';
        $base = [
            'machine' => (string) $log->machine_name,
            'log_date' => $log->log_date?->format('d/m/Y'),
            'unit' => $unit,
            'category' => $category,
            'category_label' => $categoryLabel,
        ];

        if ($process === 'SLITTING') {
            $cuts = collect($data['slitting_cuts'] ?? [])
                ->filter(fn ($cut) => (float) ($cut['qty_roll'] ?? 0) > 0);

            if ($cuts->isNotEmpty()) {
                $gsm = $this->numberOrNull($data['slit_gsm'] ?? null);

                return $cuts->map(function (array $cut) use ($gsm, $base): array {
                    $width = $this->numberOrNull($cut['width_mm'] ?? null);
                    $sku = 'SLIT'.($gsm ? '-'.$this->skuNumber($gsm).'G' : '').'-'.$this->skuNumber($width);
                    $name = 'Kertas Slit'.($gsm ? ' '.$this->fmt($gsm).' GSM' : '')
                        .($width ? ' — Lebar '.$this->fmt($width).' mm' : '');

                    return $base + [
                        'sku' => $sku,
                        'name' => $name,
                        'qty' => (float) $cut['qty_roll'],
                        'weight_kg' => (float) ($cut['weight_kg'] ?? 0),
                    ];
                })->values()->all();
            }
        }

        return [$base + $this->specFor($process, $data, (string) $log->machine_name, $unit) + [
            'qty' => (float) $log->good_qty,
            'weight_kg' => (float) $log->good_weight_kg,
        ]];
    }

    /**
     * SKU dan deskripsi produk dibentuk dari spesifikasi pada laporan produksi.
     *
     * @return array{sku:string,name:string}
     */
    protected function specFor(?string $process, array $data, string $machineName, string $unit): array
    {
        $cell = $this->numberOrNull($data['cell_mm'] ?? null);

        return match ($process) {
            'ECK' => (function () use ($data, $cell) {
                $width = $this->numberOrNull($data['roll_width_mm'] ?? null);
                $thick = $this->numberOrNull($data['cut_height_mm'] ?? null);

                return [
                    'sku' => 'CORE'.($cell ? '-C'.$this->skuNumber($cell) : '')
                        .($width ? '-W'.$this->skuNumber($width) : '')
                        .($thick ? '-T'.$this->skuNumber($thick) : ''),
                    'name' => 'Honeycomb Core'
                        .($cell ? ' Cell '.$this->fmt($cell).' mm' : '')
                        .($width ? ' — Lebar '.$this->fmt($width).' mm' : '')
                        .($thick ? ', Tebal Potong '.$this->fmt($thick).' mm' : ''),
                ];
            })(),

            'LAMINATING' => (function () use ($data, $cell) {
                $length = $this->numberOrNull($data['length_mm'] ?? null);
                $width = $this->numberOrNull($data['width_mm'] ?? null);
                $thick = $this->numberOrNull($data['thickness_mm'] ?? null);
                $dims = $this->dims([$length, $width, $thick]);

                if ($dims === null) {
                    return ['sku' => 'BOARD-LAIN', 'name' => 'Honeycomb Board (spesifikasi belum lengkap)'];
                }

                return [
                    'sku' => 'BOARD-'.$this->skuNumber($length).'X'.$this->skuNumber($width).'X'.$this->skuNumber($thick)
                        .($cell ? '-C'.$this->skuNumber($cell) : ''),
                    'name' => 'Honeycomb Board '.$dims.' mm'.($cell ? ' (Cell '.$this->fmt($cell).' mm)' : ''),
                ];
            })(),

            'CUTTING' => $this->dimensionSpec(
                'PAPAN',
                'Papan Potong',
                [$data['cut_length_mm'] ?? null, $data['cut_width_mm'] ?? null, $data['cut_thickness_mm'] ?? null],
                $cell
            ),

            'CNC' => $this->dimensionSpec(
                'CNC',
                'Panel CNC',
                [$data['length_mm'] ?? null, $data['width_mm'] ?? null, $data['thickness_mm'] ?? null],
                $cell
            ),

            'ASSEMBLING' => $this->dimensionSpec(
                'SET',
                'Pallet / Rakitan',
                [$data['length_mm'] ?? null, $data['width_mm'] ?? null, $data['thickness_mm'] ?? null],
                $cell
            ),

            'ANGLEBOARD' => (function () use ($data) {
                $sideA = $this->numberOrNull($data['side_a_mm'] ?? null);
                $sideB = $this->numberOrNull($data['side_b_mm'] ?? null);
                $length = $this->numberOrNull($data['length_mm'] ?? null);

                return [
                    'sku' => 'SIKU-'.$this->skuNumber($sideA).'X'.$this->skuNumber($sideB).'X'.$this->skuNumber($length),
                    'name' => 'Edge Protector '.$this->dims([$sideA, $sideB, $length], ' × ').' mm',
                ];
            })(),

            'PRESS' => [
                'sku' => 'PALLET-PRESS',
                'name' => 'Paper Pallet (Press BS)',
            ],

            default => [
                'sku' => 'FG-'.strtoupper($process ?: 'LAIN').'-'.$this->skuNumber($machineName),
                'name' => $machineName !== '' ? $machineName : 'Hasil Produksi',
            ],
        };
    }

    /** SKU/nama untuk mesin yang hanya punya tiga dimensi (P × L × T). */
    protected function dimensionSpec(string $prefix, string $label, array $rawDims, ?float $cell): array
    {
        [$length, $width, $thick] = array_map(fn ($value) => $this->numberOrNull($value), $rawDims);
        $dims = $this->dims([$length, $width, $thick]);

        return [
            'sku' => $prefix.'-'.$this->skuNumber($length).'X'.$this->skuNumber($width).'X'.$this->skuNumber($thick)
                .($cell && $prefix !== 'SIKU' ? '-C'.$this->skuNumber($cell) : ''),
            'name' => $label.' '.($dims ?? '(spesifikasi belum lengkap)').($dims ? ' mm' : ''),
        ];
    }

    protected function dims(array $values, string $separator = ' × '): ?string
    {
        if (collect($values)->contains(fn ($value) => $value === null || $value <= 0)) {
            return null;
        }

        return collect($values)->map(fn ($value) => $this->fmt($value))->implode($separator);
    }

    protected function numberOrNull(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        $number = (float) $value;

        return $number > 0 ? $number : null;
    }

    /** Angka dimensi: tanpa desimal bila bulat dan tanpa pemisah ribuan. */
    protected function fmt(float $value): string
    {
        return number_format($value, fmod($value, 1.0) === 0.0 ? 0 : 1, ',', '');
    }

    /** Angka untuk SKU: tanpa pemisah ribuan, desimal memakai tanda hubung. */
    protected function skuNumber(mixed $value): string
    {
        $number = $this->numberOrNull($value);

        if ($number === null) {
            if (is_string($value) && $value !== '') {
                return strtoupper(preg_replace('/[^A-Za-z0-9]+/', '-', $value));
            }

            return 'X';
        }

        $formatted = rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');

        return str_replace('.', '-', $formatted);
    }
}
