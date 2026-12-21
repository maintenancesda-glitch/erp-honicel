<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\ExportsReportTables;
use App\Filament\Concerns\HasNoPeriodFilter;
use App\Filament\Concerns\HasReportAccess;
use App\Models\ProductionLine;
use App\Models\WorkOrder;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Simulator parameter speed, efisiensi, jam kerja, dan SDM per lini produksi.
 *
 * Tujuannya menjawab pertanyaan pimpinan "kalau speed dinaikkan / SDM
 * ditambah / jam kerja ditambah, PO aktif selesai kapan?". Angka dasar diambil
 * dari master Lini Produksi (speed standar, efisiensi, jam/hari, SDM standar)
 * dan dari estimasi SPK (est_lead_time_hours, est_man_hours) yang sudah
 * dihitung kalkulator HPP saat SPK dibuat. Halaman ini tidak mengubah master;
 * semua perubahan hanya berlaku di simulasi.
 */
class CapacitySimulator extends Page
{
    use ExportsReportTables;
    use HasNoPeriodFilter;
    use HasReportAccess;

    protected static ?string $navigationIcon = 'heroicon-o-calculator';

    protected static ?string $navigationGroup = 'Perencanaan & Produksi';

    protected static ?string $navigationLabel = 'Simulasi Kapasitas';

    protected static ?int $navigationSort = 14;

    protected static ?string $title = 'Simulasi Speed, SDM & Kapasitas Lini';

    protected static string $view = 'filament.pages.capacity-simulator';

    /** SPK yang masih punya sisa pekerjaan. */
    public const ACTIVE_STATUSES = ['APPROVED', 'IN_PROGRESS', 'PARTIAL'];

    /**
     * Parameter simulasi per lini: speed, efficiency (%), hours (jam/hari), sdm.
     *
     * @var array<int|string, array{speed: float, efficiency: float, hours: float, sdm: int}>
     */
    public array $params = [];

    public function mount(): void
    {
        $this->resetParams();
    }

    /** Kembalikan seluruh parameter ke angka master lini produksi. */
    public function resetParams(): void
    {
        $this->params = [];

        foreach (ProductionLine::query()->orderBy('name')->get() as $line) {
            $this->params[$line->id] = [
                'speed' => (float) ($line->speed_avg ?? 0),
                'efficiency' => (float) ($line->efficiency_pct ?? 85),
                'hours' => (float) ($line->hours_per_day ?? 8),
                'sdm' => max(1, (int) ($line->standard_sdm ?? 1)),
            ];
        }
    }

    /** Satuan kapasitas mengikuti satuan speed master tiap proses. */
    public static function capacityUnit(?string $process): string
    {
        return match ($process) {
            'ECK' => 'potong/hari',
            'PRESS' => 'kg/hari',
            'ASSEMBLING' => 'set/hari',
            default => 'm/hari',
        };
    }

    /**
     * Kapasitas efektif per hari untuk satu lini dengan parameter simulasi.
     *
     * @return array{value: float, unit: string, note: ?string}
     */
    protected function capacity(ProductionLine $line, float $speed, float $eff, float $hours): array
    {
        $unit = self::capacityUnit($line->process_type);

        if ($line->process_type === 'ASSEMBLING') {
            $minutesPerSet = (float) config('honeycomb.sim_params.asm_time_per_set', 4.5);

            if ($minutesPerSet <= 0) {
                return ['value' => 0.0, 'unit' => $unit, 'note' => 'Waktu rakit per set belum diisi.'];
            }

            return [
                'value' => (60 / $minutesPerSet) * $hours * $eff,
                'unit' => $unit,
                'note' => '1 set per '.number_format($minutesPerSet, 1, ',', '.').' menit',
            ];
        }

        if ($speed <= 0) {
            return ['value' => 0.0, 'unit' => $unit, 'note' => 'Speed standar lini belum diisi.'];
        }

        return ['value' => $speed * 60 * $hours * $eff, 'unit' => $unit, 'note' => null];
    }

    /**
     * Baris per lini: parameter simulasi, kapasitas/hari, dan estimasi hari
     * untuk menyelesaikan seluruh SPK aktif di lini tersebut.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getRowsProperty(): array
    {
        $orders = $this->activeOrders()->groupBy('production_line_id');

        return ProductionLine::query()
            ->orderBy('name')
            ->get()
            ->map(function (ProductionLine $line) use ($orders) {
                $param = $this->params[$line->id] ?? [];
                $speed = (float) ($param['speed'] ?? 0);
                $effPct = max(0.0, min(100.0, (float) ($param['efficiency'] ?? 0)));
                $eff = $effPct / 100;
                $hours = max(0.0, (float) ($param['hours'] ?? 0));
                $sdm = max(1, (int) ($param['sdm'] ?? 1));
                $baseSpeed = (float) $line->speed_avg;

                /** @var Collection<int, WorkOrder> $lineOrders */
                $lineOrders = $orders->get($line->id, collect());
                $machineHours = (float) $lineOrders->sum(fn (WorkOrder $wo) => (float) $wo->est_lead_time_hours);
                $manHours = (float) $lineOrders->sum(fn (WorkOrder $wo) => (float) $wo->est_man_hours);

                // Speed di atas standar mempercepat pekerjaan, di bawah standar memperlambat.
                $speedRatio = $baseSpeed > 0 ? $speed / $baseSpeed : 1.0;
                $effectiveHours = $hours * $eff * $speedRatio;
                $machineDays = $effectiveHours > 0 ? $machineHours / $effectiveHours : null;
                $sdmDays = ($sdm * $hours) > 0 ? $manHours / ($sdm * $hours) : null;

                $days = collect([$machineDays, $sdmDays])->filter(fn ($value) => $value !== null)->max();
                $limiter = match (true) {
                    $machineDays === null && $sdmDays === null => null,
                    $sdmDays === null => 'Mesin',
                    $machineDays === null => 'SDM',
                    $sdmDays > $machineDays => 'SDM',
                    default => 'Mesin',
                };

                $capacity = $this->capacity($line, $speed, $eff, $hours);

                return [
                    'id' => $line->id,
                    'name' => $line->name,
                    'process_type' => $line->process_type,
                    'base_speed' => $baseSpeed,
                    'speed' => $speed,
                    'efficiency' => $effPct,
                    'hours' => $hours,
                    'sdm' => $sdm,
                    'capacity' => $capacity['value'],
                    'capacity_unit' => $capacity['unit'],
                    'capacity_note' => $capacity['note'],
                    'speed_ratio' => $speedRatio,
                    'orders' => $lineOrders->count(),
                    'remaining_qty' => (float) $lineOrders->sum(fn (WorkOrder $wo) => $this->remainingQty($wo)),
                    'machine_hours' => $machineHours,
                    'man_hours' => $manHours,
                    'days' => $days,
                    'limiter' => $limiter,
                    'finish_date' => $days === null ? null : now()->addWeekdays((int) ceil($days)),
                ];
            })
            ->all();
    }

    /**
     * Daftar SPK aktif beserta perkiraan selesai memakai parameter simulasi
     * lini masing-masing.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getOrderRowsProperty(): array
    {
        return $this->activeOrders()
            ->map(function (WorkOrder $workOrder) {
                $line = $workOrder->productionLine;
                $param = $line ? ($this->params[$line->id] ?? []) : [];
                $speed = (float) ($param['speed'] ?? 0);
                $eff = max(0.0, min(100.0, (float) ($param['efficiency'] ?? 0))) / 100;
                $hours = max(0.0, (float) ($param['hours'] ?? 0));
                $sdm = max(1, (int) ($param['sdm'] ?? 1));
                $baseSpeed = (float) ($line?->speed_avg ?? 0);
                $speedRatio = $baseSpeed > 0 ? $speed / $baseSpeed : 1.0;

                $effectiveHours = $hours * $eff * $speedRatio;
                $machineDays = $effectiveHours > 0 && (float) $workOrder->est_lead_time_hours > 0
                    ? (float) $workOrder->est_lead_time_hours / $effectiveHours
                    : null;
                $sdmDays = ($sdm * $hours) > 0 && (float) $workOrder->est_man_hours > 0
                    ? (float) $workOrder->est_man_hours / ($sdm * $hours)
                    : null;
                $days = collect([$machineDays, $sdmDays])->filter(fn ($value) => $value !== null)->max();

                return [
                    'number' => $workOrder->number,
                    'description' => $workOrder->description,
                    'line_name' => $line?->name,
                    'status' => $workOrder->status,
                    'unit' => $workOrder->unit,
                    'target_qty' => (float) $workOrder->target_qty,
                    'produced_qty' => (float) $workOrder->produced_qty,
                    'remaining_qty' => $this->remainingQty($workOrder),
                    'scheduled_date' => $workOrder->scheduled_date,
                    'lead_hours' => (float) $workOrder->est_lead_time_hours,
                    'man_hours' => (float) $workOrder->est_man_hours,
                    'days' => $days,
                    'finish_date' => $days === null ? null : now()->addWeekdays((int) ceil($days)),
                ];
            })
            ->sortByDesc(fn (array $row) => $row['days'] ?? -1)
            ->values()
            ->all();
    }

    /** Ringkasan seluruh simulasi untuk strip KPI. */
    public function getSummaryProperty(): array
    {
        $rows = collect($this->rows);
        $orders = collect($this->orderRows);

        return [
            'lines' => $rows->count(),
            'orders' => $orders->count(),
            'machine_hours' => (float) $orders->sum('lead_hours'),
            'man_hours' => (float) $orders->sum('man_hours'),
            'longest_days' => $orders->pluck('days')->filter()->max(),
            'finish_date' => $orders->pluck('finish_date')->filter()->max(),
        ];
    }

    /** @return Collection<int, WorkOrder> */
    protected function activeOrders(): Collection
    {
        return WorkOrder::query()
            ->with('productionLine')
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->orderBy('scheduled_date')
            ->get();
    }

    protected function remainingQty(WorkOrder $workOrder): float
    {
        return max(0.0, (float) $workOrder->target_qty - (float) $workOrder->produced_qty);
    }

    /** Unduh simulasi kapasitas per lini memakai parameter yang sedang aktif. */
    public function exportExcel(): BinaryFileResponse
    {
        [$headings, $rows] = $this->exportTable();

        return $this->downloadExcel('Simulasi Kapasitas Lini', $headings, $rows, $this->exportFilename('simulasi-kapasitas'));
    }

    public function exportPdf(): BinaryFileResponse
    {
        [$headings, $rows] = $this->exportTable();

        return $this->downloadPdf(
            'Simulasi Kapasitas Lini',
            $headings,
            $rows,
            $this->exportFilename('simulasi-kapasitas'),
            'Simulasi memakai speed, efisiensi, jam kerja, dan SDM yang sedang aktif di halaman; master lini produksi tidak diubah. Estimasi hari memakai jam mesin dan jam orang dari SPK aktif, tanggal selesai melewati Sabtu–Minggu.',
        );
    }

    /** @return array{0: array<int, string>, 1: array<int, array<int, mixed>>} */
    protected function exportTable(): array
    {
        $headings = [
            'Lini', 'Proses', 'Speed standar', 'Speed simulasi', 'Efisiensi (%)', 'Jam/hari', 'SDM',
            'Kapasitas/hari', 'Satuan kapasitas', 'Catatan kapasitas', 'SPK aktif', 'Sisa qty',
            'Jam mesin', 'Jam orang', 'Estimasi hari', 'Penghambat', 'Perkiraan selesai',
        ];

        $num = fn ($value) => number_format((float) $value, 0, ',', '.');
        $dec = fn ($value) => number_format((float) $value, 1, ',', '.');

        $rows = collect($this->rows)->map(fn (array $row) => [
            $row['name'],
            $row['process_type'] ?: 'LAIN',
            $dec($row['base_speed']),
            $dec($row['speed']),
            $num($row['efficiency']),
            $dec($row['hours']),
            $num($row['sdm']),
            $num($row['capacity']),
            $row['capacity_unit'],
            $row['capacity_note'] ?? '—',
            $num($row['orders']),
            $num($row['remaining_qty']),
            $dec($row['machine_hours']),
            $dec($row['man_hours']),
            $row['days'] === null ? 'n/a' : $dec($row['days']).' hari',
            $row['limiter'] ?? '—',
            $row['finish_date']?->format('d/m/Y') ?? '—',
        ])->all();

        return [$headings, $rows];
    }
}
