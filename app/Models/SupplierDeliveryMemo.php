<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplierDeliveryMemo extends Model
{
    protected $fillable = [
        'number', 'purchase_order_id', 'supplier_id', 'memo_date', 'requested_delivery_date',
        'delivery_address', 'pic_name', 'pic_phone', 'vehicle_info', 'status', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'memo_date' => 'date',
            'requested_delivery_date' => 'date',
        ];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(SupplierDeliveryMemoItem::class);
    }

    public function goodsReceipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isDraft(): bool
    {
        return $this->status === 'DRAFT';
    }

    public function isEditable(): bool
    {
        return $this->status === 'DRAFT';
    }

    public function requestedQuantity(): float
    {
        return (float) $this->items->sum(fn (SupplierDeliveryMemoItem $item) => (float) $item->quantity);
    }

    public function receivedQuantity(): float
    {
        return (float) $this->items->sum(fn (SupplierDeliveryMemoItem $item) => $item->receivedQuantity());
    }

    public function rejectedQuantity(): float
    {
        return (float) $this->items->sum(fn (SupplierDeliveryMemoItem $item) => $item->rejectedQuantity());
    }

    public function remainingQuantity(): float
    {
        return (float) $this->items->sum(fn (SupplierDeliveryMemoItem $item) => $item->remainingQuantity());
    }

    /** Progres realisasi 0-100 (dibatasi 100 walau supplier mengirim lebih). */
    public function progressPercent(): float
    {
        $requested = $this->requestedQuantity();

        if ($requested <= 0) {
            return 0.0;
        }

        return min(100, round($this->receivedQuantity() / $requested * 100, 2));
    }

    public function isFullyReceived(): bool
    {
        return $this->items->isNotEmpty() && $this->remainingQuantity() <= 0.0001;
    }
}
