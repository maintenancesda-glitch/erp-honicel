<?php

namespace App\Filament\Concerns;

use App\Exports\TableExport;
use Barryvdh\DomPDF\Facade\Pdf;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Unduh tabel laporan sebagai Excel atau PDF.
 *
 * Halaman laporan menyusun header dan barisnya sendiri (sesuai filter yang
 * sedang aktif), trait ini hanya menangani berkasnya supaya seluruh halaman
 * memakai format dan nama file yang sama. Halaman yang tidak punya filter
 * periode (kalkulator, stok, lacak batch) memakai trait HasNoPeriodFilter
 * supaya $this->periodLabel dan $this->period tetap terisi.
 */
trait ExportsReportTables
{
    /**
     * @param  array<int, string>  $headings
     * @param  array<int, array<int, mixed>>  $rows
     * @param  string|null  $notes  Catatan kaki PDF; bila kosong memakai catatan laporan produksi.
     */
    protected function downloadExcel(string $title, array $headings, array $rows, string $filename): BinaryFileResponse
    {
        return Excel::download(new TableExport($title, $headings, $rows), $filename.'.xlsx');
    }

    /**
     * @param  array<int, string>  $headings
     * @param  array<int, array<int, mixed>>  $rows
     */
    protected function downloadPdf(string $title, array $headings, array $rows, string $filename, ?string $notes = null): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'laporan-').'.pdf';

        Pdf::loadView('pdf.report-table', [
            'title' => $title,
            'headings' => $headings,
            'rows' => $rows,
            'period' => $this->periodLabel,
            'filters' => $this->exportFilterSummary(),
            'notes' => $notes,
        ])->setPaper('a4', 'landscape')->save($path);

        return response()->download($path, $filename.'.pdf')->deleteFileAfterSend();
    }

    /**
     * Nama file: awalan laporan + rentang tanggal periode aktif.
     * Periode sehari (atau halaman tanpa filter memakai waktu ekspor) hanya
     * menulis satu tanggal agar nama filenya tidak tanggal ganda.
     */
    protected function exportFilename(string $prefix): string
    {
        $start = $this->period->start->format('Ymd');
        $end = $this->period->end->format('Ymd');

        return $prefix.'-'.$start.($start === $end ? '' : '-'.$end);
    }

    /** Ringkasan filter aktif untuk dicetak di kepala PDF. */
    protected function exportFilterSummary(): string
    {
        $parts = ['Periode: '.$this->periodLabel];

        $machine = $this->machine ?? 'ALL';
        $line = $this->line ?? 'ALL';
        $shift = $this->shift ?? 'ALL';

        if ($machine !== 'ALL') {
            $parts[] = 'Mesin: '.$machine;
        }

        if ($line !== 'ALL') {
            $parts[] = 'Lini: '.($this->lineOptions[$line] ?? $line);
        }

        if ($shift !== 'ALL') {
            $parts[] = 'Shift: '.str_replace('_', ' ', (string) $shift);
        }

        return implode(' • ', $parts);
    }
}
