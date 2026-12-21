<?php

namespace App\Filament\Widgets;

use App\Models\CustomerPurchaseOrder;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * Widget: ringkasan satu baris PO terbuka — jumlah, nilai, total qty
 * order, terkirim, dan sisa kirim seluruh PO berstatus OPEN.
 */
class OpenPoSummaryWidget extends TableWidget
{
    protected static bool $isDiscovered = false;

    protected static ?string $heading = 'PO Terbuka & Nilai';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 2;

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
                    ->selectRaw('
                        min(customer_purchase_orders.id) as id,
                        count(*) as total_po,
                        coalesce(sum(customer_purchase_orders.total), 0) as total_nilai,
                        coalesce((select sum(i.quantity) from customer_purchase_order_items i
                            join customer_purchase_orders p on p.id = i.customer_purchase_order_id
                            where p.fulfillment_status = \'OPEN\'), 0) as total_qty_po,
                        coalesce((select sum(i.delivered_quantity) from customer_purchase_order_items i
                            join customer_purchase_orders p on p.id = i.customer_purchase_order_id
                            where p.fulfillment_status = \'OPEN\'), 0) as total_qty_terkirim
                    ')
                    ->limit(1)
            )
            ->columns([
                TextColumn::make('total_po')
                    ->label('Jumlah PO Terbuka')
                    ->numeric()
                    ->alignEnd(),
                TextColumn::make('total_nilai')
                    ->label('Total Nilai PO (IDR)')
                    ->state(fn ($record) => 'Rp '.number_format((float) $record->total_nilai, 2, ',', '.'))
                    ->alignEnd(),
                TextColumn::make('total_qty_po')
                    ->label('Total Qty PO')
                    ->state(fn ($record) => number_format((float) $record->total_qty_po, 2, ',', '.'))
                    ->alignEnd(),
                TextColumn::make('total_qty_terkirim')
                    ->label('Total Terkirim')
                    ->state(fn ($record) => number_format((float) $record->total_qty_terkirim, 2, ',', '.'))
                    ->alignEnd(),
                TextColumn::make('sisa_kirim')
                    ->label('Sisa Kirim')
                    ->state(fn ($record) => number_format(
                        max(0, (float) $record->total_qty_po - (float) $record->total_qty_terkirim), 2, ',', '.'
                    ))
                    ->badge()->color('warning')->alignEnd(),
            ])
            ->emptyStateHeading('Belum ada PO Terbuka')
            ->emptyStateDescription('PO dengan pengiriman yang belum selesai akan muncul di sini.');
    }
}
