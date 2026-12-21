<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\ExportsReportTables;
use App\Filament\Concerns\HasNoPeriodFilter;
use App\Models\ProductionLog;
use App\Services\FinishedGoodsStockService;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class FinishedGoodsStock extends Page
{
    use ExportsReportTables;
    use HasNoPeriodFilter;

    protected static ?string $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?string $navigationGroup = 'Gudang & Logistik';

    protected static ?string $navigationLabel = 'Stok Barang Jadi';

    protected static ?string $title = 'Stok Barang Jadi';

    protected static ?int $navigationSort = 2;

    protected static string $view = 'filament.pages.finished-goods-stock';

    public function getRowsProperty(): Collection
    {
        // Stok netto: sudah dikurangi pengiriman Surat Jalan per kategori.
        return app(FinishedGoodsStockService::class)->netRows();
    }

    /**
     * Batch hasil produksi beserta QR-nya, supaya label bisa dilihat dan
     * dicetak langsung dari halaman stok tanpa membuka laporan satu per satu.
     */
    public function getBatchesProperty(): Collection
    {
        $stock = app(FinishedGoodsStockService::class);

        return ProductionLog::query()
            ->with(['workOrder.productionLine'])
            ->where('status', 'POSTED')
            ->whereNotNull('batch_number')
            ->orderByDesc('log_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (ProductionLog $log): array => [
                'batch' => $log->batch_number,
                'id' => $log->getKey(),
                'date' => $log->log_date?->format('d/m/Y'),
                'machine' => $log->machine_name ?: '—',
                'shift' => $log->shift,
                'url' => route('production-logs.qr', $log),
                'detail_url' => BatchDetail::getUrl(['batchNumber' => $log->batch_number]),
                'label_url' => route('production-logs.label', $log),
                'items' => $stock->rowsFor($log),
            ]);
    }

    /** Unduh stok barang jadi per spesifikasi (netto setelah pengiriman Surat Jalan). */
    public function exportExcel(): BinaryFileResponse
    {
        [$headings, $rows] = $this->exportTable();

        return $this->downloadExcel('Stok Barang Jadi', $headings, $rows, $this->exportFilename('stok-barang-jadi'));
    }

    public function exportPdf(): BinaryFileResponse
    {
        [$headings, $rows] = $this->exportTable();

        return $this->downloadPdf(
            'Stok Barang Jadi',
            $headings,
            $rows,
            $this->exportFilename('stok-barang-jadi'),
            'Stok dihitung dari laporan produksi berstatus Diposting lalu dikurangi pengiriman Surat Jalan per kategori produk. SKU dan deskripsi mengikuti spesifikasi laporan, bukan master produk.',
        );
    }

    /** @return array{0: array<int, string>, 1: array<int, array<int, mixed>>} */
    protected function exportTable(): array
    {
        $headings = ['SKU', 'Deskripsi Produk', 'Kategori', 'Mesin / Lini', 'Satuan', 'Stok', 'Berat (kg)', 'Laporan', 'Terakhir'];

        $rows = $this->rows->map(fn (array $row) => [
            $row['sku'],
            $row['name'],
            $row['category_label'],
            $row['machines'] ?: '—',
            $row['unit'],
            number_format((float) $row['qty'], 2, ',', '.'),
            number_format((float) $row['weight_kg'], 2, ',', '.'),
            number_format((float) $row['logs'], 0, ',', '.'),
            $row['last_date'] ?? '—',
        ])->values();

        if ($rows->isNotEmpty()) {
            $rows->push([
                'TOTAL',
                number_format($rows->count(), 0, ',', '.').' jenis SKU',
                '',
                '',
                '',
                number_format((float) $this->rows->sum('qty'), 2, ',', '.'),
                number_format((float) $this->rows->sum('weight_kg'), 2, ',', '.'),
                number_format((float) $this->rows->sum('logs'), 0, ',', '.'),
                '',
            ]);
        }

        return [$headings, $rows->all()];
    }
}
