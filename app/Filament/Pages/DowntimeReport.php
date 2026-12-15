<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\ExportsReportTables;
use App\Filament\Concerns\FiltersProductionLogs;
use App\Filament\Concerns\HasReportAccess;
use App\Models\ProductionDowntimeEvent;
use App\Models\ProductionLog;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Analisa downtime dari laporan produksi.
 *
 * Setiap laporan shift mencatat satu penyebab utama (downtime_category) dan
 * durasinya, sehingga dibedakan dua ranking: penyebab yang paling SERING
 * muncul (jumlah kejadian) dan yang paling LAMA memakan waktu (total menit).
 */
class DowntimeReport extends Page
{
    use ExportsReportTables;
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

    /** @var Collection<int, ProductionDowntimeEvent>|null */
    protected ?Collection $eventCache = null;

    /** @var Collection<int, array<string, mixed>>|null */
    protected ?Collection $incidentCache = null;

    public function mount(): void
    {
        $this->mountProductionFilters();
    }

    /** Filter berubah -> analisa dihitung ulang. */
    public function updated(string $property): void
    {
        $this->logCache = null;
        $this->eventCache = null;
        $this->incidentCache = null;
    }

    /**
     * Kejadian downtime per baris. Bila laporan sudah dirinci per kejadian,
     * setiap kejadian dihitung sendiri; laporan lama tanpa rincian tetap
     * dibaca dari kolom tunggal agar laporan lama tidak hilang.
     *
     * @return Collection<int, array<string, mixed>>
     */
    protected function incidents(): Collection
    {
        if ($this->incidentCache !== null) {
            return $this->incidentCache;
        }

        $events = $this->events->groupBy('production_log_id');

        return $this->incidentCache = $this->logs
            ->flatMap(function (ProductionLog $log) use ($events) {
                /** @var Collection<int, ProductionDowntimeEvent>|null $logEvents */
                $logEvents = $events->get($log->getKey());

                if ($logEvents !== null && $logEvents->isNotEmpty()) {
                    return $logEvents->map(fn (ProductionDowntimeEvent $event) => [
                        'log_id' => $log->getKey(),
                        'date' => $log->log_date,
                        'shift' => $log->shift,
                        'machine' => $log->machine_name,
                        'line' => $log->workOrder?->productionLine?->name,
                        'category' => filled($event->category)
                            ? (string) $event->category
                            : (filled($log->downtime_category) ? (string) $log->downtime_category : 'Tanpa kategori'),
                        'minutes' => (int) $event->minutes,
                        'notes' => filled($event->cause_detail) ? $event->cause_detail : $log->issue_notes,
                        'part' => $event->machinePart?->name,
                        'detailed' => true,
                    ]);
                }

                if ((int) $log->downtime_minutes <= 0) {
                    return [];
                }

                return [[
                    'log_id' => $log->getKey(),
                    'date' => $log->log_date,
                    'shift' => $log->shift,
                    'machine' => $log->machine_name,
                    'line' => $log->workOrder?->productionLine?->name,
                    'category' => filled($log->downtime_category) ? (string) $log->downtime_category : 'Tanpa kategori',
                    'minutes' => (int) $log->downtime_minutes,
                    'notes' => $log->issue_notes,
                    'part' => null,
                    'detailed' => false,
                ]];
            })
            ->filter(fn (array $incident) => (int) $incident['minutes'] > 0)
            ->values();
    }

    /** @return Collection<int, ProductionDowntimeEvent> */
    public function getEventsProperty(): Collection
    {
        if ($this->eventCache !== null) {
            return $this->eventCache;
        }

        $ids = $this->logs->pluck('id');

        if ($ids->isEmpty()) {
            return $this->eventCache = collect();
        }

        return $this->eventCache = ProductionDowntimeEvent::query()
            ->with(['machinePart'])
            ->whereIn('production_log_id', $ids)
            ->where('minutes', '>', 0)
            ->get();
    }

    /** Cakupan rincian: berapa kejadian rinci vs laporan yang masih memakai isian tunggal. */
    public function getEventCoverageProperty(): array
    {
        $incidents = $this->incidents();
        $detailed = $incidents->where('detailed', true);
        $logIds = $incidents->pluck('log_id')->unique();

        return [
            'incidents' => $incidents->count(),
            'detailed_incidents' => $detailed->count(),
            'detail_logs' => $detailed->pluck('log_id')->unique()->count(),
            'logs_with_downtime' => $logIds->count(),
            'logs_without_detail' => $logIds->count() - $detailed->pluck('log_id')->unique()->count(),
        ];
    }

    /**
     * Ranking part mesin yang paling sering bermasalah (hanya dari kejadian rinci).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getPartsProperty(): array
    {
        $detailed = $this->incidents()->where('detailed', true)->whereNotNull('part');
        $totalMinutes = (float) $detailed->sum('minutes');

        $rows = $detailed
            ->groupBy(fn (array $incident) => $incident['part'].'|'.($incident['machine'] ?: 'Mesin tidak diisi'))
            ->map(function (Collection $group) use ($totalMinutes) {
                $first = $group->first();
                $minutes = (float) $group->sum('minutes');

                return [
                    'part' => $first['part'],
                    'machine' => $first['machine'] ?: 'Mesin tidak diisi',
                    'count' => $group->count(),
                    'minutes' => $minutes,
                    'share' => $totalMinutes > 0 ? $minutes / $totalMinutes : null,
                ];
            })
            ->values()
            ->all();

        usort($rows, fn (array $a, array $b) => [$b['count'], $b['minutes']] <=> [$a['count'], $a['minutes']]);

        return $rows;
    }

    /** @return Collection<int, ProductionLog> */
    public function getLogsProperty(): Collection
    {
        return $this->logCache ??= $this->filteredLogsQuery()
            ->orderBy('log_date')
            ->orderBy('shift')
            ->get();
    }

    /** @return array<string, mixed> */
    public function getStatsProperty(): array
    {
        $logs = $this->logs;
        $incidents = $this->incidents();
        $minutes = (float) $incidents->sum('minutes');
        $planned = $logs->count() * ProductionLog::SHIFT_MINUTES;

        return [
            'logs' => $logs->count(),
            'incidents' => $incidents->count(),
            'machines' => $incidents->pluck('machine')->filter()->unique()->count(),
            'minutes' => $minutes,
            'avg_minutes' => $incidents->isNotEmpty() ? $minutes / $incidents->count() : null,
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
        return $this->groupIncidents(
            fn (array $incident) => filled($incident['category']) ? (string) $incident['category'] : 'Tanpa kategori'
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function getByMachineProperty(): array
    {
        return $this->groupIncidents(
            fn (array $incident) => filled($incident['machine']) ? (string) $incident['machine'] : 'Mesin tidak diisi'
        );
    }

    /** @return array<int, array<string, mixed>> */
    public function getByLineProperty(): array
    {
        return $this->groupIncidents(
            fn (array $incident) => $incident['line'] ?: 'Lini tidak dikenal'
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
        $byMachine = $this->byMachine;
        $byCategory = $this->longest;

        $cells = [];
        foreach ($this->incidents() as $incident) {
            $machine = filled($incident['machine']) ? (string) $incident['machine'] : 'Mesin tidak diisi';
            $category = (string) $incident['category'];
            $cell = $cells[$machine][$category] ?? ['count' => 0, 'minutes' => 0.0];
            $cell['count']++;
            $cell['minutes'] += (int) $incident['minutes'];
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
        return $this->incidents()
            ->sortByDesc(fn (array $incident) => (int) $incident['minutes'])
            ->take(10)
            ->values()
            ->all();
    }

    /**
     * Pareto kendala dari catatan operator (`issue_notes`), dipisah per mesin.
     *
     * Catatan kosong tidak membentuk pareto (tidak bisa diurutkan), jadi
     * laporan tanpa catatan tetap terhitung di statistik tetapi tidak di sini.
     * Kumulatif dipakai untuk melihat berapa masalah yang menutup 80% downtime.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getParetoProperty(): array
    {
        $noted = $this->incidents()->filter(fn (array $incident) => filled($incident['notes']));
        $totalMinutes = (float) $noted->sum('minutes');

        $rows = $noted
            ->groupBy(fn (array $incident) => mb_strtolower(trim((string) $incident['notes']))
                .'|'.($incident['machine'] ?: 'Mesin tidak diisi'))
            ->map(function (Collection $group) use ($totalMinutes) {
                $first = $group->first();
                $minutes = (float) $group->sum('minutes');

                return [
                    'issue' => trim((string) $first['notes']),
                    'machine' => $first['machine'] ?: 'Mesin tidak diisi',
                    'count' => $group->count(),
                    'minutes' => $minutes,
                    'share' => $totalMinutes > 0 ? $minutes / $totalMinutes : null,
                ];
            })
            ->sortByDesc('minutes')
            ->values()
            ->all();

        $cumulative = 0.0;

        foreach ($rows as $index => $row) {
            $cumulative += (float) ($row['share'] ?? 0);
            $rows[$index]['cumulative'] = $cumulative;
        }

        return $rows;
    }

    /** Kejadian downtime yang tidak punya catatan sehingga tidak masuk pareto. */
    public function getParetoMissingProperty(): int
    {
        return $this->incidents()
            ->filter(fn (array $incident) => blank($incident['notes']))
            ->count();
    }

    /** Unduh analisa downtime sesuai filter yang sedang aktif. */
    public function exportExcel(): BinaryFileResponse
    {
        [$headings, $rows] = $this->exportTable();

        return $this->downloadExcel('Analisa Downtime', $headings, $rows, $this->exportFilename('downtime'));
    }

    public function exportPdf(): BinaryFileResponse
    {
        [$headings, $rows] = $this->exportTable();

        return $this->downloadPdf('Analisa Downtime', $headings, $rows, $this->exportFilename('downtime'));
    }

    /** @return array{0: array<int, string>, 1: array<int, array<int, mixed>>} */
    protected function exportTable(): array
    {
        $headings = ['Penyebab', 'Kejadian', 'Total menit', 'Rata-rata menit', 'Terlama (menit)', 'Porsi'];
        $rows = collect($this->byCategory)->map(fn (array $row) => [
            $row['label'],
            $row['count'],
            number_format((float) $row['minutes'], 0, ',', '.'),
            number_format((float) $row['avg'], 1, ',', '.'),
            $row['max'],
            $row['share'] === null ? 'n/a' : number_format((float) $row['share'] * 100, 1, ',', '.').'%',
        ])->all();

        return [$headings, $rows];
    }

    /**
     * @param  callable(array<string, mixed>): string  $labelOf
     * @return array<int, array<string, mixed>>
     */
    protected function groupIncidents(callable $labelOf): array
    {
        $incidents = $this->incidents();
        $totalMinutes = (float) $incidents->sum('minutes');

        return $incidents
            ->groupBy($labelOf)
            ->map(function (Collection $group, string $label) use ($totalMinutes) {
                $minutes = (float) $group->sum('minutes');
                $max = (int) $group->max(fn (array $incident) => (int) $incident['minutes']);

                return [
                    'label' => $label,
                    'count' => $group->count(),
                    'minutes' => $minutes,
                    'avg' => $group->isNotEmpty() ? $minutes / $group->count() : 0.0,
                    'max' => $max,
                    'share' => $totalMinutes > 0 ? $minutes / $totalMinutes : null,
                ];
            })
            ->sortByDesc('minutes')
            ->values()
            ->all();
    }
}
