<?php

namespace App\Console\Commands;

use App\Models\ProductionLog;
use App\Services\BatchNumberService;
use Illuminate\Console\Command;

/**
 * Isi nomor batch untuk laporan produksi lama (sebelum kolom batch_number ada)
 * atau laporan yang mesinnya belum diisi saat dibuat. Aman dijalankan berulang:
 * hanya baris tanpa nomor yang disentuh.
 */
class AssignBatchNumbers extends Command
{
    protected $signature = 'production:assign-batch-numbers';

    protected $description = 'Isi nomor batch produksi (LB-YYYYMMDD-MESIN-URUTAN) untuk laporan yang belum punya.';

    public function handle(BatchNumberService $service): int
    {
        $filled = 0;
        $skipped = 0;

        ProductionLog::query()
            ->whereNull('batch_number')
            ->orderBy('id')
            ->each(function (ProductionLog $log) use ($service, &$filled, &$skipped) {
                if (blank($log->log_date) || blank($log->machine_name)) {
                    $skipped++;

                    return;
                }

                $log->batch_number = $service->generate($log);
                $log->saveQuietly();
                $filled++;
            });

        $this->info("Nomor batch diisi untuk {$filled} laporan produksi.");

        if ($skipped > 0) {
            $this->warn("{$skipped} laporan dilewati karena tanggal atau mesinnya kosong.");
        }

        return self::SUCCESS;
    }
}
