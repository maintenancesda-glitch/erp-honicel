<?php

namespace App\Filament\Resources\SupplierDeliveryMemoResource\RelationManagers;

use App\Models\GoodsReceipt;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class GoodsReceiptsRelationManager extends RelationManager
{
    protected static string $relationship = 'goodsReceipts';

    protected static ?string $title = 'Penerimaan Barang';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('number')->label('No. Penerimaan'),
                Tables\Columns\TextColumn::make('receipt_date')->label('Tanggal')->date('d/m/Y'),
                Tables\Columns\TextColumn::make('status')->label('Status')->badge()
                    ->colors(['gray' => 'DRAFT', 'success' => 'POSTED'])
                    ->formatStateUsing(fn (string $state) => $state === 'POSTED' ? 'Posted' : 'Draft'),
                Tables\Columns\TextColumn::make('items_count')->label('Item')->counts('items'),
                Tables\Columns\TextColumn::make('total_qty')->label('Qty Diterima')
                    ->state(fn (GoodsReceipt $record) => number_format((float) $record->items->sum('quantity'), 2, ',', '.'))
                    ->alignRight(),
                Tables\Columns\TextColumn::make('total_reject')->label('Reject')
                    ->state(fn (GoodsReceipt $record) => number_format((float) $record->items->sum('qty_reject'), 2, ',', '.'))
                    ->alignRight(),
            ])
            ->defaultSort('receipt_date', 'desc')
            ->actions([])
            ->headerActions([]);
    }
}
