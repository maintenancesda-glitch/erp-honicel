<?php

namespace App\Filament\Resources\CoreCellFactorResource\Pages;

use App\Filament\Resources\CoreCellFactorResource;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManageCoreCellFactors extends ManageRecords
{
    protected static string $resource = CoreCellFactorResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()->label('Tambah Faktor Cell')->modalWidth('5xl')];
    }
}
