<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UnitResource\Pages;
use App\Models\Unit;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class UnitResource extends Resource
{
    protected static ?string $model = Unit::class;

    protected static ?string $navigationIcon = 'heroicon-o-scale';

    protected static ?string $navigationGroup = 'Master Data';

    protected static ?string $navigationLabel = 'Satuan';

    protected static ?string $modelLabel = 'Satuan';

    protected static ?string $pluralModelLabel = 'Satuan';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('code')
                ->label('Kode Satuan')
                ->required()
                ->maxLength(12)
                ->unique(ignoreRecord: true)
                ->placeholder('KG, ROLL, M2, PCS, DRUM'),
            Forms\Components\TextInput::make('name')
                ->label('Nama Satuan')
                ->required()
                ->maxLength(255),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')->label('Kode')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('name')->label('Nama')->searchable(),
                Tables\Columns\TextColumn::make('materials_count')->label('Jumlah Material')->counts('materials'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->modalWidth('3xl'),
                Tables\Actions\EditAction::make()->modalWidth('3xl'),
                Tables\Actions\DeleteAction::make()
                    ->visible(fn (Unit $record) => auth()->user()?->can('delete', $record) ?? false),
            ])
            ->bulkActions([
                Tables\Actions\DeleteBulkAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageUnits::route('/'),
        ];
    }
}
