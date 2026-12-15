<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Master part mesin (mis. pisau potong, belt conveyor, pipa steam).
 * Dipakai kejadian downtime agar "part mana yang paling sering rusak" bisa
 * direkap otomatis, bukan hanya teks bebas.
 */
class MachinePart extends Model
{
    protected $fillable = ['production_line_id', 'code', 'name', 'is_active', 'notes'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function productionLine(): BelongsTo
    {
        return $this->belongsTo(ProductionLine::class);
    }

    public function downtimeEvents(): HasMany
    {
        return $this->hasMany(ProductionDowntimeEvent::class);
    }
}
