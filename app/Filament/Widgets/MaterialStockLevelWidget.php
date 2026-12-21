<?php

namespace App\Filament\Widgets;

use App\Models\Material;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** Widget: Level Stok Material Baku */
class MaterialStockLevelWidget extends TableWidget
{
    protected static bool $isDiscovered = false;

    protected static ?string $heading = 'Stok Material';

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Material::query()
                    ->where('min_stock', '>', 0)
                    ->orderBy('name')
            )
            ->columns([
                TextColumn::make('sku')->label('Kode'),
                TextColumn::make('name')->label('Nama Barang')->wrap(),
                TextColumn::make('stock_weight_kg')
                    ->label('Stok Saat Ini (kg)')
                    ->state(function (Material $record): string {
                        return number_format($record->stockWeightKg(), 2, ',', '.');
                    }),
                TextColumn::make('min_stock')
                    ->label('Stok Minimum (kg)')
                    ->numeric()
                    ->alignEnd(),
                TextColumn::make('remaining_until_min')
                    ->label('Sisa Sampai Min')
                    ->state(function (Material $record): ?string {
                        $remaining = max($record->min_stock - $record->stockWeightKg(), 0);
                        if ($remaining > 0) {
                            return 'Butuh '.number_format($remaining, 2, ',', '.').' kg lagi';
                        }

                        return 'Sudah melebihi minimum';
                    }),
                TextColumn::make('unit.name')
                    ->label('Satuan'),
            ])
            ->emptyStateHeading('Belum ada material terdaftar')
            ->emptyStateDescription('Material akan muncul setelah dimasukkan melalui master data bahan baku.');
    }
}
