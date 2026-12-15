<?php

namespace App\Filament\Concerns;

use App\Models\ProductionLog;

/**
 * Label spesifikasi ukuran satu laporan produksi.
 *
 * Dipakai halaman Rekap Produksi (analisis per ukuran) dan halaman Lacak
 * Batch, supaya keduanya menampilkan ukuran dengan urutan sumber yang sama:
 * item pesanan → master produk → dimensi yang diisi operator di data mesin.
 */
trait DescribesProductionLog
{
    protected function specLabel(ProductionLog $log): string
    {
        $item = $log->workOrder?->salesOrderItem;
        $product = $log->workOrder?->product;
        $data = (array) ($log->machine_data ?? []);

        $length = (float) ($item?->length_mm ?? $product?->length_mm ?? $data['cut_length_mm'] ?? $data['length_mm'] ?? 0);
        $width = (float) ($item?->width_mm ?? $product?->width_mm ?? $data['cut_width_mm'] ?? $data['width_mm'] ?? 0);
        $thickness = (float) ($item?->thickness_mm ?? $product?->thickness_mm ?? $data['cut_thickness_mm'] ?? $data['actual_thickness_mm'] ?? 0);

        $num = fn (float $value) => number_format($value, 0, ',', '.').' mm';

        if ($length > 0 && $width > 0) {
            return $num($length).' × '.$num($width).($thickness > 0 ? ' × '.$num($thickness) : '');
        }

        if (filled($product?->name)) {
            return (string) $product->name;
        }

        return 'Tanpa spesifikasi';
    }
}
