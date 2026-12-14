<?php

namespace App\Filament\Resources\MaterialResource\RelationManagers;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class RollsRelationManager extends RelationManager
{
    protected static string $relationship = 'rolls';

    protected static ?string $title = 'Tracking Roll Kertas';

    public function isReadOnly(): bool
    {
        return ! (auth()->user()?->can('update_material') ?? false);
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('roll_code')->label('Kode Roll')->required()->unique(ignoreRecord: true),
            Forms\Components\TextInput::make('initial_weight_kg')->label('Berat Awal (kg)')->numeric()->step('0.0001')->required(),
            Forms\Components\TextInput::make('current_weight_kg')->label('Berat Saat Ini (kg)')->numeric()->step('0.0001')->required(),
            Forms\Components\TextInput::make('width_mm')->label('Lebar (mm)')->numeric(),
            Forms\Components\Select::make('status')->label('Status')->options([
                'AVAILABLE' => 'Tersedia',
                'IN_USE' => 'Dipakai',
                'EMPTY' => 'Habis',
            ])->default('AVAILABLE')->required(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('roll_code')
            ->columns([
                Tables\Columns\TextColumn::make('roll_code')->label('Kode Roll')->searchable(),
                Tables\Columns\TextColumn::make('initial_weight_kg')->label('Awal (kg)')->numeric(decimalPlaces: 4),
                Tables\Columns\TextColumn::make('current_weight_kg')->label('Sisa (kg)')->numeric(decimalPlaces: 4),
                Tables\Columns\TextColumn::make('width_mm')->label('Lebar (mm)'),
                Tables\Columns\BadgeColumn::make('status')->label('Status')->colors([
                    'success' => 'AVAILABLE',
                    'warning' => 'IN_USE',
                    'gray' => 'EMPTY',
                ]),
            ])
            ->headerActions([Tables\Actions\CreateAction::make()->label('Tambah Roll')])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->visible(fn () => auth()->user()?->can('delete_material') ?? false),
            ]);
    }
}
