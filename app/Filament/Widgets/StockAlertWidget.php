<?php

namespace App\Filament\Widgets;

use App\Models\Material;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** Widget: Peringatan Stok Minimum - Material yang dekat dengan batas min_stock */
class StockAlertWidget extends TableWidget
{
    protected static bool $isDiscovered = false;

    protected static ?string $heading = 'Peringatan Stok Minimum';

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Material::query()
                    ->where('min_stock', '>', 0)
                    ->orderBy('min_stock', 'asc')
            )
            ->columns([
                TextColumn::make('sku')->label('Kode'),
                TextColumn::make('name')->label('Nama Barang')->wrap(),
                TextColumn::make('min_stock')
                    ->label('Stok Minimum (kg)')
                    ->numeric()
                    ->alignEnd(),
                TextColumn::make('unit.name')
                    ->label('Satuan'),
            ])
            ->emptyStateHeading('Stok Aman')
            ->emptyStateDescription('Semua material memiliki stok di atas minimum.');
    }
}
