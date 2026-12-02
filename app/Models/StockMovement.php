<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;

class StockMovement extends Model
{
    use LogsActivity;
    protected $fillable = [
        'item_type', 'item_id', 'roll_id', 'type', 'qty', 'weight_kg',
        'unit_id', 'reference_type', 'reference_id', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return ['qty' => 'decimal:4', 'weight_kg' => 'decimal:4'];
    }

    /** Model material/produk yang direferensikan ledger. */
    public function getActivitylogOptions(): \Spatie\Activitylog\Support\LogOptions
    {
        return \Spatie\Activitylog\Support\LogOptions::defaults()
            ->logFillable()->logOnlyDirty()->useLogName('stok');
    }

    public function itemModel(): ?Model
    {
        return $this->item_type === 'MATERIAL'
            ? Material::find($this->item_id)
            : Product::find($this->item_id);
    }

    public function itemLabel(): string
    {
        return $this->itemModel()?->name ?? '-';
    }

    public function signedQty(): float
    {
        $qty = (float) $this->qty;

        return in_array($this->type, ['OUT', 'PRODUCTION_USE'], true) ? -$qty : $qty;
    }

    public function roll(): BelongsTo
    {
        return $this->belongsTo(MaterialRoll::class, 'roll_id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
