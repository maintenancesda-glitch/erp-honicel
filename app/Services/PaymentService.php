<?php

namespace App\Services;

use App\Exceptions\DomainValidationException;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SupplierInvoice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pencatatan pelunasan tagihan Piutang (Invoice) dan Hutang
 * (SupplierInvoice). Semua mutasi status dokumen dilakukan di sini
 * lewat DB::transaction agar `status` tidak pernah diisi manual.
 */
class PaymentService
{
    /**
     * Catat satu pembayaran dan sinkronkan status dokumen induk.
     *
     * @param  array{payment_date: string, amount: float|int|string, method: string, reference_number?: ?string, notes?: ?string}  $data
     */
    public function record(Model $payable, array $data, ?int $userId = null): Payment
    {
        $this->assertPayable($payable);

        return DB::transaction(function () use ($payable, $data, $userId) {
            $amount = round((float) ($data['amount'] ?? 0), 2);

            if ($amount <= 0) {
                throw new DomainValidationException('Jumlah pembayaran harus lebih dari nol.');
            }

            $remaining = $this->remaining($payable);

            if ($amount > $remaining + 0.009) {
                throw new DomainValidationException(
                    sprintf(
                        'Jumlah pembayaran melebihi sisa tagihan (sisa: %s).',
                        number_format($remaining, 2, ',', '.')
                    )
                );
            }

            $payment = Payment::create([
                'payment_number' => app(DocumentNumberService::class)->generate('PAY'),
                'payable_type' => $payable->getMorphClass(),
                'payable_id' => $payable->getKey(),
                'payment_date' => $data['payment_date'],
                'amount' => $amount,
                'method' => $data['method'],
                'reference_number' => $data['reference_number'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $userId,
            ]);

            $this->syncStatus($payable);

            return $payment;
        });
    }

    /** Total yang sudah dibayar untuk satu tagihan. */
    public function paidAmount(Model $payable): float
    {
        $this->assertPayable($payable);

        return (float) $payable->payments()->sum('amount');
    }

    /** Sisa tagihan yang belum dibayar. */
    public function remaining(Model $payable): float
    {
        $this->assertPayable($payable);

        return max(0, (float) $payable->total - $this->paidAmount($payable));
    }

    /** Status bayar hasil hitung ulang: UNPAID / PARTIALLY_PAID / PAID. */
    public function computedStatus(Model $payable): string
    {
        $paid = $this->paidAmount($payable);

        if ($paid <= 0) {
            return 'UNPAID';
        }

        return $paid + 0.009 >= (float) $payable->total ? 'PAID' : 'PARTIALLY_PAID';
    }

    /** Sinkronkan kolom status dokumen induk sesuai total pembayaran. */
    public function syncStatus(Model $payable): string
    {
        $this->assertPayable($payable);

        $computed = $this->computedStatus($payable);

        // OVERDUE hanya dilepas ketika tagihan sudah lunas.
        if ($payable->status === 'OVERDUE' && $computed !== 'PAID') {
            return $payable->status;
        }

        if ($payable->status !== $computed) {
            $payable->status = $computed;
            $payable->save();
        }

        return $computed;
    }

    /**
     * Tagihan piutang yang belum lunas — dasar laporan aging.
     *
     * @return Collection<int, Invoice>
     */
    public function unpaidInvoices(): Collection
    {
        return Invoice::query()
            ->with(['customer', 'payments'])
            ->whereIn('status', ['UNPAID', 'PARTIALLY_PAID', 'OVERDUE'])
            ->orderBy('due_date')
            ->get();
    }

    /**
     * Tagihan hutang yang belum lunas — dasar laporan aging.
     *
     * @return Collection<int, SupplierInvoice>
     */
    public function unpaidSupplierInvoices(): Collection
    {
        return SupplierInvoice::query()
            ->with(['supplier', 'payments'])
            ->whereIn('status', ['UNPAID', 'PARTIALLY_PAID', 'OVERDUE'])
            ->orderBy('due_date')
            ->get();
    }

    /** Hanya tipe tagihan yang didukung (Invoice / SupplierInvoice). */
    private function assertPayable(Model $payable): void
    {
        if (! $payable instanceof Invoice && ! $payable instanceof SupplierInvoice) {
            throw new DomainValidationException('Tipe dokumen tagihan tidak dikenal.');
        }
    }
}
