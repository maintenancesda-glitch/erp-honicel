<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\HasGuardedDelete;
use App\Filament\Resources\SupplierDeliveryMemoResource\Pages;
use App\Filament\Resources\SupplierDeliveryMemoResource\RelationManagers;
use App\Models\Material;
use App\Models\PurchaseOrder;
use App\Models\SupplierDeliveryMemo;
use App\Services\DocumentNumberService;
use App\Services\SupplierDeliveryMemoService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class SupplierDeliveryMemoResource extends Resource
{
    use HasGuardedDelete;

    protected static ?string $model = SupplierDeliveryMemo::class;

    protected static ?string $navigationIcon = 'heroicon-o-truck';

    protected static ?string $navigationGroup = 'Pengadaan';

    protected static ?string $navigationLabel = 'Memo Pengiriman';

    protected static ?string $modelLabel = 'Memo Pengiriman';

    protected static ?string $pluralModelLabel = 'Memo Pengiriman';

    protected static ?int $navigationSort = 3;

    private const DELIVERY_ADDRESS = 'Jl. Raya Panjunan No. 4, Babatan, Sukodono, Sidoarjo 61258';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Data Memo')->columns(3)->schema([
                Forms\Components\TextInput::make('number')->label('No. Memo')
                    ->default(fn () => app(DocumentNumberService::class)->generate('MDP'))
                    ->required()->unique(ignoreRecord: true),
                Forms\Components\Select::make('purchase_order_id')->label('Purchase Order')
                    ->options(fn (?SupplierDeliveryMemo $record) => app(SupplierDeliveryMemoService::class)->eligiblePurchaseOrders()
                        + ($record?->purchaseOrder ? [$record->purchase_order_id => $record->purchaseOrder->number] : []))
                    ->searchable()->required()->live()
                    ->placeholder('Pilih PO yang akan diminta barangnya')
                    ->helperText('Berisi PO berstatus Dipesan atau Diterima Sebagian yang memiliki material Paper Roll. PO berstatus Draft belum bisa dibuatkan memo — ubah dulu status PO menjadi Dipesan.')
                    ->noSearchResultsMessage('Tidak ada PO yang cocok. PO harus berstatus Dipesan/Diterima Sebagian dan memiliki material Paper Roll.')
                    ->disabled(fn (?SupplierDeliveryMemo $record) => filled($record))
                    ->dehydrated(fn (?SupplierDeliveryMemo $record) => blank($record))
                    ->afterStateUpdated(function (?int $state, Set $set, Get $get) {
                        if (! $state) {
                            $set('items', []);

                            return;
                        }

                        $purchaseOrder = PurchaseOrder::query()->find($state);

                        if (! $purchaseOrder) {
                            $set('items', []);

                            return;
                        }

                        $rows = app(SupplierDeliveryMemoService::class)->paperRollItemRows($purchaseOrder);
                        $set('items', $rows);

                        if ($rows === []) {
                            Notification::make()
                                ->title('Tidak ada item yang bisa diminta')
                                ->body('Semua material Paper Roll pada PO ini sudah diminta pada memo aktif lain atau sudah diterima.')
                                ->warning()
                                ->send();
                        }

                        if (blank($get('requested_delivery_date')) && $purchaseOrder->expected_date) {
                            $set('requested_delivery_date', $purchaseOrder->expected_date->toDateString());
                        }
                    }),
                Forms\Components\DatePicker::make('memo_date')->label('Tanggal Memo')->default(now())->required(),
                Forms\Components\DatePicker::make('requested_delivery_date')->label('Tanggal Diminta Datang'),
                Forms\Components\TextInput::make('pic_name')->label('PIC Supplier'),
                Forms\Components\TextInput::make('pic_phone')->label('Telepon PIC'),
                Forms\Components\TextInput::make('vehicle_info')->label('Info Armada')
                    ->helperText('Contoh: truk engkel, plat nomor, jam datang.'),
                Forms\Components\Textarea::make('delivery_address')->label('Alamat Kirim')
                    ->rows(2)->columnSpanFull()->default(self::DELIVERY_ADDRESS),
                Forms\Components\Textarea::make('notes')->label('Instruksi ke Supplier')
                    ->rows(2)->columnSpanFull()
                    ->placeholder('Contoh: kirim bertahap, roll disusun sesuai urutan pemakaian.'),
            ]),

            Forms\Components\Repeater::make('items')->label('Item Diminta (Paper Roll)')
                ->columns(12)->columnSpanFull()->defaultItems(0)
                ->schema([
                    Forms\Components\Hidden::make('purchase_order_item_id'),
                    Forms\Components\Select::make('material_id')->label('Material')->columnSpan(5)
                        ->options(fn () => Material::query()
                            ->where('category', 'PAPER_ROLL')
                            ->orderBy('name')
                            ->pluck('name', 'id'))
                        ->disabled()->dehydrated()->required(),
                    Forms\Components\TextInput::make('quantity')->label('Qty Diminta')->numeric()->required()->columnSpan(3)
                        ->helperText(function (Get $get) {
                            $purchaseOrderItemId = $get('purchase_order_item_id');

                            if (! $purchaseOrderItemId) {
                                return null;
                            }

                            $item = \App\Models\PurchaseOrderItem::query()->find($purchaseOrderItemId);

                            if (! $item) {
                                return null;
                            }

                            return 'Sisa PO: '.number_format($item->remainingQuantity(), 2, ',', '.')
                                .' | Sudah diterima: '.number_format((float) $item->received_quantity, 2, ',', '.');
                        }),
                    Forms\Components\TextInput::make('notes')->label('Catatan')->columnSpan(4),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('number')->label('No. Memo')->searchable(),
                Tables\Columns\TextColumn::make('supplier.name')->label('Supplier')->searchable()->limit(30),
                Tables\Columns\TextColumn::make('purchaseOrder.number')->label('PO')->searchable(),
                Tables\Columns\TextColumn::make('memo_date')->label('Tanggal')->date('d/m/Y'),
                Tables\Columns\TextColumn::make('requested_delivery_date')->label('Diminta Datang')->date('d/m/Y')->placeholder('-'),
                Tables\Columns\TextColumn::make('items_count')->label('Item')->counts('items'),
                Tables\Columns\TextColumn::make('requested_quantity')->label('Qty Diminta')
                    ->state(fn (SupplierDeliveryMemo $record) => number_format($record->requestedQuantity(), 2, ',', '.'))
                    ->alignRight(),
                Tables\Columns\TextColumn::make('received_quantity')->label('Diterima')
                    ->state(fn (SupplierDeliveryMemo $record) => number_format($record->receivedQuantity(), 2, ',', '.'))
                    ->alignRight(),
                Tables\Columns\TextColumn::make('progress')->label('Realisasi')->badge()
                    ->state(fn (SupplierDeliveryMemo $record) => number_format($record->progressPercent(), 0, ',', '.').'%')
                    ->color(fn (SupplierDeliveryMemo $record) => match (true) {
                        $record->isFullyReceived() => 'success',
                        $record->receivedQuantity() > 0 => 'warning',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('status')->label('Status')->badge()
                    ->colors([
                        'gray' => 'DRAFT',
                        'info' => 'SENT',
                        'success' => 'RECEIVED',
                        'secondary' => 'CLOSED',
                        'danger' => 'CANCELLED',
                    ])
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'DRAFT' => 'Draft',
                        'SENT' => 'Terkirim',
                        'RECEIVED' => 'Diterima',
                        'CLOSED' => 'Ditutup',
                        'CANCELLED' => 'Batal',
                        default => $state,
                    }),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                Tables\Actions\EditAction::make()->modalWidth('7xl')
                    ->visible(fn (SupplierDeliveryMemo $record) => $record->isEditable()
                        && (auth()->user()?->can('update', $record) ?? false)),
                Tables\Actions\Action::make('send')
                    ->label('Kirim')->icon('heroicon-o-paper-airplane')->color('info')
                    ->visible(fn (SupplierDeliveryMemo $record) => $record->isDraft()
                        && (auth()->user()?->can('update', $record) ?? false))
                    ->requiresConfirmation()
                    ->modalHeading('Kirim memo ke supplier')
                    ->modalDescription('Status memo berubah menjadi Terkirim dan isinya tidak dapat diubah lagi.')
                    ->action(function (SupplierDeliveryMemo $record) {
                        try {
                            app(SupplierDeliveryMemoService::class)->markSent($record);
                            Notification::make()->title('Memo ditandai terkirim')->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('Gagal mengirim memo')->body($e->getMessage())->danger()->send();
                        }
                    }),
                Tables\Actions\Action::make('close')
                    ->label('Tutup')->icon('heroicon-o-lock-closed')->color('warning')
                    ->visible(fn (SupplierDeliveryMemo $record) => in_array($record->status, ['SENT', 'RECEIVED'], true)
                        && (auth()->user()?->can('update', $record) ?? false))
                    ->form([
                        Forms\Components\Textarea::make('reason')->label('Alasan penutupan')->rows(2)
                            ->placeholder('Contoh: sisa qty tidak jadi dikirim supplier'),
                    ])
                    ->action(function (SupplierDeliveryMemo $record, array $data) {
                        try {
                            app(SupplierDeliveryMemoService::class)->close($record, $data['reason'] ?? null);
                            Notification::make()->title('Memo ditutup')->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('Gagal menutup memo')->body($e->getMessage())->danger()->send();
                        }
                    }),
                Tables\Actions\Action::make('cancel')
                    ->label('Batal')->icon('heroicon-o-x-circle')->color('danger')
                    ->visible(fn (SupplierDeliveryMemo $record) => in_array($record->status, ['DRAFT', 'SENT'], true)
                        && (auth()->user()?->can('update', $record) ?? false))
                    ->requiresConfirmation()
                    ->modalHeading('Batalkan memo')
                    ->form([
                        Forms\Components\Textarea::make('reason')->label('Alasan pembatalan')->rows(2)->required(),
                    ])
                    ->action(function (SupplierDeliveryMemo $record, array $data) {
                        try {
                            app(SupplierDeliveryMemoService::class)->cancel($record, $data['reason'] ?? null);
                            Notification::make()->title('Memo dibatalkan')->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('Gagal membatalkan memo')->body($e->getMessage())->danger()->send();
                        }
                    }),
                Tables\Actions\Action::make('pdf')->label('PDF')->icon('heroicon-o-printer')
                    ->url(fn (SupplierDeliveryMemo $record) => route('supplier-delivery-memos.pdf', $record))
                    ->openUrlInNewTab(),
                static::guardedDeleteAction(fn (SupplierDeliveryMemo $record) => app(SupplierDeliveryMemoService::class)->guardDelete($record)),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\GoodsReceiptsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageSupplierDeliveryMemos::route('/'),
            'view' => Pages\ViewSupplierDeliveryMemo::route('/{record}'),
        ];
    }
}
