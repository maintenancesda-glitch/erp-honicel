<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\FiltersProductionLogs;
use App\Filament\Concerns\HasReportAccess;
use App\Models\ProductionLog;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

/**
 * Analisa downtime dari laporan produksi.
 *
 * Setiap laporan shift mencatat satu penyebab utama (downtime_category) dan
 * durasinya, sehingga dibedakan dua ranking: penyebab yang paling SERING
 * muncul (jumlah kejadian) dan yang paling LAMA memakan waktu (total menit).
 */
class DowntimeReport extends Page
{
    use FiltersProductionLogs;
    use HasReportAccess;

    protected static ?string $navigationIcon = 'heroicon-o-wrench-screwdriver';

    protected static ?string $navigationGroup = 'Perencanaan & Produksi';

    protected static ?string $navigationLabel = 'Analisa Downtime';

    protected static ?int $navigationSort = 12;

    protected static ?string $title = 'Analisa Downtime Mesin & Lini';

    protected static string $view = 'filament.pages.downtime-report';

    /** @var Collection<int, ProductionLog>|null */
    protected ?Collection $logCache = null;

    public function mount(): void
    {
        $this->mountProductionFilters();
    }

    /** Filter berubah -> analisa dihitung ulang. */
    public function updated(string $property): void
    {
        $this->logCache = null;
    }

    /** @return Collection<int, ProductionLog> */
    public function getLogsProperty(): Collection
    {
        return $this->logCache ??= $this->filteredLogsQuery()
            ->orderBy('log_date')
            ->orderBy('shift')
            ->get();
    }

    /** @return Collection<int, ProductionLog> */
    protected function downtimeLogs(): Collection
    {
        return $this->logs->filter(fn (ProductionLog $log) => (int) $log->downtime_minutes > 0)->values();
    }

    /** @return array<string, mixed> */
    public function getStatsProperty(): array
    {
        $logs = $this->logs;
        $downtime = $this->downtimeLogs();
        $minutes = (float) $downtime->sum(fn (ProductionLog $log) => (int) $log->downtime_minutes);
        $planned = $logs->count() * ProductionLog::SHIFT_MINUTES;

        return [
            'logs' => $logs->count(),
            'incidents' => $downtime->count(),
            'machines' => $downtime->pluck('machine_name')->filter()->unique()->count(),
            'minutes' => $minutes,
            'avg_minutes' => $downtime->isNotEmpty() ? $minutes / $downtime->count() : null,
            'planned_minutes' => $planned,
            'share' => $planned > 0 ? $minutes / $planned : null,
        ];
    }

    /**
     * Rekap downtime per kategori penyebab.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getByCategoryProperty(): array
    {
        return $this->groupDowntime(
            fn (ProductionLog $log) => filled($log->downtime_category)
                ? (string) $log->downtime_category
                : 'Tanpa kategori'
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function getByMachineProperty(): array
    {
        return $this->groupDowntime(
            fn (ProductionLog $log) => filled($log->machine_name)
                ? (string) $log->machine_name
                : 'Mesin tidak diisi'
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function getByLineProperty(): array
    {
        return $this->groupDowntime(
            fn (ProductionLog $log) => $log->workOrder?->productionLine?->name ?: 'Lini tidak dikenal'
        );
    }

    /** Kategori dengan kejadian terbanyak (paling sering). */
    public function getMostFrequentProperty(): array
    {
        $rows = $this->byCategory;

        usort($rows, fn (array $a, array $b) => [$b['count'], $b['minutes']] <=> [$a['count'], $a['minutes']]);

        return $rows;
    }

    /** Kategori dengan total menit terbesar (paling lama). */
    public function getLongestProperty(): array
    {
        $rows = $this->byCategory;

        usort($rows, fn (array $a, array $b) => [$b['minutes'], $b['count']] <=> [$a['minutes'], $a['count']]);

        return $rows;
    }

    /**
     * Matriks menit downtime per mesin × kategori penyebab.
     *
     * @return array{machines: array<int, string>, categories: array<int, string>, cells: array<string, array<string, array{count: int, minutes: float}>>}
     */
    public function getMatrixProperty(): array
    {
        $downtime = $this->downtimeLogs();
        $categoryOf = fn (ProductionLog $log) => filled($log->downtime_category)
            ? (string) $log->downtime_category
            : 'Tanpa kategori';

        $byMachine = $this->byMachine;
        $byCategory = $this->longest;

        $cells = [];
        foreach ($downtime as $log) {
            $machine = filled($log->machine_name) ? (string) $log->machine_name : 'Mesin tidak diisi';
            $category = $categoryOf($log);
            $cell = $cells[$machine][$category] ?? ['count' => 0, 'minutes' => 0.0];
            $cell['count']++;
            $cell['minutes'] += (int) $log->downtime_minutes;
            $cells[$machine][$category] = $cell;
        }

        return [
            'machines' => array_column($byMachine, 'label'),
            'categories' => array_column($byCategory, 'label'),
            'cells' => $cells,
        ];
    }

    /** Kejadian downtime terbesar, untuk menelusuri detail penyebab di catatan. */
    public function getTopIncidentsProperty(): array
    {
        return $this->downtimeLogs()
            ->sortByDesc(fn (ProductionLog $log) => (int) $log->downtime_minutes)
            ->take(10)
            ->map(fn (ProductionLog $log) => [
                'date' => $log->log_date,
                'shift' => $log->shift,
                'machine' => $log->machine_name,
                'line' => $log->workOrder?->productionLine?->name,
                'category' => filled($log->downtime_category) ? $log->downtime_category : 'Tanpa kategori',
                'minutes' => (int) $log->downtime_minutes,
                'notes' => $log->issue_notes,
            ])
            ->values()
            ->all();
    }

    /**
     * @param  callable(ProductionLog): string  $labelOf
     * @return array<int, array<string, mixed>>
     */
    protected function groupDowntime(callable $labelOf): array
    {
        $downtime = $this->downtimeLogs();
        $totalMinutes = (float) $downtime->sum(fn (ProductionLog $log) => (int) $log->downtime_minutes);

        return $downtime
            ->groupBy($labelOf)
            ->map(function (Collection $logs, string $label) use ($totalMinutes) {
                $minutes = (float) $logs->sum(fn (ProductionLog $log) => (int) $log->downtime_minutes);
                $max = (int) $logs->max(fn (ProductionLog $log) => (int) $log->downtime_minutes);

                return [
                    'label' => $label,
                    'count' => $logs->count(),
                    'minutes' => $minutes,
                    'avg' => $logs->isNotEmpty() ? $minutes / $logs->count() : 0.0,
                    'max' => $max,
                    'share' => $totalMinutes > 0 ? $minutes / $totalMinutes : null,
                ];
            })
            ->sortByDesc('minutes')
            ->values()
            ->all();
    }
}
