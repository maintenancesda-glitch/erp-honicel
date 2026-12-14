<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\HasGuardedDelete;
use App\Filament\Resources\InvoiceResource\Pages;
use App\Models\Invoice;
use App\Services\DocumentNumberService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class InvoiceResource extends Resource
{
    use HasGuardedDelete;

    protected static ?string $model = Invoice::class;

    protected static ?string $navigationIcon = 'heroicon-o-receipt-percent';

    protected static ?string $navigationGroup = 'Penjualan';

    protected static ?string $navigationLabel = 'Invoice';

    protected static ?string $modelLabel = 'Invoice';

    protected static ?string $pluralModelLabel = 'Invoice';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Data Invoice')->columns(3)->schema([
                Forms\Components\TextInput::make('number')->label('No. Invoice')
                    ->default(fn () => app(DocumentNumberService::class)->generate('INV'))
                    ->required()->unique(ignoreRecord: true),
                Forms\Components\Select::make('customer_id')->label('Customer')
                    ->relationship('customer', 'name')->searchable()->preload()->required(),
                Forms\Components\Select::make('delivery_order_id')->label('Surat Jalan')
                    ->relationship('deliveryOrder', 'number')->searchable()->preload(),
                Forms\Components\DatePicker::make('invoice_date')->label('Tanggal Invoice')->default(now())->required(),
                Forms\Components\DatePicker::make('due_date')->label('Jatuh Tempo')->default(now()->addDays(30)),
                Forms\Components\Select::make('status')->label('Status')->options([
                    'UNPAID' => 'Belum Bayar', 'PARTIALLY_PAID' => 'Bayar Sebagian',
                    'PAID' => 'Lunas', 'OVERDUE' => 'Jatuh Tempo',
                ])->default('UNPAID')->required(),
                Forms\Components\TextInput::make('subtotal')->label('Subtotal')->numeric()->default(0)->live(onBlur: true)
                    ->afterStateUpdated(fn (Get $get, Set $set) => static::updateTotal($get, $set)),
                Forms\Components\TextInput::make('tax_percentage')->label('PPN (%)')->numeric()->default(11)->live(onBlur: true)
                    ->afterStateUpdated(fn (Get $get, Set $set) => static::updateTotal($get, $set)),
                Forms\Components\TextInput::make('total')->label('Total')->numeric()->default(0)->disabled()->dehydrated(),
                Forms\Components\Textarea::make('notes')->label('Catatan')->columnSpanFull(),
            ]),
        ]);
    }

    public static function updateTotal(Get $get, Set $set): void
    {
        $set('total', round((float) $get('subtotal') * (1 + (float) $get('tax_percentage') / 100), 2));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('number')->label('No. Invoice')->searchable(),
                Tables\Columns\TextColumn::make('customer.name')->label('Customer')->searchable(),
                Tables\Columns\TextColumn::make('invoice_date')->label('Tanggal')->date('d/m/Y'),
                Tables\Columns\TextColumn::make('due_date')->label('Jatuh Tempo')->date('d/m/Y'),
                Tables\Columns\TextColumn::make('total')->label('Total')->money('IDR'),
                Tables\Columns\BadgeColumn::make('status')->colors([
                    'danger' => 'UNPAID', 'warning' => 'PARTIALLY_PAID', 'success' => 'PAID', 'info' => 'OVERDUE',
                ]),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->modalWidth('5xl'),
                Tables\Actions\EditAction::make()->modalWidth('5xl'),
                static::guardedDeleteAction(function (Invoice $record): void {
                    if ($record->status !== 'UNPAID') {
                        throw new \RuntimeException("Invoice berstatus {$record->status}; hanya invoice yang belum dibayar yang boleh dihapus.");
                    }
                }),
                Tables\Actions\Action::make('pdf')->label('Cetak')->icon('heroicon-o-printer')
                    ->url(fn (Invoice $record) => route('invoices.pdf', $record))->openUrlInNewTab(),
            ])
            ->defaultSort('invoice_date', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageInvoices::route('/')];
    }
}
