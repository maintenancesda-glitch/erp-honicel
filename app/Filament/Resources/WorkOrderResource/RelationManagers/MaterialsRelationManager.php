<?php

namespace App\Filament\Resources\WorkOrderResource\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class MaterialsRelationManager extends RelationManager
{
    protected static string $relationship = 'materials';

    protected static ?string $title = 'Kebutuhan Material (SPK)';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('material.name')->label('Material'),
                Tables\Columns\TextColumn::make('material.category')->label('Kategori'),
                Tables\Columns\TextColumn::make('planned_qty')->label('Rencana (kg)')->numeric(decimalPlaces: 4),
                Tables\Columns\TextColumn::make('actual_qty')->label('Aktual (kg)')->numeric(decimalPlaces: 4),
                Tables\Columns\TextColumn::make('unit.code')->label('Satuan'),
            ]);
    }
}
