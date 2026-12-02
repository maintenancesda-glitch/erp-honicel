<?php

namespace App\Filament\Resources\GoodsReceiptResource\Pages;

use App\Filament\Resources\GoodsReceiptResource;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManageGoodsReceipts extends ManageRecords
{
    protected static string $resource = GoodsReceiptResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()->label('Input Penerimaan')->modalWidth('7xl')];
    }
}
