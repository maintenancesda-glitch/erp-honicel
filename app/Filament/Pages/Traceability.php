<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\DescribesProductionLog;
use App\Filament\Concerns\ExportsReportTables;
use App\Filament\Concerns\HasNoPeriodFilter;
use App\Filament\Concerns\HasReportAccess;
use App\Models\ProductionLog;
use Filament\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Pencarian lintas batch untuk menelusuri komplain customer.
 *
 * Satu kotak pencarian mencocokkan nomor batch, mesin, lini, SPK, nomor pesanan,
 * customer, nomor PO customer, spesifikasi, leader, catatan kendala, sampai
 * tanggal. Hasilnya menampilkan identitas batch beserta asal pesanannya,
 * sehingga manager bisa menjawab "batch ini untuk siapa dan dari SPK mana"
 * tanpa membuka laporan produksi satu per satu.
 *
 * Data yang dicari adalah seluruh laporan (draft maupun posted), karena
 * laporan draft juga sudah dipakai di lantai produksi.
 */
class Traceability extends Page
{
    use DescribesProductionLog;
    use ExportsReportTables;
    use HasNoPeriodFilter;
    use HasReportAccess;

    protected static ?string $navigationIcon = 'heroicon-o-magnifying-glass-circle';

    protected static ?string $navigationGroup = 'Perencanaan & Produksi';

    protected static ?string $navigationLabel = 'Lacak Batch';

    protected static ?int $navigationSort = 13;

    protected static ?string $title = 'Lacak Komplain & Traceability Batch';

    protected static string $view = 'filament.pages.traceability';

    public string $query = '';

    /** Batas hasil agar halaman tetap ringan saat kata kunci terlalu umum. */
    public const RESULT_LIMIT = 150;

    /** @var array<int, array<string, mixed>>|null */
    protected ?array $resultCache = null;

    public function updated(string $property): void
    {
        $this->resultCache = null;
    }

    /**
     * Hasil pencarian: satu baris per batch yang cocok.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getResultsProperty(): array
    {
        if ($this->resultCache !== null) {
            return $this->resultCache;
        }

        $term = trim($this->query);

        if ($term === '') {
            return $this->resultCache = [];
        }

        $logs = $this->search($term)
            ->orderByDesc('log_date')
            ->orderBy('shift')
            ->limit(self::RESULT_LIMIT)
            ->get();

        $siblings = $this->siblingBatchCounts($logs);

        return $this->resultCache = $logs->map(function (ProductionLog $log) use ($siblings) {
            $workOrder = $log->workOrder;
            $item = $workOrder?->salesOrderItem;
            $salesOrder = $item?->salesOrder;

            $materials = collect([
                'Core' => $item?->corePaper?->name,
                'Top' => $item?->topPaper?->name,
                'Bottom' => $item?->bottomPaper?->name,
                'Lem' => $item?->glue?->name,
            ])->filter()->all();

            return [
                'batch_number' => $log->batch_number,
                'log_date' => $log->log_date,
                'shift' => $log->shift,
                'status' => $log->status,
                'machine_name' => $log->machine_name,
                'line_name' => $workOrder?->productionLine?->name,
                'work_order' => $workOrder?->number,
                'work_order_description' => $workOrder?->description,
                'sales_order' => $salesOrder?->number,
                'customer' => $salesOrder?->customer?->name,
                'customer_po' => $salesOrder?->customerPurchaseOrder?->number,
                'spec' => $this->specLabel($log),
                'good_qty' => (float) $log->good_qty,
                'unit' => $workOrder?->unit,
                'fg_kg' => (float) $log->good_weight_kg,
                'waste_kg' => $log->totalWasteKg(),
                'leader_name' => $log->leader_name,
                'sdm' => $workOrder?->sdm_count,
                'materials' => $materials,
                'downtime_category' => $log->downtime_category,
                'issue_notes' => $log->issue_notes,
                'batch_in_work_order' => $siblings[$log->work_order_id] ?? 1,
            ];
        })->all();
    }

    /** Ringkasan singkat hasil pencarian untuk strip di atas tabel. */
    public function getSummaryProperty(): array
    {
        $results = collect($this->results);

        return [
            'batches' => $results->count(),
            'customers' => $results->pluck('customer')->filter()->unique()->count(),
            'machines' => $results->pluck('machine_name')->filter()->unique()->count(),
            'fg_kg' => (float) $results->sum('fg_kg'),
            'from' => $results->pluck('log_date')->filter()->min(),
            'to' => $results->pluck('log_date')->filter()->max(),
        ];
    }

    protected function search(string $term): Builder
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';

        $query = ProductionLog::query()
            ->with([
                'workOrder.product',
                'workOrder.productionLine',
                'workOrder.salesOrderItem.corePaper',
                'workOrder.salesOrderItem.topPaper',
                'workOrder.salesOrderItem.bottomPaper',
                'workOrder.salesOrderItem.glue',
                'workOrder.salesOrderItem.salesOrder.customer',
                'workOrder.salesOrderItem.salesOrder.customerPurchaseOrder',
            ])
            ->where(function (Builder $inner) use ($like) {
                $inner->where('batch_number', 'like', $like)
                    ->orWhere('machine_name', 'like', $like)
                    ->orWhere('leader_name', 'like', $like)
                    ->orWhere('issue_notes', 'like', $like)
                    ->orWhere('downtime_category', 'like', $like)
                    ->orWhere('diff_reason', 'like', $like)
                    ->orWhereHas('workOrder', fn (Builder $workOrder) => $workOrder
                        ->where('number', 'like', $like)
                        ->orWhere('description', 'like', $like))
                    ->orWhereHas('workOrder.productionLine', fn (Builder $line) => $line
                        ->where('name', 'like', $like)
                        ->orWhere('code', 'like', $like))
                    ->orWhereHas('workOrder.product', fn (Builder $product) => $product
                        ->where('name', 'like', $like)
                        ->orWhere('sku', 'like', $like))
                    ->orWhereHas('workOrder.salesOrderItem.salesOrder', fn (Builder $salesOrder) => $salesOrder
                        ->where('number', 'like', $like))
                    ->orWhereHas('workOrder.salesOrderItem.salesOrder.customer', fn (Builder $customer) => $customer
                        ->where('name', 'like', $like)
                        ->orWhere('code', 'like', $like))
                    ->orWhereHas('workOrder.salesOrderItem.salesOrder.customerPurchaseOrder', fn (Builder $po) => $po
                        ->where('number', 'like', $like));
            });

        // Kata kunci berupa tanggal dicocokkan ke tanggal laporan.
        if (preg_match('~^(\d{1,2})[/-](\d{1,2})[/-](\d{4})$~', $term, $matches)) {
            $query->orWhereDate('log_date', sprintf('%04d-%02d-%02d', $matches[3], $matches[2], $matches[1]));
        } elseif (preg_match('~^\d{4}-\d{1,2}-\d{1,2}$~', $term)) {
            $query->orWhereDate('log_date', $term);
        }

        return $query;
    }

    /**
     * Jumlah batch per SPK, supaya manager tahu batch ini bagian dari berapa
     * laporan shift. Satu query untuk semua hasil (bukan per baris).
     *
     * @param  Collection<int, ProductionLog>  $logs
     * @return array<int, int>
     */
    protected function siblingBatchCounts(Collection $logs): array
    {
        $ids = $logs->pluck('work_order_id')->filter()->unique()->values();

        if ($ids->isEmpty()) {
            return [];
        }

        return ProductionLog::query()
            ->whereIn('work_order_id', $ids)
            ->selectRaw('work_order_id, COUNT(*) as total')
            ->groupBy('work_order_id')
            ->pluck('total', 'work_order_id')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    /** Unduh batch yang sedang dicari beserta rantai pesanannya. */
    public function exportExcel(): BinaryFileResponse
    {
        [$headings, $rows] = $this->exportTable();

        return $this->downloadExcel('Lacak Batch & Traceability', $headings, $rows, $this->exportFilename('traceability'));
    }

    public function exportPdf(): BinaryFileResponse
    {
        [$headings, $rows] = $this->exportTable();

        return $this->downloadPdf(
            'Lacak Batch & Traceability',
            $headings,
            $rows,
            $this->exportFilename('traceability'),
            'Laporan draft ikut ditampilkan karena sudah dipakai di lantai produksi. Maksimal '
                .self::RESULT_LIMIT.' batch per ekspor; rantai yang tersedia: batch → SPK → pesanan → customer → material.',
        );
    }

    /**
     * Kepala PDF memakai kata kunci pencarian, bukan periode tanggal,
     * karena halaman ini menyaring data lewat kotak pencarian.
     */
    protected function exportFilterSummary(): string
    {
        $term = trim($this->query);

        return $term === '' ? 'Belum ada kata kunci (tidak ada hasil)' : 'Kata kunci: '.$term;
    }

    /** @return array{0: array<int, string>, 1: array<int, array<int, mixed>>} */
    protected function exportTable(): array
    {
        $headings = [
            'Tanggal', 'Shift', 'Status', 'Batch', 'SPK', 'Mesin', 'Lini', 'Customer', 'Pesanan',
            'PO Customer', 'Spesifikasi', 'Material', 'Leader', 'SDM', 'Hasil', 'Satuan', 'FG (kg)',
            'Waste (kg)', 'Kendala', 'Catatan kendala',
        ];

        $num = fn ($value) => number_format((float) $value, 0, ',', '.');
        $kg = fn ($value) => number_format((float) $value, 2, ',', '.');

        $rows = collect($this->results)->map(function (array $row) use ($num, $kg) {
            $materials = collect($row['materials'])
                ->map(fn ($name, string $role) => $role.': '.$name)
                ->implode(' • ');

            return [
                $row['log_date']?->format('d/m/Y') ?? '—',
                str_replace('_', ' ', (string) $row['shift']),
                $row['status'] === 'POSTED' ? 'Diposting' : 'Draft',
                $row['batch_number'] ?: 'Batch belum bernomor',
                $row['work_order'] ?: 'Tanpa SPK',
                $row['machine_name'] ?: '—',
                $row['line_name'] ?: 'Lini tidak dikenal',
                $row['customer'] ?: 'Tanpa customer',
                $row['sales_order'] ?: 'Tanpa pesanan',
                $row['customer_po'] ?: '—',
                $row['spec'],
                $materials !== '' ? $materials : '—',
                $row['leader_name'] ?: '—',
                $row['sdm'] !== null ? $num($row['sdm']).' org' : 'Tidak diisi',
                $num($row['good_qty']),
                $row['unit'] ?: 'PCS',
                $kg($row['fg_kg']),
                $kg($row['waste_kg']),
                $row['downtime_category'] ?: 'Tanpa kendala tercatat',
                $row['issue_notes'] ?: '—',
            ];
        })->all();

        return [$headings, $rows];
    }
}
