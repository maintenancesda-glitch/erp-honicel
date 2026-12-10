<?php

namespace App\Filament\Pages;

use App\Models\ProductionLog;
use App\Services\OeeService;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

class OeeReport extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-presentation-chart-line';

    protected static ?string $navigationGroup = 'Perencanaan & Produksi';

    protected static ?string $navigationLabel = 'OEE Produksi';

    protected static ?string $title = 'OEE — Overall Equipment Effectiveness';

    protected static string $view = 'filament.pages.oee-report';

    /** Periode laporan (format Y-m). */
    public string $month = '';

    /** Filter mesin/lini; 'ALL' untuk semua. */
    public string $machine = 'ALL';

    public function mount(): void
    {
        $this->month = now()->format('Y-m');
    }

    public function getEvaluationsProperty(): Collection
    {
        $start = $this->periodStart();

        $evaluations = ProductionLog::query()
            ->with(['workOrder.productionLine'])
            ->where('status', 'POSTED')
            ->whereBetween('log_date', [$start->toDateString(), $start->endOfMonth()->toDateString()])
            ->orderBy('log_date')
            ->orderBy('shift')
            ->get()
            ->map(fn (ProductionLog $log) => app(OeeService::class)->evaluate($log));

        if ($this->machine !== 'ALL') {
            $evaluations = $evaluations
                ->filter(fn (array $row) => $row['machine_name'] === $this->machine)
                ->values();
        }

        return $evaluations;
    }

    public function getSummaryProperty(): array
    {
        return app(OeeService::class)->summarize($this->evaluations);
    }

    public function getMetricsProperty(): array
    {
        return app(OeeService::class)->aggregate($this->evaluations);
    }

    /** Pilihan mesin dari laporan posted pada periode terpilih. */
    public function getMachineOptionsProperty(): array
    {
        $start = $this->periodStart();

        return ProductionLog::query()
            ->where('status', 'POSTED')
            ->whereBetween('log_date', [$start->toDateString(), $start->endOfMonth()->toDateString()])
            ->whereNotNull('machine_name')
            ->distinct()
            ->orderBy('machine_name')
            ->pluck('machine_name', 'machine_name')
            ->all();
    }

    protected function periodStart(): CarbonImmutable
    {
        try {
            return CarbonImmutable::createFromFormat('Y-m', $this->month)->startOfMonth();
        } catch (\Throwable) {
            $this->month = now()->format('Y-m');

            return CarbonImmutable::now()->startOfMonth();
        }
    }
}
