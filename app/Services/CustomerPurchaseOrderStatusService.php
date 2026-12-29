<?php

namespace App\Services;

use App\Models\CustomerPurchaseOrder;
use App\Models\CustomerPurchaseOrderItem;
use App\Models\DeliveryOrderItem;
use App\Models\Product;
use App\Models\SalesOrderItem;
use App\Models\StockMovement;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya tempat rumus Status 1 (alokasi stok) dan Status 2 (eksekusi kirim).
 *
 * Status 1: FG      -> stok barang jadi mencukupi sisa order
 *           PRODUKSI -> stok kurang, kekurangan masuk antrean PPIC
 * Status 2: OPEN    -> qty terkirim < qty order
 *           CLOSED  -> qty terkirim >= qty order
 *
 * Catatan: stok FG belum direservasi per PO. Bila beberapa PO OPEN berebut stok
 * yang sama, status dihitung ulang setiap kali stok berubah (lihat observer).
 */
class CustomerPurchaseOrderStatusService
{
    /** Hitung ulang status seluruh item lalu agregasi ke header PO. */
    public function sync(CustomerPurchaseOrder $purchaseOrder): CustomerPurchaseOrder
    {
        return DB::transaction(function () use ($purchaseOrder) {
            $purchaseOrder->refresh()->load('items');

            $allClosed = $purchaseOrder->items->isNotEmpty();
            $hasShortage = false;
            $hasStockAllocation = false;

            foreach ($purchaseOrder->items as $item) {
                $this->syncItem($item);

                if ($item->fulfillment_status === 'OPEN') {
                    $allClosed = false;
                }

                if ($item->fulfillment_status === 'OPEN') {
                    $hasStockAllocation = true;
                    if ($item->stock_status === 'PRODUKSI') {
                        $hasShortage = true;
                    }
                }
            }

            $stockStatus = $allClosed
                ? ($purchaseOrder->stock_status ?: 'FG') // pertahankan nilai historis saat CLOSED
                : ($hasStockAllocation && $hasShortage ? 'PRODUKSI' : 'FG');

            $purchaseOrder->forceFill([
                'fulfillment_status' => $allClosed ? 'CLOSED' : 'OPEN',
                'stock_status' => $stockStatus,
            ])->saveQuietly();

            $this->syncAutoStatus($purchaseOrder);

            return $purchaseOrder->refresh();
        });
    }

    /**
     * Status operasional PO dihitung otomatis dari tiga tahap:
     * kirim (Surat Jalan) -> produksi (SPK) -> material (kebutuhan stok).
     * Mengikuti semantik evaluatePoAutoStatus() pada prototipe legacy.
     *
     * Pengecualian manual: HOLD dan CANCELLED tidak pernah ditimpa.
     *
     * @return array{status: string, reason: string}
     */
    public function evaluateAutoStatus(CustomerPurchaseOrder $purchaseOrder): array
    {
        $purchaseOrder->loadMissing('items');

        $total = $purchaseOrder->totalQuantity();
        $delivered = $purchaseOrder->deliveredQuantity();
        $produced = $purchaseOrder->producedQuantity();
        $unit = $this->unitSuffix($purchaseOrder);
        $remainingShip = max(0, $total - $delivered);

        if ($total <= 0) {
            return ['status' => 'PENDING', 'reason' => 'PO belum memiliki item.'];
        }

        if ($delivered >= $total) {
            return [
                'status' => 'SHIPPED',
                'reason' => 'Terkirim penuh '.$this->formatQty($delivered).$unit.'.',
            ];
        }

        if ($produced >= $total) {
            return [
                'status' => 'READY',
                'reason' => 'Produksi selesai ('.$this->formatQty($produced).'/'.$this->formatQty($total).$unit
                    .') — siap kirim, kurang '.$this->formatQty($remainingShip).$unit.'.',
            ];
        }

        if ($produced > 0) {
            return [
                'status' => 'ON_PROGRESS',
                'reason' => 'Sedang diproduksi ('.$this->formatQty($produced).'/'.$this->formatQty($total).$unit
                    .') — sudah kirim '.$this->formatQty($delivered).', kurang '.$this->formatQty($remainingShip).$unit.'.',
            ];
        }

        // Belum ada hasil produksi: PO yang sudah masuk Sales Order dianggap
        // sedang dikerjakan (antrean SPK), bukan lagi sekadar rencana.
        if ($purchaseOrder->salesOrders()->exists()) {
            return [
                'status' => 'ON_PROGRESS',
                'reason' => 'Sudah masuk Sales Order — menunggu produksi (kirim '
                    .$this->formatQty($delivered).'/'.$this->formatQty($total).$unit.').',
            ];
        }

        $shortage = (float) $purchaseOrder->items->sum('shortage_qty');

        if ($shortage > 0) {
            return [
                'status' => 'NO_MATERIAL',
                'reason' => 'Belum diproduksi — kurang '.$this->formatQty($shortage).$unit.' (antrean produksi).',
            ];
        }

        return [
            'status' => 'READY',
            'reason' => 'Belum diproduksi — material siap, tinggal kirim '.$this->formatQty($remainingShip).$unit.'.',
        ];
    }

    /**
     * Tulis hasil evaluateAutoStatus() ke kolom status PO.
     * Status HOLD/CANCELLED adalah keputusan manual dan tidak ditimpa.
     */
    public function syncAutoStatus(CustomerPurchaseOrder $purchaseOrder): CustomerPurchaseOrder
    {
        return DB::transaction(function () use ($purchaseOrder) {
            $purchaseOrder->refresh()->load('items');

            if (in_array($purchaseOrder->status, ['HOLD', 'CANCELLED'], true)) {
                return $purchaseOrder;
            }

            $evaluation = $this->evaluateAutoStatus($purchaseOrder);

            if ($purchaseOrder->status !== $evaluation['status']) {
                $purchaseOrder->forceFill(['status' => $evaluation['status']])->saveQuietly();
            }

            return $purchaseOrder->refresh();
        });
    }

    /** Satuan yang dipakai seluruh item bila seragam, selain itu tanpa satuan. */
    private function unitSuffix(CustomerPurchaseOrder $purchaseOrder): string
    {
        $units = $purchaseOrder->items->pluck('unit')->filter()->unique();

        return $units->count() === 1 ? ' '.$units->first() : '';
    }

    private function formatQty(float $qty): string
    {
        return rtrim(rtrim(number_format($qty, 2, ',', '.'), '0'), ',');
    }

    /** Hitung ulang satu item: qty terkirim, status, stok tersedia, kekurangan. */
    public function syncItem(CustomerPurchaseOrderItem $item): CustomerPurchaseOrderItem
    {
        $ordered = (float) $item->quantity;
        $delivered = $this->deliveredQuantityFor($item);
        $remaining = max(0, $ordered - $delivered);
        $isClosed = $ordered > 0 && $delivered >= $ordered;

        $availableStock = $this->availableStockForItem($item);

        $item->delivered_quantity = round($delivered, 4);
        $item->fulfillment_status = $isClosed ? 'CLOSED' : 'OPEN';
        $item->stock_available_qty = round($availableStock, 4);

        if (! $isClosed || ! $item->stock_status) {
            $item->stock_status = $availableStock + 0.0001 >= $remaining ? 'FG' : 'PRODUKSI';
        }

        $item->shortage_qty = $isClosed ? 0 : round(max(0, $remaining - $availableStock), 4);

        $item->saveQuietly();

        return $item;
    }

    /** Akumulasi qty dari seluruh Surat Jalan terbit yang tertaut ke item PO ini. */
    public function deliveredQuantityFor(CustomerPurchaseOrderItem $item): float
    {
        $salesOrderItemIds = SalesOrderItem::query()
            ->where('customer_purchase_order_item_id', $item->id)
            ->pluck('id');

        if ($salesOrderItemIds->isEmpty()) {
            return 0.0;
        }

        return (float) DeliveryOrderItem::query()
            ->whereIn('sales_order_item_id', $salesOrderItemIds)
            ->whereHas('deliveryOrder', fn ($query) => $query->whereIn('status', ['SHIPPED', 'DELIVERED']))
            ->sum('quantity');
    }

    /**
     * Stok FG tersedia untuk item, sudah dikonversi ke satuan item PO.
     * Spesifikasi (Kategori, Cell, Tebal, Panjang, Lebar) menentukan produk mana
     * yang dihitung; produk yang satuannya tidak bisa dikonversi diabaikan (0).
     */
    public function availableStockForItem(CustomerPurchaseOrderItem $item): float
    {
        $spec = $item->toArray();

        $total = $this->productsForItem($item)
            ->sum(fn (Product $product) => $this->convertToItemUnit(
                $product, $this->availableProductStock($product), $spec
            ) ?? 0.0);

        return round((float) $total, 4);
    }

    /** @return Collection<int, Product> */
    public function productsForItem(CustomerPurchaseOrderItem $item): Collection
    {
        return $this->productsForSpec($item->toArray());
    }

    /**
     * Produk wakil untuk item Sales Order saat `product_id` tidak diisi.
     *
     * Alur Quotation → Sales Order tidak menempelkan produk master, sehingga
     * mutasi stok (PRODUCTION_OUTPUT saat produksi, OUT saat kirim) tidak
     * pernah tercatat. Cocokkan spesifikasi dulu, lalu jatuh ke produk generik
     * kategorinya; bila kategorinya belum punya produk, satu baris generik
     * dibuat otomatis supaya stok tetap tercatat.
     */
    public function resolveProductFor(SalesOrderItem $item): ?Product
    {
        $category = (string) $item->product_category;

        if ($category === '') {
            return null;
        }

        $base = fn (): Builder => Product::query()
            ->where('category', $category)
            ->where('is_active', true);

        $exact = $base();

        foreach (['length_mm', 'width_mm', 'thickness_mm'] as $column) {
            if ((float) ($item->{$column} ?? 0) > 0) {
                $exact->where($column, (float) $item->{$column});
            }
        }

        return $exact->first()
            ?? $base()->orderBy('id')->first()
            ?? $this->provisionProduct($category);
    }

    /**
     * Produk generik untuk satu kategori; dibuat otomatis bila belum ada.
     */
    public function productForCategory(string $category): ?Product
    {
        if ($category === '') {
            return null;
        }

        return Product::query()
            ->where('category', $category)
            ->where('is_active', true)
            ->orderBy('id')
            ->first()
            ?? $this->provisionProduct($category);
    }

    /**
     * Buat satu baris produk generik per kategori (tanpa spek ukuran).
     * Hanya kategori yang dikenal master yang dibuat; satuan mengikuti
     * `Product::CATEGORY_UNIT_CODES` dengan cadangan PCS/SET/m².
     */
    private function provisionProduct(string $category): ?Product
    {
        if (! array_key_exists($category, Product::CATEGORY_LABELS)) {
            return null;
        }

        $unit = $this->defaultUnitForCategory($category);

        if (! $unit) {
            return null;
        }

        try {
            return Product::create([
                'sku' => strtoupper($category),
                'name' => Product::CATEGORY_LABELS[$category],
                'category' => $category,
                'unit_id' => $unit->id,
                'is_active' => true,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Baris yang sama baru dibuat proses lain; pakai baris itu.
            return Product::query()
                ->where('category', $category)
                ->where('is_active', true)
                ->orderBy('id')
                ->first();
        }
    }

    private function defaultUnitForCategory(string $category): ?Unit
    {
        $codes = array_unique(array_merge(
            Product::CATEGORY_UNIT_CODES[$category] ?? [],
            ['PCS', 'SET', 'M2']
        ));

        foreach ($codes as $code) {
            $unit = Unit::query()->where('code', $code)->first();

            if ($unit) {
                return $unit;
            }
        }

        return Unit::query()->orderBy('id')->first();
    }

    /**
     * Produk yang cocok persis dengan spesifikasi item (dari model maupun
     * state form) — tanpa fallback kategori. Dipakai validasi satuan supaya
     * aturan lama tidak berubah.
     *
     * @return Collection<int, Product>
     */
    private function matchingProductsForSpec(array $spec): Collection
    {
        if (! empty($spec['product_id'])) {
            return Product::query()->whereKey($spec['product_id'])->get();
        }

        $query = Product::query()
            ->where('category', $this->categoryForSpec($spec))
            ->where('is_active', true);

        foreach (['thickness_mm', 'length_mm', 'width_mm'] as $column) {
            if ((float) ($spec[$column] ?? 0) > 0) {
                $query->where($column, (float) $spec[$column]);
            }
        }

        if (! empty($spec['cell_code'])) {
            $cell = config("honeycomb.cells.{$spec['cell_code']}");
            if ($cell) {
                $query->where('cell_size_mm', $cell['cell_size_mm']);
            }
        }

        return $query->get();
    }

    /**
     * Produk untuk spesifikasi item: yang cocok spek lebih dulu, lalu semua
     * produk aktif se-kategori (master produk kini generik per jenis).
     *
     * @return Collection<int, Product>
     */
    public function productsForSpec(array $spec): Collection
    {
        $exact = $this->matchingProductsForSpec($spec);

        if ($exact->isNotEmpty()) {
            return $exact;
        }

        return $this->categoryProducts($this->categoryForSpec($spec));
    }

    /** Semua produk aktif satu kategori. @return Collection<int, Product> */
    private function categoryProducts(string $category): Collection
    {
        if ($category === '') {
            return Product::query()->whereKey(0)->get();
        }

        return Product::query()
            ->where('category', $category)
            ->where('is_active', true)
            ->orderBy('id')
            ->get();
    }

    /** Kategori produk dari spesifikasi: `product_category` dulu, baru `item_type`. */
    private function categoryForSpec(array $spec): string
    {
        $category = (string) ($spec['product_category'] ?? '');

        if ($category !== '') {
            return $category;
        }

        return $this->categoryForItemType((string) ($spec['item_type'] ?? ''));
    }

    /**
     * Satuan yang seharusnya dipakai item: mengikuti produk yang dipilih, atau
     * satu-satunya satuan dari produk yang cocok dengan spesifikasi.
     */
    public function expectedUnitForSpec(array $spec): ?string
    {
        $units = $this->matchingProductsForSpec($spec)
            ->map(fn (Product $product) => $product->unit?->code)
            ->filter()->unique();

        return $units->count() === 1 ? $units->first() : null;
    }

    /**
     * Pesan galat bila satuan item tidak sesuai spek/produk; null bila cocok.
     * Dipakai form PO agar tidak ada item ber-satuan berbeda dengan stok FG-nya.
     */
    public function unitValidationMessage(array $spec): ?string
    {
        $itemUnit = $spec['unit'] ?? null;
        if (blank($itemUnit)) {
            return null;
        }

        $products = $this->matchingProductsForSpec($spec);
        if ($products->isEmpty()) {
            return null;
        }

        $units = $products->map(fn (Product $product) => $product->unit?->code)->filter()->unique();

        if ($units->count() > 1) {
            return 'Master produk dengan spesifikasi ini memakai satuan berbeda ('
                .$units->implode(', ').'). Samakan satuan pada master produk terlebih dahulu.';
        }

        $expected = $units->first();

        if ($expected && $expected !== $itemUnit) {
            return "Satuan item harus {$expected}, mengikuti satuan produk dengan spesifikasi ini.";
        }

        return null;
    }

    /** Stok produk (satuan produk) dikonversi ke satuan item PO. */
    public function convertToItemUnit(Product $product, float $qty, array $spec): ?float
    {
        return $this->convertQty(
            $qty, $product->unit?->code, $spec['unit'] ?? null, $this->areaPerPieceM2($product, $spec)
        );
    }

    /** Qty item PO dikonversi ke satuan produk (untuk ledger stok). */
    public function convertToProductUnit(Product $product, float $qty, array $spec): ?float
    {
        return $this->convertQty(
            $qty, $spec['unit'] ?? null, $product->unit?->code, $this->areaPerPieceM2($product, $spec)
        );
    }

    /**
     * Konversi satuan yang bisa diturunkan dari spesifikasi: PCS <-> M2 memakai
     * luas per lembar (panjang x lebar). Satuan lain (SET, LAYER, PALLET) butuh
     * isi per satuan yang tidak ada di spesifikasi, jadi dianggap tidak bisa.
     */
    private function convertQty(float $qty, ?string $fromUnit, ?string $toUnit, float $areaPerPcs): ?float
    {
        if ($qty == 0.0) {
            return 0.0;
        }

        if (! $fromUnit || ! $toUnit || $fromUnit === $toUnit) {
            return $qty;
        }

        $pair = [$fromUnit, $toUnit];
        sort($pair);

        if ($pair !== ['M2', 'PCS'] || $areaPerPcs <= 0) {
            return null;
        }

        return $fromUnit === 'PCS' ? $qty * $areaPerPcs : $qty / $areaPerPcs;
    }

    /** Luas satu lembar (m2) dari dimensi item, fallback ke dimensi produk. */
    private function areaPerPieceM2(Product $product, array $spec): float
    {
        $length = (float) ($spec['length_mm'] ?? 0) ?: (float) $product->length_mm;
        $width = (float) ($spec['width_mm'] ?? 0) ?: (float) $product->width_mm;

        if ($length <= 0 || $width <= 0) {
            return 0.0;
        }

        return ($length * $width) / 1_000_000;
    }

    /** Saldo stok produk dari ledger stock_movements (single source of truth). */
    public function availableProductStock(Product $product): float
    {
        $movements = StockMovement::query()
            ->where('item_type', 'PRODUCT')
            ->where('item_id', $product->id)
            ->get(['type', 'qty']);

        $balance = $movements->sum(fn (StockMovement $movement) => $movement->signedQty());

        return max(0, round($balance, 4));
    }

    /** Sinkronkan seluruh PO OPEN (dipicu perubahan stok/produksi). */
    public function syncOpenOrders(): int
    {
        $ids = CustomerPurchaseOrderItem::query()
            ->where('fulfillment_status', 'OPEN')
            ->distinct()
            ->pluck('customer_purchase_order_id');

        foreach (CustomerPurchaseOrder::query()->whereIn('id', $ids)->get() as $purchaseOrder) {
            $this->sync($purchaseOrder);
        }

        return $ids->count();
    }

    public function categoryForItemType(string $itemType): string
    {
        return match ($itemType) {
            'HONEYCOMB' => 'CORE',
            'CNC' => 'DIE_CUT',
            'PAPAN_KECIL' => 'PAPAN_KECIL',
            'SIKU' => 'EDGE_PROTECTOR',
            default => 'BOARD',
        };
    }
}
