<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MaterialRollResource\Pages;
use App\Models\Material;
use App\Models\MaterialRoll;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/**
 * Tabel khusus data kertas: satu baris per kode roll lengkap dengan sisa
 * beratnya. Terpisah dari MaterialResource agar detail roll tidak tersembunyi
 * di dalam tab relasi.
 */
class MaterialRollResource extends Resource
{
    protected static ?string $model = MaterialRoll::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-currency-dollar';

    protected static ?string $navigationGroup = 'Master Data';

    protected static ?string $navigationLabel = 'Data Roll Kertas';

    protected static ?string $modelLabel = 'Roll Kertas';

    protected static ?string $pluralModelLabel = 'Roll Kertas';

    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Identitas Roll')->columns(3)->schema([
                    Forms\Components\Select::make('material_id')
                        ->label('Jenis Kertas')
                        ->options(
                            Material::query()
                                ->where('category', 'PAPER_ROLL')
                                ->where('is_active', true)
                                ->orderBy('name')
                                ->pluck('name', 'id')
                        )
                        ->searchable()
                        ->preload()
                        ->required(),
                    Forms\Components\TextInput::make('roll_code')->label('Kode Roll')
                        ->required()
                        ->unique(ignoreRecord: true)
                        ->helperText('Kode roll unik, contoh: R-2412-001'),
                    Forms\Components\Select::make('status')->label('Status')
                        ->options([
                            'AVAILABLE' => 'Tersedia',
                            'IN_USE' => 'Dipakai',
                            'EMPTY' => 'Habis',
                        ])->default('AVAILABLE')->required(),
                ]),
                Forms\Components\Section::make('Berat & Dimensi')->columns(3)->schema([
                    Forms\Components\TextInput::make('initial_weight_kg')->label('Berat Awal (kg)')
                        ->numeric()->step('0.0001')->required(),
                    Forms\Components\TextInput::make('current_weight_kg')->label('Sisa Berat (kg)')
                        ->numeric()->step('0.0001')->required(),
                    Forms\Components\TextInput::make('width_mm')->label('Lebar (mm)')
                        ->numeric()->step('0.01'),
                ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('material.name')
                    ->label('Jenis Kertas')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('material.paper_type')
                    ->label('Tipe')
                    ->formatStateUsing(fn (string $state) => str($state)->replace('_', ' ')->title())
                    ->placeholder('-'),
                Tables\Columns\TextColumn::make('material.gsm')
                    ->label('GSM')
                    ->numeric(decimalPlaces: 1)
                    ->placeholder('-'),
                Tables\Columns\TextColumn::make('roll_code')
                    ->label('Kode Roll')
                    ->searchable()
                    ->sortable()
                    ->weight('medium'),
                Tables\Columns\TextColumn::make('initial_weight_kg')
                    ->label('Berat Awal (kg)')
                    ->numeric(decimalPlaces: 4)
                    ->alignEnd(),
                Tables\Columns\TextColumn::make('current_weight_kg')
                    ->label('Sisa (kg)')
                    ->numeric(decimalPlaces: 4)
                    ->weight('semibold')
                    ->alignEnd(),
                Tables\Columns\TextColumn::make('width_mm')
                    ->label('Lebar (mm)')
                    ->numeric(decimalPlaces: 2)
                    ->placeholder('-')
                    ->alignEnd(),
                Tables\Columns\BadgeColumn::make('status')
                    ->label('Status')
                    ->colors([
                        'success' => 'AVAILABLE',
                        'warning' => 'IN_USE',
                        'gray' => 'EMPTY',
                    ]),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('material_id')
                    ->label('Jenis Kertas')
                    ->relationship('material', 'name')
                    ->preload(),
                Tables\Filters\SelectFilter::make('paper_type')
                    ->label('Tipe Kertas')
                    ->relationship('material', 'paper_type', modifyQueryUsing: fn ($query) => $query->where('category', 'PAPER_ROLL'))
                    ->options([
                        'KRAFT' => 'Kraft Liner',
                        'MEDIUM' => 'Fluting Medium',
                        'TESTLINER' => 'Test Liner',
                        'CHIPBOARD' => 'Chipboard',
                        'WHITE_KRAFT' => 'White Kraft',
                    ]),
                Tables\Filters\SelectFilter::make('status')
                    ->label('Status')
                    ->options([
                        'AVAILABLE' => 'Tersedia',
                        'IN_USE' => 'Dipakai',
                        'EMPTY' => 'Habis',
                    ]),
            ])
            ->defaultSort('material.name')
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\DeleteBulkAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageMaterialRolls::route('/'),
        ];
    }
}
