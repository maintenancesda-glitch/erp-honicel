<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Form Press BS — catatan bobot tiap bal hasil press, diisi manual operator.
 *
 * Berbeda dengan laporan produksi (yang diisi per shift per mesin), form ini
 * hanya berisi daftar timbangan bal, sehingga jumlah bal dan total berat
 * selalu dihitung dari daftar itu (tidak pernah beda dengan barisnya).
 */
class PressBsForm extends Model
{
    use LogsActivity;

    protected $fillable = [
        'log_date', 'shift', 'machine_name', 'operator_name',
        'ball_weights', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'log_date' => 'date',
            'ball_weights' => 'array',
        ];
    }

    /**
     * Rapikan daftar bobot: buang baris kosong dan samakan tipe angkanya.
     */
    protected static function booted(): void
    {
        static::saving(function (self $form) {
            $weights = collect(is_array($form->ball_weights) ? $form->ball_weights : [])
                ->map(function ($row) {
                    $kg = is_array($row) ? ($row['kg'] ?? null) : $row;

                    if ($kg === null || $kg === '' || ! is_numeric($kg)) {
                        return null;
                    }

                    return [
                        'kg' => round((float) $kg, 4),
                        'note' => is_array($row) ? trim((string) ($row['note'] ?? '')) : '',
                    ];
                })
                ->filter()
                ->values()
                ->all();

            $form->ball_weights = $weights;
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()->logOnlyDirty()->useLogName('form-press');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return array<int, array{kg: float, note: string}> */
    public function ballWeights(): array
    {
        return collect(is_array($this->ball_weights) ? $this->ball_weights : [])
            ->map(fn ($row) => [
                'kg' => (float) ($row['kg'] ?? 0),
                'note' => (string) ($row['note'] ?? ''),
            ])
            ->values()
            ->all();
    }

    /** Jumlah bal pada form ini. */
    public function totalBalls(): int
    {
        return count($this->ballWeights());
    }

    /** Total berat seluruh bal (kg). */
    public function totalKg(): float
    {
        return round(collect($this->ballWeights())->sum(fn (array $row) => $row['kg']), 4);
    }

    /** Rata-rata berat satu bal (kg), null bila tidak ada bal. */
    public function kgPerBall(): ?float
    {
        $balls = $this->totalBalls();

        return $balls > 0 ? round($this->totalKg() / $balls, 4) : null;
    }

    /** Jumlah bal dalam huruf, dipakai pada cetakan form: "7 (Tujuh)". */
    public function totalBallsWords(): string
    {
        return $this->totalBalls().' ('.self::terbilang($this->totalBalls()).')';
    }

    /** Angka ke huruf bahasa Indonesia (0–999.999). */
    public static function terbilang(int $number): string
    {
        $satuan = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

        if ($number < 0) {
            return 'minus '.self::terbilang(abs($number));
        }

        if ($number < 12) {
            return $satuan[$number];
        }

        if ($number < 20) {
            return self::terbilang($number - 10).' belas';
        }

        if ($number < 100) {
            return trim(self::terbilang(intdiv($number, 10)).' puluh '.self::terbilang($number % 10));
        }

        if ($number < 200) {
            return trim('seratus '.self::terbilang($number - 100));
        }

        if ($number < 1000) {
            return trim(self::terbilang(intdiv($number, 100)).' ratus '.self::terbilang($number % 100));
        }

        if ($number < 2000) {
            return trim('seribu '.self::terbilang($number - 1000));
        }

        if ($number < 1000000) {
            return trim(self::terbilang(intdiv($number, 1000)).' ribu '.self::terbilang($number % 1000));
        }

        return (string) $number;
    }
}
