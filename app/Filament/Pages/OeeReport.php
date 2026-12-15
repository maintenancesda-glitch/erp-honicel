<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\ExportsReportTables;
use App\Filament\Concerns\FiltersProductionLogs;
use App\Filament\Concerns\HasReportAccess;
use App\Models\CustomerPurchaseOrder;
use App\Models\Material;
use App\Models\Product;
use App\Models\ProductionLog;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Models\WorkOrder;
use App\Services\FinishedGoodsStockService;
use App\Services\OeeService;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class OeeReport extends Page
{
    use ExportsReportTables;
    use FiltersProductionLogs;
    use HasReportAccess;

    protected static ?string $navigationIcon = 'heroicon-o-presentation-chart-line';

    protected static ?string $navigationGroup = 'Perencanaan & Produksi';

    protected static ?string $navigationLabel = 'OEE Produksi';

    protected static ?int $navigationSort = 10;

    protected static ?string $title = 'OEE — Overall Equipment Effectiveness';

    protected static string $view = 'filament.pages.oee-report';

    /** machine|line|shift */
    public string $groupBy = 'machine';

    /** @var Collection<int, array>|null */
    protected ?Collection $evaluationCache = null;

    /** @var array<string, mixed>|null */
    protected ?array $wasteCache = null;

    /** @var array<string, mixed>|null */
    protected ?array $kpiCache = null;

    /** @var array<int, array<string, mixed>>|null */
    protected ?array $deptCache = null;

    public function mount(): void
    {
        $this->mountProductionFilters();
    }

    /** Filter berubah -> evaluasi dihitung ulang. */
    public function updated(string $property): void
    {
        $this->evaluationCache = null;
        $this->wasteCache = null;
        $this->kpiCache = null;
        $this->deptCache = null;
    }

    /** @return array<string, string> */
    public function getGroupByOptionsProperty(): array
    {
        return [
            'machine' => 'Per mesin',
            'line' => 'Per lini produksi',
            'shift' => 'Per shift',
        ];
    }

    /** Evaluasi OEE setiap laporan shift pada periode & filter terpilih. */
    public function getEvaluationsProperty(): Collection
    {
        if ($this->evaluationCache !== null) {
            return $this->evaluationCache;
        }

        $service = app(OeeService::class);

        return $this->evaluationCache = $this->filteredLogsQuery()
            ->orderBy('log_date')
            ->orderBy('shift')
            ->get()
            ->map(fn (ProductionLog $log) => $service->evaluate($log));
    }

    public function getSummaryProperty(): array
    {
        return app(OeeService::class)->summarizeBy($this->evaluations, $this->groupBy);
    }

    public function getMetricsProperty(): array
    {
        return app(OeeService::class)->aggregate($this->evaluations);
    }

    /**
     * Panel waste / BS → Press Ball → penjualan (ball vs curah).
     *
     * Aturannya mengikuti praktik lapangan: semua waste produksi bisa dipress
     * ball KECUALI waste Mesin Siku dan paper core (selongsong inti roll) yang
     * dijual curah. "Sudah dipress" dibaca dari hasil FG laporan mesin Press,
     * sedangkan "sudah dijual" dari stok keluar barang bernama waste/BS/scrap
     * pada periode ini.
     *
     * @return array<string, mixed>
     */
    public function getWastePanelProperty(): array
    {
        if ($this->wasteCache !== null) {
            return $this->wasteCache;
        }

        $service = app(OeeService::class);
        $coreRate = (float) config('honeycomb.sim_params.paper_core_pct', 1.2) / 100;
        $logs = $this->filteredLogsQuery()->get();

        $sikuWaste = 0.0;
        $pressableWaste = 0.0;
        $pressedKg = 0.0;
        $pressedBalls = 0.0;
        $coreKg = 0.0;

        foreach ($logs as $log) {
            $process = $log->workOrder?->productionLine?->process_type
                ?: $service->processTypeFromName((string) $log->machine_name)
                ?: 'OTHER';
            $waste = $log->totalWasteKg();

            if ($process === 'PRESS') {
                $pressedKg += (float) $log->good_weight_kg;
                $pressedBalls += (float) $log->good_qty;

                continue;
            }

            if ($process === 'ANGLEBOARD') {
                $sikuWaste += $waste;
            } else {
                $pressableWaste += $waste;
            }

            if (in_array($process, ['ECK', 'LAMINATING', 'SLITTING'], true)) {
                $coreKg += (float) $log->core_paper_used_kg * $coreRate;
            }
        }

        $curahWaste = $sikuWaste + $coreKg;

        return $this->wasteCache = [
            'logs' => $logs->count(),
            'pressable_kg' => $pressableWaste,
            'pressed_kg' => $pressedKg,
            'pressed_balls' => $pressedBalls,
            'unpressed_kg' => max(0.0, $pressableWaste - $pressedKg),
            'curah_kg' => $curahWaste,
            'siku_kg' => $sikuWaste,
            'core_kg' => $coreKg,
            'sold_kg' => $this->soldWasteKg(),
        ];
    }

    /** Berat waste yang sudah keluar gudang (terjual) pada periode berjalan. */
    protected function soldWasteKg(): float
    {
        $matchName = fn ($query) => $query->where(fn ($name) => $name
            ->where('name', 'like', '%waste%')
            ->orWhere('name', 'like', '%scrap%')
            ->orWhere('name', 'like', '%baled%')
            ->orWhere('name', 'like', '%ball%')
            ->orWhere('name', 'like', '%bs %'));

        $materialIds = Material::query()->where(fn ($query) => $matchName($query))->pluck('id');
        $productIds = Product::query()->where(fn ($query) => $matchName($query))->pluck('id');

        if ($materialIds->isEmpty() && $productIds->isEmpty()) {
            return 0.0;
        }

        return (float) StockMovement::query()
            ->where('type', 'OUT')
            ->whereBetween('created_at', $this->period->bounds())
            ->where(function ($query) use ($materialIds, $productIds) {
                $query->where(fn ($inner) => $inner->where('item_type', 'MATERIAL')->whereIn('item_id', $materialIds))
                    ->orWhere(fn ($inner) => $inner->where('item_type', 'PRODUCT')->whereIn('item_id', $productIds));
            })
            ->sum('weight_kg');
    }

    /**
     * Ringkasan 5 departemen untuk kartu pertama yang dilihat pimpinan.
     *
     * Angka antar departemen memakai sumber datanya masing-masing: Marketing
     * dari PO customer yang belum ditutup, Produksi dari laporan shift pada
     * periode aktif, Warehouse dari saldo gudang (bahan baku + barang jadi),
     * PPIC dari SPK aktif, dan Purchasing dari PO supplier yang belum tutup.
     *
     * @return array<int, array{label: string, value: string, sub: string, tone: string}>
     */
    public function getDeptSummaryProperty(): array
    {
        if ($this->deptCache !== null) {
            return $this->deptCache;
        }

        [$start, $end] = $this->period->bounds();
        $num = fn ($value) => number_format((float) $value, 0, ',', '.');

        $activePo = CustomerPurchaseOrder::query()
            ->where(fn ($query) => $query
                ->whereNull('fulfillment_status')
                ->orWhere('fulfillment_status', '!=', 'CLOSED'))
            ->count();
        $totalPo = CustomerPurchaseOrder::query()->count();

        $logs = $this->evaluations;
        $machines = $logs->pluck('machine_name')->filter()->unique()->count();

        $materialStockKg = (float) StockMovement::query()
            ->where('item_type', 'MATERIAL')
            ->whereIn('type', ['IN', 'ADJUSTMENT', 'PRODUCTION_OUTPUT'])
            ->sum('weight_kg')
            - (float) StockMovement::query()
                ->where('item_type', 'MATERIAL')
                ->whereIn('type', ['OUT', 'PRODUCTION_USE'])
                ->sum('weight_kg');
        $finishedGoodsKg = (float) app(FinishedGoodsStockService::class)->rows()->sum('weight_kg');
        $stockTon = ($materialStockKg + $finishedGoodsKg) / 1000;

        $activeSpk = WorkOrder::query()
            ->whereIn('status', ['APPROVED', 'IN_PROGRESS', 'PARTIAL']);
        $scheduledSpk = (clone $activeSpk)
            ->whereBetween('scheduled_date', [$start, $end])
            ->count();

        $openPo = PurchaseOrder::query()
            ->where(fn ($query) => $query
                ->whereNull('status')
                ->orWhere('status', '!=', 'CLOSED'));
        $openPoCount = (clone $openPo)->count();
        $openPoTotal = (float) (clone $openPo)->sum('total');

        return $this->deptCache = [
            [
                'label' => '1. Marketing',
                'value' => $num($activePo).' PO Aktif',
                'sub' => 'Total '.$num($totalPo).' PO customer',
                'tone' => 'sky',
            ],
            [
                'label' => '2. Produksi',
                'value' => $num($logs->count()).' Batch',
                'sub' => $num($machines).' mesin melapor di periode ini',
                'tone' => 'emerald',
            ],
            [
                'label' => '3. Warehouse',
                'value' => number_format($stockTon, 1, ',', '.').' Ton',
                'sub' => 'Saldo bahan baku + barang jadi',
                'tone' => 'amber',
            ],
            [
                'label' => '4. PPIC',
                'value' => $num($activeSpk->count()).' SPK Aktif',
                'sub' => $num($scheduledSpk).' dijadwalkan di periode ini',
                'tone' => 'violet',
            ],
            [
                'label' => '5. Purchasing',
                'value' => $num($openPoCount).' PO Terbuka',
                'sub' => 'Nilai Rp '.number_format($openPoTotal, 0, ',', '.'),
                'tone' => 'rose',
            ],
        ];
    }

    /**
     * KPI eksekutif satu periode: Overall OEE pabrik, output FG, waste, dan
     * downtime terbanyak. Overall OEE memakai agregasi yang sama dengan gauge
     * (A x P x Q dari seluruh laporan periode ini).
     *
     * @return array<string, mixed>
     */
    public function getOverallKpiProperty(): array
    {
        if ($this->kpiCache !== null) {
            return $this->kpiCache;
        }

        $logs = $this->filteredLogsQuery()->get();
        $metrics = $this->metrics;

        $fgKg = (float) $logs->sum('good_weight_kg');
        $wasteKg = (float) $logs->sum(fn (ProductionLog $log) => $log->totalWasteKg());
        $downtimeMinutes = (int) $logs->sum('downtime_minutes');

        $top = $logs
            ->filter(fn (ProductionLog $log) => (int) $log->downtime_minutes > 0)
            ->groupBy(fn (ProductionLog $log) => filled($log->issue_notes)
                ? trim((string) $log->issue_notes)
                : (filled($log->downtime_category) ? (string) $log->downtime_category : 'Tanpa kategori'))
            ->map(fn (Collection $group) => (int) $group->sum('downtime_minutes'))
            ->sortDesc();

        return $this->kpiCache = [
            'oee' => $metrics['oee'],
            'availability' => $metrics['availability'],
            'performance' => $metrics['performance'],
            'quality' => $metrics['quality'],
            'logs' => $logs->count(),
            'fg_kg' => $fgKg,
            'waste_kg' => $wasteKg,
            'waste_pct' => ($fgKg + $wasteKg) > 0 ? ($wasteKg / ($fgKg + $wasteKg)) * 100 : null,
            'downtime_minutes' => $downtimeMinutes,
            'downtime_hours' => $downtimeMinutes / 60,
            'top_downtime_label' => $top->keys()->first(),
            'top_downtime_minutes' => (int) ($top->first() ?? 0),
        ];
    }

    /** Unduh ringkasan OEE sesuai filter yang sedang aktif. */
    public function exportExcel(): BinaryFileResponse
    {
        [$headings, $rows] = $this->exportTable();

        return $this->downloadExcel('OEE Produksi', $headings, $rows, $this->exportFilename('oee'));
    }

    public function exportPdf(): BinaryFileResponse
    {
        [$headings, $rows] = $this->exportTable();

        return $this->downloadPdf('OEE Produksi', $headings, $rows, $this->exportFilename('oee'));
    }

    /** @return array{0: array<int, string>, 1: array<int, array<int, mixed>>} */
    protected function exportTable(): array
    {
        $headings = [
            'Kelompok', 'Laporan', 'Unit', 'FG', 'Reject', 'Waktu jalan (mnt)', 'Waktu tersedia (mnt)',
            'Availability', 'Performance', 'Quality', 'OEE', 'Catatan',
        ];
        $num = fn ($value) => number_format((float) $value, 0, ',', '.');
        $pct = fn ($value) => $value === null ? 'n/a' : number_format((float) $value * 100, 1, ',', '.').'%';

        $rows = collect($this->summary)->map(fn (array $row) => [
            $row['group_label'],
            $row['logs'],
            $row['unit'],
            $num($row['good_qty']),
            $num($row['reject_qty']),
            $num($row['run_minutes']),
            $num($row['planned_minutes']),
            $pct($row['availability']),
            $pct($row['performance']),
            $pct($row['quality']),
            $pct($row['oee']),
            implode(' ', $row['notes']),
        ])->all();

        return [$headings, $rows];
    }
}
