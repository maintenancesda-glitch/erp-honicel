<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Pembayaran pelunasan tagihan — dipakai bersama untuk Piutang (Invoice)
 * dan Hutang (SupplierInvoice) lewat relasi morph `payable`.
 */
class Payment extends Model
{
    public const METHODS = [
        'TRANSFER' => 'Transfer',
        'CASH' => 'Tunai',
        'GIRO' => 'Giro',
        'QRIS' => 'QRIS',
    ];

    protected $fillable = [
        'payment_number', 'payable_type', 'payable_id', 'payment_date', 'amount',
        'method', 'reference_number', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'payment_date' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
