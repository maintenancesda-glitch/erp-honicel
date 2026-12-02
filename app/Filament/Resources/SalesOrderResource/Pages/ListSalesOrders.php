<?php

namespace App\Filament\Resources\SalesOrderResource\Pages;

use App\Filament\Resources\SalesOrderResource;
use App\Services\DocumentNumberService;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ListSalesOrders extends ManageRecords
{
    protected static string $resource = SalesOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Tambah Sales Order')->modalWidth('5xl')
                ->mutateFormDataUsing(function (array $data) {
                    $data['number'] ??= app(DocumentNumberService::class)->generate('SO');
                    $data['order_date'] ??= now();

                    return $data;
                }),
        ];
    }
}
