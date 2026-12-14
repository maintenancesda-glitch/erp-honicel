<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\HasGuardedDelete;
use App\Filament\Resources\PurchaseOrderResource\Pages;
use App\Models\Material;
use App\Models\PurchaseOrder;
use App\Services\DocumentNumberService;
use App\Services\InventoryService;
use Filament\Notifications\Notification;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class PurchaseOrderResource extends Resource
{
    use HasGuardedDelete;

    protected static ?string $model = PurchaseOrder::class;

    protected static ?string $navigationIcon = 'heroicon-o-shopping-bag';

    protected static ?string $navigationGroup = 'Pengadaan';

    protected static ?string $navigationLabel = 'Purchase Order';

    protected static ?string $modelLabel = 'Purchase Order';

    protected static ?string $pluralModelLabel = 'Purchase Order';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Data PO')->columns(3)->schema([
                Forms\Components\TextInput::make('number')->label('No. PO')
                    ->default(fn () => app(DocumentNumberService::class)->generate('PO'))
                    ->required()->unique(ignoreRecord: true),
                Forms\Components\Select::make('supplier_id')->label('Supplier')
                    ->relationship('supplier', 'name')->searchable()->preload()->required(),
                Forms\Components\DatePicker::make('order_date')->label('Tanggal PO')->default(now())->required(),
                Forms\Components\DatePicker::make('expected_date')->label('Perkiraan Datang'),
                Forms\Components\Select::make('status')->label('Status')->options([
                    'DRAFT' => 'Draft', 'ORDERED' => 'Dipesan', 'PARTIALLY_RECEIVED' => 'Diterima Sebagian',
                    'RECEIVED' => 'Diterima', 'CANCELLED' => 'Batal', 'CLOSED' => 'Ditutup (sisa tidak dikirim)',
                ])->default('ORDERED')->required(),
                Forms\Components\TextInput::make('total')->label('Total (Rp)')->numeric()->prefix('Rp')->disabled()->dehydrated(),
                Forms\Components\Textarea::make('notes')->label('Catatan')->columnSpanFull(),
            ]),

            Forms\Components\Repeater::make('items')->relationship()->label('Item Pembelian')
                ->columns(12)->columnSpanFull()->defaultItems(1)
                ->schema([
                    Forms\Components\Select::make('material_id')->label('Material')->columnSpan(5)
                        ->options(fn () => Material::query()->orderBy('name')->pluck('name', 'id'))
                        ->searchable()->required(),
                    Forms\Components\TextInput::make('quantity')->label('Qty')->numeric()->required()->columnSpan(2)->live(onBlur: true)
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::updateItem($get, $set)),
                    Forms\Components\TextInput::make('unit_price')->label('Harga Satuan (Rp)')->numeric()->columnSpan(3)->live(onBlur: true)
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::updateItem($get, $set)),
                    Forms\Components\TextInput::make('subtotal')->label('Subtotal')->numeric()->disabled()->dehydrated()->columnSpan(2),
                ])
                ->live()
                ->afterStateUpdated(fn (Get $get, Set $set) => static::updateTotal($get, $set)),
        ]);
    }

    public static function updateItem(Get $get, Set $set): void
    {
        $set('subtotal', round((float) $get('quantity') * (float) $get('unit_price'), 2));
    }

    public static function updateTotal(Get $get, Set $set): void
    {
        $items = $get('items') ?? [];
        $set('total', round(collect($items)->sum(fn ($item) => (float) ($item['subtotal'] ?? 0)), 2));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('number')->label('No. PO')->searchable(),
                Tables\Columns\TextColumn::make('supplier.name')->label('Supplier')->searchable(),
                Tables\Columns\TextColumn::make('order_date')->label('Tanggal')->date('d/m/Y'),
                Tables\Columns\TextColumn::make('items_count')->label('Item')->counts('items'),
                Tables\Columns\TextColumn::make('total')->label('Total')->money('IDR'),
                Tables\Columns\BadgeColumn::make('status')->label('Status')->colors([
                    'gray' => 'DRAFT', 'info' => 'ORDERED', 'warning' => 'PARTIALLY_RECEIVED',
                    'success' => 'RECEIVED', 'danger' => 'CANCELLED', 'secondary' => 'CLOSED',
                ]),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->modalWidth('7xl'),
                Tables\Actions\EditAction::make()->modalWidth('7xl'),
                static::guardedDeleteAction(function (PurchaseOrder $record): void {
                    if ($record->goodsReceipts()->exists()) {
                        throw new \RuntimeException('PO sudah dipakai pada penerimaan barang. Hapus penerimaan barangnya terlebih dahulu.');
                    }

                    if ($record->supplierDeliveryMemos()->exists()) {
                        throw new \RuntimeException('PO sudah dipakai pada memo pengiriman. Hapus memo pengirimannya terlebih dahulu.');
                    }
                }),
                Tables\Actions\Action::make('close')
                    ->label('Tutup Sisa PO')->icon('heroicon-o-lock-closed')->color('warning')
                    ->visible(fn (PurchaseOrder $record) => in_array($record->status, ['DRAFT', 'ORDERED', 'PARTIALLY_RECEIVED'], true))
                    ->requiresConfirmation()
                    ->modalHeading('Tutup sisa PO')
                    ->modalDescription('PO akan ditutup meski masih ada qty yang belum diterima. Pastikan supplier tidak akan mengirim sisanya.')
                    ->form([
                        Forms\Components\Textarea::make('reason')->label('Alasan penutupan')->rows(2)
                            ->placeholder('Contoh: supplier konfirmasi sisa order tidak dikirim'),
                    ])
                    ->action(function (PurchaseOrder $record, array $data) {
                        try {
                            app(InventoryService::class)->closePurchaseOrder($record, $data['reason'] ?? null);
                            Notification::make()->title('PO ditutup')->body('Sisa qty tidak lagi dianggap menunggu penerimaan.')->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title('Gagal menutup PO')->body($e->getMessage())->danger()->send();
                            \Illuminate\Support\Facades\Log::error('PurchaseOrder close failed', ['po_id' => $record->id, 'error' => $e->getMessage()]);
                        }
                    }),
                Tables\Actions\Action::make('pdf')->label('PDF')->icon('heroicon-o-printer')
                    ->url(fn (PurchaseOrder $record) => route('purchase-orders.pdf', $record))->openUrlInNewTab(),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManagePurchaseOrders::route('/')];
    }
}
