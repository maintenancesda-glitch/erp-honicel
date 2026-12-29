<?php

namespace App\Services;

use App\Models\Material;
use App\Models\Product;
use App\Models\ProductionLine;
use App\Models\ProductionLog;
use App\Models\StockMovement;
use App\Models\WorkOrder;
use Illuminate\Support\Collection;

/**
 * Menghitung OEE (Overall Equipment Effectiveness) dari laporan produksi.
 *
 *   Availability = waktu jalan efektif ÷ 480 menit (satu shift)
 *   Performance  = hasil aktual ÷ (kecepatan standar mesin × waktu jalan)
 *   Quality      = FG ÷ (FG + reject)
 *   OEE          = Availability × Performance × Quality
 *
 * Waktu jalan diambil dari kolom `run_minutes` bila operator mengisinya.
 * Bila kosong, dipakai asumsi 480 menit shift dikurangi downtime yang
 * dilaporkan. Performance hanya dihitung untuk mesin yang kecepatannya bisa
 * dikonversi ke satuan hasil (lihat rateInfo()).
 */
class OeeService
{
    /** Satuan hasil tiap jenis mesin, mengikuti form Laporan Produksi. */
    public const UNIT_LABELS = [
        'ECK' => 'Layer',
        'LAMINATING' => 'Pcs',
        'CUTTING' => 'Pcs',
        'CNC' => 'Pcs',
        'ASSEMBLING' => 'Set',
        'ANGLEBOARD' => 'Pcs',
        'SLITTING' => 'Roll',
        'PRESS' => 'Ball',
    ];

    /** Evaluasi satu laporan produksi. */
    public function evaluate(ProductionLog $log): array
    {
        $line = $this->lineFor($log);
        $process = $this->processType($log, $line);
        $machineData = (array) ($log->machine_data ?? []);

        $planned = ProductionLog::SHIFT_MINUTES;
        $downtime = max(0, (int) $log->downtime_minutes);
        $derivedRun = max(0, $planned - $downtime);
        $run = $log->run_minutes !== null
            ? max(0, min($planned, (int) $log->run_minutes))
            : $derivedRun;

        $availability = $run > 0 ? $run / $planned : null;

        $goodQty = (float) $log->good_qty;
        $rejectQty = (float) $log->reject_qty;
        $quality = ($goodQty + $rejectQty) > 0
            ? $goodQty / ($goodQty + $rejectQty)
            : null;

        $rate = $this->rateInfo($process, $line, $machineData, $log->workOrder);
        $notes = [];

        if ($log->run_minutes === null) {
            $notes[] = 'Waktu jalan memakai asumsi 480 menit − downtime ('.$downtime.' menit). '
                .'Isi "Waktu Jalan Mesin" agar performance lebih akurat.';
        }

        if ($rate['note']) {
            $notes[] = $rate['note'];
        }

        $performance = null;
        $output = null;
        $idealOutput = null;

        if ($rate['rate'] !== null && $run > 0) {
            $output = $rate['basis'] === 'kg' ? (float) $log->good_weight_kg : $goodQty;
            $idealOutput = $rate['rate'] * $run;

            if ($idealOutput > 0) {
                $performance = $output / $idealOutput;

                if ($performance > 1.0) {
                    $notes[] = 'Performance mentah '.number_format($performance * 100, 1, ',', '.')
                        .'% melebihi standar — kecepatan master mesin perlu diperbarui.';
                    $performance = 1.0;
                }
            }
        } elseif ($rate['reason']) {
            $notes[] = $rate['reason'];
        }

        $oee = ($availability !== null && $performance !== null && $quality !== null)
            ? $availability * $performance * $quality
            : null;

        return [
            'log_id' => $log->getKey(),
            'log_date' => $log->log_date,
            'shift' => $log->shift,
            'machine_name' => (string) $log->machine_name,
            'line_id' => $line?->getKey(),
            'line_name' => $line?->name,
            'process_type' => $process,
            'unit' => self::UNIT_LABELS[$process] ?? 'Pcs',
            'planned_minutes' => $planned,
            'run_minutes' => $run,
            'run_estimated' => $log->run_minutes === null,
            'downtime_minutes' => $downtime,
            'good_qty' => $goodQty,
            'reject_qty' => $rejectQty,
            'availability' => $availability,
            'performance' => $performance,
            'quality' => $quality,
            'oee' => $oee,
            'output' => $output,
            'ideal_output' => $idealOutput,
            'ideal_rate' => $rate['rate'],
            'ideal_rate_unit' => $rate['unit'],
            'notes' => $notes,
        ];
    }

    /**
     * Ringkasan OEE per mesin dari sekumpulan evaluasi.
     *
     * @param  Collection<int, array>  $evaluations
     * @return array<int, array>
     */
    public function summarize(Collection $evaluations): array
    {
        return $this->summarizeBy($evaluations, 'machine');
    }

    /**
     * Ringkasan OEE yang dikelompokkan per mesin, lini, atau shift.
     *
     * @param  Collection<int, array>  $evaluations
     * @return array<int, array>
     */
    public function summarizeBy(Collection $evaluations, string $groupBy = 'machine'): array
    {
        $label = match ($groupBy) {
            'line' => fn (array $row) => filled($row['line_name'] ?? null) ? $row['line_name'] : 'Lini tidak dikenal',
            'shift' => fn (array $row) => filled($row['shift'] ?? null)
                ? str_replace('_', ' ', (string) $row['shift'])
                : 'Shift tidak diisi',
            default => fn (array $row) => ($row['machine_name'] ?? '') !== '' ? $row['machine_name'] : 'Mesin tidak dikenal',
        };

        return $evaluations
            ->groupBy($label)
            ->map(function (Collection $rows, $groupLabel) use ($groupBy) {
                $planned = (float) $rows->sum('planned_minutes');
                $run = (float) $rows->sum('run_minutes');
                $good = (float) $rows->sum('good_qty');
                $reject = (float) $rows->sum('reject_qty');

                $availability = $planned > 0 ? $run / $planned : null;
                $quality = ($good + $reject) > 0 ? $good / ($good + $reject) : null;

                $withIdeal = $rows->filter(fn (array $row) => $row['ideal_output'] !== null && $row['ideal_output'] > 0);
                $idealOutput = (float) $withIdeal->sum('ideal_output');
                $output = (float) $withIdeal->sum('output');
                $performance = $idealOutput > 0 ? min(1.0, $output / $idealOutput) : null;

                $reasons = $rows->flatMap(fn (array $row) => $row['notes'])
                    ->reject(fn (string $note) => str_contains($note, 'asumsi 480 menit'))
                    ->unique()
                    ->values()
                    ->all();

                $units = $rows->pluck('unit')->unique()->values()->all();

                return [
                    'group_by' => $groupBy,
                    'group_label' => $groupLabel,
                    // Dipertahankan agar partial gauge OEE di dashboard tetap jalan.
                    'machine_name' => $groupLabel,
                    'process_type' => $rows->first()['process_type'],
                    'unit' => $units[0] ?? 'Pcs',
                    'units' => $units,
                    'logs' => $rows->count(),
                    'planned_minutes' => $planned,
                    'run_minutes' => $run,
                    'good_qty' => $good,
                    'reject_qty' => $reject,
                    'availability' => $availability,
                    'performance' => $performance,
                    'quality' => $quality,
                    'oee' => ($availability !== null && $performance !== null && $quality !== null)
                        ? $availability * $performance * $quality
                        : null,
                    'notes' => $reasons,
                ];
            })
            ->sortByDesc(fn (array $row) => $row['oee'] ?? -1)
            ->values()
            ->all();
    }

    /**
     * OEE gabungan seluruh mesin pada sekumpulan evaluasi (untuk gauge dashboard).
     *
     * @param  Collection<int, array>  $evaluations
     * @return array{availability: ?float, performance: ?float, quality: ?float, oee: ?float, logs: int, machines: int, good_qty: float, reject_qty: float}
     */
    public function aggregate(Collection $evaluations): array
    {
        $planned = (float) $evaluations->sum('planned_minutes');
        $run = (float) $evaluations->sum('run_minutes');
        $good = (float) $evaluations->sum('good_qty');
        $reject = (float) $evaluations->sum('reject_qty');

        $availability = $planned > 0 ? $run / $planned : null;
        $quality = ($good + $reject) > 0 ? $good / ($good + $reject) : null;

        $withIdeal = $evaluations->filter(fn (array $row) => $row['ideal_output'] !== null && $row['ideal_output'] > 0);
        $idealOutput = (float) $withIdeal->sum('ideal_output');
        $output = (float) $withIdeal->sum('output');
        $performance = $idealOutput > 0 ? min(1.0, $output / $idealOutput) : null;

        return [
            'availability' => $availability,
            'performance' => $performance,
            'quality' => $quality,
            'oee' => ($availability !== null && $performance !== null && $quality !== null)
                ? $availability * $performance * $quality
                : null,
            'logs' => $evaluations->count(),
            'machines' => $evaluations->pluck('machine_name')->filter()->unique()->count(),
            'good_qty' => $good,
            'reject_qty' => $reject,
        ];
    }

    /** Predikat kinerja OEE mengikuti ambang umum (85% world class, 60% cukup). */
    public static function grade(?float $ratio): array
    {
        if ($ratio === null) {
            return ['label' => 'n/a', 'class' => 'text-gray-500 dark:text-gray-400'];
        }

        return match (true) {
            $ratio >= 0.85 => ['label' => 'Baik', 'class' => 'text-emerald-600 dark:text-emerald-400'],
            $ratio >= 0.60 => ['label' => 'Cukup', 'class' => 'text-amber-600 dark:text-amber-400'],
            default => ['label' => 'Rendah', 'class' => 'text-red-600 dark:text-red-400'],
        };
    }

    /**
     * Kecepatan standar mesin dikonversi ke satuan hasil per menit.
     *
     * ECK: speed_avg adalah potong/menit (satu potong = satu layer setebal
     * tebal potong). Meter/menit = potong/menit × tebal (mm) ÷ 1000.
     *
     * Potong: yield per papan induk ÷ (jarak lintasan ÷ speed + handling).
     * Siku: speed rumus panjang/tebal ÷ meter per pcs.
     * CNC: speed ÷ keliling lintasan per pcs.
     * Slitting: speed ÷ panjang roll hasil.
     *
     * Rate di sini adalah kecepatan teoretis (tanpa faktor efisiensi/waste),
     * supaya performance OEE mengukur efisiensi yang sebenarnya.
     *
     * @return array{rate: ?float, unit: string, basis: string, note: ?string, reason: ?string}
     */
    public function rateInfo(?string $process, ?ProductionLine $line, array $data, ?WorkOrder $workOrder = null): array
    {
        $sim = (array) config('honeycomb.sim_params');
        $speed = $line && (float) $line->speed_avg > 0 ? (float) $line->speed_avg : null;
        // Tanpa kunci 'reason' supaya union di bawah bisa menambahkan alasannya.
        $empty = ['rate' => null, 'unit' => '', 'basis' => 'qty', 'note' => null];

        switch ($process) {
            case 'ECK':
                $cuts = $speed ?? (float) ($sim['eck_speed_avg'] ?? 0);

                if ($cuts <= 0) {
                    return $empty + ['reason' => 'Kecepatan standar Mesin ECK belum diisi.'];
                }

                $thickness = (float) ($data['cut_height_mm'] ?? 0);
                $note = number_format($cuts, 0, ',', '.').' potong/menit';

                if ($thickness > 0) {
                    $note .= ' × tebal '.number_format($thickness, 1, ',', '.').' mm = '
                        .number_format($cuts * $thickness / 1000, 2, ',', '.').' m/menit';
                }

                return ['rate' => $cuts, 'unit' => 'layer/menit', 'basis' => 'qty', 'note' => $note, 'reason' => null];

            case 'LAMINATING':
                $speed ??= (float) ($sim['lam_speed_avg'] ?? 0);
                $lengthM = (float) ($data['length_mm'] ?? 0) / 1000;

                if ($speed <= 0) {
                    return $empty + ['reason' => 'Kecepatan standar Laminating belum diisi.'];
                }

                if ($lengthM <= 0) {
                    return $empty + ['reason' => 'Panjang papan belum diisi, performance Laminating tidak bisa dihitung.'];
                }

                return [
                    'rate' => $speed / $lengthM,
                    'unit' => 'pcs/menit',
                    'basis' => 'qty',
                    'note' => number_format($speed, 1, ',', '.').' m/menit ÷ '
                        .number_format($lengthM, 2, ',', '.').' m/papan = '
                        .number_format($speed / $lengthM, 2, ',', '.').' pcs/menit',
                    'reason' => null,
                ];

            case 'ASSEMBLING':
                $minutesPerSet = (float) ($sim['asm_time_per_set'] ?? 0);

                if ($minutesPerSet <= 0) {
                    return $empty + ['reason' => 'Waktu rakit per set belum diisi.'];
                }

                return [
                    'rate' => 60 / $minutesPerSet,
                    'unit' => 'set/menit',
                    'basis' => 'qty',
                    'note' => '1 set per '.number_format($minutesPerSet, 1, ',', '.').' menit',
                    'reason' => null,
                ];

            case 'PRESS':
                $kgPerHour = $speed ?? (float) ($sim['press_kg_per_hr'] ?? 0);

                if ($kgPerHour <= 0) {
                    return $empty + ['reason' => 'Kapasitas Press belum diisi.'];
                }

                return [
                    'rate' => $kgPerHour / 60,
                    'unit' => 'kg/menit',
                    'basis' => 'kg',
                    'note' => number_format($kgPerHour, 0, ',', '.').' kg/jam = '
                        .number_format($kgPerHour / 60, 2, ',', '.').' kg/menit',
                    'reason' => null,
                ];

            case 'CUTTING':
                $lengthMm = (float) ($data['cut_length_mm'] ?? 0);
                $widthMm = (float) ($data['cut_width_mm'] ?? 0);
                $thicknessMm = (float) ($data['cut_thickness_mm'] ?? 0);

                if ($lengthMm <= 0 || $widthMm <= 0) {
                    return $empty + ['reason' => 'Panjang dan lebar potong belum diisi, performance Mesin Potong tidak bisa dihitung.'];
                }

                $widthOut = $this->parentWidthMm($data, $workOrder);

                if ($widthOut === null) {
                    return $empty + ['reason' => 'Lebar papan induk (W_out) belum tersedia — pilih SPK yang punya snapshot kalkulasi atau isi lebar papan induk.'];
                }

                $plan = HoneycombCalculatorService::cuttingPlan($widthOut, $lengthMm, $widthMm, $thicknessMm, $sim);
                $handling = (float) ($sim['pot_handling'] ?? 1.25);
                $minutesPerBoard = $plan['distance_per_board_m'] / max(0.1, $plan['speed']) + $handling;
                $rate = $plan['yield'] / max(0.01, $minutesPerBoard);

                return [
                    'rate' => $rate,
                    'unit' => 'pcs/menit',
                    'basis' => 'qty',
                    'note' => $plan['yield'].' pcs/papan ÷ ('
                        .number_format($plan['distance_per_board_m'], 2, ',', '.').' m ÷ '
                        .number_format($plan['speed'], 1, ',', '.').' m/menit + handling '
                        .number_format($handling, 2, ',', '.').' menit) = '
                        .number_format($rate, 2, ',', '.').' pcs/menit (papan induk '
                        .number_format($widthOut, 0, ',', '.').' mm)',
                    'reason' => null,
                ];

            case 'CNC':
                $lengthMm = (float) ($data['length_mm'] ?? 0);
                $widthMm = (float) ($data['width_mm'] ?? 0);
                $speed ??= (float) ($sim['cnc_speed_base'] ?? 0);

                if ($lengthMm <= 0 || $widthMm <= 0) {
                    return $empty + ['reason' => 'Panjang dan lebar CNC belum diisi, performance CNC tidak bisa dihitung.'];
                }

                if ($speed <= 0) {
                    return $empty + ['reason' => 'Kecepatan standar CNC belum diisi.'];
                }

                $factor = (float) ($sim['cnc_path_factor'] ?? 1.15);
                $pathM = (2 * ($lengthMm + $widthMm) / 1000) * $factor;
                $rate = $speed / max(0.01, $pathM);

                return [
                    'rate' => $rate,
                    'unit' => 'pcs/menit',
                    'basis' => 'qty',
                    'note' => number_format($speed, 1, ',', '.').' m/menit ÷ lintasan '
                        .number_format($pathM, 2, ',', '.').' m/pcs = '
                        .number_format($rate, 2, ',', '.').' pcs/menit',
                    'reason' => null,
                ];

            case 'ANGLEBOARD':
                $lengthMm = (float) ($data['length_mm'] ?? 0);
                $thicknessMm = (float) ($data['actual_thickness_mm'] ?? 0);

                if ($lengthMm <= 0) {
                    return $empty + ['reason' => 'Panjang siku belum diisi, performance Mesin Siku tidak bisa dihitung.'];
                }

                $speed = $this->sikuSpeed($lengthMm, $thicknessMm, $sim);
                $lengthM = $lengthMm / 1000;
                $rate = $speed / $lengthM;

                return [
                    'rate' => $rate,
                    'unit' => 'pcs/menit',
                    'basis' => 'qty',
                    'note' => 'speed siku '.number_format($lengthMm, 0, ',', '.').' mm = '
                        .number_format($speed, 1, ',', '.').' m/menit ÷ '
                        .number_format($lengthM, 2, ',', '.').' m/pcs = '
                        .number_format($rate, 2, ',', '.').' pcs/menit',
                    'reason' => null,
                ];

            case 'SLITTING':
                $speed ??= (float) ($sim['slit_speed_base'] ?? 0);
                $gsm = (float) ($data['slit_gsm'] ?? 0);

                if ($speed <= 0) {
                    return $empty + ['reason' => 'Kecepatan standar Slitting belum diisi.'];
                }

                if ($gsm <= 0) {
                    return $empty + ['reason' => 'Gramatur kertas slit belum diisi, panjang roll hasil tidak bisa dihitung.'];
                }

                $rolls = 0.0;
                $totalLengthM = 0.0;

                foreach ((array) ($data['slitting_cuts'] ?? []) as $cut) {
                    if (! is_array($cut)) {
                        continue;
                    }

                    $widthMm = (float) ($cut['width_mm'] ?? 0);
                    $qty = (float) ($cut['qty_roll'] ?? 0);
                    $weight = (float) ($cut['weight_kg'] ?? 0);

                    if ($widthMm <= 0 || $qty <= 0) {
                        continue;
                    }

                    $totalLengthM += $this->rollLengthM($widthMm, $gsm, $weight, $qty, $sim) * $qty;
                    $rolls += $qty;
                }

                if ($rolls <= 0) {
                    $widthMm = (float) ($data['slit_width_mm'] ?? 0);

                    if ($widthMm <= 0) {
                        return $empty + ['reason' => 'Lebar hasil slit belum diisi, performance Slitting tidak bisa dihitung.'];
                    }

                    $rolls = 1.0;
                    $totalLengthM = $this->rollLengthM($widthMm, $gsm, 0, 1, $sim);
                }

                $avgLengthM = $totalLengthM / $rolls;

                if ($avgLengthM <= 0) {
                    return $empty + ['reason' => 'Panjang roll hasil slit tidak bisa dihitung dari lebar dan gramatur.'];
                }

                $rate = $speed / $avgLengthM;

                return [
                    'rate' => $rate,
                    'unit' => 'roll/menit',
                    'basis' => 'qty',
                    'note' => 'panjang roll rata-rata '.number_format($avgLengthM, 0, ',', '.').' m; '
                        .number_format($speed, 1, ',', '.').' m/menit ÷ '
                        .number_format($avgLengthM, 0, ',', '.').' m/roll = '
                        .number_format($rate, 3, ',', '.').' roll/menit',
                    'reason' => null,
                ];
            default:
                return $empty + ['reason' => 'Jenis mesin tidak dikenali, performance tidak dihitung.'];
        }
    }

    /** Speed Mesin Siku (m/menit) dari panjang & tebal, sesuai sheet 7 workbook PPIC. */
    protected function sikuSpeed(float $lengthMm, float $thicknessMm, array $sim): float
    {
        $min = (float) ($sim['siku_speed_min'] ?? 5);
        $max = (float) ($sim['siku_speed_max'] ?? 17);
        $lengthMin = (float) ($sim['siku_length_min_mm'] ?? 500);
        $lengthMax = (float) ($sim['siku_length_max_mm'] ?? 2000);
        $thicknessRef = (float) ($sim['siku_thickness_ref_mm'] ?? 4.5);

        $raw = $min
            + (($lengthMm - $lengthMin) / max(1.0, $lengthMax - $lengthMin)) * ($max - $min)
            - max(0, $thicknessMm - $thicknessRef) * 0.5;

        return round(max($min, min($max, $raw)), 1);
    }

    /** Lebar papan induk (W_out) mesin Potong: dari laporan, lalu snapshot SPK. */
    protected function parentWidthMm(array $data, ?WorkOrder $workOrder): ?float
    {
        $fromLog = (float) ($data['parent_width_mm'] ?? 0);

        if ($fromLog > 0) {
            return $fromLog;
        }

        $snapshot = (array) ($workOrder?->calc_snapshot ?? []);
        $fromSnapshot = (float) ($snapshot['geometry']['width_out_mm'] ?? 0);

        return $fromSnapshot > 0 ? $fromSnapshot : null;
    }

    /** Panjang (m) satu roll hasil slit dari berat, lebar, dan gramatur. */
    protected function rollLengthM(float $widthMm, float $gsm, float $weightKg, float $qty, array $sim): float
    {
        $perRollKg = $weightKg > 0 && $qty > 0
            ? $weightKg / $qty
            : (float) ($sim['slit_roll_weight_kg'] ?? 25);
        $gramPerM = ($widthMm / 1000) * $gsm;

        return $gramPerM > 0 ? $perRollKg / ($gramPerM / 1000) : 0.0;
    }

    /** Lini produksi laporan: dari relasi SPK, lalu nama mesin, lalu jenis proses. */
    protected function lineFor(ProductionLog $log): ?ProductionLine
    {
        $line = $log->workOrder?->productionLine;

        if ($line) {
            return $line;
        }

        if (blank($log->machine_name)) {
            return null;
        }

        $named = ProductionLine::query()->where('name', $log->machine_name)->first();

        if ($named) {
            return $named;
        }

        $process = $this->processTypeFromName((string) $log->machine_name);

        if (! $process) {
            return null;
        }

        $candidates = ProductionLine::query()->where('process_type', $process)->get();
        $digits = $this->nameDigits((string) $log->machine_name);

        // "Mesin Laminating Lini 1" harus memakai lini 1, bukan lini pertama yang ditemukan.
        if ($digits !== '') {
            $matched = $candidates->first(fn (ProductionLine $row) => $this->nameDigits((string) $row->name) === $digits);

            if ($matched) {
                return $matched;
            }
        }

        return $candidates->first();
    }

    /** Kumpulan angka pada nama mesin, dipakai mencocokkan nama laporan dengan master lini. */
    protected function nameDigits(string $name): string
    {
        preg_match_all('/\d+/', $name, $matches);
        $digits = array_values(array_unique($matches[0]));
        sort($digits);

        return implode(',', $digits);
    }

    protected function processType(ProductionLog $log, ?ProductionLine $line): ?string
    {
        return $line?->process_type ?: $this->processTypeFromName((string) $log->machine_name);
    }

    /** Tebak jenis proses dari nama mesin bila SPK/lini tidak menyediakan. */
    public function processTypeFromName(string $machineName): ?string
    {
        $name = strtolower($machineName);

        return match (true) {
            str_contains($name, 'eck') => 'ECK',
            str_contains($name, 'laminating') => 'LAMINATING',
            str_contains($name, 'siku') => 'ANGLEBOARD',
            str_contains($name, 'slitting') => 'SLITTING',
            str_contains($name, 'cnc') => 'CNC',
            str_contains($name, 'assembling') => 'ASSEMBLING',
            str_contains($name, 'press') => 'PRESS',
            str_contains($name, 'potong') => 'CUTTING',
            default => null,
        };
    }

    /**
     * Rincian waste / BS dari sekumpulan laporan produksi.
     *
     * Aturannya mengikuti praktik lapangan: semua waste produksi (setup, trim,
     * BS) bisa dipress ball KECUALI waste Mesin Siku dan paper core
     * (selongsong inti roll) yang dijual curah. "Sudah dipress" dibaca dari
     * hasil FG laporan mesin Press, sehingga laporan Press tidak dihitung
     * dua kali sebagai waste masuk.
     *
     * @param  Collection<int, ProductionLog>  $logs
     * @return array{pressable_kg: float, siku_kg: float, core_kg: float, pressed_kg: float, pressed_balls: float}
     */
    public function wasteBreakdown(Collection $logs): array
    {
        $coreRate = (float) config('honeycomb.sim_params.paper_core_pct', 1.2) / 100;

        $sikuWaste = 0.0;
        $pressableWaste = 0.0;
        $pressedKg = 0.0;
        $pressedBalls = 0.0;
        $coreKg = 0.0;

        foreach ($logs as $log) {
            $process = $this->processType($log, $log->workOrder?->productionLine) ?: 'OTHER';
            $waste = $log->totalWasteKg();

            if ($process === 'PRESS') {
                $pressedKg += (float) $log->good_weight_kg;
                $pressedBalls += (float) $log->good_qty;

                continue;
            }

            if ($process === 'ANGLEBOARD') {
                $sikuWaste += $waste;
            } else {
                $pressableWaste += $waste;
            }

            if (in_array($process, ['ECK', 'LAMINATING', 'SLITTING'], true)) {
                $coreKg += (float) $log->core_paper_used_kg * $coreRate;
            }
        }

        return [
            'pressable_kg' => $pressableWaste,
            'siku_kg' => $sikuWaste,
            'core_kg' => $coreKg,
            'pressed_kg' => $pressedKg,
            'pressed_balls' => $pressedBalls,
        ];
    }

    /**
     * Berat waste yang sudah keluar gudang (terjual) pada rentang tanggal.
     *
     * @param  array{0: string, 1: string}  $bounds  [tanggal awal, tanggal akhir]
     */
    public function soldWasteKg(array $bounds): float
    {
        $matchName = fn ($query) => $query->where(fn ($name) => $name
            ->where('name', 'like', '%waste%')
            ->orWhere('name', 'like', '%scrap%')
            ->orWhere('name', 'like', '%baled%')
            ->orWhere('name', 'like', '%ball%')
            ->orWhere('name', 'like', '%bs %'));

        $materialIds = Material::query()->where(fn ($query) => $matchName($query))->pluck('id');
        $productIds = Product::query()->where(fn ($query) => $matchName($query))->pluck('id');

        if ($materialIds->isEmpty() && $productIds->isEmpty()) {
            return 0.0;
        }

        return (float) StockMovement::query()
            ->where('type', 'OUT')
            ->whereBetween('created_at', $bounds)
            ->where(function ($query) use ($materialIds, $productIds) {
                $query->where(fn ($inner) => $inner->where('item_type', 'MATERIAL')->whereIn('item_id', $materialIds))
                    ->orWhere(fn ($inner) => $inner->where('item_type', 'PRODUCT')->whereIn('item_id', $productIds));
            })
            ->sum('weight_kg');
    }

    /** Label tampilan jenis proses mesin. */
    public function processLabel(?string $process): string
    {
        return match ($process) {
            'ECK' => 'ECK',
            'LAMINATING' => 'Laminating',
            'CUTTING' => 'Potong',
            'CNC' => 'CNC',
            'ASSEMBLING' => 'Assembling',
            'ANGLEBOARD' => 'Siku',
            'SLITTING' => 'Slitting',
            'PRESS' => 'Press BS',
            default => 'Lainnya',
        };
    }
}
