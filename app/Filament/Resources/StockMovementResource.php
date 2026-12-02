<?php

namespace App\Filament\Resources;

use App\Filament\Resources\StockMovementResource\Pages;
use App\Models\StockMovement;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class StockMovementResource extends Resource
{
    protected static ?string $model = StockMovement::class;

    protected static ?string $navigationIcon = 'heroicon-o-arrows-right-left';

    protected static ?string $navigationGroup = 'Gudang & Logistik';

    protected static ?string $navigationLabel = 'Kartu Stok (Ledger)';

    protected static ?string $modelLabel = 'Mutasi Stok';

    protected static ?string $pluralModelLabel = 'Mutasi Stok';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('item_type')->label('Jenis Item')->options([
                'MATERIAL' => 'Material', 'PRODUCT' => 'Produk Jadi',
            ])->required(),
            Forms\Components\TextInput::make('item_id')->label('ID Item')->numeric()->required(),
            Forms\Components\Select::make('type')->label('Tipe Mutasi')->options([
                'IN' => 'Masuk', 'OUT' => 'Keluar', 'ADJUSTMENT' => 'Penyesuaian',
                'PRODUCTION_USE' => 'Pemakaian Produksi', 'PRODUCTION_OUTPUT' => 'Hasil Produksi',
            ])->required(),
            Forms\Components\TextInput::make('qty')->label('Qty')->numeric()->required(),
            Forms\Components\TextInput::make('weight_kg')->label('Berat (kg)')->numeric()->step('0.0001'),
            Forms\Components\TextInput::make('reference_type')->label('Referensi'),
            Forms\Components\TextInput::make('reference_id')->label('ID Referensi')->numeric(),
            Forms\Components\TextInput::make('notes')->label('Catatan')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('created_at')->label('Waktu')->dateTime('d/m/Y H:i')->sortable(),
                Tables\Columns\TextColumn::make('item_type')->label('Jenis')->badge(),
                Tables\Columns\TextColumn::make('item_label')->label('Item')
                    ->state(fn (StockMovement $record) => $record->itemLabel())->searchable(false),
                Tables\Columns\TextColumn::make('type')->label('Tipe')->badge()->colors([
                    'success' => ['IN', 'PRODUCTION_OUTPUT'],
                    'danger' => ['OUT', 'PRODUCTION_USE'],
                    'warning' => 'ADJUSTMENT',
                ]),
                Tables\Columns\TextColumn::make('qty')->label('Qty')->numeric(decimalPlaces: 4)->alignEnd(),
                Tables\Columns\TextColumn::make('weight_kg')->label('Berat (kg)')->numeric(decimalPlaces: 4)->alignEnd(),
                Tables\Columns\TextColumn::make('reference_type')->label('Ref.'),
                Tables\Columns\TextColumn::make('reference_id')->label('ID Ref.'),
                Tables\Columns\TextColumn::make('roll.roll_code')->label('Roll')->placeholder('-'),
                Tables\Columns\TextColumn::make('notes')->label('Catatan')->limit(30),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('item_type')->label('Jenis Item')->options([
                    'MATERIAL' => 'Material', 'PRODUCT' => 'Produk Jadi',
                ]),
                Tables\Filters\SelectFilter::make('type')->label('Tipe')->options([
                    'IN' => 'Masuk', 'OUT' => 'Keluar', 'ADJUSTMENT' => 'Penyesuaian',
                    'PRODUCTION_USE' => 'Pemakaian Produksi', 'PRODUCTION_OUTPUT' => 'Hasil Produksi',
                ]),
                Tables\Filters\Filter::make('created_at')->form([
                    Forms\Components\DatePicker::make('from')->label('Dari'),
                    Forms\Components\DatePicker::make('until')->label('Sampai'),
                ])->query(function ($query, array $data) {
                    return $query
                        ->when($data['from'], fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
                        ->when($data['until'], fn ($q, $d) => $q->whereDate('created_at', '<=', $d));
                }),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListStockMovements::route('/')];
    }
}
