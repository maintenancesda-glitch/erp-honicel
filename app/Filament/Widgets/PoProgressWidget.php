<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\CustomerPurchaseOrderResource;
use App\Models\CustomerPurchaseOrder;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\HtmlString;

/**
 * Widget: daftar PO Customer aktif dengan progres tiga tahap
 * (produksi -> kirim -> selesai) beserta riwayat Kirim ke-N,
 * supaya manager cukup membuka dashboard untuk melihat sisa
 * produksi dan sisa pengiriman per PO.
 */
class PoProgressWidget extends TableWidget
{
    protected static bool $isDiscovered = false;

    protected static ?string $heading = 'Progres PO Customer (Produksi & Pengiriman)';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 3;

    public function table(Table $table): Table
    {
        return $table
            ->query(
                CustomerPurchaseOrder::query()
                    ->where('fulfillment_status', 'OPEN')
                    ->withSum('items', 'quantity')
                    ->withSum('items', 'delivered_quantity')
                    ->withSum('salesOrderItems as produced_sum', 'produced_quantity')
                    ->orderByDesc('requested_delivery_date')
                    ->orderByDesc('id')
            )
            ->columns([
                Tables\Columns\TextColumn::make('number')->label('No. PO')->weight('bold'),
                Tables\Columns\TextColumn::make('customer.name')->label('Customer')->placeholder('-'),
                Tables\Columns\TextColumn::make('requested_delivery_date')->label('Diminta Kirim')->date('d/m/Y'),
                Tables\Columns\TextColumn::make('progres_produksi')->label('Progres Produksi')
                    ->state(fn (CustomerPurchaseOrder $record) => new HtmlString(view('filament.partials.progress-bar', [
                        'value' => (float) ($record->produced_sum ?? 0),
                        'total' => (float) ($record->items_sum_quantity ?? 0),
                        'variant' => 'emerald',
                    ])->render()))
                    ->alignCenter()
                    ->tooltip(function (CustomerPurchaseOrder $record) {
                        $produced = (float) ($record->produced_sum ?? 0);
                        $total = (float) ($record->items_sum_quantity ?? 0);

                        return 'Produksi '.number_format($produced, 2, ',', '.').' dari '.number_format($total, 2, ',', '.')
                            .' — sisa produksi '.number_format(max(0, $total - $produced), 2, ',', '.').'.';
                    }),
                Tables\Columns\TextColumn::make('progres_kirim')->label('Progres Kirim')
                    ->state(fn (CustomerPurchaseOrder $record) => new HtmlString(view('filament.partials.progress-bar', [
                        'value' => (float) ($record->items_sum_delivered_quantity ?? 0),
                        'total' => (float) ($record->items_sum_quantity ?? 0),
                        'variant' => 'sky',
                    ])->render()))
                    ->alignCenter()
                    ->tooltip(fn (CustomerPurchaseOrder $record) => $record->shipmentsTooltip()),
                Tables\Columns\TextColumn::make('sisa_produksi')->label('Sisa Produksi')
                    ->state(fn (CustomerPurchaseOrder $record) => number_format(
                        max(0, (float) ($record->items_sum_quantity ?? 0) - (float) ($record->produced_sum ?? 0)), 2, ',', '.'
                    ))
                    ->badge()->color('violet')->alignEnd(),
                Tables\Columns\TextColumn::make('riwayat_kirim')->label('Riwayat Kirim')
                    ->state(function (CustomerPurchaseOrder $record) {
                        $shipments = $record->shipments();

                        if ($shipments === []) {
                            return '—';
                        }

                        return collect($shipments)
                            ->map(fn (array $row) => 'Kirim ke-'.$row['seq'].': '.$row['number'])
                            ->implode(', ');
                    })
                    ->tooltip(fn (CustomerPurchaseOrder $record) => $record->shipmentsTooltip())
                    ->limit(40)
                    ->wrap()
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('status')->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => CustomerPurchaseOrderResource::statusOptions()[$state] ?? $state)
                    ->color(fn (?string $state) => match ($state) {
                        'READY' => 'success',
                        'ON_PROGRESS' => 'info',
                        'NO_MATERIAL' => 'danger',
                        'SHIPPED' => 'primary',
                        'HOLD' => 'warning',
                        'CANCELLED' => 'gray',
                        default => 'warning',
                    })
                    ->icon(fn (?string $state) => match ($state) {
                        'READY' => 'heroicon-m-check-circle',
                        'ON_PROGRESS' => 'heroicon-m-arrow-path',
                        'NO_MATERIAL' => 'heroicon-m-exclamation-triangle',
                        'SHIPPED' => 'heroicon-m-truck',
                        'HOLD' => 'heroicon-m-pause',
                        'CANCELLED' => 'heroicon-m-x-mark',
                        default => 'heroicon-m-clock',
                    }),
            ])
            ->emptyStateHeading('Belum ada PO aktif')
            ->emptyStateDescription('PO Customer dengan pengiriman yang belum selesai akan muncul di sini.');
    }
}
