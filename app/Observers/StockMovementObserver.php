<?php

namespace App\Observers;

use App\Models\StockMovement;
use App\Services\CustomerPurchaseOrderStatusService;

/**
 * Setiap perubahan stok barang jadi memicu evaluasi ulang Status 1 PO Customer
 * (mis. hasil produksi lolos QC menambah stok FG -> PRODUKSI menjadi FG).
 */
class StockMovementObserver
{
    public function __construct(private CustomerPurchaseOrderStatusService $poStatus)
    {
    }

    public function created(StockMovement $movement): void
    {
        if ($movement->item_type !== 'PRODUCT') {
            return;
        }

        $this->poStatus->syncOpenOrders();
    }
}
