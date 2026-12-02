<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PurchaseOrderResource\Pages;
use App\Models\Material;
use App\Models\PurchaseOrder;
use App\Services\DocumentNumberService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class PurchaseOrderResource extends Resource
{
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
                    'RECEIVED' => 'Diterima', 'CANCELLED' => 'Batal',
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
                    'success' => 'RECEIVED', 'danger' => 'CANCELLED',
                ]),
            ])
            ->actions([
                Tables\Actions\EditAction::make()->modalWidth('7xl'),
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
