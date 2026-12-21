<?php

namespace App\Services;

use App\Exceptions\InsufficientStockException;
use App\Exceptions\InvalidStatusException;
use App\Models\CustomerPurchaseOrder;
use App\Models\DeliveryOrder;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Material;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Semua mutasi stok wajib melewati service ini dan dibungkus DB::transaction()
 * agar stock_movements tetap menjadi single source of truth.
 */
class InventoryService
{
    public function __construct(private CustomerPurchaseOrderStatusService $poStatus) {}

    public function record(
        string $itemType,
        int $itemId,
        string $type,
        float $qty,
        ?float $weightKg = null,
        ?int $unitId = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?int $rollId = null,
        ?string $notes = null,
    ): StockMovement {
        return StockMovement::create([
            'item_type' => $itemType,
            'item_id' => $itemId,
            'roll_id' => $rollId,
            'type' => $type,
            'qty' => $qty,
            'weight_kg' => $weightKg,
            'unit_id' => $unitId,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'notes' => $notes,
            'created_by' => auth()->id(),
        ]);
    }

    public function adjustMaterial(Material $material, float $qty, ?float $weightKg = null, ?string $notes = null): StockMovement
    {
        return DB::transaction(fn () => $this->record(
            'MATERIAL', $material->id, 'ADJUSTMENT', $qty, $weightKg ?? $qty,
            $material->unit_id, 'OPNAME', null, null, $notes ?? 'Penyesuaian stok opname'
        ));
    }

    public function adjustProduct(Product $product, float $qty, ?string $notes = null): StockMovement
    {
        return DB::transaction(fn () => $this->record(
            'PRODUCT', $product->id, 'ADJUSTMENT', $qty, null,
            $product->unit_id, 'OPNAME', null, null, $notes ?? 'Penyesuaian stok opname'
        ));
    }

    /**
     * Terima barang: catat IN, buat roll baru, update harga rata-rata & PO.
     */
    public function postGoodsReceipt(GoodsReceipt $receipt): GoodsReceipt
    {
        return DB::transaction(function () use ($receipt) {
            $receipt->refresh();

            if ($receipt->status === 'POSTED') {
                throw new InvalidStatusException('Penerimaan barang ini sudah diposting.');
            }

            $po = $receipt->purchaseOrder;

            if ($po && in_array($po->status, ['CANCELLED', 'CLOSED'], true)) {
                throw new InvalidStatusException(
                    "PO {$po->number} sudah berstatus {$po->status} dan tidak dapat menerima barang lagi."
                );
            }

            $memo = $receipt->supplierDeliveryMemo;
            $memoService = app(SupplierDeliveryMemoService::class);

            if ($memo) {
                if ((int) $memo->purchase_order_id !== (int) $receipt->purchase_order_id) {
                    throw new RuntimeException(
                        "Memo {$memo->number} bukan milik PO yang dipilih pada penerimaan ini."
                    );
                }

                $memoService->assertReceivable($memo);
            }

            foreach ($receipt->items as $item) {
                /** @var GoodsReceiptItem $item */
                $material = $item->material;
                $quantity = (float) $item->quantity;
                $reject = (float) ($item->qty_reject ?? 0);

                if ($quantity <= 0) {
                    throw new RuntimeException('Qty diterima (baik) harus lebih dari 0 pada setiap baris.');
                }

                if ($reject < 0) {
                    throw new RuntimeException('Qty rusak/reject tidak boleh negatif.');
                }

                $poItem = $item->purchase_order_item_id ? $item->purchaseOrderItem : null;

                if ($poItem) {
                    $remaining = max(0, (float) $poItem->quantity - (float) $poItem->received_quantity);

                    if ($quantity > $remaining + 0.0001
                        && ($item->discrepancy_type !== 'OVER' || blank($item->discrepancy_reason))) {
                        throw new RuntimeException(
                            "Qty diterima {$quantity} melebihi sisa PO item ini ({$remaining}). "
                            .'Pilih jenis selisih "Lebih kirim" dan isi alasannya.'
                        );
                    }

                    if ((int) $item->material_id !== (int) $poItem->material_id
                        && ($item->discrepancy_type !== 'SUBSTITUTE' || blank($item->discrepancy_reason))) {
                        throw new RuntimeException(
                            'Material yang diterima berbeda dari material PO. '
                            .'Pilih jenis selisih "Material substitusi" dan isi alasannya.'
                        );
                    }
                }

                if ($item->supplier_delivery_memo_item_id) {
                    $memoItem = $item->supplierDeliveryMemoItem;

                    if (! $memoItem || (int) $memoItem->supplier_delivery_memo_id !== (int) $receipt->supplier_delivery_memo_id) {
                        throw new RuntimeException(
                            'Baris item penerimaan tidak sesuai dengan Memo Pengiriman yang dipilih.'
                        );
                    }

                    $memoService->assertItemReceivable($memoItem, $quantity, $item->discrepancy_type);
                }

                $weight = (float) $item->weight_kg ?: $quantity;

                $roll = null;
                if ($material->category === 'PAPER_ROLL' && $item->roll_code) {
                    $roll = $material->rolls()->create([
                        'roll_code' => $item->roll_code,
                        'initial_weight_kg' => $weight,
                        'current_weight_kg' => $weight,
                        'width_mm' => $material->roll_width_mm,
                        'status' => 'AVAILABLE',
                    ]);
                }

                // Yang masuk stok hanya qty baik; qty reject tetap tercatat di dokumen.
                $this->record(
                    'MATERIAL', $material->id, 'IN', $quantity, $weight,
                    $material->unit_id, 'GR', $receipt->id, $roll?->id,
                    'Penerimaan '.$receipt->number
                );

                // Update harga rata-rata tertimbang sederhana.
                $oldStock = max(0, $material->stockWeightKg());
                $oldValue = $oldStock * (float) $material->avg_price;
                $newValue = $quantity * (float) $item->unit_price;
                $newStock = $oldStock + $quantity;
                $material->update([
                    'last_purchase_price' => $item->unit_price,
                    'avg_price' => $newStock > 0 ? ($oldValue + $newValue) / $newStock : $item->unit_price,
                ]);

                if ($poItem) {
                    $poItem->increment('received_quantity', $quantity);
                }
            }

            $receipt->update(['status' => 'POSTED']);

            if ($memo) {
                $memoService->syncStatus($memo);
            }

            $this->syncPurchaseOrderStatus($receipt);

            return $receipt->refresh();
        });
    }

    /**
     * Surat Jalan: potong stok produk & akumulasi qty terkirim di Sales Order.
     */
    public function postDeliveryOrder(DeliveryOrder $deliveryOrder): DeliveryOrder
    {
        return DB::transaction(function () use ($deliveryOrder) {
            $deliveryOrder->refresh();

            if ($deliveryOrder->status !== 'DRAFT') {
                throw new RuntimeException('Surat jalan ini sudah diposting.');
            }

            $touchedPurchaseOrderIds = [];

            foreach ($deliveryOrder->items as $item) {
                $quantity = (float) $item->quantity;
                $soItem = $item->sales_order_item_id ? $item->salesOrderItem : null;
                $poItem = $soItem?->customerPurchaseOrderItem;

                // Item tanpa produk (alur Quotation tidak menempelkan produk
                // master): pasangkan produk wakil dari spesifikasi/kategori item
                // SO supaya mutasi stok OUT tetap tercatat.
                if (! $item->product_id && $soItem) {
                    $resolved = $this->poStatus->resolveProductFor($soItem);

                    if ($resolved) {
                        $item->update(['product_id' => $resolved->id]);
                    }
                }

                if ($quantity <= 0) {
                    throw new RuntimeException('Qty kirim pada Surat Jalan harus lebih dari 0.');
                }

                // Stok dicatat dalam satuan produk, sedangkan qty Surat Jalan memakai
                // satuan item PO. Konversi dulu supaya validasi & ledger tidak salah satuan.
                $stockQuantity = $quantity;
                $spec = $poItem?->toArray() ?? $soItem?->toArray();

                if ($item->product_id && $spec) {
                    $converted = $this->poStatus->convertToProductUnit(
                        $item->product, $quantity, $spec
                    );

                    if ($converted === null) {
                        $source = $poItem
                            ? "Satuan item PO {$poItem->customerPurchaseOrder?->number} ({$poItem->unit})"
                            : 'Satuan item Sales Order ('.($spec['unit'] ?? '—').')';

                        throw new RuntimeException(
                            "{$source} tidak dapat dikonversi ke satuan produk {$item->product->name} "
                            ."({$item->product->unit?->code}). Perbaiki satuan pada item tersebut atau master produk."
                        );
                    }

                    $stockQuantity = $converted;
                }

                if ($poItem) {
                    if ($quantity > $poItem->remainingQty() + 0.0001) {
                        throw new InsufficientStockException(
                            "Qty kirim {$quantity} melebihi sisa order PO {$poItem->customerPurchaseOrder?->number} "
                            ."({$poItem->remainingQty()})."
                        );
                    }

                    $available = $item->product_id
                        ? $this->poStatus->availableProductStock($item->product)
                        : $this->poStatus->availableStockForItem($poItem);

                    if ($stockQuantity > $available + 0.0001) {
                        throw new InsufficientStockException(
                            "Stok FG tidak cukup untuk PO {$poItem->customerPurchaseOrder?->number}: "
                            ."tersedia {$available}, diminta {$stockQuantity}."
                        );
                    }
                }

                if ($item->product_id) {
                    $this->record(
                        'PRODUCT', $item->product_id, 'OUT', $stockQuantity, (float) $item->weight_kg,
                        null, 'DO', $deliveryOrder->id, null, 'Pengiriman '.$deliveryOrder->number
                    );
                }

                if ($soItem) {
                    $soItem->increment('delivered_quantity', $quantity);
                }

                if ($poItem) {
                    $touchedPurchaseOrderIds[$poItem->customer_purchase_order_id] = true;
                }
            }

            $deliveryOrder->update(['status' => 'SHIPPED']);
            $this->syncSalesOrderStatus($deliveryOrder);

            foreach (array_keys($touchedPurchaseOrderIds) as $purchaseOrderId) {
                $this->poStatus->sync(CustomerPurchaseOrder::findOrFail($purchaseOrderId));
            }

            return $deliveryOrder->refresh();
        });
    }

    /**
     * Tutup sisa PO yang tidak akan dikirim supplier.
     */
    public function closePurchaseOrder(PurchaseOrder $po, ?string $reason = null): PurchaseOrder
    {
        return DB::transaction(function () use ($po, $reason) {
            $po->refresh();

            if (in_array($po->status, ['RECEIVED', 'CANCELLED'], true)) {
                throw new InvalidStatusException("PO {$po->number} berstatus {$po->status} dan tidak dapat ditutup.");
            }

            if ($po->status === 'CLOSED') {
                return $po;
            }

            $notes = trim((string) $po->notes);
            if (filled($reason)) {
                $notes = ltrim($notes."\n\nDitutup: ".$reason);
            }

            $po->update(['status' => 'CLOSED', 'notes' => $notes ?: null]);

            return $po->refresh();
        });
    }

    private function syncPurchaseOrderStatus(GoodsReceipt $receipt): void
    {
        $po = $receipt->purchaseOrder;
        if (! $po) {
            return;
        }

        if (in_array($po->status, ['CANCELLED', 'CLOSED'], true)) {
            return;
        }

        $allReceived = $po->items->every(
            fn ($item) => (float) $item->received_quantity >= (float) $item->quantity
        );

        $po->update(['status' => $allReceived ? 'RECEIVED' : 'PARTIALLY_RECEIVED']);
    }

    private function syncSalesOrderStatus(DeliveryOrder $deliveryOrder): void
    {
        $so = $deliveryOrder->salesOrder;
        if (! $so) {
            return;
        }

        $allDelivered = $so->items->every(
            fn ($item) => (float) $item->delivered_quantity >= (float) $item->quantity
        );

        $so->update(['status' => $allDelivered ? 'COMPLETED' : 'SHIPPED']);
    }
}
