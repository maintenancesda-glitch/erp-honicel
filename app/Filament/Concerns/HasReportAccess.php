<?php

namespace App\Filament\Concerns;

/**
 * Halaman laporan produksi (OEE, rekap produksi, analisa downtime) hanya untuk
 * pengguna yang memantau kinerja: admin, supervisor, dan manager.
 *
 * Role lain tetap dapat melihat data mentahnya lewat menu Laporan Produksi,
 * tetapi tidak membuka halaman ringkasan ini. Menu juga otomatis tersembunyi
 * karena Filament memakai canAccess() saat menyusun navigasi.
 */
trait HasReportAccess
{
    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole(['super_admin', 'supervisor', 'manager']) ?? false;
    }
}
