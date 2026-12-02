<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;

class WorkOrder extends Model
{
    use LogsActivity;
    protected $fillable = [
        'number', 'sales_order_item_id', 'product_id', 'production_line_id', 'description',
        'target_qty', 'produced_qty', 'unit', 'scheduled_date', 'start_time', 'end_time',
        'shift', 'sdm_count', 'waste_percentage', 'est_material_kg', 'est_lead_time_hours',
        'est_man_hours', 'calc_snapshot', 'status', 'notes', 'created_by', 'approved_at',
    ];

    protected function casts(): array
    {
        return [
            'target_qty' => 'decimal:4',
            'produced_qty' => 'decimal:4',
            'scheduled_date' => 'date',
            'waste_percentage' => 'decimal:2',
            'est_material_kg' => 'decimal:4',
            'est_lead_time_hours' => 'decimal:4',
            'est_man_hours' => 'decimal:4',
            'sdm_count' => 'integer',
            'calc_snapshot' => 'array',
            'approved_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): \Spatie\Activitylog\Support\LogOptions
    {
        return \Spatie\Activitylog\Support\LogOptions::defaults()
            ->logFillable()->logOnlyDirty()->useLogName('spk');
    }

    public function salesOrderItem(): BelongsTo
    {
        return $this->belongsTo(SalesOrderItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function productionLine(): BelongsTo
    {
        return $this->belongsTo(ProductionLine::class);
    }

    public function materials(): HasMany
    {
        return $this->hasMany(WorkOrderMaterial::class);
    }

    public function productionLogs(): HasMany
    {
        return $this->hasMany(ProductionLog::class);
    }

    public function progressPercentage(): float
    {
        if ((float) $this->target_qty <= 0) {
            return 0;
        }

        return min(100, round((float) $this->produced_qty / (float) $this->target_qty * 100, 2));
    }
}
