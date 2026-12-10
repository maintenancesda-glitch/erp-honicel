<?php

namespace App\Filament\Widgets;

use App\Models\CustomerPurchaseOrder;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** Widget: Ringkasan PO Terbuka & Nilai Total */
class OpenPoSummaryWidget extends TableWidget
{
    protected static ?string $heading = 'PO Terbuka & Nilai';

    protected int | string | array $columnSpan = 'full';

    public function getTableRecordKey($record): string
    {
        return 'open_po_summary';
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                CustomerPurchaseOrder::query()
                    ->where('fulfillment_status', 'OPEN')
                    ->orWhere('fulfillment_status', 'PRODUKSI')
            )
            ->columns([
                TextColumn::make('total_po')
                    ->label('Jumlah PO Terbuka')
                    ->numeric()
                    ->alignEnd(),
                TextColumn::make('total_nilai')
                    ->label('Total Nilai PO (IDR)')
                    ->formatStateUsing(function (float $value): string {
                        return 'Rp ' . number_format($value, 2, ',', '.');
                    })
                    ->numeric()
                    ->alignEnd(),
                TextColumn::make('total_qty_po')
                    ->label('Total Qty PO')
                    ->formatStateUsing(function (float $value): string {
                        return number_format($value, 2, ',', '.');
                    })
                    ->numeric()
                    ->alignEnd(),
                TextColumn::make('total_qty_terkirim')
                    ->label('Total Terkirim')
                    ->formatStateUsing(function (float $value): string {
                        return number_format($value, 2, ',', '.');
                    })
                    ->numeric()
                    ->alignEnd(),
            ])
            ->emptyStateHeading('Belum ada PO Terbuka')
            ->emptyStateDescription('PO dengan status OPEN atau PRODUKSI akan muncul di sini.');
    }
}