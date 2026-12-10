<?php

namespace App\Filament\Widgets;

use App\Services\FinishedGoodsStockService;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;

/** Widget: ringkasan Stok Barang Jadi (FG) dari laporan produksi yang diposting. */
class FgStockLevelWidget extends Widget
{
    protected static string $view = 'filament.widgets.fg-stock-level';

    protected int | string | array $columnSpan = 'full';

    /** Ditaruh paling bawah dashboard. */
    protected static ?int $sort = 20;

    /** @return Collection<int, array> */
    public function getRowsProperty(): Collection
    {
        return app(FinishedGoodsStockService::class)->rows();
    }

    public function getStockUrlProperty(): string
    {
        return \App\Filament\Pages\FinishedGoodsStock::getUrl();
    }
}
