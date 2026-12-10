<?php

namespace App\Filament\Pages;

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
}
