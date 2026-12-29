<?php

namespace App\Filament\Resources\PressBsFormResource\Pages;

use App\Filament\Resources\PressBsFormResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ListPressBsForms extends ManageRecords
{
    protected static string $resource = PressBsFormResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Tambah Form Press BS')->modalWidth('3xl'),
        ];
    }
}
