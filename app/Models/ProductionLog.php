<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;

class ProductionLog extends Model
{
    use LogsActivity;

    /** Toleransi neraca massa (input vs output) dalam persen, sama dengan prototipe. */
    public const MASS_BALANCE_TOLERANCE_PCT = 5.0;

    protected $fillable = [
        'work_order_id', 'log_date', 'shift', 'leader_name', 'machine_name',
        'good_qty', 'reject_qty', 'good_weight_kg', 'setup_weight_kg', 'trim_weight_kg',
        'reject_weight_kg', 'core_paper_used_kg', 'skin_paper_used_kg', 'glue_used_kg',
        'downtime_minutes', 'issue_notes', 'diff_reason', 'status', 'created_by', 'posted_at',
    ];

    protected function casts(): array
    {
        return [
            'log_date' => 'date',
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
            'posted_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): \Spatie\Activitylog\Support\LogOptions
    {
        return \Spatie\Activitylog\Support\LogOptions::defaults()
            ->logFillable()->logOnlyDirty()->useLogName('produksi');
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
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

    /** Mesin Press BS tidak punya input bahan baku, jadi neraca massa dilewati. */
    public static function skipsMassBalanceFor(string $machineName): bool
    {
        return str_contains(strtolower($machineName), 'press bs');
    }

    /** Selisih melebihi toleransi sehingga wajib ada alasan. */
    public function requiresDiffReason(): bool
    {
        return ! $this->massBalance()['within_tolerance'] && empty(trim($this->diff_reason));
    }
}
