<?php

namespace App\Filament\Resources;

use App\Filament\Resources\GoodsReceiptResource\Pages;
use App\Models\GoodsReceipt;
use App\Models\Material;
use App\Services\DocumentNumberService;
use App\Services\InventoryService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class GoodsReceiptResource extends Resource
{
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
                    ->relationship('purchaseOrder', 'number')->searchable()->preload(),
                Forms\Components\DatePicker::make('receipt_date')->label('Tanggal Terima')->default(now())->required(),
                Forms\Components\Textarea::make('notes')->label('Catatan')->columnSpanFull(),
            ]),
            Forms\Components\Repeater::make('items')->relationship()->label('Item Diterima')
                ->columns(12)->columnSpanFull()->defaultItems(1)
                ->schema([
                    Forms\Components\Select::make('material_id')->label('Material')->columnSpan(4)
                        ->options(fn () => Material::query()->orderBy('name')->pluck('name', 'id'))
                        ->searchable()->required(),
                    Forms\Components\TextInput::make('quantity')->label('Qty')->numeric()->required()->columnSpan(2),
                    Forms\Components\TextInput::make('weight_kg')->label('Berat (kg)')->numeric()->step('0.0001')->columnSpan(2),
                    Forms\Components\TextInput::make('unit_price')->label('Harga Satuan')->numeric()->columnSpan(2),
                    Forms\Components\TextInput::make('roll_code')->label('Kode Roll (kertas)')->columnSpan(2),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('number')->label('No. Penerimaan')->searchable(),
                Tables\Columns\TextColumn::make('purchaseOrder.number')->label('PO')->placeholder('-'),
                Tables\Columns\TextColumn::make('receipt_date')->label('Tanggal')->date('d/m/Y'),
                Tables\Columns\TextColumn::make('items_count')->label('Item')->counts('items'),
                Tables\Columns\BadgeColumn::make('status')->colors(['gray' => 'DRAFT', 'success' => 'POSTED']),
            ])
            ->actions([
                Tables\Actions\EditAction::make()->modalWidth('7xl')
                    ->visible(fn (GoodsReceipt $record) => $record->status === 'DRAFT'),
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
