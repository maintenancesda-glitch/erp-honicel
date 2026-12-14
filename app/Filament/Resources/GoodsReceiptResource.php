<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\HasGuardedDelete;
use App\Filament\Resources\GoodsReceiptResource\Pages;
use App\Models\GoodsReceipt;
use App\Models\Material;
use App\Models\PurchaseOrderItem;
use App\Models\SupplierDeliveryMemo;
use App\Services\DocumentNumberService;
use App\Services\InventoryService;
use App\Services\SupplierDeliveryMemoService;
use Filament\Forms;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class GoodsReceiptResource extends Resource
{
    use HasGuardedDelete;

    protected static ?string $model = GoodsReceipt::class;

    protected static ?string $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static ?string $navigationGroup = 'Pengadaan';

    protected static ?string $navigationLabel = 'Penerimaan Barang';

    protected static ?string $modelLabel = 'Penerimaan Barang';

    protected static ?string $pluralModelLabel = 'Penerimaan Barang';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Data Penerimaan')->columns(3)->schema([
                Forms\Components\TextInput::make('number')->label('No. Penerimaan')
                    ->default(fn () => app(DocumentNumberService::class)->generate('GR'))
                    ->required()->unique(ignoreRecord: true),
                Forms\Components\Select::make('purchase_order_id')->label('Purchase Order')
                    ->relationship('purchaseOrder', 'number')->searchable()->preload()->live()
                    ->afterStateUpdated(function (?int $state, Set $set) {
                        $set('supplier_delivery_memo_id', null);
                        $set('items', static::itemsFromPurchaseOrder($state));
                    }),
                Forms\Components\Select::make('supplier_delivery_memo_id')->label('Memo Pengiriman')
                    ->options(fn (Get $get) => app(SupplierDeliveryMemoService::class)->receivableMemos(
                        filled($get('purchase_order_id')) ? (int) $get('purchase_order_id') : null
                    ))
                    ->placeholder('Tanpa memo')
                    ->helperText('Opsional. Pilih memo agar realisasi pengiriman supplier tercatat pada memo.')
                    ->visible(fn (Get $get) => filled($get('purchase_order_id')))
                    ->live()
                    ->afterStateUpdated(function (?int $state, Set $set, Get $get) {
                        if (! $state) {
                            // Memo dikosongkan: buang tautan baris dan isi ulang dari PO.
                            $set('items', static::itemsFromPurchaseOrder(
                                filled($get('purchase_order_id')) ? (int) $get('purchase_order_id') : null
                            ));

                            return;
                        }

                        $memo = SupplierDeliveryMemo::query()->with('items.purchaseOrderItem')->find($state);

                        if (! $memo) {
                            return;
                        }

                        $set('items', $memo->items
                            ->filter(fn ($memoItem) => $memoItem->remainingQuantity() > 0)
                            ->map(fn ($memoItem) => [
                                'supplier_delivery_memo_item_id' => $memoItem->id,
                                'purchase_order_item_id' => $memoItem->purchase_order_item_id,
                                'qty_ordered' => (float) $memoItem->quantity,
                                'material_id' => $memoItem->material_id,
                                'quantity' => $memoItem->remainingQuantity(),
                                'qty_reject' => 0,
                                'weight_kg' => 0,
                                'unit_price' => (float) ($memoItem->purchaseOrderItem?->unit_price ?? 0),
                            ])->values()->all());
                    }),
                Forms\Components\DatePicker::make('receipt_date')->label('Tanggal Terima')->default(now())->required(),
                Forms\Components\Textarea::make('notes')->label('Catatan')->columnSpanFull(),
            ]),
            Forms\Components\Repeater::make('items')->relationship()->label('Item Diterima')
                ->columns(12)->columnSpanFull()->defaultItems(1)
                ->schema([
                    Forms\Components\Hidden::make('purchase_order_item_id'),
                    Forms\Components\Hidden::make('supplier_delivery_memo_item_id'),
                    Forms\Components\Hidden::make('qty_ordered'),
                    Forms\Components\Select::make('material_id')->label('Material')->columnSpan(4)
                        ->options(fn () => Material::query()->orderBy('name')->pluck('name', 'id'))
                        ->searchable()->required()->live()
                        ->helperText('Boleh diganti bila barang datang tidak sesuai PO (isi jenis selisih Substitusi).')
                        ->afterStateUpdated(function (Get $get, Set $set, $state) {
                            $poItem = $get('purchase_order_item_id')
                                ? PurchaseOrderItem::find($get('purchase_order_item_id'))
                                : null;

                            if ($poItem && (int) $state !== (int) $poItem->material_id && blank($get('discrepancy_type'))) {
                                $set('discrepancy_type', 'SUBSTITUTE');
                            }
                        }),
                    Forms\Components\TextInput::make('quantity')->label('Qty Diterima (baik)')->numeric()->required()->columnSpan(2)
                        ->live(onBlur: true)
                        ->helperText(function (Get $get) {
                            $poItem = $get('purchase_order_item_id')
                                ? PurchaseOrderItem::find($get('purchase_order_item_id'))
                                : null;

                            if (! $poItem) {
                                return null;
                            }

                            $remaining = max(0, (float) $poItem->quantity - (float) $poItem->received_quantity);

                            return 'Qty PO: '.number_format((float) $poItem->quantity, 2, ',', '.')
                                .' | Sudah diterima: '.number_format((float) $poItem->received_quantity, 2, ',', '.')
                                .' | Sisa: '.number_format($remaining, 2, ',', '.');
                        })
                        ->afterStateUpdated(function (Get $get, Set $set) {
                            $poItem = $get('purchase_order_item_id')
                                ? PurchaseOrderItem::find($get('purchase_order_item_id'))
                                : null;

                            if (! $poItem) {
                                return;
                            }

                            $remaining = max(0, (float) $poItem->quantity - (float) $poItem->received_quantity);

                            if ((float) $get('quantity') > $remaining + 0.0001 && blank($get('discrepancy_type'))) {
                                $set('discrepancy_type', 'OVER');
                            }
                        }),
                    Forms\Components\TextInput::make('qty_reject')->label('Qty Rusak/Reject')->numeric()->default(0)->columnSpan(2)
                        ->live(onBlur: true)
                        ->helperText('Tidak masuk stok; tetap dicatat sebagai selisih.')
                        ->afterStateUpdated(function (Get $get, Set $set) {
                            if ((float) $get('qty_reject') > 0 && blank($get('discrepancy_type'))) {
                                $set('discrepancy_type', 'DAMAGED');
                            }
                        }),
                    Forms\Components\TextInput::make('unit_price')->label('Harga Satuan')->numeric()->columnSpan(2),
                    Forms\Components\TextInput::make('roll_code')->label('Kode Roll (kertas)')->columnSpan(2),
                    Forms\Components\TextInput::make('weight_kg')->label('Berat (kg)')->numeric()->step('0.0001')->default(0)
                        ->dehydrateStateUsing(fn ($state) => (float) $state)->columnSpan(4),
                    Forms\Components\Select::make('discrepancy_type')->label('Jenis Selisih')->columnSpan(4)
                        ->options([
                            'SHORT' => 'Kurang kirim',
                            'OVER' => 'Lebih kirim',
                            'SUBSTITUTE' => 'Material substitusi',
                            'DAMAGED' => 'Rusak / reject',
                        ])
                        ->placeholder('Tidak ada selisih')
                        ->live(),
                    Forms\Components\Textarea::make('discrepancy_reason')->label('Alasan / Catatan Selisih')->columnSpan(8)->rows(1)
                        ->visible(fn (Get $get) => filled($get('discrepancy_type')))
                        ->required(fn (Get $get) => filled($get('discrepancy_type'))),
                ]),
        ]);
    }

    /** Baris item default saat penerimaan diisi dari PO (tanpa memo). */
    public static function itemsFromPurchaseOrder(?int $purchaseOrderId): array
    {
        if (! $purchaseOrderId) {
            return [];
        }

        return PurchaseOrderItem::query()
            ->where('purchase_order_id', $purchaseOrderId)
            ->orderBy('id')
            ->get()
            ->map(fn (PurchaseOrderItem $item) => [
                'purchase_order_item_id' => $item->id,
                'qty_ordered' => (float) $item->quantity,
                'material_id' => $item->material_id,
                'quantity' => max(0, (float) $item->quantity - (float) $item->received_quantity),
                'qty_reject' => 0,
                'weight_kg' => 0,
                'unit_price' => (float) $item->unit_price,
            ])
            ->values()
            ->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('number')->label('No. Penerimaan')->searchable(),
                Tables\Columns\TextColumn::make('purchaseOrder.number')->label('PO')->placeholder('-'),
                Tables\Columns\TextColumn::make('supplierDeliveryMemo.number')->label('Memo')->placeholder('-'),
                Tables\Columns\TextColumn::make('receipt_date')->label('Tanggal')->date('d/m/Y'),
                Tables\Columns\TextColumn::make('items_count')->label('Item')->counts('items'),
                Tables\Columns\BadgeColumn::make('status')->colors(['gray' => 'DRAFT', 'success' => 'POSTED']),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('supplier_delivery_memo_id')
                    ->label('Memo Pengiriman')
                    ->relationship('supplierDeliveryMemo', 'number')
                    ->searchable(),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->modalWidth('7xl'),
                Tables\Actions\EditAction::make()->modalWidth('7xl')
                    ->visible(fn (GoodsReceipt $record) => $record->status === 'DRAFT'),
                static::guardedDeleteAction(function (GoodsReceipt $record): void {
                    if ($record->status !== 'DRAFT') {
                        throw new \RuntimeException('Penerimaan barang sudah diposting dan stok sudah bertambah, tidak dapat dihapus.');
                    }
                }),
                Tables\Actions\Action::make('post')->label('Posting Stok')->icon('heroicon-o-check-circle')
                    ->color('success')->requiresConfirmation()
                    ->visible(fn (GoodsReceipt $record) => $record->status === 'DRAFT')
                    ->action(function (GoodsReceipt $record) {
                        try {
                            app(InventoryService::class)->postGoodsReceipt($record);
                            Notification::make()->title('Penerimaan diposting, stok bertambah')->success()->send();
                            \Illuminate\Support\Facades\Log::info('GoodsReceipt posted', ['gr_id' => $record->id]);
                        } catch (\Throwable $e) {
                            Notification::make()->title('Gagal posting')->body($e->getMessage())->danger()->send();
                            \Illuminate\Support\Facades\Log::error('GoodsReceipt post failed', ['gr_id' => $record->id, 'error' => $e->getMessage()]);
                        }
                    }),
            ])
            ->defaultSort('receipt_date', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageGoodsReceipts::route('/')];
    }
}
