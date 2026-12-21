<?php

namespace App\Filament\Resources\DeliveryOrderResource\Pages;

use App\Filament\Resources\DeliveryOrderResource;
use App\Services\FinishedGoodsStockService;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;
use Livewire\Component;

class ManageDeliveryOrders extends ManageRecords
{
    protected static string $resource = DeliveryOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()->label('Buat Surat Jalan')->modalWidth('7xl')
            ->before(function (Component $livewire): void {
                // Tolak simpan bila pengiriman melebihi stok produksi.
                // Item repeater tidak ikut dalam data dehydrated (relationship),
                // jadi dibaca langsung dari state modal action.
                $items = data_get($livewire, 'mountedActionsData.0.items') ?? [];

                app(FinishedGoodsStockService::class)
                    ->assertShipmentWithinStock($items, errorKey: 'mountedActionsData.0.items');
            }),
        ];
    }
}
