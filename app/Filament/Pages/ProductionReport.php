<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\FiltersProductionLogs;
use App\Filament\Concerns\HasReportAccess;
use App\Models\ProductionLog;
use Filament\Pages\Page;
use Illuminate\Support\Collection;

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
    use FiltersProductionLogs;
    use HasReportAccess;

    protected static ?string $navigationIcon = 'heroicon-o-chart-pie';

    protected static ?string $navigationGroup = 'Perencanaan & Produksi';

    protected static ?string $navigationLabel = 'Rekap Produksi';

    protected static ?int $navigationSort = 11;

    protected static ?string $title = 'Rekap Produksi, Material & Utilitas';

    protected static string $view = 'filament.pages.production-report';

    /** machine|line|shift|total */
    public string $groupBy = 'machine';

    /** @var array<int, array>|null */
    protected ?array $rowCache = null;

    public function mount(): void
    {
        $this->mountProductionFilters();
    }

    /** Filter berubah -> rekap dihitung ulang. */
    public function updated(string $property): void
    {
        $this->rowCache = null;
    }

    /** @return array<string, string> */
    public function getGroupByOptionsProperty(): array
    {
        return [
            'machine' => 'Per mesin',
            'line' => 'Per lini produksi',
            'shift' => 'Per shift',
            'total' => 'Total periode',
        ];
    }

    /** @return array<int, array> */
    public function getRowsProperty(): array
    {
        if ($this->rowCache !== null) {
            return $this->rowCache;
        }

        $label = fn (ProductionLog $log) => match ($this->groupBy) {
            'line' => $log->workOrder?->productionLine?->name ?: 'Lini tidak dikenal',
            'shift' => filled($log->shift) ? str_replace('_', ' ', (string) $log->shift) : 'Shift tidak diisi',
            'total' => 'Total periode',
            default => filled($log->machine_name) ? (string) $log->machine_name : 'Mesin tidak dikenal',
        };

        return $this->rowCache = $this->filteredLogsQuery()
            ->orderBy('log_date')
            ->get()
            ->groupBy($label)
            ->map(fn (Collection $logs, string $groupLabel) => $this->buildRow($logs, $groupLabel))
            ->values()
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
