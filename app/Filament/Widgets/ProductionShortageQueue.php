<?php

namespace App\Filament\Widgets;

use App\Models\CustomerPurchaseOrderItem;
use App\Models\SalesOrderItem;
use App\Services\SalesOrderService;
use App\Services\WorkOrderService;
use Filament\Notifications\Notification;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * Antrean PPIC: item PO Customer yang stok FG-nya belum mencukupi sisa order.
 */
class ProductionShortageQueue extends TableWidget
{
    protected static bool $isDiscovered = false;

    protected static ?string $heading = 'Antrean Kebutuhan Produksi (Kekurangan Stok PO Customer)';

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->query(
                CustomerPurchaseOrderItem::query()
                    ->where('shortage_qty', '>', 0)
                    ->where('fulfillment_status', '!=', 'CLOSED')
                    ->with(['customerPurchaseOrder.customer', 'product'])
            )
            ->defaultSort('shortage_qty', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('customerPurchaseOrder.number')->label('No. PO'),
                Tables\Columns\TextColumn::make('customerPurchaseOrder.customer.name')->label('Customer')->wrap(),
                Tables\Columns\TextColumn::make('description')->label('Item')->wrap(),
                Tables\Columns\TextColumn::make('remainingQty()')->label('Sisa Order')
                    ->state(fn (CustomerPurchaseOrderItem $record) => number_format($record->remainingQty(), 2, ',', '.')),
                Tables\Columns\TextColumn::make('stock_available_qty')->label('Stok FG')
                    ->state(fn (CustomerPurchaseOrderItem $record) => number_format((float) $record->stock_available_qty, 2, ',', '.')),
                Tables\Columns\TextColumn::make('shortage_qty')->label('Kekurangan (Qty SPK)')
                    ->state(fn (CustomerPurchaseOrderItem $record) => number_format((float) $record->shortage_qty, 2, ',', '.'))
                    ->badge()->color('danger'),
            ])
            ->actions([
                Tables\Actions\Action::make('create_work_order')->label('Buat SPK Kekurangan')
                    ->icon('heroicon-o-clipboard-document-list')->color('warning')
                    ->requiresConfirmation()
                    ->modalDescription('SPK dibuat untuk jumlah kekurangan stok, bukan seluruh qty PO.')
                    ->visible(function (CustomerPurchaseOrderItem $record) {
                        // Produk tidak dipilih manual lagi; stok diselesaikan
                        // otomatis oleh resolveProductFor saat SPK diposting.
                        $soItem = SalesOrderItem::where('customer_purchase_order_item_id', $record->id)->first();

                        return ! $soItem || ! $soItem->workOrders()->where('status', '!=', 'CANCELLED')->exists();
                    })
                    ->action(function (CustomerPurchaseOrderItem $record) {
                        try {
                            $po = $record->customerPurchaseOrder;

                            if (! $po->salesOrders()->exists()) {
                                app(SalesOrderService::class)->createFromCustomerPurchaseOrder($po);
                            }

                            $soItem = SalesOrderItem::where('customer_purchase_order_item_id', $record->id)->firstOrFail();

                            $workOrder = app(WorkOrderService::class)->createFromSalesOrderItem($soItem, [
                                'target_qty' => (float) $record->shortage_qty,
                                'notes' => "Kekurangan stok PO {$po->number}",
                            ]);

                            Notification::make()->title("SPK {$workOrder->number} dibuat untuk kekurangan ".number_format((float) $record->shortage_qty, 2, ',', '.'))->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('Gagal membuat SPK')->body($e->getMessage())->danger()->send();
                        }
                    }),
            ])
            ->emptyStateHeading('Tidak ada kekurangan stok')
            ->emptyStateDescription('Seluruh PO aktif tercukupi stok barang jadi.');
    }
}
