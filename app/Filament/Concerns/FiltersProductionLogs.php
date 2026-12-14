<?php

namespace App\Filament\Concerns;

use App\Models\Machine;
use App\Models\ProductionLine;
use App\Models\ProductionLog;
use App\Services\ReportPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Filter bersama halaman laporan produksi (OEE, rekap produksi, downtime).
 *
 * Hanya laporan berstatus POSTED yang dihitung, karena laporan draft belum
 * mengubah stok dan masih bisa diubah operator.
 */
trait FiltersProductionLogs
{
    /** daily|weekly|monthly|yearly */
    public string $granularity = 'monthly';

    /** Tanggal acuan di dalam periode (format Y-m-d). */
    public string $anchor = '';

    /** Nama mesin, atau 'ALL'. */
    public string $machine = 'ALL';

    /** ID lini produksi, atau 'ALL'. */
    public string $line = 'ALL';

    /** SHIFT_1|SHIFT_2|SHIFT_3, atau 'ALL'. */
    public string $shift = 'ALL';

    public function mountProductionFilters(): void
    {
        $this->anchor = now()->toDateString();
    }

    public function getPeriodProperty(): ReportPeriod
    {
        return ReportPeriod::make($this->granularity, $this->anchor);
    }

    public function getPeriodLabelProperty(): string
    {
        return $this->period->label();
    }

    /** @return array<string, string> */
    public function getGranularityOptionsProperty(): array
    {
        return ReportPeriod::GRANULARITIES;
    }

    /** @return array<string, string> */
    public function getShiftOptionsProperty(): array
    {
        return [
            'ALL' => 'Semua shift',
            'SHIFT_1' => 'Shift 1 (00:00-08:00)',
            'SHIFT_2' => 'Shift 2 (08:00-16:00)',
            'SHIFT_3' => 'Shift 3 (16:00-24:00)',
        ];
    }

    /** @return array<string, string> */
    public function getLineOptionsProperty(): array
    {
        return ['ALL' => 'Semua lini'] + ProductionLine::query()
            ->orderBy('name')
            ->pluck('name', 'id')
            ->mapWithKeys(fn (string $name, $id) => [(string) $id => $name])
            ->all();
    }

    /** Pilihan mesin dari laporan posted pada periode terpilih. */
    public function getMachineOptionsProperty(): array
    {
        [$start, $end] = $this->period->bounds();

        return ['ALL' => 'Semua mesin'] + ProductionLog::query()
            ->where('status', 'POSTED')
            ->whereBetween('log_date', [$start, $end])
            ->whereNotNull('machine_name')
            ->where('machine_name', '!=', '')
            ->distinct()
            ->orderBy('machine_name')
            ->pluck('machine_name', 'machine_name')
            ->all();
    }

    /**
     * Query laporan produksi terposting sesuai filter halaman.
     *
     * Filter lini mencocokkan lini pada SPK maupun nama mesin yang terdaftar
     * di lini tersebut, karena laporan lama hanya menyimpan nama mesin.
     */
    protected function filteredLogsQuery(): Builder
    {
        [$start, $end] = $this->period->bounds();
        $lineId = $this->line;

        return ProductionLog::query()
            ->with(['workOrder.productionLine'])
            ->where('status', 'POSTED')
            ->whereBetween('log_date', [$start, $end])
            ->when($this->machine !== 'ALL', fn (Builder $query) => $query->where('machine_name', $this->machine))
            ->when($this->shift !== 'ALL', fn (Builder $query) => $query->where('shift', $this->shift))
            ->when($this->line !== 'ALL', function (Builder $query) use ($lineId) {
                /** @var Collection<int, string> $names */
                $names = Machine::query()
                    ->where('production_line_id', $lineId)
                    ->pluck('name');

                $lineName = ProductionLine::query()->whereKey($lineId)->value('name');

                if (filled($lineName)) {
                    $names->push($lineName);
                }

                $query->where(function (Builder $inner) use ($lineId, $names) {
                    $inner->whereHas('workOrder', fn (Builder $workOrder) => $workOrder
                        ->where('production_line_id', $lineId));

                    if ($names->isNotEmpty()) {
                        $inner->orWhereIn('machine_name', $names->unique()->values()->all());
                    }
                });
            });
    }
}
