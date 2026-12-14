<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\HasGuardedDelete;
use App\Filament\Resources\SalesOrderResource\Pages;
use App\Models\SalesOrder;
use App\Services\DocumentNumberService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class SalesOrderResource extends Resource
{
    use HasGuardedDelete;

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
                Forms\Components\TextInput::make('number')->label('No. SO')
                    ->default(fn () => app(DocumentNumberService::class)->generate('SO'))
                    ->required()->unique(ignoreRecord: true),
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
            ->modifyQueryUsing(fn ($query) => $query
                ->withSum('items', 'quantity')
                ->withSum('items', 'produced_quantity'))
            ->columns([
                Tables\Columns\TextColumn::make('number')->label('No. SO')->searchable(),
                Tables\Columns\TextColumn::make('customer.name')->label('Customer')->searchable(),
                Tables\Columns\TextColumn::make('order_date')->label('Tanggal')->date('d/m/Y'),
                Tables\Columns\TextColumn::make('delivery_date')->label('Target Kirim')->date('d/m/Y'),
                Tables\Columns\TextColumn::make('items_count')->label('Item')->counts('items'),
                Tables\Columns\TextColumn::make('total_weight')->label('Tonase (kg)')
                    ->state(fn (SalesOrder $record) => number_format($record->totalWeightKg(), 2, ',', '.'))
                    ->alignEnd(),
                Tables\Columns\TextColumn::make('production_progress')->label('Progres Produksi')
                    ->state(fn (SalesOrder $record) => number_format((float) $record->items_sum_produced_quantity, 2, ',', '.')
                        .' / '.number_format((float) $record->items_sum_quantity, 2, ',', '.'))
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
                Tables\Actions\ViewAction::make()->modalWidth('5xl'),
                Tables\Actions\EditAction::make()->modalWidth('5xl'),
                static::guardedDeleteAction(function (SalesOrder $record): void {
                    if ($record->workOrders()->exists()) {
                        throw new \RuntimeException('Sales order sudah punya SPK. Hapus SPK-nya terlebih dahulu.');
                    }

                    if ($record->deliveryOrders()->exists()) {
                        throw new \RuntimeException('Sales order sudah punya surat jalan. Hapus surat jalannya terlebih dahulu.');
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
