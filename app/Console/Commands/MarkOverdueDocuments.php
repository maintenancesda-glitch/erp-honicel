<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\SupplierInvoice;
use Illuminate\Console\Command;

/**
 * Tandai tagihan yang lewat jatuh tempo sebagai OVERDUE.
 * Dijadwalkan harian; laporan aging tetap menghitung umur langsung
 * dari due_date sehingga akurat walaupun command ini belum jalan.
 */
class MarkOverdueDocuments extends Command
{
    protected $signature = 'documents:mark-overdue';

    protected $description = 'Tandai invoice piutang & tagihan supplier yang lewat jatuh tempo sebagai OVERDUE';

    public function handle(): int
    {
        $today = now()->toDateString();

        $invoiceCount = Invoice::query()
            ->whereIn('status', ['UNPAID', 'PARTIALLY_PAID'])
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', $today)
            ->update(['status' => 'OVERDUE']);

        $supplierInvoiceCount = SupplierInvoice::query()
            ->whereIn('status', ['UNPAID', 'PARTIALLY_PAID'])
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', $today)
            ->update(['status' => 'OVERDUE']);

        $this->info("Tagihan lewat tempo ditandai OVERDUE: {$invoiceCount} piutang, {$supplierInvoiceCount} hutang.");

        return self::SUCCESS;
    }
}
