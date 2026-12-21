<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\HasGuardedDelete;
use App\Filament\Resources\CustomerPurchaseOrderResource\Pages;
use App\Models\CustomerPurchaseOrder;
use App\Models\Product;
use App\Services\CustomerPurchaseOrderStatusService;
use App\Services\SalesOrderService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\Rules\Unique;

class CustomerPurchaseOrderResource extends Resource
{
    use HasGuardedDelete;

    protected static ?string $model = CustomerPurchaseOrder::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-check';

    protected static ?string $navigationGroup = 'Penjualan';

    protected static ?string $navigationLabel = 'PO Customer';

    protected static ?string $modelLabel = 'PO Customer';

    protected static ?string $pluralModelLabel = 'PO Customer';

    protected static ?int $navigationSort = 0;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Data PO Customer')->columns(3)->schema([
                Forms\Components\TextInput::make('number')->label('No. PO Customer')->required()
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('customer_id', $get('customer_id')))
                    ->maxLength(60),
                Forms\Components\Select::make('customer_id')->label('Customer')
                    ->relationship('customer', 'name')->searchable()->preload()->required(),
                Forms\Components\DatePicker::make('order_date')->label('Tanggal Masuk PO')->default(now())->required(),
                Forms\Components\DatePicker::make('requested_delivery_date')->label('Tanggal Kirim Diminta'),
                Forms\Components\Select::make('status')->label('Status Progress PO')->options(static::statusOptions())
                    ->default('PENDING')->required()
                    ->helperText('Status dihitung otomatis dari produksi & pengiriman. Pilih hanya Hold/Cancel untuk pengecualian manual.'),
                Forms\Components\TextInput::make('sales_name')->label('Sales')->maxLength(100),
                Forms\Components\TextInput::make('pic_name')->label('PIC Customer')->maxLength(100),
                Forms\Components\TextInput::make('pic_phone')->label('No. HP PIC')->tel()->maxLength(30),
                Forms\Components\Textarea::make('notes')->label('Catatan PO')->rows(2)->columnSpanFull(),
            ]),

            Forms\Components\Repeater::make('items')
                ->relationship()
                ->label('Item PO & Spesifikasi')
                ->columns(12)
                ->columnSpanFull()
                ->defaultItems(1)
                ->collapsible()
                ->itemLabel(fn (array $state) => ($state['description'] ?? 'Item').' — '.($state['quantity'] ?? 0).' '.($state['unit'] ?? ''))
                ->schema([
                    Forms\Components\TextInput::make('description')->label('Deskripsi Barang')->required()->columnSpan(4),
                    Forms\Components\Select::make('product_id')->label('Produk (opsional)')->columnSpan(2)
                        ->relationship('product', 'name')->searchable()->preload()
                        ->live()
                        ->afterStateUpdated(function (?string $state, Set $set) {
                            $unit = $state ? Product::find($state)?->unit?->code : null;
                            if ($unit) {
                                $set('unit', $unit);
                            }
                        }),
                    Forms\Components\Select::make('item_type')->label('Jenis Barang')->columnSpan(2)
                        ->options([
                            'HONEYCOMB' => 'Honeycomb (ECK)',
                            'PAPAN' => 'Papan (Besar)',
                            'PAPAN_KECIL' => 'Papan Kecil',
                            'ASSEMBLING' => 'Assembling',
                            'CNC' => 'CNC',
                            'SIKU' => 'Siku (Angleboard)',
                        ])->default('HONEYCOMB')->required(),
                    Forms\Components\Select::make('cell_code')->label('Kode Cell')->columnSpan(1)
                        ->options(collect(config('honeycomb.cells'))->mapWithKeys(
                            fn ($cell) => [$cell['code'] => $cell['code']]
                        )->all()),
                    Forms\Components\TextInput::make('length_mm')->label('Panjang (mm)')->numeric()->default(0)->columnSpan(1),
                    Forms\Components\TextInput::make('width_mm')->label('Lebar (mm)')->numeric()->default(0)->columnSpan(1),
                    Forms\Components\TextInput::make('thickness_mm')->label('Tebal (mm)')->numeric()->default(0)->columnSpan(1),

                    Forms\Components\TextInput::make('quantity')->label('Qty PO')->numeric()->required()->default(1)->columnSpan(2)
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::updateItemSubtotal($get, $set)),
                    Forms\Components\Select::make('unit')->label('Satuan')->columnSpan(2)
                        ->options(['PCS' => 'Pcs', 'SET' => 'Set', 'M2' => 'm²', 'METER' => 'Meter', 'LAYER' => 'Layer', 'PALLET' => 'Pallet'])
                        ->default('PCS')->required()
                        ->disabled(fn (Get $get) => filled($get('product_id')))
                        ->dehydrated()
                        ->helperText(fn (Get $get) => filled($get('product_id'))
                            ? 'Mengikuti satuan produk yang dipilih.'
                            : 'Satuan harus sama dengan satuan produk untuk spesifikasi ini (PCS/M2 dikonversi otomatis dari dimensi).')
                        ->rule(fn (Get $get) => function (string $attribute, $value, \Closure $fail) use ($get) {
                            $message = app(CustomerPurchaseOrderStatusService::class)->unitValidationMessage([
                                'product_id' => $get('product_id'),
                                'item_type' => $get('item_type'),
                                'cell_code' => $get('cell_code'),
                                'length_mm' => $get('length_mm'),
                                'width_mm' => $get('width_mm'),
                                'thickness_mm' => $get('thickness_mm'),
                                'unit' => $value,
                            ]);

                            if ($message) {
                                $fail($message);
                            }
                        }),
                    Forms\Components\TextInput::make('delivered_quantity')->label('Sudah Terkirim (dari Surat Jalan)')->numeric()->default(0)
                        ->disabled()->dehydrated()->columnSpan(2)
                        ->helperText('Otomatis dihitung dari akumulasi Surat Jalan.'),
                    Forms\Components\TextInput::make('unit_price')->label('Harga Satuan (Rp)')->numeric()->default(0)->columnSpan(2)
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::updateItemSubtotal($get, $set)),
                    Forms\Components\TextInput::make('subtotal')->label('Subtotal (Rp)')->numeric()->disabled()->dehydrated()->columnSpan(2),
                ])
                ->live()
                ->afterStateUpdated(fn (Get $get, Set $set) => static::updateTotal($get, $set)),

            Forms\Components\Section::make('Ringkasan PO')->columns(3)->schema([
                Forms\Components\Placeholder::make('total_preview')->label('Total Nilai PO')
                    ->content(function (Get $get) {
                        $total = collect($get('items') ?? [])->sum(
                            fn ($item) => (float) ($item['quantity'] ?? 0) * (float) ($item['unit_price'] ?? 0)
                        );

                        return new HtmlString('<strong>Rp '.number_format($total, 2, ',', '.').'</strong>');
                    }),
                Forms\Components\Placeholder::make('remaining_preview')->label('Sisa Belum Terkirim')
                    ->content(function (Get $get) {
                        $items = collect($get('items') ?? []);
                        $remaining = $items->sum(
                            fn ($item) => max(0, (float) ($item['quantity'] ?? 0) - (float) ($item['delivered_quantity'] ?? 0))
                        );

                        return new HtmlString('<strong>'.number_format($remaining, 2, ',', '.').'</strong> (satuan per item)');
                    }),
                Forms\Components\Placeholder::make('status_note')->label('Alur')
                    ->content('Setelah PO tersimpan, gunakan aksi "Buat Sales Order" agar masuk ke PPIC / produksi.'),
            ]),
        ]);
    }

    public static function updateItemSubtotal(Get $get, Set $set): void
    {
        $set('subtotal', round((float) $get('quantity') * (float) $get('unit_price'), 2));
    }

    public static function updateTotal(Get $get, Set $set): void
    {
        $items = $get('items') ?? [];
        $total = collect($items)->sum(
            fn ($item) => (float) ($item['quantity'] ?? 0) * (float) ($item['unit_price'] ?? 0)
        );

        $set('total', round($total, 2));
    }

    public static function statusOptions(): array
    {
        return [
            'PENDING' => 'Menunggu',
            'READY' => 'Siap',
            'ON_PROGRESS' => 'On Progress',
            'HOLD' => 'Hold',
            'NO_MATERIAL' => 'Tidak Ada Material',
            'SHIPPED' => 'Sudah Kirim',
            'CANCELLED' => 'Cancel',
        ];
    }

    /** Angka ringkas tanpa desimal berlebih untuk tooltip & kolom sisa. */
    private static function formatQty(float $qty): string
    {
        return rtrim(rtrim(number_format($qty, 2, ',', '.'), '0'), ',');
    }

    /**
     * Tooltip kolom Status Progress: alasan status otomatis + kalimat
     * bertahap (posisi kirim & produksi). HOLD/CANCELLED adalah status
     * manual, jadi alasannya ditandai sebagai keputusan manual.
     */
    private static function statusTooltip(CustomerPurchaseOrder $record): string
    {
        $sentence = $record->progressSentence();

        if (in_array($record->status, ['HOLD', 'CANCELLED'], true)) {
            $label = static::statusOptions()[$record->status] ?? $record->status;

            return "Status manual ({$label}) — {$sentence}";
        }

        $reason = app(CustomerPurchaseOrderStatusService::class)->evaluateAutoStatus($record)['reason'];

        return $reason.' — '.$sentence;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->withSum('items', 'quantity')
                ->withSum('items', 'delivered_quantity')
                ->withSum('salesOrderItems as produced_sum', 'produced_quantity')
                ->withSum('items', 'stock_available_qty')
                ->withSum('items', 'shortage_qty'))
            ->columns([
                Tables\Columns\TextColumn::make('number')->label('No. PO Customer')
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(function (Builder $query) use ($search) {
                        $query->where('number', 'like', "%{$search}%")
                            ->orWhereHas('customer', fn (Builder $customer) => $customer->where('name', 'like', "%{$search}%"))
                            ->orWhereHas('items', fn (Builder $item) => $item
                                ->where('description', 'like', "%{$search}%")
                                ->orWhere('cell_code', 'like', "%{$search}%"));
                    }))
                    ->weight('bold')->action('view'),
                Tables\Columns\TextColumn::make('customer.name')->label('Customer')->searchable(),
                Tables\Columns\TextColumn::make('order_date')->label('Masuk')->date('d/m/Y'),
                Tables\Columns\TextColumn::make('requested_delivery_date')->label('Diminta Kirim')->date('d/m/Y'),
                Tables\Columns\TextColumn::make('items_count')->label('Item')->counts('items')->alignCenter(),
                Tables\Columns\TextColumn::make('qty_po')->label('Qty PO')
                    ->state(fn (CustomerPurchaseOrder $record) => number_format((float) $record->items_sum_quantity, 2, ',', '.'))
                    ->alignEnd(),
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

                        return 'Produksi '.static::formatQty($produced).' dari '.static::formatQty($total)
                            .' — sisa produksi '.static::formatQty(max(0, $total - $produced)).'.';
                    }),
                Tables\Columns\TextColumn::make('progres_kirim')->label('Progres Kirim')
                    ->state(fn (CustomerPurchaseOrder $record) => new HtmlString(view('filament.partials.progress-bar', [
                        'value' => (float) ($record->items_sum_delivered_quantity ?? 0),
                        'total' => (float) ($record->items_sum_quantity ?? 0),
                        'variant' => 'sky',
                    ])->render()))
                    ->alignCenter()
                    ->tooltip(fn (CustomerPurchaseOrder $record) => $record->shipmentsTooltip()),
                Tables\Columns\TextColumn::make('sisa')->label('Sisa Kirim')
                    ->state(fn (CustomerPurchaseOrder $record) => number_format(
                        max(0, (float) $record->items_sum_quantity - (float) $record->items_sum_delivered_quantity), 2, ',', '.'
                    ))
                    ->badge()->color('warning')->alignEnd(),
                Tables\Columns\TextColumn::make('sisa_produksi')->label('Sisa Produksi')
                    ->state(fn (CustomerPurchaseOrder $record) => static::formatQty(max(0,
                        (float) ($record->items_sum_quantity ?? 0) - (float) ($record->produced_sum ?? 0))))
                    ->badge()->color('violet')->alignEnd(),
                Tables\Columns\TextColumn::make('total')->label('Nilai PO')->money('IDR'),
                Tables\Columns\TextColumn::make('status')->label('Status Progress')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => static::statusOptions()[$state] ?? $state)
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
                    })
                    ->tooltip(fn (CustomerPurchaseOrder $record) => static::statusTooltip($record))
                    ->action('view'),
                Tables\Columns\TextColumn::make('fulfillment_status')->label('Pengiriman')
                    ->badge()
                    ->formatStateUsing(fn (?string $state) => $state === 'CLOSED' ? 'CLOSED' : 'OPEN')
                    ->color(fn (?string $state) => $state === 'CLOSED' ? 'success' : 'warning')
                    ->icon(fn (?string $state) => $state === 'CLOSED' ? 'heroicon-m-check-circle' : 'heroicon-m-clock')
                    ->tooltip(fn (CustomerPurchaseOrder $record) => $record->statusTooltip())
                    ->action('view'),
                Tables\Columns\TextColumn::make('salesOrders.number')->label('Sales Order')->placeholder('-'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('fulfillment_status')->label('Status Pengiriman')
                    ->options(['OPEN' => 'Open (Aktif)', 'CLOSED' => 'Closed (Selesai)'])
                    ->placeholder('Semua PO'),
                Tables\Filters\SelectFilter::make('stock_status')->label('Alokasi Stok')
                    ->options(['FG' => 'FG — Stok Gudang', 'PRODUKSI' => 'PRODUKSI — Antrean Produksi']),
                Tables\Filters\SelectFilter::make('status')->label('Status Operasional')->options(static::statusOptions()),
            ], layout: FiltersLayout::AboveContent)
            ->actions([
                Tables\Actions\Action::make('view')->label('Detail')->icon('heroicon-o-eye')->color('gray')
                    ->modalHeading(fn (CustomerPurchaseOrder $record) => "Detail PO {$record->number}")
                    ->modalContent(fn (CustomerPurchaseOrder $record) => view('filament.customer-purchase-order-detail', ['po' => $record]))
                    ->modalWidth('5xl')->modalSubmitAction(false)->modalCancelActionLabel('Tutup'),
                Tables\Actions\EditAction::make()->modalWidth('7xl'),
                static::guardedDeleteAction(
                    function (CustomerPurchaseOrder $record): void {
                        if ($record->salesOrders()->exists()) {
                            throw new \RuntimeException('PO customer sudah dibuatkan sales order. Hapus sales order-nya terlebih dahulu.');
                        }

                        if ($record->deliveryOrders()->exists()) {
                            throw new \RuntimeException('PO customer sudah punya surat jalan dan tidak dapat dihapus.');
                        }
                    },
                    fn (CustomerPurchaseOrder $record) => auth()->user()?->can('delete_customer_purchase_order') ?? false,
                ),
                Tables\Actions\Action::make('pdf')->label('PDF')->icon('heroicon-o-printer')->color('danger')
                    ->url(fn (CustomerPurchaseOrder $record) => route('customer-purchase-orders.pdf', $record))->openUrlInNewTab(),
                Tables\Actions\Action::make('sales_order')->label('Buat Sales Order')->icon('heroicon-o-arrow-right-circle')
                    ->color('success')->requiresConfirmation()
                    ->visible(fn (CustomerPurchaseOrder $record) => ! $record->salesOrders()->exists())
                    ->action(function (CustomerPurchaseOrder $record) {
                        try {
                            $order = app(SalesOrderService::class)->createFromCustomerPurchaseOrder($record);
                            Notification::make()->title("Sales Order {$order->number} dibuat")->success()->send();
                            Log::info('CustomerPO converted to SO', ['po_id' => $record->id, 'so_number' => $order->number]);
                        } catch (\Throwable $e) {
                            Notification::make()->title('Gagal membuat Sales Order')->body($e->getMessage())->danger()->send();
                            Log::error('CustomerPO to SO failed', ['po_id' => $record->id, 'error' => $e->getMessage()]);
                        }
                    }),
                Tables\Actions\Action::make('sync_status')->label('Sync Status')->icon('heroicon-o-arrow-path')
                    ->color('gray')->requiresConfirmation()
                    ->modalDescription('Hitung ulang Status 1 (FG/PRODUKSI) dan Status 2 (OPEN/CLOSED) untuk seluruh PO aktif.')
                    ->action(function () {
                        try {
                            $count = app(CustomerPurchaseOrderStatusService::class)->syncOpenOrders();
                            Notification::make()->title("Status {$count} PO disinkronkan")->success()->send();
                            Log::info('CustomerPO sync status completed', ['synced_count' => $count]);
                        } catch (\Throwable $e) {
                            Notification::make()->title('Gagal sync status')->body($e->getMessage())->danger()->send();
                            Log::error('CustomerPO sync status failed', [
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageCustomerPurchaseOrders::route('/')];
    }
}
