<?php

namespace App\Filament\Concerns;

use App\Services\PaymentService;
use App\Services\ReportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Dasar laporan aging piutang (AR) dan hutang (AP).
 *
 * Umur tagihan dihitung dari jatuh tempo vs hari ini, bukan dari status
 * dokumen, sehingga laporan tetap akurat walau command `documents:mark-overdue`
 * belum jalan. Subclass tinggal menyediakan dokumen belum lunas dan
 * label pihaknya (customer/supplier).
 */
trait AgingReport
{
    use ExportsReportTables;

    public string $granularity = 'monthly';

    public string $anchor = '';

    /** Id customer/supplier yang difilter; kosong = semua. */
    public string $party = '';

    /** @var Collection<int, array<string, mixed>>|null */
    protected ?array $rowCache = null;

    /** @var array<string, mixed>|null */
    protected ?array $statsCache = null;

    /** Tagihan belum lunas yang menjadi sumber laporan. */
    abstract protected function unpaidDocuments(): Collection;

    /** Label pihak untuk tabel & filter, mis. "Customer" / "Supplier". */
    abstract public function partyLabel(): string;

    /** @return array<string, string> */
    abstract public function partyOptions(): array;

    abstract protected function reportTitle(): string;

    public function updated(string $property): void
    {
        $this->rowCache = null;
        $this->statsCache = null;
    }

    public function getPeriodProperty(): ReportPeriod
    {
        return ReportPeriod::make($this->granularity, $this->anchor ?: null);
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

    /**
     * Baris laporan per tagihan, sudah dihitung sisa & umurnya.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function getRowsProperty(): Collection
    {
        if ($this->rowCache !== null) {
            return collect($this->rowCache);
        }

        $today = CarbonImmutable::today();
        $period = $this->period;
        [$start, $end] = $period->bounds();

        $rows = $this->unpaidDocuments()
            ->filter(function ($document) use ($start, $end) {
                $date = $document->invoice_date ?? $document->due_date;

                if ($date === null) {
                    return true;
                }

                $dateString = $date->toDateString();

                return $dateString >= substr($start, 0, 10) && $dateString <= substr($end, 0, 10);
            })
            ->filter(function ($document) {
                if (blank($this->party)) {
                    return true;
                }

                $partyId = $document->customer_id ?? $document->supplier_id;

                return (string) $partyId === $this->party;
            })
            ->map(function ($document) use ($today) {
                $paid = app(PaymentService::class)->paidAmount($document);
                $total = (float) $document->total;
                $remaining = max(0, $total - $paid);

                $due = $document->due_date ?? $document->invoice_date;
                $daysOverdue = $due !== null && $due->lte($today)
                    ? (int) $due->diffInDays($today)
                    : null;

                return [
                    'id' => $document->getKey(),
                    'number' => $document->number,
                    'party' => $this->partyName($document),
                    'date' => $document->invoice_date,
                    'due' => $document->due_date,
                    'days_overdue' => $daysOverdue,
                    'bucket' => self::bucketOf($daysOverdue),
                    'total' => $total,
                    'paid' => $paid,
                    'remaining' => $remaining,
                    'status' => $document->status,
                ];
            })
            ->sortBy([['party', 'asc'], ['due', 'asc']])
            ->values();

        $this->rowCache = $rows->all();

        return $rows;
    }

    /** @return array<string, float|int> */
    public function getStatsProperty(): array
    {
        if ($this->statsCache !== null) {
            return $this->statsCache;
        }

        $rows = $this->rows;

        $sumByBucket = fn (string $bucket): float => (float) $rows
            ->where('bucket', $bucket)
            ->sum('remaining');

        return $this->statsCache = [
            'count' => $rows->count(),
            'total' => (float) $rows->sum('remaining'),
            'paid' => (float) $rows->sum('paid'),
            'not_due' => (float) $rows->where('bucket', 'not_due')->sum('remaining'),
            'overdue' => (float) $rows->where('bucket', '!=', 'not_due')->sum('remaining'),
            'b0_30' => $sumByBucket('0-30'),
            'b31_60' => $sumByBucket('31-60'),
            'b61_90' => $sumByBucket('61-90'),
            'b90plus' => $sumByBucket('>90'),
        ];
    }

    /** Baris dirapatkan per pihak (customer/supplier) untuk tabel ringkas. */
    public function getGroupedRowsProperty(): Collection
    {
        return $this->rows
            ->groupBy('party')
            ->map(fn (Collection $group, string $party): array => [
                'party' => $party,
                'count' => $group->count(),
                'total' => (float) $group->sum('total'),
                'paid' => (float) $group->sum('paid'),
                'remaining' => (float) $group->sum('remaining'),
                'b0_30' => (float) $group->where('bucket', '0-30')->sum('remaining'),
                'b31_60' => (float) $group->where('bucket', '31-60')->sum('remaining'),
                'b61_90' => (float) $group->where('bucket', '61-90')->sum('remaining'),
                'b90plus' => (float) $group->where('bucket', '>90')->sum('remaining'),
                'not_due' => (float) $group->where('bucket', 'not_due')->sum('remaining'),
                'oldest' => $group->max('days_overdue'),
            ])
            ->sortByDesc('remaining')
            ->values();
    }

    public function exportExcel(): BinaryFileResponse
    {
        [$headings, $rows] = $this->exportTable();

        return $this->downloadExcel($this->reportTitle(), $headings, $rows, $this->exportFilename($this->exportPrefix()));
    }

    public function exportPdf(): BinaryFileResponse
    {
        [$headings, $rows] = $this->exportTable();

        return $this->downloadPdf($this->reportTitle(), $headings, $rows, $this->exportFilename($this->exportPrefix()));
    }

    /** @return array{0: array<int, string>, 1: array<int, array<int, mixed>>} */
    protected function exportTable(): array
    {
        $headings = ['Pihak', 'No. Tagihan', 'Tanggal', 'Jatuh Tempo', 'Umur (hr)',
            'Total', 'Dibayar', 'Sisa', 'Status'];

        $rows = $this->rows->map(fn (array $row): array => [
            $row['party'],
            $row['number'],
            $row['date']?->format('d/m/Y') ?? '—',
            $row['due']?->format('d/m/Y') ?? '—',
            $row['days_overdue'] ?? 'belum jatuh tempo',
            number_format($row['total'], 2, ',', '.'),
            number_format($row['paid'], 2, ',', '.'),
            number_format($row['remaining'], 2, ',', '.'),
            $row['status'],
        ])->all();

        return [$headings, $rows];
    }

    /** Ringkasan filter untuk kepala PDF — menggantikan versi laporan produksi. */
    protected function exportFilterSummary(): string
    {
        $parts = ['Periode: '.$this->periodLabel];

        $partyLabel = $this->partyLabel();

        if (filled($this->party)) {
            $parts[] = $partyLabel.': '.($this->partyOptions()[$this->party] ?? $this->party);
        } else {
            $parts[] = $partyLabel.': semua';
        }

        return implode(' • ', $parts);
    }

    abstract protected function exportPrefix(): string;

    /** Nama pihak pada satu baris dokumen. */
    abstract protected function partyName(object $document): string;

    /**
     * Kantong umur: belum jatuh tempo, 0-30, 31-60, 61-90, >90 hari.
     * `$daysOverdue` null berarti belum lewat jatuh tempo.
     */
    protected static function bucketOf(?int $daysOverdue): string
    {
        if ($daysOverdue === null) {
            return 'not_due';
        }

        return match (true) {
            $daysOverdue <= 30 => '0-30',
            $daysOverdue <= 60 => '31-60',
            $daysOverdue <= 90 => '61-90',
            default => '>90',
        };
    }
}
