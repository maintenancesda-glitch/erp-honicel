<?php

namespace App\Services;

use App\Models\ProductionLog;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Nomor batch produksi: LB-YYYYMMDD-MESIN-URUTAN.
 *
 * Satu batch = satu laporan produksi (satu mesin, satu tanggal, satu shift),
 * jadi nomor ini menjadi identitas tetap yang dicetak pada label QR.
 *
 * Tanggal dan kode mesin dipakai karena itu yang dicari orang di lapangan
 * ("batch Laminating tanggal 11 mana?"). Shift sengaja TIDAK dimasukkan:
 * shift adalah data yang rawan dikoreksi, sedangkan nomor batch harus stabil.
 */
class BatchNumberService
{
    /** Potongan nama mesin => kode singkat pada nomor batch. */
    public const MACHINE_CODES = [
        'POTONG PAPAN KECIL' => 'POT',
        'LAMINATING' => 'LAM',
        'ASSEMBLING' => 'ASSY',
        'SLITTER' => 'SLIT',
        'SLITTING' => 'SLIT',
        'SIKU' => 'SIKU',
        'PRESS' => 'PRESS',
        'ECK' => 'ECK',
        'CNC' => 'CNC',
    ];

    public function generate(ProductionLog $log): string
    {
        $date = $log->log_date instanceof CarbonInterface
            ? CarbonImmutable::instance($log->log_date)
            : CarbonImmutable::parse($log->log_date ?? 'now');

        $prefix = $this->prefix($date->format('Ymd'), $this->machineCode($log->machine_name));

        return $prefix.str_pad((string) $this->nextSequence($prefix), 2, '0', STR_PAD_LEFT);
    }

    /** Kode mesin singkat, mis. "Mesin Laminating 2" => LAM2. */
    public function machineCode(?string $machineName): string
    {
        $name = strtoupper(trim((string) $machineName));

        if ($name === '') {
            return 'LAIN';
        }

        $number = preg_match('/(\d+)\s*$/', $name, $matches) === 1 ? $matches[1] : '';

        foreach (self::MACHINE_CODES as $needle => $code) {
            if (str_contains($name, $needle)) {
                return $code.$number;
            }
        }

        $fallback = preg_replace('/[^A-Z0-9]+/', '', $name) ?? '';

        return substr($fallback !== '' ? $fallback : 'LAIN', 0, 6);
    }

    protected function prefix(string $date, string $machineCode): string
    {
        return 'LB-'.$date.'-'.$machineCode.'-';
    }

    /** Urutan berikutnya untuk kombinasi tanggal + kode mesin yang sama. */
    protected function nextSequence(string $prefix): int
    {
        $sequence = 1;

        $numbers = ProductionLog::query()
            ->where('batch_number', 'like', $prefix.'%')
            ->pluck('batch_number');

        foreach ($numbers as $number) {
            $sequence = max($sequence, ((int) substr((string) $number, strlen($prefix))) + 1);
        }

        return $sequence;
    }
}
