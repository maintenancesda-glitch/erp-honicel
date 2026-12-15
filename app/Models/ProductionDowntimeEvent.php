<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu kejadian berhentinya mesin di dalam satu laporan shift. Satu laporan
 * bisa punya beberapa kejadian dengan part/kategori berbeda.
 *
 * Total menit di induk (`production_logs.downtime_minutes`) dihitung ulang
 * otomatis dari seluruh kejadian, sehingga OEE, utilitas, dan laporan lama
 * tetap memakai kolom yang sama tanpa perubahan.
 */
class ProductionDowntimeEvent extends Model
{
    protected $fillable = [
        'production_log_id', 'started_at', 'minutes', 'category', 'machine_part_id', 'cause_detail',
    ];

    protected function casts(): array
    {
        return ['minutes' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saved(fn (self $event) => $event->productionLog?->syncDowntimeFromEvents());
        static::deleted(fn (self $event) => $event->productionLog?->syncDowntimeFromEvents());
    }

    public function productionLog(): BelongsTo
    {
        return $this->belongsTo(ProductionLog::class);
    }

    public function machinePart(): BelongsTo
    {
        return $this->belongsTo(MachinePart::class);
    }
}
