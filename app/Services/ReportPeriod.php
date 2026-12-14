<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * Rentang tanggal laporan produksi: harian, mingguan, bulanan, atau tahunan.
 *
 * Tanggal acuan (anchor) boleh tanggal mana saja di dalam periode; rentangnya
 * lalu dilebarkan sesuai granularitas. Minggu mengikuti Senin–Minggu.
 */
class ReportPeriod
{
    public const GRANULARITIES = [
        'daily' => 'Harian',
        'weekly' => 'Mingguan',
        'monthly' => 'Bulanan',
        'yearly' => 'Tahunan',
    ];

    public function __construct(
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public string $granularity,
    ) {}

    public static function make(?string $granularity, ?string $anchor): self
    {
        $granularity = array_key_exists((string) $granularity, self::GRANULARITIES)
            ? (string) $granularity
            : 'monthly';

        try {
            $base = filled($anchor)
                ? CarbonImmutable::parse((string) $anchor)
                : CarbonImmutable::now();
        } catch (\Throwable) {
            $base = CarbonImmutable::now();
        }

        [$start, $end] = match ($granularity) {
            'daily' => [$base->startOfDay(), $base->endOfDay()],
            'weekly' => [
                $base->startOfWeek(CarbonImmutable::MONDAY)->startOfDay(),
                $base->endOfWeek(CarbonImmutable::SUNDAY)->endOfDay(),
            ],
            'yearly' => [$base->startOfYear()->startOfDay(), $base->endOfYear()->endOfDay()],
            default => [$base->startOfMonth()->startOfDay(), $base->endOfMonth()->endOfDay()],
        };

        return new self($start, $end, $granularity);
    }

    /**
     * Batas query siap pakai.
     *
     * Memakai datetime penuh karena kolom tanggal tersimpan sebagai
     * "Y-m-d H:i:s"; batas atas berupa tanggal saja akan memotong laporan
     * pada hari terakhir periode.
     *
     * @return array{0: string, 1: string}
     */
    public function bounds(): array
    {
        return [$this->start->toDateTimeString(), $this->end->toDateTimeString()];
    }

    public function label(): string
    {
        return match ($this->granularity) {
            'daily' => $this->start->locale('id')->translatedFormat('d F Y'),
            'weekly' => $this->start->locale('id')->translatedFormat('d M Y')
                .' – '.$this->end->locale('id')->translatedFormat('d M Y'),
            'yearly' => $this->start->locale('id')->translatedFormat('Y'),
            default => $this->start->locale('id')->translatedFormat('F Y'),
        };
    }

    public function days(): int
    {
        return (int) $this->start->diffInDays($this->end) + 1;
    }
}
