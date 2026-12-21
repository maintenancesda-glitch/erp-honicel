<?php

namespace App\Filament\Concerns;

use App\Models\Payment;
use App\Services\PaymentService;
use Filament\Forms;
use Filament\Forms\Components\View;
use Filament\Notifications\Notification;
use Filament\Tables;
use Illuminate\Database\Eloquent\Model;

/**
 * Aksi "Catat Pembayaran" + "Riwayat Pembayaran" + kolom Sisa Tagihan
 * untuk resource tagihan Piutang (Invoice) dan Hutang (SupplierInvoice).
 */
trait RecordsPayments
{
    /** Kolom sisa tagihan — total dikurangi pembayaran yang tercatat. */
    protected static function remainingColumn(string $label = 'Sisa Tagihan'): Tables\Columns\TextColumn
    {
        return Tables\Columns\TextColumn::make('remaining')
            ->label($label)
            ->state(fn (Model $record): string => number_format(
                app(PaymentService::class)->remaining($record), 2, ',', '.'
            ))
            ->alignEnd()
            ->weight('semibold');
    }

    /** Aksi mencatat satu pembayaran (modal) — hanya untuk tagihan belum lunas. */
    protected static function recordPaymentAction(string $label = 'Catat Pembayaran'): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('recordPayment')
            ->label($label)
            ->icon('heroicon-o-banknotes')
            ->color('success')
            ->visible(fn (Model $record): bool => $record->status !== 'PAID')
            ->form([
                Forms\Components\TextInput::make('amount')
                    ->label('Jumlah Bayar (Rp)')
                    ->numeric()
                    ->prefix('Rp')
                    ->required()
                    ->minValue(0.01)
                    ->helperText(fn (Model $record): string => sprintf(
                        'Sisa tagihan: Rp %s',
                        number_format(app(PaymentService::class)->remaining($record), 2, ',', '.')
                    )),
                Forms\Components\DatePicker::make('payment_date')
                    ->label('Tanggal Bayar')
                    ->default(now())
                    ->required(),
                Forms\Components\Select::make('method')
                    ->label('Metode')
                    ->options(Payment::METHODS)
                    ->default('TRANSFER')
                    ->required(),
                Forms\Components\TextInput::make('reference_number')
                    ->label('No. Bukti / Referensi')
                    ->placeholder('No. transfer, giro, dst.'),
                Forms\Components\Textarea::make('notes')->label('Catatan')->rows(2),
            ])
            ->modalWidth('lg')
            ->action(function (Model $record, array $data): void {
                try {
                    $payment = app(PaymentService::class)->record($record, $data, auth()->id());

                    Notification::make()
                        ->title('Pembayaran tercatat')
                        ->body(sprintf(
                            '%s — Rp %s (sisa: Rp %s)',
                            $payment->payment_number,
                            number_format((float) $payment->amount, 2, ',', '.'),
                            number_format(app(PaymentService::class)->remaining($record->refresh()), 2, ',', '.')
                        ))
                        ->success()
                        ->send();
                } catch (\Throwable $e) {
                    Notification::make()
                        ->title('Gagal mencatat pembayaran')
                        ->body($e->getMessage())
                        ->danger()
                        ->send();
                }
            });
    }

    /** Modal daftar riwayat pembayaran satu tagihan. */
    protected static function paymentsHistoryAction(string $title = 'Riwayat Pembayaran'): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('paymentsHistory')
            ->label('Riwayat Bayar')
            ->icon('heroicon-o-clock')
            ->color('gray')
            ->modalHeading($title)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup')
            ->modalContent(fn (Model $record): View => view(
                'filament.partials.payments-history',
                [
                    'payments' => $record->payments()->with('creator')->orderByDesc('payment_date')->orderByDesc('id')->get(),
                    'paid' => app(PaymentService::class)->paidAmount($record),
                    'remaining' => app(PaymentService::class)->remaining($record),
                ]
            ));
    }
}
