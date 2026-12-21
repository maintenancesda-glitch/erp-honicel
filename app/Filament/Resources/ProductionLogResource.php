<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\HasGuardedDelete;
use App\Filament\Pages\BatchDetail;
use App\Filament\Resources\ProductionLogResource\Pages;
use App\Models\Material;
use App\Models\ProductionLog;
use App\Models\WorkOrder;
use App\Services\WorkOrderService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;

class ProductionLogResource extends Resource
{
    use HasGuardedDelete;

    protected static ?string $model = ProductionLog::class;

    protected static ?string $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static ?string $navigationGroup = 'Perencanaan & Produksi';

    protected static ?string $navigationLabel = 'Laporan Produksi';

    protected static ?string $modelLabel = 'Laporan Produksi';

    protected static ?string $pluralModelLabel = 'Laporan Produksi';

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Laporan Shift')->columns(3)->schema([
                Forms\Components\Select::make('work_order_id')->label('SPK')
                    ->relationship('workOrder', 'number')->searchable()->preload()->required()->live()
                    ->afterStateUpdated(function (?string $state, Set $set) {
                        $workOrder = static::selectedWorkOrder($state);

                        if (! $workOrder) {
                            return;
                        }

                        $set('shift', $workOrder->shift);
                        $set('machine_name', $workOrder->productionLine?->name);
                        $set('log_date', $workOrder->scheduled_date?->toDateString() ?? now()->toDateString());

                        $processType = static::processType($state, (string) ($workOrder->productionLine?->name ?? ''));
                        $set('machine_data', static::machineSpecFromWorkOrder($workOrder, $processType));
                    })
                    ->helperText('Shift, mesin/lini, dan tanggal terisi otomatis dari SPK yang dipilih dan masih bisa disesuaikan.'),
                Forms\Components\DatePicker::make('log_date')->label('Tanggal')->default(now())->required(),
                Forms\Components\Select::make('shift')->label('Shift')->options([
                    'SHIFT_1' => 'Shift 1 (00:00-08:00)', 'SHIFT_2' => 'Shift 2 (08:00-16:00)', 'SHIFT_3' => 'Shift 3 (16:00-24:00)',
                ])->default('SHIFT_1')->required(),
                Forms\Components\TextInput::make('leader_name')->label('Nama Kepala Regu / Leader')->required(),
                Forms\Components\TextInput::make('machine_name')->label('Mesin / Lini')->live(onBlur: true),
                Forms\Components\TextInput::make('downtime_minutes')->label('Downtime (menit)')->numeric()->default(0)->live(onBlur: true),
                Forms\Components\TextInput::make('run_minutes')
                    ->label('Waktu Jalan Mesin (menit)')
                    ->numeric()->minValue(0)->maxValue(ProductionLog::SHIFT_MINUTES)
                    ->helperText('Waktu mesin benar-benar berjalan pada shift ini. Kosongkan bila tidak dicatat — OEE memakai 480 menit − downtime.'),
                Forms\Components\Select::make('downtime_category')->label('Kategori Kendala')
                    ->options(ProductionLog::DOWNTIME_CATEGORIES)
                    ->required(fn (Get $get) => (int) $get('downtime_minutes') > 0 && empty($get('downtimeEvents')))
                    ->helperText('Wajib dipilih bila downtime lebih dari 0 menit, kecuali rincian kejadian di bawah sudah diisi.'),
            ]),
            Forms\Components\Section::make('Rincian Kejadian Downtime (opsional)')
                ->description('Isi bila mesin berhenti lebih dari sekali dalam satu shift. Total menit dan kategori utama di atas dihitung otomatis dari kejadian dengan menit terbesar. Bila bagian ini dikosongkan, isian tunggal di atas tetap dipakai.')
                ->collapsed()
                ->schema([
                    Forms\Components\Repeater::make('downtimeEvents')
                        ->relationship()
                        ->label('Kejadian')
                        ->addActionLabel('Tambah Kejadian Downtime')
                        ->defaultItems(0)
                        ->columns(5)
                        ->schema([
                            Forms\Components\TimePicker::make('started_at')->label('Jam Mulai')->seconds(false),
                            Forms\Components\TextInput::make('minutes')->label('Menit')->numeric()->minValue(0)->required(),
                            Forms\Components\Select::make('category')->label('Kategori')
                                ->options(ProductionLog::DOWNTIME_CATEGORIES)
                                ->required(),
                            Forms\Components\Select::make('machine_part_id')->label('Part Mesin')
                                ->relationship('machinePart', 'name')
                                ->searchable()->preload()
                                ->helperText('Daftar part ada di Master Data → Part Mesin.'),
                            Forms\Components\TextInput::make('cause_detail')->label('Keterangan'),
                        ])
                        ->columnSpanFull(),
                ]),
            Forms\Components\Placeholder::make('spk_summary')
                ->label('Informasi SPK Terpilih')
                ->columnSpanFull()
                ->visible(fn (Get $get) => filled($get('work_order_id')))
                ->content(function (Get $get) {
                    $workOrder = static::selectedWorkOrder($get('work_order_id'));

                    if (! $workOrder) {
                        return '-';
                    }

                    $target = (float) $workOrder->target_qty;
                    $produced = (float) $workOrder->produced_qty;
                    $inputQty = (float) ($get('good_qty') ?? 0);
                    $remaining = max(0, $target - $produced - $inputQty);
                    $unit = $workOrder->unit;
                    $fmt = fn (float $value) => number_format($value, 0, ',', '.').' '.$unit;

                    $items = [
                        'Produk' => $workOrder->product?->name ?? '-',
                        'Pekerjaan' => $workOrder->description,
                        'Lini / Mesin' => $workOrder->productionLine?->name ?? '-',
                        'Jadwal' => ($workOrder->scheduled_date?->format('d/m/Y') ?? '-')
                            .' • '.substr((string) $workOrder->start_time, 0, 5)
                            .'-'.substr((string) $workOrder->end_time, 0, 5)
                            .' • '.str((string) $workOrder->shift)->replace('_', ' ')->title(),
                        'SDM' => (int) $workOrder->sdm_count.' orang',
                        'Target' => $fmt($target),
                        'Hasil Terposting' => $fmt($produced),
                        'Hasil Input Ini' => $fmt($inputQty),
                        'Sisa Target' => $fmt($remaining),
                    ];

                    $rows = collect($items)
                        ->map(fn ($value, $label) => '<div style="display:flex;gap:8px;"><span style="min-width:140px;color:#6b7280;">'.$label.'</span>'
                            .'<span style="font-weight:600;">'.e($value).'</span></div>')
                        ->implode('');

                    return new HtmlString(
                        '<div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;padding:10px 14px;font-size:12px;color:#1e3a8a;display:grid;gap:4px;">'
                        .$rows
                        .'</div>'
                    );
                }),
            Forms\Components\Section::make('Spesifikasi Ukuran & Material')
                ->description(function (Get $get) {
                    $process = static::machineProcessType($get);

                    return $process
                        ? 'Input terukur untuk '.static::processLabel($process).'.'
                        : null;
                })
                ->columns(3)
                ->visible(fn (Get $get) => filled(static::machineProcessType($get))
                    && static::machineProcessType($get) !== 'PRESS')
                ->schema(fn (Get $get) => static::machineSpecFields(static::machineProcessType($get))),
            Forms\Components\Section::make('Hasil Produksi & Waste (kg)')->columns(3)->schema([
                Forms\Components\TextInput::make('good_qty')
                    ->label(fn (Get $get) => 'Hasil FG ('.static::unitLabel($get('work_order_id')).')')
                    ->helperText(fn (Get $get) => static::unitHelper($get('work_order_id'), $get('good_qty')))
                    ->numeric()->required()->live(onBlur: true), Forms\Components\TextInput::make('reject_qty')
                    ->label(fn (Get $get) => 'Reject ('.static::unitLabel($get('work_order_id')).')')
                    ->numeric()->default(0),
                Forms\Components\TextInput::make('good_weight_kg')->label('Berat FG (kg)')->numeric()->step('0.0001')->live(onBlur: true)->required()->helperText('Diisi manual sesuai berat aktual hasil timbangan operator.'),
                Forms\Components\TextInput::make('setup_weight_kg')->label('Waste Setup (kg)')->numeric()->step('0.0001')->default(0)->live(onBlur: true),
                Forms\Components\TextInput::make('trim_weight_kg')->label('Waste Trim (kg)')->numeric()->step('0.0001')->default(0)->live(onBlur: true),
                Forms\Components\TextInput::make('reject_weight_kg')->label('Waste BS / Reject (kg)')->numeric()->step('0.0001')->default(0)->live(onBlur: true),
            ]),
            Forms\Components\Section::make('Pemakaian Bahan Aktual')
                ->description('Diisi manual oleh operator/admin produksi sesuai pemakaian aktual di mesin (hasil timbangan atau catatan material keluar gudang). Nilai rencana SPK tidak dipakai otomatis.')
                ->columns(3)->schema([
                    Forms\Components\TextInput::make('core_paper_used_kg')
                        ->label(fn (Get $get) => static::coreUsageLabel(static::machineProcessType($get)))
                        ->numeric()->step('0.0001')->default(0)->live(onBlur: true),
                    Forms\Components\TextInput::make('skin_paper_used_kg')
                        ->label(fn (Get $get) => static::skinUsageLabel(static::machineProcessType($get)))
                        ->numeric()->step('0.0001')->default(0)->live(onBlur: true)
                        ->visible(fn (Get $get) => static::processUsesSkinPaper(static::machineProcessType($get))),
                    Forms\Components\TextInput::make('glue_used_kg')->label('Lem Dipakai (kg)')
                        ->numeric()->step('0.0001')->default(0)->live(onBlur: true)
                        ->visible(fn (Get $get) => static::processUsesGlue(static::machineProcessType($get))),
                    Forms\Components\Textarea::make('issue_notes')->label('Kendala / Catatan')->columnSpanFull(),
                ]),
            Forms\Components\Placeholder::make('mass_balance_banner')
                ->label('Neraca Massa (Mass Balance)')
                ->columnSpanFull()
                ->content(function (Get $get) {
                    $data = [
                        'machine_name' => $get('machine_name'),
                        'core_paper_used_kg' => $get('core_paper_used_kg'),
                        'skin_paper_used_kg' => $get('skin_paper_used_kg'),
                        'glue_used_kg' => $get('glue_used_kg'),
                        'good_weight_kg' => $get('good_weight_kg'),
                        'setup_weight_kg' => $get('setup_weight_kg'),
                        'trim_weight_kg' => $get('trim_weight_kg'),
                        'reject_weight_kg' => $get('reject_weight_kg'),
                    ];
                    $balance = ProductionLog::massBalanceFor($data);

                    if ($balance['skipped']) {
                        return new HtmlString(
                            '<div style="background:#f3f4f6;border:1px solid #d1d5db;border-radius:8px;padding:10px 14px;font-size:12px;color:#374151;">'
                            .'Mesin Press BS — neraca massa dilewati (input berupa limbah baled).</div>'
                        );
                    }

                    if ($balance['input'] <= 0) {
                        return new HtmlString(
                            '<div style="background:#f3f4f6;border:1px solid #d1d5db;border-radius:8px;padding:10px 14px;font-size:12px;color:#374151;">'
                            .'Pemakaian bahan aktual belum diisi — neraca massa dihitung setelah kertas dan lem aktual diinput operator.</div>'
                        );
                    }

                    $within = $balance['within_tolerance'];
                    $bg = $within ? '#ecfdf5' : '#fef2f2';
                    $border = $within ? '#059669' : '#dc2626';
                    $color = $within ? '#065f46' : '#991b1b';
                    $status = $within
                        ? '✓ Neraca Massa Seimbang (Selisih '.
                            number_format($balance['diff_pct'], 2, ',', '.').'% — Dalam Toleransi ±5%)'
                        : '⚠ PERINGATAN: Selisih Material '.
                            number_format($balance['diff_pct'], 2, ',', '.').'% Melebihi Toleransi ±5%!';

                    return new HtmlString(
                        '<div style="background:'.$bg.';border:1px solid '.$border.';border-radius:8px;padding:10px 14px;font-size:12px;color:'.$color.';">'
                        .'<div style="font-weight:700;">'.$status.'</div>'
                        .'<div style="margin-top:4px;opacity:0.85;">Total Input Material: '.number_format($balance['input'], 2, ',', '.').
                            ' Kg | Total Output (FG + Setup + Trim + BS): '.number_format($balance['output'], 2, ',', '.').
                            ' Kg | Selisih: '.($balance['diff_kg'] >= 0 ? '+' : '').number_format($balance['diff_kg'], 2, ',', '.').
                            ' Kg ('.($balance['diff_pct'] >= 0 ? '+' : '').number_format($balance['diff_pct'], 2, ',', '.').'% )</div>'
                        .'</div>'
                    );
                }),
            Forms\Components\Textarea::make('diff_reason')
                ->label('Alasan Selisih (wajib bila selisih > 5%)')
                ->columnSpanFull()
                ->visible(function (Get $get) {
                    $balance = ProductionLog::massBalanceFor([
                        'machine_name' => $get('machine_name'),
                        'core_paper_used_kg' => $get('core_paper_used_kg'),
                        'skin_paper_used_kg' => $get('skin_paper_used_kg'),
                        'glue_used_kg' => $get('glue_used_kg'),
                        'good_weight_kg' => $get('good_weight_kg'),
                        'setup_weight_kg' => $get('setup_weight_kg'),
                        'trim_weight_kg' => $get('trim_weight_kg'),
                        'reject_weight_kg' => $get('reject_weight_kg'),
                    ]);

                    return ! $balance['skipped'] && ! $balance['within_tolerance'];
                })
                ->required(function (Get $get) {
                    $balance = ProductionLog::massBalanceFor([
                        'machine_name' => $get('machine_name'),
                        'core_paper_used_kg' => $get('core_paper_used_kg'),
                        'skin_paper_used_kg' => $get('skin_paper_used_kg'),
                        'glue_used_kg' => $get('glue_used_kg'),
                        'good_weight_kg' => $get('good_weight_kg'),
                        'setup_weight_kg' => $get('setup_weight_kg'),
                        'trim_weight_kg' => $get('trim_weight_kg'),
                        'reject_weight_kg' => $get('reject_weight_kg'),
                    ]);

                    return ! $balance['skipped'] && ! $balance['within_tolerance'];
                }),
        ]);
    }

    /** SPK terpilih pada form, dipakai untuk isian otomatis & label satuan. */
    protected static function selectedWorkOrder(?string $workOrderId): ?WorkOrder
    {
        if (blank($workOrderId)) {
            return null;
        }

        return WorkOrder::with([
            'product',
            'productionLine',
            'salesOrderItem.corePaper',
            'salesOrderItem.topPaper',
            'salesOrderItem.bottomPaper',
        ])->find($workOrderId);
    }

    /** Mesin yang memakai kertas skin/liner: Laminating (kraft atas-bawah) dan Mesin Siku. */
    protected static function processUsesSkinPaper(?string $process): bool
    {
        return in_array($process, ['LAMINATING', 'ANGLEBOARD'], true);
    }

    /** Mesin yang memakai lem: ECK (perekat core), Laminating, Mesin Siku, dan Assembling. */
    protected static function processUsesGlue(?string $process): bool
    {
        return in_array($process, ['ECK', 'LAMINATING', 'ANGLEBOARD', 'ASSEMBLING'], true);
    }

    /**
     * Spesifikasi ukuran & material awal diambil dari SPK (item Sales Order dan
     * snapshot kalkulasi). Nilai yang tidak tersedia memakai default proses.
     */
    protected static function machineSpecFromWorkOrder(WorkOrder $workOrder, ?string $process): array
    {
        $data = static::machineDefaults($process);
        $item = $workOrder->salesOrderItem;
        $input = ($workOrder->calc_snapshot ?? [])['input'] ?? [];

        $pick = function (string $key) use ($item, $input): ?float {
            $value = $input[$key] ?? $item?->{$key} ?? null;

            return filled($value) ? (float) $value : null;
        };

        $dimensions = match ($process) {
            'ECK' => [
                'cell_mm' => $pick('cell_size_mm'),
                'roll_width_mm' => $pick('roll_width_mm'),
                'cut_height_mm' => $pick('thickness_mm'),
            ],
            'LAMINATING' => [
                'cell_mm' => $pick('cell_size_mm'),
                'length_mm' => $pick('length_mm'),
                'width_mm' => $pick('width_mm'),
                'thickness_mm' => $pick('thickness_mm'),
            ],
            'CUTTING' => [
                'cell_mm' => $pick('cell_size_mm'),
                'cut_length_mm' => $pick('length_mm'),
                'cut_width_mm' => $pick('width_mm'),
                'cut_thickness_mm' => $pick('thickness_mm'),
            ],
            'CNC' => [
                'cell_mm' => $pick('cell_size_mm'),
                'length_mm' => $pick('length_mm'),
                'width_mm' => $pick('width_mm'),
                'thickness_mm' => $pick('thickness_mm'),
            ],
            'ASSEMBLING' => [
                'cell_mm' => $pick('cell_size_mm'),
                'length_mm' => $pick('length_mm'),
                'width_mm' => $pick('width_mm'),
                'thickness_mm' => $pick('thickness_mm'),
            ],
            'ANGLEBOARD' => [
                'side_a_mm' => $pick('side_a_mm'),
                'side_b_mm' => $pick('side_b_mm'),
                'length_mm' => $pick('length_mm'),
                'actual_thickness_mm' => $pick('thickness_mm'),
            ],
            'SLITTING' => [
                'jumbo_width_mm' => $pick('roll_width_mm'),
            ],
            default => [],
        };

        foreach ($dimensions as $name => $value) {
            if ($value !== null) {
                $data[$name] = $value;
            }
        }

        // Gramatur skin = total gramatur kertas atas + bawah pada item SPK.
        $skinGsm = (float) ($item?->topPaper?->gsm ?? 0) + (float) ($item?->bottomPaper?->gsm ?? 0);
        if ($process === 'LAMINATING' && $skinGsm > 0) {
            $data['skin_gsm'] = $skinGsm;
        }

        // Gramatur slitting mengikuti kertas jumbo (core) yang dipakai SPK.
        if ($process === 'SLITTING' && (float) ($item?->corePaper?->gsm ?? 0) > 0) {
            $data['slit_gsm'] = (float) $item->corePaper->gsm;
        }

        // Material core/skin mengikuti material yang direncanakan pada SPK.
        $materials = [
            'core_material_id' => $item?->core_paper_material_id,
            'top_material_id' => $item?->top_paper_material_id,
            'bottom_material_id' => $item?->bottom_paper_material_id,
        ];

        if ($process === 'ANGLEBOARD') {
            $materials['skin_material_id'] = $item?->top_paper_material_id
                ?? $item?->bottom_paper_material_id;
        }

        foreach ($materials as $name => $materialId) {
            if (filled($materialId)) {
                $data[$name] = (string) $materialId;
            }
        }

        return $data;
    }

    /** Jenis proses mesin dari lini produksi SPK, fallback dari nama mesin. */
    protected static function machineProcessType(Get $get): ?string
    {
        return static::processType($get('work_order_id'), $get('machine_name'));
    }

    protected static function processType(?string $workOrderId, ?string $machineName): ?string
    {
        $type = static::selectedWorkOrder($workOrderId)?->productionLine?->process_type;

        if (filled($type)) {
            return $type;
        }

        $name = strtolower((string) $machineName);

        return match (true) {
            str_contains($name, 'eck') => 'ECK',
            str_contains($name, 'laminating') => 'LAMINATING',
            str_contains($name, 'siku') => 'ANGLEBOARD',
            str_contains($name, 'slitting') => 'SLITTING',
            str_contains($name, 'cnc') => 'CNC',
            str_contains($name, 'assembling') => 'ASSEMBLING',
            str_contains($name, 'press') => 'PRESS',
            str_contains($name, 'potong') => 'CUTTING',
            default => null,
        };
    }

    protected static function processLabel(string $process): string
    {
        return match ($process) {
            'ECK' => 'Mesin ECK',
            'LAMINATING' => 'Mesin Laminating',
            'CUTTING' => 'Potong Papan Kecil',
            'CNC' => 'Mesin CNC',
            'ASSEMBLING' => 'Assembling',
            'ANGLEBOARD' => 'Mesin Siku',
            'SLITTING' => 'Slitting Kertas',
            'PRESS' => 'Press BS',
            default => $process,
        };
    }

    /** Field spesifikasi yang ditampilkan sesuai jenis mesin (mengikuti prototipe). */
    protected static function machineSpecFields(?string $process): array
    {
        if (blank($process)) {
            return [];
        }

        $fields = [];

        foreach (static::dimensionFields($process) as [$name, $label, $default]) {
            $fields[] = Forms\Components\TextInput::make('machine_data.'.$name)
                ->label($label)
                ->numeric()
                ->step('0.01')
                ->default($default);
        }

        foreach (static::materialFields($process) as $field) {
            $fields[] = $field;
        }

        if ($process === 'SLITTING') {
            $fields[] = Forms\Components\Repeater::make('machine_data.slitting_cuts')
                ->label('Rincian Hasil Potongan Slitting')
                ->helperText('Satu roll jumbo bisa dipotong menjadi beberapa ukuran lebar untuk stok bahan baku Mesin Siku.')
                ->addActionLabel('Tambah Ukuran Potong')
                ->defaultItems(1)
                ->columns(3)
                ->schema([
                    Forms\Components\TextInput::make('width_mm')->label('Lebar Potong (mm)')->numeric()->required(),
                    Forms\Components\TextInput::make('qty_roll')->label('Jumlah Roll')->numeric()->default(0),
                    Forms\Components\TextInput::make('weight_kg')->label('Berat (kg)')->numeric()->step('0.0001')->default(0),
                ])
                ->columnSpanFull();

            $fields[] = Forms\Components\Placeholder::make('slitting_cuts_summary')
                ->label('Total Hasil Potongan')
                ->columnSpanFull()
                ->content(function (Get $get) {
                    $cuts = collect($get('machine_data.slitting_cuts') ?? []);

                    return new HtmlString(
                        'Total Potongan: <strong>'.number_format((float) $cuts->sum('qty_roll'), 0, ',', '.').' Roll</strong> | '
                        .'<strong>'.number_format((float) $cuts->sum('weight_kg'), 2, ',', '.').' Kg</strong>'
                    );
                });
        }

        return $fields;
    }

    /** Nilai awal spesifikasi mesin saat SPK dipilih (mengikuti prototipe). */
    protected static function machineDefaults(?string $process): array
    {
        $data = [];

        foreach (static::dimensionFields($process ?? '') as [$name, , $default]) {
            $data[$name] = $default;
        }

        // Always include material field keys so Livewire entanglement can bind to them
        $data['top_material_id'] = null;
        $data['bottom_material_id'] = null;
        $data['core_material_id'] = null;
        $data['skin_material_id'] = null;

        if ($process === 'SLITTING') {
            $data['slitting_cuts'] = [['width_mm' => null, 'qty_roll' => 0, 'weight_kg' => 0]];
        }

        return $data;
    }

    /** @return array<int, array{0: string, 1: string, 2: float}> */
    protected static function dimensionFields(string $process): array
    {
        return match ($process) {
            'ECK' => [
                ['cell_mm', 'Ukuran Cell (mm)', 15],
                ['roll_width_mm', 'Lebar Kertas (mm)', 1300],
                ['cut_height_mm', 'Tinggi Potong (mm)', 18.5],
                ['roll_count', 'Jumlah Roll', 6],
            ],
            'LAMINATING' => [
                ['cell_mm', 'Cell Core (mm)', 15],
                ['length_mm', 'Panjang Papan (mm)', 2440],
                ['width_mm', 'Lebar Papan (mm)', 1220],
                ['thickness_mm', 'Tebal Total (mm)', 20],
                ['skin_gsm', 'Gramatur Skin (GSM)', 200],
            ],
            'CUTTING' => [
                ['cell_mm', 'Cell Core (mm)', 15],
                ['cut_length_mm', 'Panjang Potong (mm)', 1000],
                ['cut_width_mm', 'Lebar Potong (mm)', 200],
                ['cut_thickness_mm', 'Tebal Papan (mm)', 20],
            ],
            'CNC' => [
                ['cell_mm', 'Cell Core (mm)', 15],
                ['length_mm', 'Panjang CNC (mm)', 1200],
                ['width_mm', 'Lebar CNC (mm)', 800],
                ['thickness_mm', 'Tebal CNC (mm)', 25],
            ],
            'ASSEMBLING' => [
                ['cell_mm', 'Cell Core (mm)', 15],
                ['length_mm', 'Panjang Rakitan (mm)', 1200],
                ['width_mm', 'Lebar Rakitan (mm)', 1000],
                ['thickness_mm', 'Tinggi Rakitan (mm)', 120],
            ],
            'ANGLEBOARD' => [
                ['side_a_mm', 'Lebar Sisi A (mm)', 50],
                ['side_b_mm', 'Lebar Sisi B (mm)', 50],
                ['length_mm', 'Panjang Siku (mm)', 1000],
                ['actual_thickness_mm', 'Tebal Aktual Terukur (mm)', 5],
            ],
            'SLITTING' => [
                ['jumbo_width_mm', 'Lebar Roll Jumbo (mm)', 1600],
                ['slit_width_mm', 'Lebar Hasil Slit (mm)', 120],
                ['blade_count', 'Jumlah Pisau', 12],
                ['slit_gsm', 'Gramatur (GSM)', 400],
            ],
            default => [],
        };
    }

    /** Pilihan material core/skin sesuai mesin (Laminating dan Mesin Siku). */
    protected static function materialFields(string $process): array
    {
        $options = fn (?string $paperType = null) => Material::query()
            ->where('category', 'PAPER_ROLL')
            ->where('is_active', true)
            ->when($paperType, fn ($query) => $query->where('paper_type', $paperType))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();

        $select = fn (string $name, string $label, array $choices) => Forms\Components\Select::make('machine_data.'.$name)
            ->label($label)
            ->options($choices)
            ->searchable()
            ->placeholder('-');

        return match ($process) {
            'ECK' => [
                $select('core_material_id', 'Kertas Core (Medium)', $options('MEDIUM')),
            ],
            'LAMINATING' => [
                $select('top_material_id', 'Kertas Atas / Top', $options('KRAFT')),
                $select('bottom_material_id', 'Kertas Bawah / Bottom', $options()),
            ],
            'ANGLEBOARD' => [
                $select('core_material_id', 'Kertas Chip / Core', $options()),
                $select('skin_material_id', 'Kertas Linear / Skin', $options()),
            ],
            default => [],
        };
    }

    protected static function coreUsageLabel(?string $process): string
    {
        return match ($process) {
            'ANGLEBOARD' => 'Kertas Chip Dipakai (kg)',
            'SLITTING' => 'Kertas Jumbo Dipakai (kg)',
            default => 'Kertas Core Dipakai (kg)',
        };
    }

    protected static function skinUsageLabel(?string $process): string
    {
        return $process === 'ANGLEBOARD'
            ? 'Kertas Linear Dipakai (kg)'
            : 'Kertas Skin Dipakai (kg)';
    }

    /** Satuan hasil FG mengikuti jenis mesin pada lini produksi SPK. */
    protected static function unitLabel(?string $workOrderId): string
    {
        $processType = static::selectedWorkOrder($workOrderId)?->productionLine?->process_type;

        return match ($processType) {
            'ECK' => 'Layer',
            'ASSEMBLING' => 'Set',
            'SLITTING' => 'Roll',
            'PRESS' => 'Ball',
            default => 'Pcs',
        };
    }

    protected static function unitHelper(?string $workOrderId, mixed $goodQty = null): string
    {
        $workOrder = static::selectedWorkOrder($workOrderId);

        if (! $workOrder) {
            return 'Satuan mengikuti jenis mesin SPK.';
        }

        $remaining = max(
            0,
            (float) $workOrder->target_qty - (float) $workOrder->produced_qty - (float) ($goodQty ?? 0)
        );

        return 'Sisa target SPK setelah input ini: '.number_format($remaining, 0, ',', '.').' '.$workOrder->unit
            .'. Status SPK berubah otomatis setelah laporan diposting.';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('log_date')->label('Tanggal')->date('d/m/Y')->sortable(),
                Tables\Columns\TextColumn::make('batch_number')->label('Batch')
                    ->searchable()->copyable()->placeholder('—')
                    ->description('Klik untuk membuka kartu batch + QR')
                    ->url(fn (ProductionLog $record) => $record->batch_number
                        ? BatchDetail::getUrl(['batchNumber' => $record->batch_number])
                        : null)
                    ->openUrlInNewTab(),
                Tables\Columns\TextColumn::make('workOrder.number')->label('SPK')->searchable(),
                Tables\Columns\TextColumn::make('shift')->label('Shift'),
                Tables\Columns\TextColumn::make('leader_name')->label('Leader'),
                Tables\Columns\TextColumn::make('good_qty')->label('FG')->numeric(decimalPlaces: 0),
                Tables\Columns\TextColumn::make('reject_qty')->label('Reject')->numeric(decimalPlaces: 0),
                Tables\Columns\TextColumn::make('waste')->label('Total Waste (kg)')
                    ->state(fn (ProductionLog $record) => number_format($record->totalWasteKg(), 2, ',', '.')),
                Tables\Columns\TextColumn::make('downtime_category')->label('Kategori Downtime')
                    ->description(fn (ProductionLog $record) => $record->downtime_minutes > 0
                        ? $record->downtime_minutes.' menit'
                        : null)
                    ->placeholder('—')
                    ->wrap(),
                Tables\Columns\BadgeColumn::make('status')->label('Status')
                    ->formatStateUsing(fn (string $state) => $state === 'POSTED' ? 'Diposting' : 'Draft')
                    ->colors(['gray' => 'DRAFT', 'success' => 'POSTED']),
            ])
            ->actions([
                Tables\Actions\Action::make('label')
                    ->label('Label QR')
                    ->icon('heroicon-o-qr-code')
                    ->color('gray')
                    ->url(fn (ProductionLog $record) => route('production-logs.label', $record))
                    ->openUrlInNewTab(),
                Tables\Actions\Action::make('pdf')
                    ->label('Cetak PDF')
                    ->icon('heroicon-o-printer')
                    ->color('gray')
                    ->url(fn (ProductionLog $record) => route('production-logs.pdf', $record))
                    ->openUrlInNewTab(),
                Tables\Actions\ViewAction::make()->label('Lihat')->modalWidth('5xl')
                    ->visible(fn (ProductionLog $record) => $record->status === 'POSTED'),
                Tables\Actions\EditAction::make()->modalWidth('5xl')
                    ->visible(fn (ProductionLog $record) => $record->status === 'DRAFT'),
                static::guardedDeleteAction(function (ProductionLog $record): void {
                    if ($record->status !== 'DRAFT') {
                        throw new \RuntimeException('Laporan sudah diposting sehingga stok bahan dan hasil produksi sudah berubah. Laporan yang diposting tidak dapat dihapus.');
                    }
                }),
                Tables\Actions\Action::make('post')->label('Posting')->icon('heroicon-o-check-circle')
                    ->color('success')->requiresConfirmation()
                    ->visible(fn (ProductionLog $record) => $record->status === 'DRAFT')
                    ->action(function (ProductionLog $record) {
                        try {
                            app(WorkOrderService::class)->postProductionLog($record);
                            Notification::make()->title('Laporan diposting, stok bahan & FG diperbarui')->success()->send();
                            Log::info('ProductionLog posted', ['log_id' => $record->id]);
                        } catch (\Throwable $e) {
                            Notification::make()->title('Gagal posting')->body($e->getMessage())->danger()->send();
                            Log::error('ProductionLog post failed', [
                                'log_id' => $record->id,
                                'error' => $e->getMessage(),
                            ]);
                        }
                    }),
            ])
            ->defaultSort('log_date', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageProductionLogs::route('/')];
    }
}
