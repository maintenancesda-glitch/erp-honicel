<?php

namespace App\Filament\Resources\ProductionLineResource\Pages;

use App\Filament\Resources\ProductionLineResource;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManageProductionLines extends ManageRecords
{
    protected static string $resource = ProductionLineResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()->label('Tambah Lini')->modalWidth('5xl')];
    }
}
