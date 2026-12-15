<?php

namespace App\Models;

use App\Services\BatchNumberService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

class ProductionLog extends Model
{
    use LogsActivity;

    /** Toleransi neraca massa (input vs output) dalam persen, sama dengan prototipe. */
    public const MASS_BALANCE_TOLERANCE_PCT = 5.0;

    /** Satu shift = 8 jam, dipakai sebagai planned production time pada OEE. */
    public const SHIFT_MINUTES = 480;

    /** Kategori penyebab downtime, mengikuti daftar di prototipe (issueCat). */
    public const DOWNTIME_CATEGORIES = [
        'Normal / Tidak Ada Kendala' => 'Normal / Tidak Ada Kendala',
        'Mesin & Mekanikal' => 'Mesin & Mekanikal (Pipa/Pisau/Belt)',
        'Material (Kertas/Lem/HC)' => 'Material (Kertas Putus / Lem / HC)',
        'Setup & Ganti Ukuran' => 'Setup & Ganti Ukuran / Cell',
        'SDM & Operator' => 'SDM & Operator',
        'Lingkungan & Utilitas' => 'Lingkungan & Utilitas (Listrik/Kompresor)',
    ];

    protected $fillable = [
        'batch_number', 'work_order_id', 'log_date', 'shift', 'leader_name', 'machine_name', 'machine_data',
        'good_qty', 'reject_qty', 'good_weight_kg', 'setup_weight_kg', 'trim_weight_kg',
        'reject_weight_kg', 'core_paper_used_kg', 'skin_paper_used_kg', 'glue_used_kg',
        'downtime_minutes', 'downtime_category', 'run_minutes', 'issue_notes', 'diff_reason', 'status', 'created_by', 'posted_at',
    ];

    protected function casts(): array
    {
        return [
            'log_date' => 'date',
            'machine_data' => 'array',
            'good_qty' => 'decimal:4',
            'reject_qty' => 'decimal:4',
            'good_weight_kg' => 'decimal:4',
            'setup_weight_kg' => 'decimal:4',
            'trim_weight_kg' => 'decimal:4',
            'reject_weight_kg' => 'decimal:4',
            'core_paper_used_kg' => 'decimal:4',
            'skin_paper_used_kg' => 'decimal:4',
            'glue_used_kg' => 'decimal:4',
            'downtime_minutes' => 'integer',
            'run_minutes' => 'integer',
            'posted_at' => 'datetime',
        ];
    }

    /**
     * Kolom numerik di tabel production_logs bersifat NOT NULL. Input form yang
     * dikosongkan (nilainya null) akan ditolak database, jadi disimpan sebagai 0.
     */
    protected static function booted(): void
    {
        static::saving(function (self $log) {
            foreach ([
                'reject_qty', 'setup_weight_kg', 'trim_weight_kg', 'reject_weight_kg',
                'core_paper_used_kg', 'skin_paper_used_kg', 'glue_used_kg', 'downtime_minutes',
            ] as $column) {
                if ($log->getAttribute($column) === null) {
                    $log->setAttribute($column, 0);
                }
            }
        });

        // Nomor batch dibentuk dari tanggal + mesin, jadi laporan DRAFT yang
        // tanggal/mesinnya dikoreksi diberi nomor baru. Laporan POSTED tidak
        // pernah dinomori ulang supaya label yang sudah dicetak tetap valid.
        static::saving(function (self $log) {
            if ($log->exists && $log->status === 'DRAFT' && $log->isDirty(['log_date', 'machine_name'])) {
                $log->batch_number = null;
            }

            if (blank($log->batch_number) && filled($log->log_date) && filled($log->machine_name)) {
                $log->batch_number = app(BatchNumberService::class)->generate($log);
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()->logOnlyDirty()->useLogName('produksi');
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    /** Rincian kejadian downtime pada shift ini (opsional, pengganti isian tunggal). */
    public function downtimeEvents(): HasMany
    {
        return $this->hasMany(ProductionDowntimeEvent::class);
    }

    /**
     * Samakan kolom downtime tunggal dengan rincian kejadian bila ada.
     * Kategori utama diambil dari kejadian dengan menit terbesar agar halaman
     * lama (OEE, utilitas, matriks downtime) tetap membaca satu nilai.
     */
    public function syncDowntimeFromEvents(): void
    {
        $events = $this->downtimeEvents()->get();

        if ($events->isEmpty()) {
            return;
        }

        $top = $events->sortByDesc('minutes')->first();

        $this->updateQuietly([
            'downtime_minutes' => (int) $events->sum('minutes'),
            'downtime_category' => $top?->category ?: $this->downtime_category,
        ]);
    }

    public function totalWasteKg(): float
    {
        return (float) $this->setup_weight_kg + (float) $this->trim_weight_kg + (float) $this->reject_weight_kg;
    }

    /**
     * Neraca massa laporan produksi: bahan masuk (core + skin + lem) vs
     * keluar (FG + waste setup + trim + BS). Mesin Press BS dikecualikan
     * karena inputnya limbah baled, bukan bahan baku.
     *
     * @return array{input: float, output: float, diff_kg: float, diff_pct: float, within_tolerance: bool, skipped: bool}
     */
    public function massBalance(): array
    {
        return static::massBalanceFor($this->attributesToArray());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{input: float, output: float, diff_kg: float, diff_pct: float, within_tolerance: bool, skipped: bool}
     */
    public static function massBalanceFor(array $data): array
    {
        $value = fn (string $key) => (float) ($data[$key] ?? 0);

        $input = $value('core_paper_used_kg') + $value('skin_paper_used_kg') + $value('glue_used_kg');
        $output = $value('good_weight_kg') + $value('setup_weight_kg')
            + $value('trim_weight_kg') + $value('reject_weight_kg');

        $diffKg = $output - $input;
        $diffPct = $input > 0 ? ($diffKg / $input) * 100 : 0.0;
        $skipped = static::skipsMassBalanceFor((string) ($data['machine_name'] ?? ''));

        return [
            'input' => round($input, 4),
            'output' => round($output, 4),
            'diff_kg' => round($diffKg, 4),
            'diff_pct' => round($diffPct, 2),
            'within_tolerance' => $skipped || abs($diffPct) <= static::MASS_BALANCE_TOLERANCE_PCT,
            'skipped' => $skipped,
        ];
    }

    /** Mesin Press (BS / Pallet) tidak punya input bahan baku, jadi neraca massa dilewati. */
    public static function skipsMassBalanceFor(string $machineName): bool
    {
        $name = strtolower((string) $machineName);

        return str_contains($name, 'press bs') || str_contains($name, 'press pallet');
    }

    /** Selisih melebihi toleransi sehingga wajib ada alasan. */
    public function requiresDiffReason(): bool
    {
        return ! $this->massBalance()['within_tolerance'] && empty(trim($this->diff_reason));
    }
}
