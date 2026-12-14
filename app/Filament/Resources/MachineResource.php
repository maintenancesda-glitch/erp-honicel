<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MachineResource\Pages;
use App\Models\Machine;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class MachineResource extends Resource
{
    protected static ?string $model = Machine::class;

    protected static ?string $navigationIcon = 'heroicon-o-wrench-screwdriver';

    protected static ?string $navigationGroup = 'Master Data';

    protected static ?string $navigationLabel = 'Daftar Mesin';

    protected static ?string $modelLabel = 'Mesin';

    protected static ?string $pluralModelLabel = 'Mesin';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('code')->label('Kode Mesin')->required()->unique(ignoreRecord: true),
            Forms\Components\TextInput::make('name')->label('Nama Mesin')->required(),
            Forms\Components\Select::make('production_line_id')->label('Lini Produksi')
                ->relationship('productionLine', 'name')->searchable()->preload(),
            Forms\Components\Select::make('process_type')->label('Jenis Proses')
                ->options(ProductionLineResource::PROCESS_OPTIONS)->required(),
            Forms\Components\TextInput::make('capacity_per_hour')->label('Kapasitas/Jam')->numeric()->default(0),
            Forms\Components\TextInput::make('standard_sdm')->label('SDM Standar')->numeric()->default(1),
            Forms\Components\Toggle::make('is_active')->label('Aktif')->default(true)->inline(false),
            Forms\Components\Textarea::make('notes')->label('Catatan')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')->label('Kode')->searchable(),
                Tables\Columns\TextColumn::make('name')->label('Mesin')->searchable(),
                Tables\Columns\TextColumn::make('productionLine.name')->label('Lini')->placeholder('-'),
                Tables\Columns\TextColumn::make('process_type')->label('Proses')->badge(),
                Tables\Columns\TextColumn::make('capacity_per_hour')->label('Kapasitas/Jam'),
                Tables\Columns\TextColumn::make('standard_sdm')->label('SDM'),
                Tables\Columns\IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->modalWidth('3xl'),
                Tables\Actions\EditAction::make()->modalWidth('3xl'),
                Tables\Actions\DeleteAction::make()
                    ->visible(fn (Machine $record) => auth()->user()?->can('delete', $record) ?? false),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageMachines::route('/')];
    }
}
