<?php

namespace App\Console\Commands;

use App\Models\CustomerPurchaseOrder;
use App\Services\CustomerPurchaseOrderStatusService;
use Illuminate\Console\Command;

/**
 * Backfill Status 1 / Status 2 untuk data PO lama (termasuk hasil import Excel).
 */
class SyncCustomerPurchaseOrderStatuses extends Command
{
    protected $signature = 'po:sync-statuses {--all : Sertakan PO yang sudah CLOSED}';

    protected $description = 'Hitung ulang Status 1 (FG/PRODUKSI) dan Status 2 (OPEN/CLOSED) seluruh PO Customer';

    public function handle(CustomerPurchaseOrderStatusService $statusService): int
    {
        $query = CustomerPurchaseOrder::query()->with('items');

        if (! $this->option('all')) {
            $query->where('fulfillment_status', '!=', 'CLOSED');
        }

        $count = 0;
        $query->chunkById(100, function ($orders) use ($statusService, &$count) {
            foreach ($orders as $order) {
                $statusService->sync($order);
                $count++;
            }
        });

        $this->info("Status PO Customer disinkronkan: {$count} PO.");

        return self::SUCCESS;
    }
}
