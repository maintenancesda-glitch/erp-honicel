<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\HasGuardedDelete;
use App\Filament\Concerns\RecordsPayments;
use App\Filament\Resources\SupplierInvoiceResource\Pages;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Services\DocumentNumberService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** Tagihan dari supplier — sumber data hutang (Accounts Payable). */
class SupplierInvoiceResource extends Resource
{
    use HasGuardedDelete;
    use RecordsPayments;

    protected static ?string $model = SupplierInvoice::class;

    protected static ?string $navigationIcon = 'heroicon-o-document-currency-dollar';

    protected static ?string $navigationGroup = 'Pengadaan';

    protected static ?string $navigationLabel = 'Invoice Supplier';

    protected static ?string $modelLabel = 'Invoice Supplier';

    protected static ?string $pluralModelLabel = 'Invoice Supplier';

    protected static ?int $navigationSort = 4;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Data Tagihan Supplier')->columns(3)->schema([
                    Forms\Components\TextInput::make('number')->label('No. Tagihan')
                        ->default(fn () => app(DocumentNumberService::class)->generate('SUP'))
                        ->required()->unique(ignoreRecord: true),
                    Forms\Components\Select::make('supplier_id')->label('Supplier')
                        ->relationship('supplier', 'name')->searchable()->preload()->required()
                        ->live()
                        ->afterStateUpdated(function (Get $get, Set $set): void {
                            $set('purchase_order_id', null);
                            // Termin & jatuh tempo ikut berubah saat ganti supplier.
                            $set('payment_term', static::paymentTermLabel($get('supplier_id')));
                            static::applyPaymentTerm($get, $set);
                        }),
                    Forms\Components\Select::make('purchase_order_id')->label('PO Terkait')
                        ->options(fn (Get $get): array => PurchaseOrder::query()
                            ->where('supplier_id', $get('supplier_id'))
                            ->orderByDesc('id')
                            ->pluck('number', 'id')
                            ->all())
                        ->placeholder('Tanpa PO langsung')
                        ->searchable(),
                    Forms\Components\DatePicker::make('invoice_date')->label('Tanggal Tagihan')
                        ->default(now())->required()->live(onBlur: true)
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::applyPaymentTerm($get, $set)),
                    // `default` (bukan `state`) — closure state dievaluasi saat
                    // field belum punya container dan membuat modal Create 500.
                    Forms\Components\TextInput::make('payment_term')
                        ->label('Termin (TOP)')
                        ->default(fn (Get $get): string => static::paymentTermLabel($get('supplier_id')))
                        ->disabled()
                        ->dehydrated(false)
                        ->helperText('Termin bawaan dari master supplier, bisa diubah manual di kolom Jatuh Tempo.'),
                    Forms\Components\DatePicker::make('due_date')->label('Jatuh Tempo')
                        ->helperText('Otomatis: tanggal tagihan + termin supplier.'),
                    Forms\Components\TextInput::make('subtotal')->label('Subtotal')->numeric()->default(0)
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::updateTotal($get, $set)),
                    Forms\Components\TextInput::make('tax_percentage')->label('PPN (%)')->numeric()->default(0)
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn (Get $get, Set $set) => static::updateTotal($get, $set)),
                    Forms\Components\TextInput::make('total')->label('Total')->numeric()->default(0)
                        ->disabled()->dehydrated(),
                    Forms\Components\Textarea::make('notes')->label('Catatan')->columnSpanFull(),
                ]),
            ]);
    }

    /** Isi jatuh tempo dari TOP supplier saat tanggal tagihan berubah. */
    public static function applyPaymentTerm(Get $get, Set $set): void
    {
        $supplierId = $get('supplier_id');

        if (! $supplierId) {
            return;
        }

        $days = Supplier::query()->whereKey($supplierId)->value('payment_term_days');

        if ($days !== null && filled($get('invoice_date'))) {
            $set('due_date', now()->parse($get('invoice_date'))->addDays((int) $days)->toDateString());
        }
    }

    private static function paymentTermLabel($supplierId): string
    {
        if (! $supplierId) {
            return '—';
        }

        $days = Supplier::query()->whereKey($supplierId)->value('payment_term_days');

        return $days !== null ? "TOP {$days} hari" : '—';
    }

    public static function updateTotal(Get $get, Set $set): void
    {
        $set('total', round((float) $get('subtotal') * (1 + (float) $get('tax_percentage') / 100), 2));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('number')->label('No. Tagihan')->searchable(),
                Tables\Columns\TextColumn::make('supplier.name')->label('Supplier')->searchable(),
                Tables\Columns\TextColumn::make('purchaseOrder.number')->label('PO')->placeholder('—'),
                Tables\Columns\TextColumn::make('invoice_date')->label('Tgl Tagihan')->date('d/m/Y'),
                Tables\Columns\TextColumn::make('due_date')->label('Jatuh Tempo')->date('d/m/Y')
                    ->sortable()
                    ->color(fn (SupplierInvoice $record): ?string => $record->due_date
                        && $record->due_date->isPast()
                        && $record->status !== 'PAID' ? 'danger' : null),
                Tables\Columns\TextColumn::make('total')->label('Total')->money('IDR')->alignEnd(),
                static::remainingColumn(),
                Tables\Columns\BadgeColumn::make('status')->colors([
                    'danger' => 'UNPAID', 'warning' => 'PARTIALLY_PAID', 'success' => 'PAID', 'info' => 'OVERDUE',
                ]),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('supplier_id')->label('Supplier')
                    ->relationship('supplier', 'name')->preload(),
                Tables\Filters\SelectFilter::make('status')->label('Status')->options([
                    'UNPAID' => 'Belum Bayar',
                    'PARTIALLY_PAID' => 'Bayar Sebagian',
                    'PAID' => 'Lunas',
                    'OVERDUE' => 'Jatuh Tempo',
                ]),
            ])
            ->actions([
                static::recordPaymentAction(),
                static::paymentsHistoryAction(),
                Tables\Actions\ViewAction::make()->modalWidth('5xl'),
                Tables\Actions\EditAction::make()->modalWidth('5xl'),
                static::guardedDeleteAction(function (SupplierInvoice $record): void {
                    if ($record->status !== 'UNPAID') {
                        throw new \RuntimeException("Tagihan berstatus {$record->status}; hanya tagihan yang belum dibayar yang boleh dihapus.");
                    }

                    if ($record->payments()->exists()) {
                        throw new \RuntimeException('Tagihan sudah memiliki riwayat pembayaran dan tidak boleh dihapus.');
                    }
                }),
            ])
            ->defaultSort('due_date', 'asc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageSupplierInvoices::route('/')];
    }
}
