<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SalesOrderResource\Pages;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Services\WorkOrderService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class SalesOrderResource extends Resource
{
    protected static ?string $model = SalesOrder::class;

    protected static ?string $navigationIcon = 'heroicon-o-shopping-cart';

    protected static ?string $navigationGroup = 'Penjualan';

    protected static ?string $navigationLabel = 'Sales Order';

    protected static ?string $modelLabel = 'Sales Order';

    protected static ?string $pluralModelLabel = 'Sales Order';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Data Pesanan')->columns(3)->schema([
                Forms\Components\TextInput::make('number')->label('No. SO')->required()->unique(ignoreRecord: true),
                Forms\Components\Select::make('customer_id')->label('Customer')
                    ->relationship('customer', 'name')->searchable()->preload()->required(),
                Forms\Components\Select::make('quotation_id')->label('Dari Quotation')
                    ->relationship('quotation', 'number')->searchable()->preload(),
                Forms\Components\DatePicker::make('order_date')->label('Tanggal Order')->required(),
                Forms\Components\DatePicker::make('delivery_date')->label('Target Kirim'),
                Forms\Components\Select::make('status')->label('Status')->options([
                    'DRAFT' => 'Draft',
                    'CONFIRMED' => 'Dikonfirmasi',
                    'IN_PRODUCTION' => 'Produksi',
                    'SHIPPED' => 'Dikirim',
                    'COMPLETED' => 'Selesai',
                    'CANCELLED' => 'Batal',
                ])->default('CONFIRMED')->required(),
                Forms\Components\TextInput::make('total')->label('Total (Rp)')->numeric()->prefix('Rp'),
                Forms\Components\Textarea::make('notes')->label('Catatan')->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('number')->label('No. SO')->searchable(),
                Tables\Columns\TextColumn::make('customer.name')->label('Customer')->searchable(),
                Tables\Columns\TextColumn::make('order_date')->label('Tanggal')->date('d/m/Y'),
                Tables\Columns\TextColumn::make('delivery_date')->label('Target Kirim')->date('d/m/Y'),
                Tables\Columns\TextColumn::make('items_count')->label('Item')->counts('items'),
                Tables\Columns\TextColumn::make('total_weight')->label('Tonase (kg)')
                    ->state(fn (SalesOrder $record) => number_format($record->totalWeightKg(), 2, ',', '.'))
                    ->alignEnd(),
                Tables\Columns\TextColumn::make('total')->label('Nilai')->money('IDR'),
                Tables\Columns\BadgeColumn::make('status')->label('Status')->colors([
                    'gray' => 'DRAFT',
                    'info' => 'CONFIRMED',
                    'warning' => 'IN_PRODUCTION',
                    'success' => ['SHIPPED', 'COMPLETED'],
                    'danger' => 'CANCELLED',
                ]),
            ])
            ->actions([
                Tables\Actions\EditAction::make()->modalWidth('5xl'),
                Tables\Actions\Action::make('spk')->label('Buat SPK')->icon('heroicon-o-clipboard-document-list')
                    ->color('success')
                    ->form([
                        Forms\Components\Select::make('sales_order_item_id')->label('Item yang diproduksi')
                            ->options(fn (SalesOrder $record) => $record->items->mapWithKeys(
                                fn (SalesOrderItem $item) => [$item->id => $item->description.' — sisa '.$item->remainingQty().' '.$item->unit]
                            ))->required(),
                        Forms\Components\Select::make('production_line_id')->label('Lini Produksi')
                            ->relationship('productionLine', 'name')->searchable()->preload(),
                        Forms\Components\DatePicker::make('scheduled_date')->label('Tanggal Produksi')->default(now())->required(),
                        Forms\Components\TimePicker::make('start_time')->label('Jam Mulai (24 Jam)')->default('08:00')->seconds(false),
                        Forms\Components\TimePicker::make('end_time')->label('Jam Selesai (24 Jam)')->default('16:00')->seconds(false),
                        Forms\Components\Select::make('shift')->label('Shift')->options([
                            'SHIFT_1' => 'Shift 1', 'SHIFT_2' => 'Shift 2', 'SHIFT_3' => 'Shift 3',
                        ])->default('SHIFT_1')->required(),
                        Forms\Components\TextInput::make('sdm_count')->label('Jumlah SDM (termasuk Leader)')->numeric()->default(3),
                    ])
                    ->action(function (array $data) {
                        $item = SalesOrderItem::findOrFail($data['sales_order_item_id']);
                        unset($data['sales_order_item_id']);
                        try {
                            $wo = app(WorkOrderService::class)->createFromSalesOrderItem($item, $data);
                            Notification::make()->title("SPK {$wo->number} diterbitkan")->success()->send();
                            \Illuminate\Support\Facades\Log::info('SPK created from SO item', ['so_item_id' => $item->id, 'wo_number' => $wo->number]);
                        } catch (\Throwable $e) {
                            Notification::make()->title('Gagal membuat SPK')->body($e->getMessage())->danger()->send();
                            \Illuminate\Support\Facades\Log::error('SPK creation from SO item failed', ['so_item_id' => $item->id, 'error' => $e->getMessage()]);
                        }
                    }),
            ])
            ->defaultSort('order_date', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListSalesOrders::route('/')];
    }
}
