<?php

namespace App\Filament\Resources\MaterialRollResource\Pages;

use App\Filament\Resources\MaterialRollResource;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManageMaterialRolls extends ManageRecords
{
    protected static string $resource = MaterialRollResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()->label('Tambah Roll Kertas')->modalWidth('5xl')];
    }
}
