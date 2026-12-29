<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    /**
     * Label generik per kategori. Master produk hanya menyimpan *jenis*
     * produk (bukan per spesifikasi); SKU & spek ukuran lengkap hidup di
     * Laporan Produksi dan terbaca di halaman Stok Barang Jadi.
     */
    public const CATEGORY_LABELS = [
        'CORE' => 'Honeycomb Core',
        'BOARD' => 'Honeycomb Board',
        'PALLET' => 'Paper Pallet',
        'EDGE_PROTECTOR' => 'Edge Protector',
        'DIE_CUT' => 'Die-Cut Packaging',
        'PAPAN_KECIL' => 'Papan Potong Kecil',
    ];

    /** Satuan bawaan saat produk kategori dibuat otomatis. */
    public const CATEGORY_UNIT_CODES = [
        'CORE' => ['M2'],
        'PALLET' => ['SET'],
        'BOARD' => ['PCS'],
        'EDGE_PROTECTOR' => ['PCS'],
        'DIE_CUT' => ['PCS'],
        'PAPAN_KECIL' => ['PCS'],
    ];

    protected $fillable = [
        'sku', 'name', 'category', 'unit_id', 'length_mm', 'width_mm', 'thickness_mm',
        'cell_size_mm', 'standard_weight_kg', 'std_selling_price', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'length_mm' => 'decimal:2',
            'width_mm' => 'decimal:2',
            'thickness_mm' => 'decimal:2',
            'cell_size_mm' => 'decimal:2',
            'standard_weight_kg' => 'decimal:4',
            'std_selling_price' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class, 'item_id')->where('item_type', 'PRODUCT');
    }

    public function stockQty(): float
    {
        return (float) StockMovement::query()
            ->where('item_type', 'PRODUCT')->where('item_id', $this->id)
            ->whereIn('type', ['IN', 'ADJUSTMENT', 'PRODUCTION_OUTPUT'])->sum('qty')
            - (float) StockMovement::query()
                ->where('item_type', 'PRODUCT')->where('item_id', $this->id)
                ->whereIn('type', ['OUT', 'PRODUCTION_USE'])->sum('qty');
    }
}
