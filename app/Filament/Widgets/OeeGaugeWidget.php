<?php

namespace App\Filament\Widgets;

use App\Models\ProductionLog;
use App\Services\OeeService;
use Carbon\CarbonImmutable;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;

class OeeGaugeWidget extends Widget
{
    protected static string $view = 'filament.widgets.oee-gauge';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = -1;

    /** Periode laporan (format Y-m). */
    public string $month = '';

    /** Filter mesin/lini; 'ALL' untuk semua. */
    public string $machine = 'ALL';

    /** @var Collection<int, array>|null */
    protected ?Collection $evaluationCache = null;

    public function mount(): void
    {
        $this->month = now()->format('Y-m');
    }

    public function getPeriodLabelProperty(): string
    {
        return $this->periodStart()->locale('id')->translatedFormat('F Y');
    }

    /** @return Collection<int, array> */
    public function getEvaluationsProperty(): Collection
    {
        if ($this->evaluationCache !== null) {
            return $this->evaluationCache;
        }

        $start = $this->periodStart();
        $service = app(OeeService::class);

        return $this->evaluationCache = ProductionLog::query()
            ->with(['workOrder.productionLine'])
            ->where('status', 'POSTED')
            ->whereBetween('log_date', [$start->toDateString(), $start->endOfMonth()->toDateString()])
            ->orderBy('log_date')
            ->get()
            ->map(fn (ProductionLog $log) => $service->evaluate($log))
            ->when($this->machine !== 'ALL', fn (Collection $rows) => $rows
                ->filter(fn (array $row) => $row['machine_name'] === $this->machine)
                ->values());
    }

    public function getMetricsProperty(): array
    {
        return app(OeeService::class)->aggregate($this->evaluations);
    }

    /** Ringkasan OEE per mesin untuk tabel & grafik di dashboard. */
    public function getSummaryProperty(): array
    {
        return app(OeeService::class)->summarize($this->evaluations);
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
