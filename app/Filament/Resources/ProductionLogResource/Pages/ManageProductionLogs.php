<?php

namespace App\Filament\Resources\ProductionLogResource\Pages;

use App\Filament\Resources\ProductionLogResource;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManageProductionLogs extends ManageRecords
{
    protected static string $resource = ProductionLogResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()->label('Input Laporan Produksi')->modalWidth('5xl')];
    }
}
