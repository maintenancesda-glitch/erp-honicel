<?php

namespace App\Filament\Resources\SupplierDeliveryMemoResource\Pages;

use App\Filament\Resources\SupplierDeliveryMemoResource;
use App\Models\SupplierDeliveryMemoItem;
use Filament\Actions;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Pages\ViewRecord;

class ViewSupplierDeliveryMemo extends ViewRecord
{
    protected static string $resource = SupplierDeliveryMemoResource::class;

    public function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make('Data Memo')->columns(3)->schema([
                Infolists\Components\TextEntry::make('number')->label('No. Memo'),
                Infolists\Components\TextEntry::make('purchaseOrder.number')->label('No. PO'),
                Infolists\Components\TextEntry::make('supplier.name')->label('Supplier'),
                Infolists\Components\TextEntry::make('memo_date')->label('Tanggal Memo')->date('d/m/Y'),
                Infolists\Components\TextEntry::make('requested_delivery_date')->label('Diminta Datang')
                    ->date('d/m/Y')->placeholder('-'),
                Infolists\Components\TextEntry::make('status')->label('Status')->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'DRAFT' => 'Draft',
                        'SENT' => 'Terkirim',
                        'RECEIVED' => 'Diterima',
                        'CLOSED' => 'Ditutup',
                        'CANCELLED' => 'Batal',
                        default => $state,
                    })
                    ->color(fn (string $state) => match ($state) {
                        'SENT' => 'info',
                        'RECEIVED' => 'success',
                        'CLOSED' => 'secondary',
                        'CANCELLED' => 'danger',
                        default => 'gray',
                    }),
                Infolists\Components\TextEntry::make('pic_name')->label('PIC Supplier')->placeholder('-'),
                Infolists\Components\TextEntry::make('pic_phone')->label('Telepon PIC')->placeholder('-'),
                Infolists\Components\TextEntry::make('vehicle_info')->label('Info Armada')->placeholder('-'),
                Infolists\Components\TextEntry::make('delivery_address')->label('Alamat Kirim')->placeholder('-'),
                Infolists\Components\TextEntry::make('notes')->label('Instruksi')->placeholder('-')->columnSpanFull(),
            ]),

            Infolists\Components\Section::make('Realisasi Item')->schema([
                Infolists\Components\TextEntry::make('progress_summary')->label('')
                    ->state(fn () => sprintf(
                        'Diminta %s | Diterima %s | Reject %s | Sisa %s (%s%%)',
                        number_format($this->record->requestedQuantity(), 2, ',', '.'),
                        number_format($this->record->receivedQuantity(), 2, ',', '.'),
                        number_format($this->record->rejectedQuantity(), 2, ',', '.'),
                        number_format($this->record->remainingQuantity(), 2, ',', '.'),
                        number_format($this->record->progressPercent(), 0, ',', '.'),
                    )),
                Infolists\Components\RepeatableEntry::make('items')->label('Items')->columns(6)->schema([
                    Infolists\Components\TextEntry::make('material.name')->label('Material'),
                    Infolists\Components\TextEntry::make('quantity')->label('Diminta')->numeric(decimalPlaces: 2),
                    Infolists\Components\TextEntry::make('received')->label('Diterima')
                        ->state(fn (SupplierDeliveryMemoItem $record) => $record->receivedQuantity())
                        ->numeric(decimalPlaces: 2),
                    Infolists\Components\TextEntry::make('rejected')->label('Reject')
                        ->state(fn (SupplierDeliveryMemoItem $record) => $record->rejectedQuantity())
                        ->numeric(decimalPlaces: 2),
                    Infolists\Components\TextEntry::make('remaining')->label('Sisa')
                        ->state(fn (SupplierDeliveryMemoItem $record) => $record->remainingQuantity())
                        ->numeric(decimalPlaces: 2),
                    Infolists\Components\TextEntry::make('item_status')->label('Status')->badge()
                        ->state(fn (SupplierDeliveryMemoItem $record) => $record->isFullyReceived() ? 'Selesai' : 'Sebagian')
                        ->color(fn (string $state) => $state === 'Selesai' ? 'success' : 'warning'),
                ]),
            ]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('pdf')->label('Cetak Memo')->icon('heroicon-o-printer')
                ->url(fn () => route('supplier-delivery-memos.pdf', $this->record))
                ->openUrlInNewTab(),
        ];
    }
}
