<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\ExportsReportTables;
use App\Filament\Concerns\FiltersProductionLogs;
use App\Filament\Concerns\HasReportAccess;
use App\Models\Machine;
use App\Models\PressBsForm;
use App\Models\ProductionLine;
use App\Models\ProductionLog;
use App\Services\OeeService;
use Carbon\Carbon;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Laporan hasil mesin Press BS (press ball) untuk menghitung total sampah.
 *
 * Laporan ini menjawab dua pertanyaan shift: berapa banyak waste produksi
 * yang harus dipress, dan berapa ball yang sudah dihasilkan (yang nantinya
 * dijual). Dua sisi angkanya datang dari dua sumber yang berbeda:
 *
 *  - sisi WASTE (wajib press / curah) dari laporan produksi berstatus Diposting,
 *    memakai aturan yang sama dengan panel Waste/BS halaman OEE
 *    (OeeService::wasteBreakdown()) supaya tidak ada dua versi hitungan;
 *  - sisi BALL (sudah dipress) dari Form Press BS yang diisi manual operator,
 *    sehingga angka laporan sama persis dengan dokumen yang dicetak.
 */
class PressBsReport extends Page
{
    use ExportsReportTables;
    use FiltersProductionLogs;
    use HasReportAccess;

    protected static ?string $navigationIcon = 'heroicon-o-scale';

    protected static ?string $navigationGroup = 'Perencanaan & Produksi';

    protected static ?string $navigationLabel = 'Laporan Press BS';

    protected static ?int $navigationSort = 17;

    protected static ?string $title = 'Laporan Press BS — Total Sampah & Hasil Ball';

    protected static string $view = 'filament.pages.press-bs-report';

    /** @var Collection<int, ProductionLog>|null */
    protected ?Collection $logCache = null;

    /** @var Collection<int, PressBsForm>|null */
    protected ?Collection $formCache = null;

    /** @var array<string, mixed>|null */
    protected ?array $summaryCache = null;

    /** @var array<int, array<string, mixed>>|null */
    protected ?array $pressRowsCache = null;

    /** @var array<int, array<string, mixed>>|null */
    protected ?array $wasteRowsCache = null;

    /** @var array<int, array<string, mixed>>|null */
    protected ?array $dailyRowsCache = null;

    public function mount(): void
    {
        $this->mountProductionFilters();
    }

    /** Filter berubah -> seluruh tabel dihitung ulang. */
    public function updated(string $property): void
    {
        $this->logCache = null;
        $this->formCache = null;
        $this->summaryCache = null;
        $this->pressRowsCache = null;
        $this->wasteRowsCache = null;
        $this->dailyRowsCache = null;
    }

    /**
     * Ringkasan periode: total sampah, yang sudah dipress, dan antrean.
     *
     * @return array<string, mixed>
     */
    public function getSummaryProperty(): array
    {
        if ($this->summaryCache !== null) {
            return $this->summaryCache;
        }

        $service = app(OeeService::class);
        $breakdown = $service->wasteBreakdown($this->logs());
        $pressable = $breakdown['pressable_kg'];

        // Sisi ball dihitung dari Form Press BS (diisi manual operator),
        // bukan dari laporan produksi mesin Press.
        $forms = $this->forms();
        $pressed = round($forms->sum(fn (PressBsForm $form) => $form->totalKg()), 4);
        $balls = (int) $forms->sum(fn (PressBsForm $form) => $form->totalBalls());

        return $this->summaryCache = [
            'logs' => $this->logs()->count(),
            'press_forms' => $forms->count(),
            'pressable_kg' => $pressable,
            'pressed_kg' => $pressed,
            'pressed_balls' => $balls,
            'unpressed_kg' => max(0.0, $pressable - $pressed),
            'siku_kg' => $breakdown['siku_kg'],
            'core_kg' => $breakdown['core_kg'],
            'curah_kg' => $breakdown['siku_kg'] + $breakdown['core_kg'],
            'total_waste_kg' => $pressable + $breakdown['siku_kg'] + $breakdown['core_kg'],
            'sold_kg' => $service->soldWasteKg($this->period->bounds()),
            'progress' => $pressable > 0 ? $pressed / $pressable : null,
            'kg_per_ball' => $balls > 0 ? $pressed / $balls : null,
        ];
    }

    /**
     * Rekap harian: waste masuk vs ball yang dipress, plus antrean kumulatif.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getDailyRowsProperty(): array
    {
        if ($this->dailyRowsCache !== null) {
            return $this->dailyRowsCache;
        }

        $service = app(OeeService::class);
        $rows = [];
        $cumPressable = 0.0;
        $cumPressed = 0.0;
        $cumCurah = 0.0;

        $byDate = $this->logs()
            ->groupBy(fn (ProductionLog $log) => $log->log_date->toDateString())
            ->sortKeys();

        // Tanggal yang hanya punya Form Press BS (tanpa laporan shift) tetap
        // muncul, supaya ball yang diketik operator tidak hilang dari rekap.
        $formByDate = $this->forms()
            ->groupBy(fn (PressBsForm $form) => $form->log_date->toDateString())
            ->sortKeys();

        $dates = $byDate->keys()
            ->merge($formByDate->keys())
            ->unique()
            ->sort()
            ->values();

        foreach ($dates as $date) {
            $dayLogs = $byDate->get($date, collect());
            $dayForms = $formByDate->get($date, collect());

            $breakdown = $service->wasteBreakdown($dayLogs);
            $dayPressed = round($dayForms->sum(fn (PressBsForm $form) => $form->totalKg()), 4);
            $dayBalls = (int) $dayForms->sum(fn (PressBsForm $form) => $form->totalBalls());

            $cumPressable += $breakdown['pressable_kg'];
            $cumPressed += $dayPressed;
            $cumCurah += $breakdown['siku_kg'] + $breakdown['core_kg'];

            $rows[] = [
                'date' => $date,
                'press_forms' => $dayForms->count(),
                'balls' => $dayBalls,
                'pressed_kg' => $dayPressed,
                'pressable_kg' => $breakdown['pressable_kg'],
                'curah_kg' => $breakdown['siku_kg'] + $breakdown['core_kg'],
                'cum_pressable_kg' => $cumPressable,
                'cum_pressed_kg' => $cumPressed,
                'queue_kg' => max(0.0, $cumPressable - $cumPressed),
            ];
        }

        return $this->dailyRowsCache = $rows;
    }

    /**
     * Rincian tiap Form Press BS pada periode ini (diisi manual operator).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getPressRowsProperty(): array
    {
        if ($this->pressRowsCache !== null) {
            return $this->pressRowsCache;
        }

        return $this->pressRowsCache = $this->forms()
            ->map(fn (PressBsForm $form) => [
                'id' => $form->getKey(),
                'date' => $form->log_date->toDateString(),
                'shift' => str_replace('_', ' ', (string) $form->shift),
                'machine' => (string) $form->machine_name,
                'operator' => (string) $form->operator_name,
                'balls' => $form->totalBalls(),
                'kg' => $form->totalKg(),
                'kg_per_ball' => $form->kgPerBall(),
                'notes' => (string) ($form->notes ?: ''),
            ])
            ->sortBy([['date', 'asc'], ['shift', 'asc'], ['machine', 'asc']])
            ->values()
            ->all();
    }

    /**
     * Waste masuk per mesin: sumber bahan press pada periode ini.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getWasteRowsProperty(): array
    {
        if ($this->wasteRowsCache !== null) {
            return $this->wasteRowsCache;
        }

        $service = app(OeeService::class);

        $rows = $this->logs()
            ->reject(fn (ProductionLog $log) => $this->processOf($log) === 'PRESS')
            ->groupBy(fn (ProductionLog $log) => (string) ($log->machine_name ?: 'Tanpa nama mesin'))
            ->map(function (Collection $group, string $machine) use ($service) {
                $breakdown = $service->wasteBreakdown($group);

                return [
                    'machine' => $machine,
                    'process' => $service->processLabel($this->processOf($group->first())),
                    'logs' => $group->count(),
                    'pressable_kg' => $breakdown['pressable_kg'],
                    'siku_kg' => $breakdown['siku_kg'],
                    'core_kg' => $breakdown['core_kg'],
                    'total_kg' => $breakdown['pressable_kg'] + $breakdown['siku_kg'] + $breakdown['core_kg'],
                ];
            })
            ->sortByDesc('total_kg')
            ->values()
            ->all();

        return $this->wasteRowsCache = $rows;
    }

    /** Unduh rekap harian + baris total periode. */
    public function exportExcel(): BinaryFileResponse
    {
        [$headings, $rows] = $this->exportTable();

        return $this->downloadExcel('Laporan Press BS', $headings, $rows, $this->exportFilename('press-bs'));
    }

    public function exportPdf(): BinaryFileResponse
    {
        [$headings, $rows] = $this->exportTable();

        return $this->downloadPdf(
            'Laporan Press BS',
            $headings,
            $rows,
            $this->exportFilename('press-bs'),
            $this->exportNotes(),
        );
    }

    /** @return array{0: array<int, string>, 1: array<int, array<int, mixed>>} */
    protected function exportTable(): array
    {
        $kg = fn ($value) => number_format((float) $value, 2, ',', '.');
        $num = fn ($value) => number_format((float) $value, 0, ',', '.');

        $headings = [
            'Tanggal', 'Form press', 'Hasil ball', 'Dipress (kg)', 'Waste wajib press (kg)',
            'Waste curah (kg)', 'Antrean kumulatif (kg)',
        ];

        $rows = collect($this->dailyRows)->map(fn (array $row) => [
            Carbon::parse($row['date'])->format('d/m/Y'),
            $num($row['press_forms']),
            $num($row['balls']),
            $kg($row['pressed_kg']),
            $kg($row['pressable_kg']),
            $kg($row['curah_kg']),
            $kg($row['queue_kg']),
        ])->all();

        $rows[] = [
            'TOTAL periode',
            $num($this->summary['press_forms']),
            $num($this->summary['pressed_balls']),
            $kg($this->summary['pressed_kg']),
            $kg($this->summary['pressable_kg']),
            $kg($this->summary['curah_kg']),
            $kg($this->summary['unpressed_kg']),
        ];

        return [$headings, $rows];
    }

    /** Catatan kaki PDF: aturan hitung + angka ringkas periode. */
    protected function exportNotes(): string
    {
        $kg = fn ($value) => number_format((float) $value, 2, ',', '.');
        $summary = $this->summary;

        return 'Total sampah periode '.$kg($summary['total_waste_kg']).' kg = wajib press '
            .$kg($summary['pressable_kg']).' kg + curah '.$kg($summary['curah_kg'])
            .' kg (siku '.$kg($summary['siku_kg']).' kg, core '.$kg($summary['core_kg'])
            .' kg). Sudah dipress '.$kg($summary['pressed_kg']).' kg / '
            .number_format((float) $summary['pressed_balls'], 0, ',', '.')
            .' ball dari '.number_format((float) $summary['press_forms'], 0, ',', '.')
            .' Form Press BS, sisa antrean '.$kg($summary['unpressed_kg'])
            .' kg, sudah dijual (stok keluar) '.$kg($summary['sold_kg']).' kg. '
            .'Sisi waste memakai laporan produksi berstatus Diposting; sisi ball memakai Form Press BS yang diisi manual operator.';
    }

    /** @return Collection<int, ProductionLog> */
    protected function logs(): Collection
    {
        return $this->logCache ??= $this->filteredLogsQuery()
            ->orderBy('log_date')
            ->orderBy('shift')
            ->get();
    }

    /**
     * Form Press BS pada periode & filter yang sama dengan laporan produksi.
     *
     * Filter lini diterapkan lewat nama mesin (form tidak menyimpan SPK),
     * jadi form hanya ikut tersaring bila mesinnya terdaftar di lini itu.
     *
     * @return Collection<int, PressBsForm>
     */
    protected function forms(): Collection
    {
        if ($this->formCache !== null) {
            return $this->formCache;
        }

        [$start, $end] = $this->period->bounds();

        return $this->formCache = PressBsForm::query()
            ->whereBetween('log_date', [$start, $end])
            ->when($this->machine !== 'ALL', fn ($query) => $query->where('machine_name', $this->machine))
            ->when($this->shift !== 'ALL', fn ($query) => $query->where('shift', $this->shift))
            ->when($this->line !== 'ALL', function ($query) {
                $names = Machine::query()
                    ->where('production_line_id', $this->line)
                    ->pluck('name');

                $lineName = ProductionLine::query()->whereKey($this->line)->value('name');

                if (filled($lineName)) {
                    $names->push($lineName);
                }

                $query->whereIn('machine_name', $names->unique()->values()->all());
            })
            ->orderBy('log_date')
            ->orderBy('shift')
            ->orderBy('machine_name')
            ->get();
    }

    /**
     * Pilihan mesin: gabungan mesin pada laporan terposting dan Form Press BS,
     * supaya mesin yang hanya muncul di form tetap bisa dipilih.
     *
     * @return array<string, string>
     */
    public function getMachineOptionsProperty(): array
    {
        [$start, $end] = $this->period->bounds();

        $fromLogs = ProductionLog::query()
            ->where('status', 'POSTED')
            ->whereBetween('log_date', [$start, $end])
            ->whereNotNull('machine_name')
            ->where('machine_name', '!=', '')
            ->pluck('machine_name');

        $fromForms = PressBsForm::query()
            ->whereBetween('log_date', [$start, $end])
            ->pluck('machine_name');

        return ['ALL' => 'Semua mesin'] + $fromLogs
            ->concat($fromForms)
            ->filter(fn (string $name) => filled($name))
            ->unique()
            ->sort()
            ->values()
            ->mapWithKeys(fn (string $name) => [$name => $name])
            ->all();
    }

    /** Jenis proses sebuah laporan: dari SPK/lini, atau ditebak dari nama mesin. */
    protected function processOf(ProductionLog $log): string
    {
        return $log->workOrder?->productionLine?->process_type
            ?: app(OeeService::class)->processTypeFromName((string) $log->machine_name)
            ?: 'OTHER';
    }
}
