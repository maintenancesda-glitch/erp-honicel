<?php

namespace App\Services;

use App\Models\DeliveryOrderItem;
use App\Models\ProductionLog;
use App\Models\SalesOrderItem;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Stok barang jadi dihitung langsung dari laporan produksi berstatus POSTED.
 *
 * Tidak memakai master Product: satu baris stok mewakili satu spesifikasi
 * hasil mesin (ukuran + cell), sehingga SKU dan deskripsi mengikuti apa yang
 * benar-benar dilaporkan operator, bukan daftar produk template.
 */
class FinishedGoodsStockService
{
    /** Kategori stok per jenis mesin: [kode, label]. */
    public const PROCESS_CATEGORY = [
        'ECK' => ['CORE', 'Honeycomb Core'],
        'LAMINATING' => ['BOARD', 'Honeycomb Board'],
        'CUTTING' => ['PAPAN_KECIL', 'Papan Potong Kecil'],
        'CNC' => ['DIE_CUT', 'Panel CNC / Die-Cut'],
        'ASSEMBLING' => ['PALLET', 'Pallet Rakitan'],
        'ANGLEBOARD' => ['EDGE_PROTECTOR', 'Edge Protector'],
        'SLITTING' => ['CORE', 'Kertas Slit'],
        'PRESS' => ['PALLET', 'Paper Pallet'],
    ];

    /**
     * @return Collection<int, array{sku:string,name:string,category:string,category_label:string,unit:string,qty:float,weight_kg:float,logs:int,machines:string,last_date:?string}>
     */
    public function rows(?CarbonImmutable $start = null, ?CarbonImmutable $end = null): Collection
    {
        $logs = ProductionLog::query()
            ->with(['workOrder.productionLine'])
            ->where('status', 'POSTED')
            ->where('good_qty', '>', 0)
            ->when($start && $end, fn ($query) => $query->whereBetween('log_date', [
                $start->toDateString(), $end->toDateString(),
            ]))
            ->orderBy('log_date')
            ->get();

        $oee = app(OeeService::class);

        return $logs
            ->flatMap(fn (ProductionLog $log) => $this->expand($log, $oee))
            ->groupBy('sku')
            ->map(function (Collection $items): array {
                $first = $items->first();

                return [
                    'sku' => $first['sku'],
                    'name' => $first['name'],
                    'category' => $first['category'],
                    'category_label' => $first['category_label'],
                    'unit' => $first['unit'],
                    'qty' => (float) $items->sum('qty'),
                    'weight_kg' => (float) $items->sum('weight_kg'),
                    'logs' => $items->count(),
                    'machines' => $items->pluck('machine')->filter()->unique()->implode(', '),
                    'last_date' => $items->max('log_date'),
                ];
            })
            ->sortBy([['category', 'asc'], ['name', 'asc']])
            ->values();
    }

    /**
     * Stok netto: `rows()` sudah dikurangi pengiriman Surat Jalan.
     *
     * Halaman ini menampilkan stok per spesifikasi hasil produksi, sedangkan
     * pengiriman tidak punya kunci ke spesifikasi tersebut — jadi pengiriman
     * dialokasikan per kategori produk secara proporsional. Katagorinya
     * diambil dari item Sales Order (`sales_order_items.product_category`)
     * yang mewarisi kategori produk dari Quotation, bukan dari master
     * produk yang sudah tidak terpakai.
     *
     * @return Collection<int, array>
     */
    public function netRows(?CarbonImmutable $start = null, ?CarbonImmutable $end = null): Collection
    {
        $rows = $this->rows($start, $end);

        if ($rows->isEmpty()) {
            return $rows;
        }

        $shipped = $this->shippedByCategory($start, $end);

        if ($shipped->isEmpty()) {
            return $rows;
        }

        $produced = $rows->groupBy('category')->map(fn (Collection $items): array => [
            'qty' => (float) $items->sum('qty'),
            'weight_kg' => (float) $items->sum('weight_kg'),
            'units' => $items->pluck('unit')->map(fn ($unit) => strtoupper((string) $unit))->unique()->values()->all(),
        ]);

        $ratios = [];

        foreach ($shipped as $category => $ship) {
            $fg = $produced->get($category);

            if (! $fg || $fg['qty'] <= 0) {
                continue;
            }

            $ratio = 0.0;

            if ($fg['weight_kg'] > 0 && $ship['weight_kg'] > 0) {
                // Berat selalu sebandung (kg) meski satuan jumlahnya beda
                // (mis. Layer vs M2 pada kategori Core).
                $ratio = $ship['weight_kg'] / $fg['weight_kg'];
            } elseif ($ship['qty'] > 0 && $fg['units'] === [$ship['unit']]) {
                // Satuan produksi dan produk sama, jumlahnya boleh langsung.
                $ratio = $ship['qty'] / $fg['qty'];
            }

            if ($ratio > 0) {
                $ratios[$category] = min(1.0, $ratio);
            }
        }

        if ($ratios === []) {
            return $rows;
        }

        return $rows->map(function (array $row) use ($ratios): array {
            $ratio = $ratios[$row['category']] ?? 0.0;

            if ($ratio <= 0) {
                return $row;
            }

            $row['qty'] = round(max(0.0, $row['qty'] * (1 - $ratio)), 4);
            $row['weight_kg'] = round(max(0.0, $row['weight_kg'] * (1 - $ratio)), 4);
            $row['shipped_ratio'] = $ratio;

            return $row;
        })->values();
    }

    /**
     * Total pengiriman (ledger OUT produk) per kategori produk master.
     *
    /**
     * Total pengiriman per kategori produk: Surat Jalan berstatus terkirim,
     * kategorinya diambil dari item Sales Order (warisan dari Quotation).
     *
     * @return Collection<string, array{qty:float, weight_kg:float, unit:?string}>
     */
    public function shippedByCategory(?CarbonImmutable $start = null, ?CarbonImmutable $end = null): Collection
    {
        $rows = DeliveryOrderItem::query()
            ->join('delivery_orders', 'delivery_orders.id', '=', 'delivery_order_items.delivery_order_id')
            ->join('sales_order_items', 'sales_order_items.id', '=', 'delivery_order_items.sales_order_item_id')
            ->whereIn('delivery_orders.status', ['SHIPPED', 'DELIVERED'])
            ->when($start && $end, fn ($query) => $query->whereBetween('delivery_order_items.created_at', [
                $start->toDateTimeString(),
                $end->copy()->endOfDay()->toDateTimeString(),
            ]))
            ->groupBy('sales_order_items.product_category')
            ->selectRaw(
                'sales_order_items.product_category as category, '
                .'SUM(delivery_order_items.quantity) as qty, '
                .'SUM(delivery_order_items.weight_kg) as weight_kg, '
                .'CASE WHEN COUNT(DISTINCT sales_order_items.unit) = 1 '
                .'THEN MAX(sales_order_items.unit) ELSE NULL END as unit'
            )
            ->get();

        return $rows
            ->filter(fn (object $row) => filled($row->category))
            ->keyBy('category')
            ->map(fn (object $row): array => [
                'qty' => (float) $row->qty,
                'weight_kg' => (float) $row->weight_kg,
                'unit' => $row->unit !== null ? strtoupper((string) $row->unit) : null,
            ]);
    }

    /**
     * Baris stok yang dihasilkan satu laporan produksi (satu batch).
     * Dipakai halaman detail batch agar SKU-nya sama persis dengan halaman stok.
     *
     * @return Collection<int, array>
     */
    public function rowsFor(ProductionLog $log): Collection
    {
        return collect($this->expand($log, app(OeeService::class)));
    }

    /**
     * Tolak penyimpanan Surat Jalan bila pengiriman melebihi stok produksi.
     *
     * Aturan ketat: total pengiriman per kategori — semua Surat Jalan
     * terkirim (SHIPPED/DELIVERED) ditambah DO yang sedang disimpan — tidak
     * boleh melebihi produksi tercatat. Notification ditampilkan agar pesan
     * pasti terlihat, lalu ValidationException dilempar agar record tidak
     * tersimpan dan modal tetap terbuka dengan error.
     *
     * @param  array<int, array<string, mixed>>  $items  State form item Surat Jalan.
     * @param  string  $errorKey  Path error di form action (mis. mountedActionsData.0.items).
     */
    public function assertShipmentWithinStock(array $items, string $errorKey = 'items'): void
    {
        $errors = $this->shipmentStockErrors($items, $errorKey);

        if ($errors === []) {
            return;
        }

        Notification::make()
            ->title('Stok barang jadi tidak mencukupi')
            ->body(implode(' ', $errors))
            ->danger()
            ->send();

        throw ValidationException::withMessages($errors);
    }

    /**
     * Pesan error per field bila stok kategori tidak mencukupi.
     * Kosong jika lolos.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, string>
     */
    public function shipmentStockErrors(array $items, string $errorKey = 'items'): array
    {
        $rows = collect($items)
            ->filter(fn (array $item) => filled($item['sales_order_item_id'] ?? null))
            ->values();

        if ($rows->isEmpty()) {
            return [];
        }

        $itemIds = $rows->pluck('sales_order_item_id')->map(fn ($id) => (int) $id);
        $salesItems = SalesOrderItem::query()->whereIn('id', $itemIds)->get(['id', 'product_category', 'unit']);

        if ($salesItems->isEmpty()) {
            return [$errorKey => 'Item Surat Jalan tidak terhubung ke Sales Order yang valid.'];
        }

        $categoryOf = $salesItems->pluck('product_category', 'id');
        $unitOf = $salesItems->pluck('unit', 'id');
        $grouped = [];

        foreach ($rows as $item) {
            $id = (int) $item['sales_order_item_id'];
            $category = $categoryOf[$id] ?? null;

            if (blank($category)) {
                return [$errorKey => 'Item Surat Jalan tidak terhubung ke kategori produk.'];
            }

            $grouped[$category]['qty'] = ($grouped[$category]['qty'] ?? 0.0) + (float) ($item['quantity'] ?? 0);
            $grouped[$category]['weight_kg'] = ($grouped[$category]['weight_kg'] ?? 0.0) + (float) ($item['weight_kg'] ?? 0);
            $grouped[$category]['units'][] = strtoupper((string) ($unitOf[$id] ?? ''));
        }

        $produced = $this->rows()->groupBy('category');
        $shipped = $this->shippedByCategory();
        $tolerance = 0.0001;
        $errors = [];

        foreach ($grouped as $category => $incoming) {
            $stock = $produced->get($category);

            if ($stock === null) {
                $errors[$errorKey] = "Tidak dapat mengirim kategori {$category}: "
                    .'belum ada laporan produksi tercatat untuk kategori ini.';

                continue;
            }

            $sent = $shipped->get($category) ?? ['qty' => 0.0, 'weight_kg' => 0.0];
            $producedQty = (float) $stock->sum('qty');
            $producedKg = (float) $stock->sum('weight_kg');
            $totalQty = (float) $sent['qty'] + $incoming['qty'];
            $totalKg = (float) $sent['weight_kg'] + $incoming['weight_kg'];
            $producedUnits = $stock->pluck('unit')->map(fn ($unit) => strtoupper((string) $unit))->unique()->values();
            $incomingUnits = collect($incoming['units'])->unique()->values();

            // Qty langsung dibandingkan bila satuan produksi dan kirim sama;
            // selain itu berat (kg) selalu sebanding lintas satuan.
            $compareByQty = $producedUnits->count() === 1
                && $incomingUnits->count() === 1
                && $producedUnits->first() === $incomingUnits->first();

            if ($compareByQty) {
                if ($totalQty > $producedQty + $tolerance) {
                    $errors[$errorKey] = sprintf(
                        'Pengiriman melebihi stok produksi: kategori %s total %s %s (termasuk Surat Jalan ini), produksi tercatat hanya %s %s.',
                        $category,
                        $this->fmt($totalQty),
                        $incomingUnits->first(),
                        $this->fmt($producedQty),
                        $producedUnits->first(),
                    );
                }

                continue;
            }

            if ($totalKg > $producedKg + $tolerance) {
                $errors[$errorKey] = sprintf(
                    'Pengiriman melebihi stok produksi: kategori %s total %s kg (termasuk Surat Jalan ini), produksi tercatat hanya %s kg.',
                    $category,
                    $this->fmt($totalKg),
                    $this->fmt($producedKg),
                );
            }
        }

        return $errors;
    }

    /**
     * Satu laporan bisa menghasilkan beberapa baris (mis. Slitting per lebar potong).
     *
     * @return array<int, array>
     */
    protected function expand(ProductionLog $log, OeeService $oee): array
    {
        $process = $log->workOrder?->productionLine?->process_type
            ?: $oee->processTypeFromName((string) $log->machine_name);

        $data = (array) ($log->machine_data ?? []);
        [$category, $categoryLabel] = self::PROCESS_CATEGORY[$process] ?? ['BOARD', 'Hasil Produksi'];
        $unit = OeeService::UNIT_LABELS[$process] ?? 'Pcs';
        $base = [
            'machine' => (string) $log->machine_name,
            'log_date' => $log->log_date?->format('d/m/Y'),
            'unit' => $unit,
            'category' => $category,
            'category_label' => $categoryLabel,
        ];

        if ($process === 'SLITTING') {
            $cuts = collect($data['slitting_cuts'] ?? [])
                ->filter(fn ($cut) => (float) ($cut['qty_roll'] ?? 0) > 0);

            if ($cuts->isNotEmpty()) {
                $gsm = $this->numberOrNull($data['slit_gsm'] ?? null);

                return $cuts->map(function (array $cut) use ($gsm, $base): array {
                    $width = $this->numberOrNull($cut['width_mm'] ?? null);
                    $sku = 'SLIT'.($gsm ? '-'.$this->skuNumber($gsm).'G' : '').'-'.$this->skuNumber($width);
                    $name = 'Kertas Slit'.($gsm ? ' '.$this->fmt($gsm).' GSM' : '')
                        .($width ? ' — Lebar '.$this->fmt($width).' mm' : '');

                    return $base + [
                        'sku' => $sku,
                        'name' => $name,
                        'qty' => (float) $cut['qty_roll'],
                        'weight_kg' => (float) ($cut['weight_kg'] ?? 0),
                    ];
                })->values()->all();
            }
        }

        return [$base + $this->specFor($process, $data, (string) $log->machine_name, $unit) + [
            'qty' => (float) $log->good_qty,
            'weight_kg' => (float) $log->good_weight_kg,
        ]];
    }

    /**
     * SKU dan deskripsi produk dibentuk dari spesifikasi pada laporan produksi.
     *
     * @return array{sku:string,name:string}
     */
    protected function specFor(?string $process, array $data, string $machineName, string $unit): array
    {
        $cell = $this->numberOrNull($data['cell_mm'] ?? null);

        return match ($process) {
            'ECK' => (function () use ($data, $cell) {
                $width = $this->numberOrNull($data['roll_width_mm'] ?? null);
                $thick = $this->numberOrNull($data['cut_height_mm'] ?? null);

                return [
                    'sku' => 'CORE'.($cell ? '-C'.$this->skuNumber($cell) : '')
                        .($width ? '-W'.$this->skuNumber($width) : '')
                        .($thick ? '-T'.$this->skuNumber($thick) : ''),
                    'name' => 'Honeycomb Core'
                        .($cell ? ' Cell '.$this->fmt($cell).' mm' : '')
                        .($width ? ' — Lebar '.$this->fmt($width).' mm' : '')
                        .($thick ? ', Tebal Potong '.$this->fmt($thick).' mm' : ''),
                ];
            })(),

            'LAMINATING' => (function () use ($data, $cell) {
                $length = $this->numberOrNull($data['length_mm'] ?? null);
                $width = $this->numberOrNull($data['width_mm'] ?? null);
                $thick = $this->numberOrNull($data['thickness_mm'] ?? null);
                $dims = $this->dims([$length, $width, $thick]);

                if ($dims === null) {
                    return ['sku' => 'BOARD-LAIN', 'name' => 'Honeycomb Board (spesifikasi belum lengkap)'];
                }

                return [
                    'sku' => 'BOARD-'.$this->skuNumber($length).'X'.$this->skuNumber($width).'X'.$this->skuNumber($thick)
                        .($cell ? '-C'.$this->skuNumber($cell) : ''),
                    'name' => 'Honeycomb Board '.$dims.' mm'.($cell ? ' (Cell '.$this->fmt($cell).' mm)' : ''),
                ];
            })(),

            'CUTTING' => $this->dimensionSpec(
                'PAPAN',
                'Papan Potong',
                [$data['cut_length_mm'] ?? null, $data['cut_width_mm'] ?? null, $data['cut_thickness_mm'] ?? null],
                $cell
            ),

            'CNC' => $this->dimensionSpec(
                'CNC',
                'Panel CNC',
                [$data['length_mm'] ?? null, $data['width_mm'] ?? null, $data['thickness_mm'] ?? null],
                $cell
            ),

            'ASSEMBLING' => $this->dimensionSpec(
                'SET',
                'Pallet / Rakitan',
                [$data['length_mm'] ?? null, $data['width_mm'] ?? null, $data['thickness_mm'] ?? null],
                $cell
            ),

            'ANGLEBOARD' => (function () use ($data) {
                $sideA = $this->numberOrNull($data['side_a_mm'] ?? null);
                $sideB = $this->numberOrNull($data['side_b_mm'] ?? null);
                $length = $this->numberOrNull($data['length_mm'] ?? null);

                return [
                    'sku' => 'SIKU-'.$this->skuNumber($sideA).'X'.$this->skuNumber($sideB).'X'.$this->skuNumber($length),
                    'name' => 'Edge Protector '.$this->dims([$sideA, $sideB, $length], ' × ').' mm',
                ];
            })(),

            'PRESS' => [
                'sku' => 'PALLET-PRESS',
                'name' => 'Paper Pallet (Press BS)',
            ],

            default => [
                'sku' => 'FG-'.strtoupper($process ?: 'LAIN').'-'.$this->skuNumber($machineName),
                'name' => $machineName !== '' ? $machineName : 'Hasil Produksi',
            ],
        };
    }

    /** SKU/nama untuk mesin yang hanya punya tiga dimensi (P × L × T). */
    protected function dimensionSpec(string $prefix, string $label, array $rawDims, ?float $cell): array
    {
        [$length, $width, $thick] = array_map(fn ($value) => $this->numberOrNull($value), $rawDims);
        $dims = $this->dims([$length, $width, $thick]);

        return [
            'sku' => $prefix.'-'.$this->skuNumber($length).'X'.$this->skuNumber($width).'X'.$this->skuNumber($thick)
                .($cell && $prefix !== 'SIKU' ? '-C'.$this->skuNumber($cell) : ''),
            'name' => $label.' '.($dims ?? '(spesifikasi belum lengkap)').($dims ? ' mm' : ''),
        ];
    }

    protected function dims(array $values, string $separator = ' × '): ?string
    {
        if (collect($values)->contains(fn ($value) => $value === null || $value <= 0)) {
            return null;
        }

        return collect($values)->map(fn ($value) => $this->fmt($value))->implode($separator);
    }

    protected function numberOrNull(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        $number = (float) $value;

        return $number > 0 ? $number : null;
    }

    /** Angka dimensi: tanpa desimal bila bulat dan tanpa pemisah ribuan. */
    protected function fmt(float $value): string
    {
        return number_format($value, fmod($value, 1.0) === 0.0 ? 0 : 1, ',', '');
    }

    /** Angka untuk SKU: tanpa pemisah ribuan, desimal memakai tanda hubung. */
    protected function skuNumber(mixed $value): string
    {
        $number = $this->numberOrNull($value);

        if ($number === null) {
            if (is_string($value) && $value !== '') {
                return strtoupper(preg_replace('/[^A-Za-z0-9]+/', '-', $value));
            }

            return 'X';
        }

        $formatted = rtrim(rtrim(number_format($number, 2, '.', ''), '0'), '.');

        return str_replace('.', '-', $formatted);
    }
}
