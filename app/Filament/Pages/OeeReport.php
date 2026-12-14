<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\FiltersProductionLogs;
use App\Filament\Concerns\HasReportAccess;
use App\Models\ProductionLog;
use App\Services\OeeService;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

class OeeReport extends Page
{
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

    public function mount(): void
    {
        $this->mountProductionFilters();
    }

    /** Filter berubah -> evaluasi dihitung ulang. */
    public function updated(string $property): void
    {
        $this->evaluationCache = null;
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
}
