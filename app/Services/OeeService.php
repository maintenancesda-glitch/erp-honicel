<?php

namespace App\Services;

use App\Models\ProductionLine;
use App\Models\ProductionLog;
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

        $rate = $this->rateInfo($process, $line, $machineData);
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
     * @return array{rate: ?float, unit: string, basis: string, note: ?string, reason: ?string}
     */
    public function rateInfo(?string $process, ?ProductionLine $line, array $data): array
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
                return $empty + ['reason' => 'Kecepatan Potong Papan Kecil (m/menit lintasan) belum terkonversi ke pcs.'];
            case 'CNC':
                return $empty + ['reason' => 'Kecepatan CNC (m/menit lintasan) belum terkonversi ke pcs.'];
            case 'ANGLEBOARD':
                return $empty + ['reason' => 'Kecepatan Mesin Siku (m/menit umpan) belum terkonversi ke pcs.'];
            case 'SLITTING':
                return $empty + ['reason' => 'Kecepatan Slitting (m/menit) belum terkonversi ke roll hasil.'];
            default:
                return $empty + ['reason' => 'Jenis mesin tidak dikenali, performance tidak dihitung.'];
        }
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

        return ProductionLine::query()->where('name', $log->machine_name)->first()
            ?? ProductionLine::query()->where('process_type', $this->processTypeFromName((string) $log->machine_name))->first();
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
}
