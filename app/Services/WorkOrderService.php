<?php

namespace App\Services;

use App\Exceptions\DomainValidationException;
use App\Exceptions\InvalidStatusException;
use App\Models\Material;
use App\Models\ProductionLog;
use App\Models\SalesOrderItem;
use App\Models\WorkOrder;
use App\Models\WorkOrderMaterial;
use Illuminate\Support\Facades\DB;

class WorkOrderService
{
    public function __construct(
        private HoneycombCalculatorService $calculator,
        private ProductionCostService $costService,
        private InventoryService $inventory,
    ) {}

    /**
     * Terbitkan SPK dari satu baris Sales Order (PPIC).
     */
    public function createFromSalesOrderItem(SalesOrderItem $item, array $attributes = []): WorkOrder
    {
        return DB::transaction(function () use ($item, $attributes) {
            $remaining = $item->remainingToProduceQty();

            if ($remaining <= 0) {
                throw new DomainValidationException(
                    "Item Sales Order {$item->description} sudah diproduksi penuh; tidak ada sisa qty untuk SPK baru."
                );
            }

            $workOrder = WorkOrder::create(array_merge([
                'number' => app(DocumentNumberService::class)->generate('WO'),
                'sales_order_item_id' => $item->id,
                'product_id' => $item->product_id,
                'description' => $item->description,
                'target_qty' => $remaining,
                'unit' => $item->unit,
                'scheduled_date' => $item->salesOrder?->delivery_date ?? now()->addDays(7),
                'start_time' => '08:00',
                'end_time' => '16:00',
                'shift' => 'SHIFT_1',
                'sdm_count' => 3,
                'waste_percentage' => $item->waste_percentage,
                'status' => 'DRAFT',
                'created_by' => auth()->id(),
            ], $attributes));

            return $this->approve($workOrder);
        });
    }

    /**
     * Approve SPK: hitung ulang kebutuhan material (snapshot) lalu kunci jadwal.
     */
    public function approve(WorkOrder $workOrder): WorkOrder
    {
        return DB::transaction(function () use ($workOrder) {
            $workOrder->refresh();

            if (! in_array($workOrder->status, ['DRAFT', 'APPROVED'], true)) {
                throw new InvalidStatusException('SPK dengan status ini tidak dapat di-approve.');
            }

            $calc = $this->calculateForWorkOrder($workOrder);

            $workOrder->materials()->delete();

            foreach ($this->plannedMaterials($workOrder, $calc) as $planned) {
                $workOrder->materials()->create($planned);
            }

            $workOrder->update([
                'status' => 'APPROVED',
                'approved_at' => now(),
                'est_material_kg' => $calc['total_gross_material_kg'] ?? 0,
                'est_lead_time_hours' => $calc['total_lead_hours'] ?? 0,
                'est_man_hours' => $calc['total_man_hours'] ?? 0,
                'calc_snapshot' => $calc,
            ]);

            return $workOrder->refresh();
        });
    }

    public function calculateForWorkOrder(WorkOrder $workOrder): array
    {
        $item = $workOrder->salesOrderItem;

        if (! $item) {
            return $workOrder->calc_snapshot ?: [];
        }

        $spec = ProductionCostService::specFromQuotationItem($item);
        $spec['quantity'] = (float) $workOrder->target_qty;
        $spec['unit'] = strtoupper($workOrder->unit);
        $spec['waste_percentage'] = (float) $workOrder->waste_percentage;

        return $this->calculator->calculate($spec);
    }

    /**
     * Kebutuhan material dari SPK; fallback ke input manual bila tidak ada item SO.
     */
    private function plannedMaterials(WorkOrder $workOrder, array $calc): array
    {
        $item = $workOrder->salesOrderItem;
        $materials = [];

        $add = function (?Material $material, float $qty) use (&$materials) {
            if ($material && $qty > 0) {
                $materials[] = [
                    'material_id' => $material->id,
                    'planned_qty' => round($qty, 4),
                    'unit_id' => $material->unit_id,
                ];
            }
        };

        if ($item) {
            $core = (float) ($calc['core_paper_gross_kg'] ?? 0);
            $skin = (float) ($calc['skin_paper_gross_kg'] ?? 0);
            $glue = (float) ($calc['glue_gross_kg'] ?? 0);

            $topGsm = (float) ($item->topPaper?->gsm ?? 0);
            $bottomGsm = (float) ($item->bottomPaper?->gsm ?? 0);
            $skinTotalGsm = $topGsm + $bottomGsm;

            $add($item->corePaper, $core);
            $add($item->topPaper, $skinTotalGsm > 0 ? $skin * ($topGsm / $skinTotalGsm) : $skin);
            $add($item->bottomPaper, $skinTotalGsm > 0 ? $skin * ($bottomGsm / $skinTotalGsm) : 0);
            $add($item->glue, $glue);
        }

        return $materials;
    }

    /**
     * Submit laporan produksi: potong bahan baku (FIFO roll), tambah stok FG,
     * update progres SPK. Seluruh proses atomik.
     */
    public function postProductionLog(ProductionLog $log): ProductionLog
    {
        $totalUsage = (float) $log->core_paper_used_kg
            + (float) $log->skin_paper_used_kg
            + (float) $log->glue_used_kg;

        // Pemakaian bahan aktual diisi manual operator; tanpa nilai ini stok
        // bahan tidak akan terpotong walaupun FG bertambah.
        if (! ProductionLog::skipsMassBalanceFor((string) $log->machine_name) && $totalUsage <= 0) {
            throw new DomainValidationException(
                'Pemakaian bahan aktual belum diisi. Isi berat kertas/lem yang benar-benar dipakai (kg) sebelum memposting laporan produksi.'
            );
        }

        $balance = $log->massBalance();

        if (! $balance['skipped'] && ! $balance['within_tolerance'] && ! $log->diff_reason) {
            throw new DomainValidationException(
                'Laporan produksi tidak dapat diposting karena selisih massa '
                .number_format(abs($balance['diff_pct']), 2).'% melebihi toleransi ±5%!'
                .' Silakan isi kolom Alasan Selisih (diff_reason) terlebih dahulu.'
            );
        }

        return DB::transaction(function () use ($log) {
            $log->refresh();

            if ($log->status === 'POSTED') {
                throw new InvalidStatusException('Laporan produksi ini sudah diposting.');
            }

            $workOrder = $log->workOrder;
            $usage = $this->resolveUsage($workOrder, $log);

            foreach ($usage as $materialId => $weightKg) {
                /** @var Material $material */
                $material = Material::find($materialId);
                if (! $material || $weightKg <= 0) {
                    continue;
                }

                $this->consumeRolls($material, $weightKg);

                $this->inventory->record(
                    'MATERIAL', $material->id, 'PRODUCTION_USE', round($weightKg, 4), round($weightKg, 4),
                    $material->unit_id, 'WO', $workOrder->id, null,
                    "Pemakaian produksi SPK {$workOrder->number}"
                );

                WorkOrderMaterial::query()
                    ->where('work_order_id', $workOrder->id)
                    ->where('material_id', $material->id)
                    ->increment('actual_qty', round($weightKg, 4));
            }

            // Produk wakil untuk WO yang tidak menempelkan produk master
            // (alur Quotation → Sales Order membiarkan product_id kosong).
            $product = $workOrder->product;

            if (! $product && $workOrder->sales_order_item_id) {
                $product = app(CustomerPurchaseOrderStatusService::class)
                    ->resolveProductFor($workOrder->salesOrderItem);

                if ($product) {
                    $workOrder->update(['product_id' => $product->id]);
                }
            }

            if ($product && (float) $log->good_qty > 0) {
                $this->inventory->record(
                    'PRODUCT', $product->id, 'PRODUCTION_OUTPUT', (float) $log->good_qty,
                    (float) $log->good_weight_kg, $product->unit_id, 'WO', $workOrder->id,
                    null, "Hasil produksi SPK {$workOrder->number}"
                );
            }

            $log->update(['status' => 'POSTED', 'posted_at' => now()]);

            $produced = (float) $workOrder->productionLogs()
                ->where('status', 'POSTED')
                ->sum('good_qty');

            // Status mengikuti hasil produksi terposting: kurang dari target =
            // selesai sebagian, mencapai target = selesai penuh.
            if ($workOrder->status === 'CANCELLED') {
                $status = 'CANCELLED';
            } elseif ($produced >= (float) $workOrder->target_qty) {
                $status = 'COMPLETED';
            } elseif ($produced > 0) {
                $status = 'PARTIAL';
            } else {
                $status = $workOrder->status;
            }

            $workOrder->update(['produced_qty' => $produced, 'status' => $status]);

            $this->syncSalesOrder($workOrder);

            return $log->refresh();
        });
    }

    /** @return array<int, float> material_id => kg */
    private function resolveUsage(WorkOrder $workOrder, ProductionLog $log): array
    {
        $usage = [];
        $planned = $workOrder->materials;

        $papers = $planned->filter(
            fn (WorkOrderMaterial $m) => $m->material?->category === 'PAPER_ROLL'
        );

        $corePaper = $papers->first(
            fn (WorkOrderMaterial $m) => in_array($m->material?->paper_type, ['MEDIUM'], true)
        ) ?? $papers->first();

        $skinPapers = $papers->filter(fn (WorkOrderMaterial $m) => $m->id !== $corePaper?->id);

        if ($corePaper) {
            $usage[$corePaper->material_id] = (float) $log->core_paper_used_kg;
        }

        // Distribusi kertas skin sesuai porsi planned qty.
        $totalSkinPlanned = $skinPapers->sum(fn (WorkOrderMaterial $m) => (float) $m->planned_qty);
        foreach ($skinPapers as $skin) {
            $share = $totalSkinPlanned > 0 ? (float) $skin->planned_qty / $totalSkinPlanned : 0;
            $usage[$skin->material_id] = (float) $log->skin_paper_used_kg * $share;
        }

        $glue = $planned->first(fn (WorkOrderMaterial $m) => $m->material?->category === 'GLUE');
        if ($glue) {
            $usage[$glue->material_id] = (float) $log->glue_used_kg;
        }

        return array_filter($usage, fn ($qty) => $qty > 0);
    }

    /**
     * Sinkronkan qty hasil produksi dan status Sales Order setelah SPK diposting.
     * Sisa qty produksi dihitung dari akumulasi SPK, sisa kirim tetap dari surat jalan.
     */
    public function syncSalesOrder(WorkOrder $workOrder): void
    {
        $item = $workOrder->salesOrderItem;

        if (! $item) {
            return;
        }

        $produced = (float) $item->workOrders()
            ->where('status', '!=', 'CANCELLED')
            ->sum('produced_qty');

        $item->update(['produced_quantity' => $produced]);

        // Produksi berubah -> status operasional PO customer ikut dievaluasi ulang.
        $purchaseOrder = $item->customerPurchaseOrderItem?->customerPurchaseOrder;

        if ($purchaseOrder) {
            app(CustomerPurchaseOrderStatusService::class)->syncAutoStatus($purchaseOrder);
        }

        $order = $item->salesOrder;

        if (! $order || in_array($order->status, ['CANCELLED', 'SHIPPED', 'COMPLETED'], true)) {
            return;
        }

        if ($produced > 0 && in_array($order->status, ['DRAFT', 'CONFIRMED', 'IN_PRODUCTION'], true)) {
            $order->update(['status' => 'IN_PRODUCTION']);
        }
    }

    /** Potong berat roll FIFO sesuai pemakaian aktual. */
    private function consumeRolls(Material $material, float $weightKg): void
    {
        $remaining = $weightKg;

        $rolls = $material->rolls()
            ->whereIn('status', ['AVAILABLE', 'IN_USE'])
            ->where('current_weight_kg', '>', 0)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($rolls as $roll) {
            if ($remaining <= 0) {
                break;
            }

            $take = min($remaining, (float) $roll->current_weight_kg);
            $newWeight = round((float) $roll->current_weight_kg - $take, 4);

            $roll->update([
                'current_weight_kg' => $newWeight,
                'status' => $newWeight <= 0.0001 ? 'EMPTY' : 'IN_USE',
            ]);

            $remaining = round($remaining - $take, 4);
        }
    }
}
