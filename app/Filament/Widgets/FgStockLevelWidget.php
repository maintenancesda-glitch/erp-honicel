<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\FinishedGoodsStock;
use App\Services\FinishedGoodsStockService;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;

/** Widget: ringkasan Stok Barang Jadi (FG) dari laporan produksi yang diposting. */
class FgStockLevelWidget extends Widget
{
    protected static bool $isDiscovered = false;

    protected static string $view = 'filament.widgets.fg-stock-level';

    protected int|string|array $columnSpan = 'full';

    /** Ditaruh paling bawah dashboard. */
    protected static ?int $sort = 20;

    /** @return Collection<int, array> */
    public function getRowsProperty(): Collection
    {
        // Sama dengan halaman Stok Barang Jadi: sudah dikurangi pengiriman.
        return app(FinishedGoodsStockService::class)->netRows();
    }

    public function getStockUrlProperty(): string
    {
        return FinishedGoodsStock::getUrl();
    }
}
