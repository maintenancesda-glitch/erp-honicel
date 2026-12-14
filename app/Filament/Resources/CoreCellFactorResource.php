<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CoreCellFactorResource\Pages;
use App\Models\CoreCellFactor;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class CoreCellFactorResource extends Resource
{
    protected static ?string $model = CoreCellFactor::class;

    protected static ?string $navigationIcon = 'heroicon-o-cube-transparent';

    protected static ?string $navigationGroup = 'Master Data';

    protected static ?string $navigationLabel = 'Faktor Cell Core';

    protected static ?string $modelLabel = 'Faktor Cell';

    protected static ?string $pluralModelLabel = 'Faktor Cell Core';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Geometri Cell')->columns(3)->schema([
                Forms\Components\TextInput::make('code')->label('Kode Cell')->required()->unique(ignoreRecord: true)
                    ->helperText('Contoh: AAA, AA, AL, AB, BL, CL, DL, EL, FL'),
                Forms\Components\TextInput::make('cell_size_mm')->label('Ukuran Cell (mm)')->numeric()->step('0.01')->required(),
                Forms\Components\TextInput::make('alpha_deg')->label('Alpha (derajat)')->numeric()->step('0.01')->required(),
                Forms\Components\TextInput::make('b_factor')->label('Faktor b')->numeric()->step('0.0001')->required(),
                Forms\Components\TextInput::make('f_factor')->label('Faktor f')->numeric()->step('0.0001')->required(),
                Forms\Components\TextInput::make('core_density_factor')->label('Faktor Densitas Core')->numeric()->step('0.0001')->default(1),
                Forms\Components\TextInput::make('paper_gsm')->label('GSM Kertas (opsional)')->numeric(),
                Forms\Components\TextInput::make('pipe_label')->label('Pipa Mesin'),
                Forms\Components\Toggle::make('is_active')->label('Aktif')->default(true)->inline(false),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('code')->label('Kode')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('cell_size_mm')->label('Cell (mm)')->numeric(),
                Tables\Columns\TextColumn::make('b_factor')->label('b')->numeric(decimalPlaces: 4),
                Tables\Columns\TextColumn::make('f_factor')->label('f')->numeric(decimalPlaces: 4),
                Tables\Columns\TextColumn::make('alpha_deg')->label('Alpha')->numeric(decimalPlaces: 1),
                Tables\Columns\TextColumn::make('pipe_label')->label('Pipa'),
                Tables\Columns\IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->modalWidth('5xl'),
                Tables\Actions\EditAction::make()->modalWidth('5xl'),
                Tables\Actions\DeleteAction::make()
                    ->visible(fn (CoreCellFactor $record) => auth()->user()?->can('delete', $record) ?? false),
            ])
            ->bulkActions([Tables\Actions\DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageCoreCellFactors::route('/')];
    }
}
