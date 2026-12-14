<?php

namespace App\Http\Controllers;

use App\Filament\Pages\BatchDetail;
use App\Models\ProductionLog;
use App\Services\FinishedGoodsStockService;
use App\Services\QrCodeService;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Label QR batch ukuran 100 × 150 mm (potrait).
 *
 * Ditampilkan sebagai halaman HTML polos tanpa chrome panel supaya bisa
 * langsung dicetak ke printer label, dan versi PDF memakai ukuran kertas yang
 * sama persis dengan label fisik.
 */
class ProductionLabelController extends Controller
{
    public function show(ProductionLog $productionLog)
    {
        return view('labels.production-batch', $this->payload($productionLog));
    }

    public function pdf(ProductionLog $productionLog)
    {
        return Pdf::loadView('pdf.production-batch-label', $this->payload($productionLog))
            ->setPaper([0, 0, 283.46, 425.20], 'portrait')
            ->stream('Label-'.str_replace(['/', '\\'], '-', $productionLog->batch_number ?? 'log-'.$productionLog->getKey()).'.pdf');
    }

    /**
     * Data yang dipakai bersama oleh tampilan cetak dan PDF.
     *
     * @return array<string, mixed>
     */
    protected function payload(ProductionLog $productionLog): array
    {
        $productionLog->load([
            'workOrder.product',
            'workOrder.productionLine',
            'workOrder.salesOrderItem.salesOrder.customer',
        ]);

        $rows = app(FinishedGoodsStockService::class)->rowsFor($productionLog);
        $first = $rows->first();

        $url = $productionLog->batch_number
            ? BatchDetail::getUrl(['batchNumber' => $productionLog->batch_number])
            : url('/admin');

        return [
            'log' => $productionLog,
            'qr' => app(QrCodeService::class)->pngDataUri($url, size: 600, margin: 2),
            'sku' => $rows->pluck('sku')->filter()->implode(', ') ?: '—',
            'product' => $first['name'] ?? $productionLog->workOrder?->product?->name ?? '—',
            'unit' => $first['unit'] ?? $productionLog->workOrder?->unit ?? '',
            'shift' => [
                'SHIFT_1' => 'Shift 1 (00:00-08:00)',
                'SHIFT_2' => 'Shift 2 (08:00-16:00)',
                'SHIFT_3' => 'Shift 3 (16:00-24:00)',
            ][(string) $productionLog->shift] ?? (string) $productionLog->shift,
            'customer' => $productionLog->workOrder?->salesOrderItem?->salesOrder?->customer?->name,
        ];
    }
}
