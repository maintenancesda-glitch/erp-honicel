<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\HasGuardedDelete;
use App\Filament\Resources\DeliveryOrderResource\Pages;
use App\Models\CustomerPurchaseOrder;
use App\Models\DeliveryOrder;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Services\CustomerPurchaseOrderStatusService;
use App\Services\DocumentNumberService;
use App\Services\InventoryService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class DeliveryOrderResource extends Resource
{
    use HasGuardedDelete;

    protected static ?string $model = DeliveryOrder::class;

    protected static ?string $navigationIcon = 'heroicon-o-truck';

    protected static ?string $navigationGroup = 'Gudang & Logistik';

    protected static ?string $navigationLabel = 'Surat Jalan (DO)';

    protected static ?string $modelLabel = 'Surat Jalan';

    protected static ?string $pluralModelLabel = 'Surat Jalan';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Data Pengiriman')->columns(3)->schema([
                Forms\Components\TextInput::make('number')->label('No. Surat Jalan')
                    ->default(fn () => app(DocumentNumberService::class)->generate('DO'))
                    ->required()->unique(ignoreRecord: true),
                Forms\Components\Select::make('customer_purchase_order_id')->label('PO Customer')
                    ->options(fn () => CustomerPurchaseOrder::query()
                        ->where('fulfillment_status', 'OPEN')
                        ->orderByDesc('order_date')
                        ->pluck('number', 'id'))
                    ->searchable()->live()
                    ->afterStateUpdated(function (?int $state, Set $set) {
                        $set('items', []);
                        $set('sales_order_id', null);
                        if ($state) {
                            $set('customer_id', CustomerPurchaseOrder::find($state)?->customer_id);
                        }
                    })
                    ->helperText('Pilih PO agar qty kirim divalidasi terhadap sisa order dan stok FG.'),
                Forms\Components\Select::make('sales_order_id')->label('Sales Order')
                    ->options(fn (Get $get) => SalesOrder::query()
                        ->when($get('customer_purchase_order_id'), fn ($query, $id) => $query->where('customer_purchase_order_id', $id))
                        ->pluck('number', 'id'))
                    ->searchable()->live()
                    ->afterStateUpdated(function (?int $state, Set $set) {
                        $set('items', []);
                        $set('customer_id', $state ? SalesOrder::find($state)?->customer_id : null);
                    }),
                Forms\Components\Select::make('customer_id')->label('Customer')
                    ->relationship('customer', 'name')->searchable()->preload()->required(),
                Forms\Components\DatePicker::make('delivery_date')->label('Tanggal Kirim')->default(now())->required(),
                Forms\Components\TextInput::make('vehicle_number')->label('No. Kendaraan'),
                Forms\Components\TextInput::make('driver_name')->label('Nama Driver'),
                Forms\Components\TextInput::make('total_weight_kg')->label('Total Berat Muatan (kg)')->numeric()->dehydrated(),
                Forms\Components\Textarea::make('notes')->label('Catatan')->columnSpanFull(),
            ]),
            Forms\Components\Repeater::make('items')->relationship()->label('Item Dikirim')
                ->columns(12)->columnSpanFull()->defaultItems(1)->live()
                ->afterStateUpdated(fn (Get $get, Set $set) => static::updateTotalWeight($get, $set))
                ->schema([
                    Forms\Components\Select::make('sales_order_item_id')->label('Item Sales Order')->columnSpan(5)
                        ->options(function (Get $get) {
                            $poId = $get('../../customer_purchase_order_id');

                            return SalesOrderItem::with('salesOrder.customer')
                                ->whereColumn('delivered_quantity', '<', 'quantity')
                                ->when($poId, fn ($query, $id) => $query->whereHas(
                                    'salesOrder', fn ($order) => $order->where('customer_purchase_order_id', $id)
                                ))
                                ->get()->mapWithKeys(fn (SalesOrderItem $item) => [
                                    $item->id => ($item->salesOrder?->number ?? '-').' — '.$item->description,
                                ]);
                        })
                        ->searchable()->live()
                        ->afterStateUpdated(function (?int $state, Get $get, Set $set) {
                            $item = $state ? SalesOrderItem::find($state) : null;
                            if ($item) {
                                $poItem = $item->customerPurchaseOrderItem;
                                $remaining = $poItem ? $poItem->remainingQty() : $item->remainingQty();
                                $available = $poItem
                                    ? app(CustomerPurchaseOrderStatusService::class)->availableStockForItem($poItem)
                                    : null;
                                $qty = $available === null ? $remaining : min($remaining, $available);

                                $set('description', $item->description);
                                $set('product_id', $item->product_id);
                                $set('quantity', $qty);
                                $set('weight_kg', round((float) $item->unit_weight_kg * (float) $qty, 4));
                            }
                        }),
                    Forms\Components\TextInput::make('description')->label('Deskripsi')->columnSpan(3),
                    Forms\Components\Hidden::make('product_id'),
                    Forms\Components\TextInput::make('quantity')->label('Qty Kirim')->numeric()->required()->columnSpan(2)->live(onBlur: true)
                        ->maxValue(function (Get $get) {
                            $item = SalesOrderItem::find($get('sales_order_item_id'));
                            $poItem = $item?->customerPurchaseOrderItem;

                            if (! $poItem) {
                                return null;
                            }

                            $available = app(CustomerPurchaseOrderStatusService::class)->availableStockForItem($poItem);

                            return min($poItem->remainingQty(), $available);
                        })
                        ->helperText('Maksimal = min(sisa order, stok FG tersedia).')
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::updateTotalWeight($get, $set)),
                    Forms\Components\TextInput::make('weight_kg')->label('Berat (kg)')->numeric()->step('0.0001')->columnSpan(2)->live(onBlur: true)
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::updateTotalWeight($get, $set)),
                ]),
        ]);
    }

    public static function updateTotalWeight(Get $get, Set $set): void
    {
        $items = $get('items') ?? [];
        $set('total_weight_kg', round(collect($items)->sum(fn ($item) => (float) ($item['weight_kg'] ?? 0)), 4));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('number')->label('No. SJ')->searchable(),
                Tables\Columns\TextColumn::make('customer.name')->label('Customer')->searchable(),
                Tables\Columns\TextColumn::make('customerPurchaseOrder.number')->label('PO Customer')->placeholder('-')->toggleable(),
                Tables\Columns\TextColumn::make('delivery_date')->label('Tanggal')->date('d/m/Y'),
                Tables\Columns\TextColumn::make('vehicle_number')->label('Kendaraan')->placeholder('-'),
                Tables\Columns\TextColumn::make('total_weight_kg')->label('Muatan (kg)')->numeric(decimalPlaces: 2),
                Tables\Columns\BadgeColumn::make('status')->colors([
                    'gray' => 'DRAFT', 'warning' => 'SHIPPED', 'success' => 'DELIVERED', 'danger' => 'CANCELLED',
                ]),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->modalWidth('7xl'),
                Tables\Actions\EditAction::make()->modalWidth('7xl')
                    ->visible(fn (DeliveryOrder $record) => $record->status === 'DRAFT'),
                static::guardedDeleteAction(function (DeliveryOrder $record): void {
                    if ($record->status !== 'DRAFT') {
                        throw new \RuntimeException('Surat jalan sudah dikirim dan stok produk sudah dipotong, tidak dapat dihapus.');
                    }

                    if ($record->invoices()->exists()) {
                        throw new \RuntimeException('Surat jalan sudah punya invoice. Hapus invoice-nya terlebih dahulu.');
                    }
                }),
                Tables\Actions\Action::make('post')->label('Kirim & Potong Stok')->icon('heroicon-o-truck')
                    ->color('success')->requiresConfirmation()
                    ->visible(fn (DeliveryOrder $record) => $record->status === 'DRAFT')
                    ->action(function (DeliveryOrder $record) {
                        try {
                            app(InventoryService::class)->postDeliveryOrder($record);
                            Notification::make()->title('Surat jalan diposting & stok produk dipotong')->success()->send();
                            \Illuminate\Support\Facades\Log::info('DeliveryOrder posted', ['do_id' => $record->id]);
                        } catch (\Throwable $e) {
                            Notification::make()->title('Gagal posting')->body($e->getMessage())->danger()->send();
                            \Illuminate\Support\Facades\Log::error('DeliveryOrder post failed', ['do_id' => $record->id, 'error' => $e->getMessage()]);
                        }
                    }),
                Tables\Actions\Action::make('pdf')->label('Cetak SJ')->icon('heroicon-o-printer')
                    ->url(fn (DeliveryOrder $record) => route('delivery-orders.pdf', $record))->openUrlInNewTab(),
            ])
            ->defaultSort('delivery_date', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageDeliveryOrders::route('/')];
    }
}
