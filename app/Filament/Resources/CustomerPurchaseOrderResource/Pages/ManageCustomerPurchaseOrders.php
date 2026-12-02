<?php

namespace App\Filament\Resources\CustomerPurchaseOrderResource\Pages;

use App\Filament\Resources\CustomerPurchaseOrderResource;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManageCustomerPurchaseOrders extends ManageRecords
{
    protected static string $resource = CustomerPurchaseOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('Input PO Customer')
                ->modalWidth('7xl'),
        ];
    }
}
