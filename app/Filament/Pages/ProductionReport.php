<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\DescribesProductionLog;
use App\Filament\Concerns\ExportsReportTables;
use App\Filament\Concerns\FiltersProductionLogs;
use App\Filament\Concerns\HasReportAccess;
use App\Models\ProductionLog;
use Carbon\Carbon;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Rekap laporan produksi: bahan masuk (kertas core/skin/lem), hasil jadi, dan
 * tiga jenis waste (setup, potongan pinggir, BS produksi) beserta persen
 * utilitas mesin pada periode terpilih.
 *
 * Seluruh angka berasal dari kolom laporan produksi yang sudah diinput
 * operator; tidak ada perhitungan baru terhadap stok.
 */
class ProductionReport extends Page
{
    use DescribesProductionLog;
    use ExportsReportTables;
    use FiltersProductionLogs;
    use HasReportAccess;

    protected static ?string $navigationIcon = 'heroicon-o-chart-pie';

    protected static ?string $navigationGroup = 'Perencanaan & Produksi';

    protected static ?string $navigationLabel = 'Rekap Produksi';

    protected static ?int $navigationSort = 11;

    protected static ?string $title = 'Rekap Produksi, Material & Utilitas';

    protected static string $view = 'filament.pages.production-report';

    /** machine|line|shift|day|week|month|year|total */
    public string $groupBy = 'machine';

    /** @var array<int, array>|null */
    protected ?array $rowCache = null;

    /** @var array<int, array>|null */
    protected ?array $specCache = null;

    /** @var array<int, array>|null */
    protected ?array $detailCache = null;

    public function mount(): void
    {
        $this->mountProductionFilters();
    }

    /** Filter berubah -> rekap dihitung ulang. */
    public function updated(string $property): void
    {
        $this->rowCache = null;
        $this->specCache = null;
        $this->detailCache = null;
    }

    /** @return array<string, string> */
    public function getGroupByOptionsProperty(): array
    {
        return [
            'machine' => 'Per mesin',
            'line' => 'Per lini produksi',
            'shift' => 'Per shift',
            'day' => 'Rekap harian',
            'week' => 'Rekap mingguan',
            'month' => 'Rekap bulanan',
            'year' => 'Rekap tahunan',
            'total' => 'Total periode',
        ];
    }

    /** Label baris sesuai mode pengelompokan yang dipilih. */
    protected function groupLabel(ProductionLog $log): string
    {
        $date = $log->log_date;

        return match ($this->groupBy) {
            'line' => $log->workOrder?->productionLine?->name ?: 'Lini tidak dikenal',
            'shift' => filled($log->shift) ? str_replace('_', ' ', (string) $log->shift) : 'Shift tidak diisi',
            'day' => $date?->format('d/m/Y') ?? 'Tanggal tidak diisi',
            'week' => $this->weekLabel($date),
            'month' => $date?->locale('id')->translatedFormat('F Y') ?? 'Tanggal tidak diisi',
            'year' => $date?->format('Y') ?? 'Tanggal tidak diisi',
            'total' => 'Total periode',
            default => filled($log->machine_name) ? (string) $log->machine_name : 'Mesin tidak dikenal',
        };
    }

    /** Label minggu ISO beserta rentang tanggalnya, misal "2026-W49 (07/12–13/12)". */
    protected function weekLabel(?Carbon $date): string
    {
        if ($date === null) {
            return 'Tanggal tidak diisi';
        }

        $start = $date->copy()->startOfWeek(Carbon::MONDAY);
        $end = $date->copy()->endOfWeek(Carbon::SUNDAY);

        return 'Mgg '.$start->format('o-\\WW').' ('.$start->format('d/m').'–'.$end->format('d/m/Y').')';
    }

    /** @return array<int, array> */
    public function getRowsProperty(): array
    {
        if ($this->rowCache !== null) {
            return $this->rowCache;
        }

        $label = fn (ProductionLog $log) => $this->groupLabel($log);

        return $this->rowCache = $this->filteredLogsQuery()
            ->orderBy('log_date')
            ->get()
            ->groupBy($label)
            ->map(fn (Collection $logs, string $groupLabel) => $this->buildRow($logs, $groupLabel))
            ->values()
            ->all();
    }

    /**
     * Analisis kesulitan pengerjaan per spesifikasi/ukuran.
     *
     * Ukuran diambil dari item pesanan (paling akurat), lalu master produk,
     * lalu dimensi yang diisi operator di data mesin. Rate waste = seluruh
     * waste (setup + trim + BS) dibagi (FG + waste) pada ukuran tersebut, jadi
     * ukuran yang paling boros muncul di atas.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getSpecRowsProperty(): array
    {
        if ($this->specCache !== null) {
            return $this->specCache;
        }

        return $this->specCache = $this->filteredLogsQuery()
            ->orderBy('log_date')
            ->get()
            ->groupBy(fn (ProductionLog $log) => $this->specLabel($log))
            ->map(function (Collection $logs, string $spec) {
                $sum = fn (string $column): float => (float) $logs->sum(fn (ProductionLog $log) => (float) $log->{$column});

                $fg = $sum('good_weight_kg');
                $setup = $sum('setup_weight_kg');
                $trim = $sum('trim_weight_kg');
                $bs = $sum('reject_weight_kg');
                $waste = $setup + $trim + $bs;

                return [
                    'spec' => $spec,
                    'batches' => $logs->count(),
                    'fg_kg' => $fg,
                    'waste_kg' => $waste,
                    'setup_kg' => $setup,
                    'trim_kg' => $trim,
                    'bs_kg' => $bs,
                    'waste_rate' => ($fg + $waste) > 0 ? $waste / ($fg + $waste) : null,
                    'downtime_minutes' => (int) $logs->sum(fn (ProductionLog $log) => (int) $log->downtime_minutes),
                    'machines' => $logs->pluck('machine_name')->filter()->unique()->values()->all(),
                ];
            })
            ->sortByDesc(fn (array $row) => $row['waste_rate'] ?? -1)
            ->values()
            ->all();
    }

    /**
     * Tabel log detail setiap batch, dipakai manager untuk menelusuri satu per
     * satu laporan shift beserta leader, PO, spesifikasi, dan catatan kendala.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getDetailRowsProperty(): array
    {
        if ($this->detailCache !== null) {
            return $this->detailCache;
        }

        return $this->detailCache = $this->filteredLogsQuery()
            ->orderByDesc('log_date')
            ->orderBy('shift')
            ->get()
            ->map(function (ProductionLog $log) {
                $workOrder = $log->workOrder;
                $item = $workOrder?->salesOrderItem;

                return [
                    'id' => $log->getKey(),
                    'batch_number' => $log->batch_number,
                    'log_date' => $log->log_date,
                    'shift' => $log->shift,
                    'machine_name' => $log->machine_name,
                    'line_name' => $workOrder?->productionLine?->name,
                    'leader_name' => $log->leader_name,
                    'sdm' => $workOrder?->sdm_count,
                    'work_order' => $workOrder?->number,
                    'sales_order' => $item?->salesOrder?->number,
                    'customer' => $item?->salesOrder?->customer?->name,
                    'customer_po' => $item?->salesOrder?->customerPurchaseOrder?->number,
                    'spec' => $this->specLabel($log),
                    'good_qty' => (float) $log->good_qty,
                    'unit' => $workOrder?->unit,
                    'fg_kg' => (float) $log->good_weight_kg,
                    'setup_kg' => (float) $log->setup_weight_kg,
                    'trim_kg' => (float) $log->trim_weight_kg,
                    'bs_kg' => (float) $log->reject_weight_kg,
                    'downtime_minutes' => (int) $log->downtime_minutes,
                    'downtime_category' => $log->downtime_category,
                    'issue_notes' => $log->issue_notes,
                ];
            })
            ->all();
    }

    /** Baris total seluruh kelompok pada periode terpilih. */
    public function getTotalsProperty(): ?array
    {
        if ($this->rows === []) {
            return null;
        }

        $logs = $this->filteredLogsQuery()->get();

        return $logs->isEmpty() ? null : $this->buildRow($logs, 'Total periode');
    }

    /** Unduh rekap produksi sesuai filter yang sedang aktif. */
    public function exportExcel(): BinaryFileResponse
    {
        [$headings, $rows] = $this->exportTable();

        return $this->downloadExcel('Rekap Produksi', $headings, $rows, $this->exportFilename('rekap-produksi'));
    }

    public function exportPdf(): BinaryFileResponse
    {
        [$headings, $rows] = $this->exportTable();

        return $this->downloadPdf('Rekap Produksi', $headings, $rows, $this->exportFilename('rekap-produksi'));
    }

    /** @return array{0: array<int, string>, 1: array<int, array<int, mixed>>} */
    protected function exportTable(): array
    {
        $headings = [
            'Kelompok / periode', 'Laporan', 'Kertas core (kg)', 'Kertas skin (kg)', 'Lem (kg)', 'Total bahan (kg)',
            'FG (kg)', 'BS setup (kg)', 'Trim (kg)', 'BS produksi (kg)', 'Selisih neraca (kg)',
            'Waktu jalan (mnt)', 'Waktu tersedia (mnt)', 'Utilitas',
        ];

        $rows = collect($this->rows)->map(fn (array $row) => $this->exportRow($row))->all();

        if ($this->totals && $this->groupBy !== 'total') {
            $rows[] = $this->exportRow($this->totals);
        }

        return [$headings, $rows];
    }

    /** @param array<string, mixed> $row
     * @return array<int, mixed> */
    protected function exportRow(array $row): array
    {
        $kg = fn ($value) => number_format((float) $value, 2, ',', '.');
        $num = fn ($value) => number_format((float) $value, 0, ',', '.');

        return [
            $row['label'],
            $row['logs'],
            $kg($row['core_kg']),
            $kg($row['skin_kg']),
            $kg($row['glue_kg']),
            $kg($row['input_kg']),
            $kg($row['fg_kg']),
            $kg($row['setup_kg']),
            $kg($row['trim_kg']),
            $kg($row['bs_kg']),
            (($row['diff_kg'] >= 0 ? '+' : '').$kg($row['diff_kg'])),
            $num($row['run_minutes']),
            $num($row['planned_minutes']),
            $row['utilization'] === null ? 'n/a' : number_format((float) $row['utilization'] * 100, 1, ',', '.').'%',
        ];
    }

    /**
     * @param  Collection<int, ProductionLog>  $logs
     * @return array<string, mixed>
     */
    protected function buildRow(Collection $logs, string $label): array
    {
        $sum = fn (string $column): float => (float) $logs->sum(fn (ProductionLog $log) => (float) $log->{$column});

        $core = $sum('core_paper_used_kg');
        $skin = $sum('skin_paper_used_kg');
        $glue = $sum('glue_used_kg');
        $input = $core + $skin + $glue;

        $fg = $sum('good_weight_kg');
        $setup = $sum('setup_weight_kg');
        $trim = $sum('trim_weight_kg');
        $bs = $sum('reject_weight_kg');
        $output = $fg + $setup + $trim + $bs;

        // Waktu jalan mengikuti aturan OEE: pakai run_minutes bila diisi,
        // selain itu 480 menit shift dikurangi downtime yang dilaporkan.
        $run = (float) $logs->sum(fn (ProductionLog $log) => $log->run_minutes !== null
            ? max(0, min(ProductionLog::SHIFT_MINUTES, (int) $log->run_minutes))
            : max(0, ProductionLog::SHIFT_MINUTES - (int) $log->downtime_minutes));
        $planned = $logs->count() * ProductionLog::SHIFT_MINUTES;

        return [
            'label' => $label,
            'logs' => $logs->count(),
            'core_kg' => $core,
            'skin_kg' => $skin,
            'glue_kg' => $glue,
            'input_kg' => $input,
            'fg_kg' => $fg,
            'setup_kg' => $setup,
            'trim_kg' => $trim,
            'bs_kg' => $bs,
            'waste_kg' => $setup + $trim + $bs,
            'output_kg' => $output,
            'diff_kg' => $output - $input,
            'run_minutes' => $run,
            'planned_minutes' => $planned,
            'utilization' => $planned > 0 ? $run / $planned : null,
        ];
    }
}
