<?php

namespace App\Filament\Pages;

use App\Models\ProductionLog;
use App\Services\FinishedGoodsStockService;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

class FinishedGoodsStock extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?string $navigationGroup = 'Gudang & Logistik';

    protected static ?string $navigationLabel = 'Stok Barang Jadi';

    protected static ?string $title = 'Stok Barang Jadi';

    protected static ?int $navigationSort = 2;

    protected static string $view = 'filament.pages.finished-goods-stock';

    public function getRowsProperty(): Collection
    {
        return app(FinishedGoodsStockService::class)->rows();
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
}
