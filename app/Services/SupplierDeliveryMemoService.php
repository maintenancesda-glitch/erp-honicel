<?php

namespace App\Services;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\SupplierDeliveryMemo;
use App\Models\SupplierDeliveryMemoItem;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Aturan bisnis Memo Pengiriman Barang (khusus material PAPER_ROLL).
 * Memo tidak menggerakkan stok; realisasi dihitung dari penerimaan barang POSTED.
 */
class SupplierDeliveryMemoService
{
    public const ACTIVE_STATUSES = ['DRAFT', 'SENT'];

    public const RECEIVABLE_STATUSES = ['SENT'];

    /** Status PO yang sudah di-ACC manajer dan boleh dimintakan memo pengiriman. */
    public const MEMO_ELIGIBLE_STATUSES = ['ORDERED', 'PARTIALLY_RECEIVED'];

    /** @return array<int, string> */
    public function eligiblePurchaseOrders(): array
    {
        return PurchaseOrder::query()
            ->whereIn('status', self::MEMO_ELIGIBLE_STATUSES)
            ->whereHas('items.material', fn ($query) => $query->where('category', 'PAPER_ROLL'))
            ->with('supplier')
            ->orderByDesc('order_date')
            ->orderByDesc('id')
            ->get()
            ->mapWithKeys(fn (PurchaseOrder $po) => [$po->id => $po->number.' — '.$po->supplier?->name])
            ->all();
    }

    /** Memo yang masih bisa dipakai sebagai dasar penerimaan barang. */
    public function receivableMemos(?int $purchaseOrderId): array
    {
        if (! $purchaseOrderId) {
            return [];
        }

        return SupplierDeliveryMemo::query()
            ->where('purchase_order_id', $purchaseOrderId)
            ->whereIn('status', self::RECEIVABLE_STATUSES)
            ->orderBy('memo_date')
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (SupplierDeliveryMemo $memo) => [
                $memo->id => $memo->number
                    .' — diminta '.($memo->requested_delivery_date?->format('d/m/Y') ?? 'secepatnya'),
            ])
            ->all();
    }

    /**
     * Baris item PO kategori paper roll yang masih punya sisa, siap diisikan ke memo.
     *
     * @return array<int, array<string, mixed>>
     */
    public function paperRollItemRows(PurchaseOrder $purchaseOrder, ?int $ignoreMemoId = null): array
    {
        return $purchaseOrder->items()
            ->with('material')
            ->orderBy('id')
            ->get()
            ->filter(fn (PurchaseOrderItem $item) => $item->material?->category === 'PAPER_ROLL')
            ->map(function (PurchaseOrderItem $item) use ($ignoreMemoId) {
                $available = $this->availableQuantityForMemoItem($item, $ignoreMemoId);

                return [
                    'purchase_order_item_id' => $item->id,
                    'material_id' => $item->material_id,
                    'quantity' => $available,
                    'notes' => null,
                    'available_qty' => $available,
                ];
            })
            ->filter(fn (array $row) => $row['quantity'] > 0)
            ->values()
            ->all();
    }

    /**
     * Sisa yang boleh diminta pada memo baru: sisa PO dikurangi outstanding memo aktif lain.
     */
    public function availableQuantityForMemoItem(PurchaseOrderItem $item, ?int $ignoreMemoId = null): float
    {
        $outstanding = SupplierDeliveryMemoItem::query()
            ->where('purchase_order_item_id', $item->id)
            ->whereHas('memo', function ($query) use ($ignoreMemoId) {
                $query->whereIn('status', self::ACTIVE_STATUSES)
                    ->when($ignoreMemoId, fn ($memoQuery) => $memoQuery->whereKeyNot($ignoreMemoId));
            })
            ->get()
            ->sum(fn (SupplierDeliveryMemoItem $memoItem) => max(0, (float) $memoItem->quantity - $memoItem->receivedQuantity()));

        return max(0, $item->remainingQuantity() - $outstanding);
    }

    public function create(array $data): SupplierDeliveryMemo
    {
        return DB::transaction(function () use ($data) {
            $purchaseOrder = PurchaseOrder::query()->findOrFail($data['purchase_order_id']);
            $this->assertPurchaseOrderEligible($purchaseOrder);

            $items = $this->normalizeItems($data['items'] ?? []);
            $this->validateItems($purchaseOrder, $items);

            $memo = SupplierDeliveryMemo::create([
                'number' => filled($data['number'] ?? null)
                    ? $data['number']
                    : app(DocumentNumberService::class)->generate('MDP'),
                'purchase_order_id' => $purchaseOrder->id,
                'supplier_id' => $purchaseOrder->supplier_id,
                'memo_date' => $data['memo_date'] ?? now()->toDateString(),
                'requested_delivery_date' => $data['requested_delivery_date'] ?? null,
                'delivery_address' => $data['delivery_address'] ?? null,
                'pic_name' => $data['pic_name'] ?? null,
                'pic_phone' => $data['pic_phone'] ?? null,
                'vehicle_info' => $data['vehicle_info'] ?? null,
                'status' => 'DRAFT',
                'notes' => $data['notes'] ?? null,
                'created_by' => auth()->id(),
            ]);

            $this->replaceItems($memo, $items);

            return $memo->refresh();
        });
    }

    public function update(SupplierDeliveryMemo $memo, array $data): SupplierDeliveryMemo
    {
        return DB::transaction(function () use ($memo, $data) {
            $memo->refresh();

            if (! $memo->isEditable()) {
                throw new RuntimeException("Memo {$memo->number} berstatus {$memo->status} dan tidak dapat diubah.");
            }

            $purchaseOrder = $memo->purchaseOrder()->firstOrFail();
            $items = $this->normalizeItems($data['items'] ?? []);
            $this->validateItems($purchaseOrder, $items, $memo->id);

            $memo->update([
                'number' => filled($data['number'] ?? null) ? $data['number'] : $memo->number,
                'purchase_order_id' => $purchaseOrder->id,
                'supplier_id' => $purchaseOrder->supplier_id,
                'memo_date' => $data['memo_date'] ?? $memo->memo_date,
                'requested_delivery_date' => $data['requested_delivery_date'] ?? null,
                'delivery_address' => $data['delivery_address'] ?? null,
                'pic_name' => $data['pic_name'] ?? null,
                'pic_phone' => $data['pic_phone'] ?? null,
                'vehicle_info' => $data['vehicle_info'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            $memo->items()->delete();
            $this->replaceItems($memo, $items);

            return $memo->refresh();
        });
    }

    public function markSent(SupplierDeliveryMemo $memo): SupplierDeliveryMemo
    {
        return DB::transaction(function () use ($memo) {
            $memo->refresh();

            if (! $memo->isDraft()) {
                throw new RuntimeException("Memo {$memo->number} sudah berstatus {$memo->status}.");
            }

            if ($memo->items()->count() === 0) {
                throw new RuntimeException('Memo harus memiliki minimal satu item sebelum dikirim.');
            }

            $memo->update(['status' => 'SENT']);

            return $memo->refresh();
        });
    }

    public function close(SupplierDeliveryMemo $memo, ?string $reason = null): SupplierDeliveryMemo
    {
        return DB::transaction(function () use ($memo, $reason) {
            $memo->refresh();

            if (! in_array($memo->status, ['SENT', 'RECEIVED'], true)) {
                throw new RuntimeException("Memo {$memo->number} berstatus {$memo->status} dan tidak dapat ditutup.");
            }

            if ($memo->goodsReceipts()->where('status', 'DRAFT')->exists()) {
                throw new RuntimeException('Masih ada Penerimaan Barang draft yang memakai memo ini. Posting atau hapus dulu.');
            }

            $memo->update(['status' => 'CLOSED', 'notes' => $this->appendNote($memo->notes, 'Ditutup', $reason)]);

            return $memo->refresh();
        });
    }

    public function cancel(SupplierDeliveryMemo $memo, ?string $reason = null): SupplierDeliveryMemo
    {
        return DB::transaction(function () use ($memo, $reason) {
            $memo->refresh();

            if (! in_array($memo->status, ['DRAFT', 'SENT'], true)) {
                throw new RuntimeException("Memo {$memo->number} berstatus {$memo->status} dan tidak dapat dibatalkan.");
            }

            if ($memo->goodsReceipts()->where('status', 'POSTED')->exists()) {
                throw new RuntimeException('Memo sudah dipakai pada penerimaan barang yang diposting, tidak dapat dibatalkan.');
            }

            $memo->update(['status' => 'CANCELLED', 'notes' => $this->appendNote($memo->notes, 'Dibatalkan', $reason)]);

            return $memo->refresh();
        });
    }

    public function guardDelete(SupplierDeliveryMemo $memo): void
    {
        $memo->refresh();

        if (! $memo->isDraft()) {
            throw new RuntimeException("Memo {$memo->number} berstatus {$memo->status}; hanya memo draft yang boleh dihapus.");
        }

        if ($memo->goodsReceipts()->exists()) {
            throw new RuntimeException('Memo sudah dipakai pada penerimaan barang dan tidak boleh dihapus.');
        }
    }

    /** SENT -> RECEIVED otomatis saat seluruh qty memo sudah diterima (qty baik). */
    public function syncStatus(SupplierDeliveryMemo $memo): SupplierDeliveryMemo
    {
        $memo->refresh()->load('items');

        if ($memo->status === 'SENT' && $memo->isFullyReceived()) {
            $memo->update(['status' => 'RECEIVED']);
        }

        return $memo->refresh();
    }

    public function assertReceivable(SupplierDeliveryMemo $memo): void
    {
        if (! in_array($memo->status, self::RECEIVABLE_STATUSES, true)) {
            throw new RuntimeException(
                "Memo {$memo->number} berstatus {$memo->status}. Hanya memo yang sudah dikirim (SENT) yang dapat menerima barang."
            );
        }
    }

    public function assertItemReceivable(SupplierDeliveryMemoItem $memoItem, float $quantity, ?string $discrepancyType): void
    {
        $remaining = $memoItem->remainingQuantity();

        if ($quantity > $remaining + 0.0001 && $discrepancyType !== 'OVER') {
            throw new RuntimeException(
                "Qty diterima {$quantity} melebihi sisa memo ({$remaining}). "
                .'Pilih jenis selisih "Lebih kirim" dan isi alasannya.'
            );
        }
    }

    public function assertPurchaseOrderEligible(PurchaseOrder $purchaseOrder): void
    {
        if (! in_array($purchaseOrder->status, self::MEMO_ELIGIBLE_STATUSES, true)) {
            throw new RuntimeException(
                "PO {$purchaseOrder->number} berstatus {$purchaseOrder->status}. Memo hanya untuk PO berstatus Dipesan atau Diterima Sebagian; ubah status PO menjadi Dipesan terlebih dahulu."
            );
        }

        $hasPaperRoll = $purchaseOrder->items()
            ->whereHas('material', fn ($query) => $query->where('category', 'PAPER_ROLL'))
            ->exists();

        if (! $hasPaperRoll) {
            throw new RuntimeException("PO {$purchaseOrder->number} tidak memiliki material paper roll.");
        }
    }

    private function normalizeItems(array $items): array
    {
        return collect($items)
            ->map(fn ($row) => [
                'purchase_order_item_id' => (int) ($row['purchase_order_item_id'] ?? 0),
                'quantity' => (float) ($row['quantity'] ?? 0),
                'notes' => $row['notes'] ?? null,
            ])
            ->values()
            ->all();
    }

    private function validateItems(PurchaseOrder $purchaseOrder, array $items, ?int $ignoreMemoId = null): void
    {
        if ($items === []) {
            throw new RuntimeException('Memo harus memiliki minimal satu item paper roll.');
        }

        $purchaseOrder->loadMissing('items.material');

        foreach ($items as $row) {
            $item = $purchaseOrder->items->firstWhere('id', (int) $row['purchase_order_item_id']);

            if (! $item) {
                throw new RuntimeException("Item memo tidak berasal dari PO {$purchaseOrder->number}.");
            }

            if ($item->material?->category !== 'PAPER_ROLL') {
                throw new RuntimeException('Memo pengiriman hanya untuk material kategori paper roll.');
            }

            if ($row['quantity'] <= 0) {
                throw new RuntimeException("Qty memo untuk {$item->material?->name} harus lebih dari 0.");
            }

            $available = $this->availableQuantityForMemoItem($item, $ignoreMemoId);

            if ($row['quantity'] > $available + 0.0001) {
                throw new RuntimeException(
                    "Qty memo untuk {$item->material?->name} ({$row['quantity']}) melebihi sisa yang bisa diminta ({$available})."
                );
            }
        }
    }

    private function replaceItems(SupplierDeliveryMemo $memo, array $items): void
    {
        foreach ($items as $row) {
            $purchaseOrderItem = PurchaseOrderItem::query()->find($row['purchase_order_item_id']);

            $memo->items()->create([
                'purchase_order_item_id' => $purchaseOrderItem?->id,
                'material_id' => $purchaseOrderItem?->material_id,
                'quantity' => $row['quantity'],
                'notes' => $row['notes'],
            ]);
        }
    }

    private function appendNote(?string $notes, string $label, ?string $reason): ?string
    {
        $entry = $label.': '.(filled($reason) ? $reason : '-');

        return ltrim(trim((string) $notes)."\n\n".$entry);
    }
}
