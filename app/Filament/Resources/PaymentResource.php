<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PaymentResource\Pages;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SupplierInvoice;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Jejak seluruh pembayaran (piutang & hutang). Read-only — pencatatan
 * hanya dilakukan lewat aksi "Catat Pembayaran" di dokumen tagihannya.
 */
class PaymentResource extends Resource
{
    protected static ?string $model = Payment::class;

    protected static ?string $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $navigationGroup = 'Keuangan';

    protected static ?string $navigationLabel = 'Pembayaran';

    protected static ?string $modelLabel = 'Pembayaran';

    protected static ?string $pluralModelLabel = 'Pembayaran';

    protected static ?int $navigationSort = 2;

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('payment_number')->label('No. Bayar')->searchable(),
                Tables\Columns\TextColumn::make('payment_date')->label('Tanggal')->date('d/m/Y')->sortable(),
                Tables\Columns\TextColumn::make('payableNumber')->label('Dokumen')
                    ->state(fn (Payment $record): string => $record->payable?->number ?? '—')
                    ->searchable()
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('partyName')->label('Pihak')
                    ->state(fn (Payment $record): string => static::partyName($record)),
                Tables\Columns\BadgeColumn::make('kind')->label('Jenis')
                    ->state(fn (Payment $record): string => $record->payable_type === Invoice::class ? 'Piutang' : 'Hutang')
                    ->colors([
                        'info' => 'Piutang',
                        'warning' => 'Hutang',
                    ]),
                Tables\Columns\TextColumn::make('amount')->label('Jumlah')->money('IDR')
                    ->weight('semibold')->alignEnd(),
                Tables\Columns\TextColumn::make('method')->label('Metode')
                    ->formatStateUsing(fn (string $state): string => Payment::METHODS[$state] ?? $state),
                Tables\Columns\TextColumn::make('reference_number')->label('No. Bukti')->placeholder('—'),
                Tables\Columns\TextColumn::make('creator.name')->label('Petugas')->placeholder('—'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('kind')->label('Jenis')
                    ->query(function (Builder $query, $state): Builder {
                        // Filament meneruskan seluruh array data filter sebagai
                        // `state`; nilai filter tunggal ada di key `value`.
                        $value = is_array($state)
                            ? ($state['value'] ?? $state['values'][0] ?? null)
                            : $state;

                        return match ($value) {
                            'receivable' => $query->where('payable_type', Invoice::class),
                            'payable' => $query->where('payable_type', SupplierInvoice::class),
                            default => $query,
                        };
                    })
                    ->options([
                        'receivable' => 'Piutang (AR)',
                        'payable' => 'Hutang (AP)',
                    ]),
                Tables\Filters\Filter::make('payment_date')->label('Periode Tanggal')
                    ->form([
                        DatePicker::make('from')->label('Dari'),
                        DatePicker::make('until')->label('Sampai'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['from'] ?? null, fn ($q, $from) => $q->whereDate('payment_date', '>=', $from))
                            ->when($data['until'] ?? null, fn ($q, $until) => $q->whereDate('payment_date', '<=', $until));
                    }),
                Tables\Filters\SelectFilter::make('method')->label('Metode')->options(Payment::METHODS),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()->modalWidth('5xl'),
            ])
            ->defaultSort('payment_date', 'desc');
    }

    /** Nama customer/supplier yang menerima pembayaran. */
    private static function partyName(Payment $record): string
    {
        $payable = $record->payable;

        if ($payable instanceof Invoice) {
            return $payable->customer?->name ?? '—';
        }

        if ($payable instanceof SupplierInvoice) {
            return $payable->supplier?->name ?? '—';
        }

        return '—';
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManagePayments::route('/')];
    }

    /** Tanpa create/edit/hapus — pencatatan lewat dokumen tagihan. */
    public static function canCreate(): bool
    {
        return false;
    }
}
