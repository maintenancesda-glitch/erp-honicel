<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class CustomerPurchaseOrder extends Model
{
    protected $fillable = [
        'number', 'customer_id', 'order_date', 'requested_delivery_date', 'status', 'total',
        'stock_status', 'fulfillment_status',
        'sales_name', 'pic_name', 'pic_phone', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'requested_delivery_date' => 'date',
            'total' => 'decimal:2',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(CustomerPurchaseOrderItem::class);
    }

    public function salesOrders(): HasMany
    {
        return $this->hasMany(SalesOrder::class);
    }

    /** Item Sales Order seluruh item PO ini (hasManyThrough lewat items). */
    public function salesOrderItems(): HasManyThrough
    {
        return $this->hasManyThrough(
            SalesOrderItem::class,
            CustomerPurchaseOrderItem::class,
            'customer_purchase_order_id',
            'customer_purchase_order_item_id',
            'id',
            'id',
        );
    }

    public function deliveryOrders(): HasMany
    {
        return $this->hasMany(DeliveryOrder::class);
    }

    public function isClosed(): bool
    {
        return $this->fulfillment_status === 'CLOSED';
    }

    public function stockStatusLabel(): string
    {
        return match ($this->stock_status) {
            'FG' => 'FG — Stok Gudang Mencukupi',
            'PRODUKSI' => 'PRODUKSI — Kekurangan, Antrean Produksi',
            default => 'Belum dihitung',
        };
    }

    public function statusTooltip(): string
    {
        return 'Status 1: '.$this->stockStatusLabel();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Total kuantitas PO dari seluruh item (satuan mengikuti item). */
    public function totalQuantity(): float
    {
        return (float) $this->items->sum('quantity');
    }

    public function deliveredQuantity(): float
    {
        return (float) $this->items->sum('delivered_quantity');
    }

    public function remainingQuantity(): float
    {
        return max(0, $this->totalQuantity() - $this->deliveredQuantity());
    }

    public function deliveryProgress(): float
    {
        $total = $this->totalQuantity();

        return $total > 0 ? min(100, round($this->deliveredQuantity() / $total * 100, 1)) : 0.0;
    }

    /** Total qty yang sudah dihasilkan SPK untuk seluruh item PO ini. */
    public function producedQuantity(): float
    {
        return (float) $this->salesOrderItems()->sum('produced_quantity');
    }

    /** Sisa qty yang belum diproduksi untuk seluruh item PO ini. */
    public function remainingToProduceQty(): float
    {
        return max(0, $this->totalQuantity() - $this->producedQuantity());
    }

    /** Persen produksi PO (0–100), mirip deliveryProgress(). */
    public function productionProgress(): float
    {
        $total = $this->totalQuantity();

        return $total > 0 ? min(100, round($this->producedQuantity() / $total * 100, 1)) : 0.0;
    }

    /**
     * Daftar pengiriman bertahap (Kirim ke-1, ke-2, …) dari Surat Jalan yang
     * sudah terbit, urut tanggal kirim. Tiap tahap memuat qty tahap dan sisa
     * berjalan terhadap total qty PO.
     *
     * @return array<int, array{seq: int, number: string, date: string|null, status: string, qty: float, remaining_after: float}>
     */
    public function shipments(): array
    {
        $purchaseOrderItemIds = CustomerPurchaseOrderItem::query()
            ->where('customer_purchase_order_id', $this->id)
            ->pluck('id');

        if ($purchaseOrderItemIds->isEmpty()) {
            return [];
        }

        $salesOrderItemIds = SalesOrderItem::query()
            ->whereIn('customer_purchase_order_item_id', $purchaseOrderItemIds)
            ->pluck('id');

        if ($salesOrderItemIds->isEmpty()) {
            return [];
        }

        $deliveryOrders = DeliveryOrder::query()
            ->whereIn('status', ['SHIPPED', 'DELIVERED'])
            ->whereIn('id', function ($query) use ($salesOrderItemIds) {
                $query->select('delivery_order_id')
                    ->from('delivery_order_items')
                    ->whereIn('sales_order_item_id', $salesOrderItemIds);
            })
            ->orderBy('delivery_date')
            ->orderBy('id')
            ->get();

        $total = $this->totalQuantity();
        $running = 0.0;
        $rows = [];

        foreach ($deliveryOrders as $deliveryOrder) {
            $qty = (float) $deliveryOrder->items()
                ->whereIn('sales_order_item_id', $salesOrderItemIds)
                ->sum('quantity');

            if ($qty <= 0) {
                continue;
            }

            $running += $qty;
            $rows[] = [
                'seq' => count($rows) + 1,
                'number' => (string) $deliveryOrder->number,
                'date' => $deliveryOrder->delivery_date?->toDateString(),
                'status' => (string) $deliveryOrder->status,
                'qty' => round($qty, 4),
                'remaining_after' => max(0, round($total - $running, 4)),
            ];
        }

        return $rows;
    }

    /**
     * Kalimat status bertahap: posisi kirim + posisi produksi, contoh
     * "Sudah kirim 100, kurang 620 — produksi 300/720 Pcs".
     */
    public function progressSentence(): string
    {
        $total = $this->totalQuantity();
        $delivered = $this->deliveredQuantity();
        $produced = $this->producedQuantity();
        $unit = $this->progressUnit();

        $kirim = $total <= 0
            ? 'Belum ada qty PO'
            : ($delivered >= $total
                ? 'Terkirim penuh '.$this->formatQty($delivered).$unit
                : ($delivered > 0
                    ? 'Sudah kirim '.$this->formatQty($delivered).', kurang '.$this->formatQty(max(0, $total - $delivered)).$unit
                    : 'Belum kirim (sisa '.$this->formatQty($total).$unit.')'));

        $produksi = $total <= 0
            ? ''
            : ' — produksi '.$this->formatQty($produced).'/'.$this->formatQty($total).$unit;

        return $kirim.$produksi;
    }

    /**
     * Tooltip riwayat pengiriman bertahap: "Kirim ke-1: SJ-001 (12/01/2026)
     * — 100, sisa 620 • …". Bila belum ada Surat Jalan, sertakan kalimat
     * status bertahap sebagai pengganti.
     */
    public function shipmentsTooltip(): string
    {
        $shipments = $this->shipments();

        if ($shipments === []) {
            return 'Belum ada Surat Jalan terbit. '.$this->progressSentence();
        }

        return collect($shipments)->map(fn (array $row) => sprintf(
            'Kirim ke-%d: %s (%s) — %s, sisa %s',
            $row['seq'],
            $row['number'],
            $row['date'] ?? '-',
            $this->formatQty($row['qty']),
            $this->formatQty($row['remaining_after']),
        ))->implode(' • ');
    }

    /** Satuan yang dipakai seluruh item bila seragam, selain itu tanpa satuan. */
    private function progressUnit(): string
    {
        $units = $this->items->pluck('unit')->filter()->unique();

        return $units->count() === 1 ? ' '.$units->first() : '';
    }

    private function formatQty(float $qty): string
    {
        return rtrim(rtrim(number_format($qty, 2, ',', '.'), '0'), ',');
    }

    /** Hitung ulang total dari subtotal item; dipanggil otomatis saat item berubah. */
    public function recalculateTotals(): void
    {
        $this->total = round((float) $this->items()->sum('subtotal'), 2);
        $this->saveQuietly();
    }
}
