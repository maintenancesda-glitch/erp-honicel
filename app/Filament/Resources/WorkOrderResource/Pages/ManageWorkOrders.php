<?php

namespace App\Filament\Resources\WorkOrderResource\Pages;

use App\Filament\Resources\WorkOrderResource;
use App\Filament\Widgets\ProductionShortageQueue;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManageWorkOrders extends ManageRecords
{
    protected static string $resource = WorkOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()->label('Terbitkan SPK')->modalWidth('5xl')];
    }

    protected function getHeaderWidgets(): array
    {
        return [ProductionShortageQueue::class];
    }
}
