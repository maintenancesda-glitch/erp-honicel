<?php

namespace App\Filament\Concerns;

use Carbon\CarbonInterface;

/**
 * Periode ekspor untuk halaman yang tidak punya filter waktu.
 *
 * Halaman simulasi, kalkulator, stok, dan lacak batch menampilkan seluruh
 * data sekaligus, jadi "periode"-nya adalah waktu ekspor itu sendiri: nama
 * file memakai tanggal ekspor dan kepala PDF menyebut keterangannya.
 * Dipakai bersama ExportsReportTables yang menyediakan tombol Excel/PDF.
 */
trait HasNoPeriodFilter
{
    /**
     * Waktu ekspor dipakai sebagai periode (awal = akhir) agar nama file
     * dan kepala PDF terisi tanpa halaman mendefinisikan filter sendiri.
     *
     * @return object{start: CarbonInterface, end: CarbonInterface}
     */
    public function getPeriodProperty(): object
    {
        $now = now();

        return new class($now, $now)
        {
            public function __construct(
                public CarbonInterface $start,
                public CarbonInterface $end,
            ) {}
        };
    }

    public function getPeriodLabelProperty(): string
    {
        return 'Seluruh data — diekspor '.$this->period->start->format('d/m/Y H:i');
    }
}
