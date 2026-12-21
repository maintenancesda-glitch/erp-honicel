<?php

namespace App\Filament\Widgets;

use App\Models\CustomerPurchaseOrder;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** Widget: Ringkasan 7 Status PO Customer di Dashboard */
class PocustomerStatusSummary extends TableWidget
{
    protected static bool $isDiscovered = false;

    protected static ?string $heading = 'Status PO Customer';

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    public function getTableRecordKey($record): string
    {
        return $record->status ?? 'unknown';
    }

    public function table(Table $table): Table
    {
        $statuses = [
            'PENDING' => ['label' => 'Menunggu', 'color' => 'warning', 'icon' => 'heroicon-m-clock'],
            'READY' => ['label' => 'Siap', 'color' => 'success', 'icon' => 'heroicon-m-check-circle'],
            'ON_PROGRESS' => ['label' => 'On Progress', 'color' => 'info', 'icon' => 'heroicon-m-arrow-path'],
            'HOLD' => ['label' => 'Hold', 'color' => 'warning', 'icon' => 'heroicon-m-pause'],
            'NO_MATERIAL' => ['label' => 'Tidak Ada Material', 'color' => 'danger', 'icon' => 'heroicon-m-exclamation-triangle'],
            'SHIPPED' => ['label' => 'Sudah Kirim', 'color' => 'primary', 'icon' => 'heroicon-m-truck'],
            'CANCELLED' => ['label' => 'Cancel', 'color' => 'gray', 'icon' => 'heroicon-m-x-mark'],
        ];

        return $table
            ->query(
                CustomerPurchaseOrder::query()
                    ->selectRaw('status, count(*) as total')
                    ->groupBy('status')
            )
            ->columns([
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(function (string $state) use ($statuses): string {
                        return $statuses[$state]['color'] ?? 'gray';
                    })
                    ->icon(function (string $state) use ($statuses): ?string {
                        return $statuses[$state]['icon'] ?? null;
                    })
                    ->formatStateUsing(function (string $state) use ($statuses): string {
                        return $statuses[$state]['label'] ?? $state;
                    }),
                TextColumn::make('total')
                    ->label('Jumlah')
                    ->alignEnd()
                    ->numeric(),
            ])
            ->emptyStateHeading('Belum ada PO Customer')
            ->emptyStateDescription('Buat PO Customer pertama kali melalui menu Penjualan -> PO Customer');
    }
}
