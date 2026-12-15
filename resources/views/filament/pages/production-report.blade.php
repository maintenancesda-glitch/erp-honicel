@php
    $rows = $this->rows;
    $totals = $this->totals;
    $specRows = $this->specRows;
    $detailRows = $this->detailRows;
    $timeModes = ['day' => 'harian', 'week' => 'mingguan', 'month' => 'bulanan', 'year' => 'tahunan'];
    $kg = fn ($value) => number_format((float) $value, 2, ',', '.');
    $num = fn ($value) => number_format((float) $value, 0, ',', '.');
    $pct = fn ($value) => $value === null ? 'n/a' : number_format($value * 100, 1, ',', '.').'%';
    $share = fn (float $part, float $total) => $total > 0 ? $part / $total : null;
@endphp

<x-filament-panels::page>
    <div class="mx-auto w-full min-w-0 max-w-[1600px] space-y-4">
        <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
            <div class="flex flex-wrap items-end gap-4">
                <label class="block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">Rentang</span>
                    <select wire:model.live="granularity"
                            class="mt-1 block rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white">
                        @foreach ($this->granularityOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">Tanggal acuan</span>
                    <input type="date" wire:model.live="anchor"
                           class="mt-1 block rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white" />
                </label>
                <label class="block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">Mesin</span>
                    <select wire:model.live="machine"
                            class="mt-1 block rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white">
                        @foreach ($this->machineOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">Lini produksi</span>
                    <select wire:model.live="line"
                            class="mt-1 block rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white">
                        @foreach ($this->lineOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">Shift</span>
                    <select wire:model.live="shift"
                            class="mt-1 block rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white">
                        @foreach ($this->shiftOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">Mode tabel / baris rekap</span>
                    <select wire:model.live="groupBy"
                            class="mt-1 block rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white">
                        @foreach ($this->groupByOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>

            <div class="mt-3 flex flex-wrap items-center gap-3 border-t border-gray-100 pt-3 dark:border-gray-800">
                <p class="text-sm font-semibold text-gray-800 dark:text-gray-200">
                    Periode: {{ $this->periodLabel }}
                </p>
                <div class="flex gap-2 sm:ml-auto">
                    <x-filament::button wire:click="exportExcel" size="sm" color="gray" icon="heroicon-o-arrow-down-tray">
                        Excel
                    </x-filament::button>
                    <x-filament::button wire:click="exportPdf" size="sm" color="gray" icon="heroicon-o-document-arrow-down">
                        PDF
                    </x-filament::button>
                </div>
                <p class="w-full text-xs text-gray-500 dark:text-gray-400">
                    Semua angka diambil dari laporan produksi berstatus <strong>Diposting</strong>.
                    Utilitas = waktu jalan ÷ (480 menit × jumlah laporan shift).
                </p>
            </div>
        </div>

        @if ($totals)
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                    <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Total bahan masuk</div>
                    <div class="mt-1 font-mono text-xl font-bold text-gray-900 dark:text-white">{{ $kg($totals['input_kg']) }} kg</div>
                    <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $num($totals['logs']) }} laporan shift</div>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                    <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Hasil jadi (FG)</div>
                    <div class="mt-1 font-mono text-xl font-bold text-emerald-600 dark:text-emerald-400">{{ $kg($totals['fg_kg']) }} kg</div>
                    <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $pct($share($totals['fg_kg'], $totals['input_kg'])) }} dari bahan masuk</div>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                    <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Total waste / BS</div>
                    <div class="mt-1 font-mono text-xl font-bold text-red-600 dark:text-red-400">{{ $kg($totals['waste_kg']) }} kg</div>
                    <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $pct($share($totals['waste_kg'], $totals['input_kg'])) }} dari bahan masuk</div>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                    <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Utilitas mesin</div>
                    <div class="mt-1 font-mono text-xl font-bold text-sky-600 dark:text-sky-400">{{ $pct($totals['utilization']) }}</div>
                    <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        Jalan {{ $num($totals['run_minutes']) }} dari {{ $num($totals['planned_minutes']) }} menit
                    </div>
                </div>
            </div>
        @endif

        <x-filament::section heading="Rekap Material, Hasil Jadi & Waste">
            @if ($rows === [])
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    Belum ada laporan produksi yang diposting pada periode dan filter ini.
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1300px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-[11px] uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Kelompok / Periode</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Laporan</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Kertas Core (kg)</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Kertas Skin (kg)</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Lem (kg)</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Total Bahan (kg)</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">FG (kg)</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">BS Setup (kg)</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Potongan Pinggir (kg)</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">BS Produksi (kg)</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Selisih Neraca (kg)</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Waktu Jalan (mnt)</th>
                                <th class="px-3 py-2 text-center font-semibold whitespace-nowrap">Utilitas</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($rows as $row)
                                @php
                                    $utilBadge = match (true) {
                                        $row['utilization'] === null => 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300',
                                        $row['utilization'] >= 0.85 => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300',
                                        $row['utilization'] >= 0.60 => 'bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300',
                                        default => 'bg-red-50 text-red-700 dark:bg-red-950/50 dark:text-red-300',
                                    };
                                @endphp
                                <tr class="align-top hover:bg-gray-50 dark:hover:bg-gray-800/50">
                                    <td class="px-3 py-2.5 font-medium whitespace-nowrap text-gray-800 dark:text-gray-200">{{ $row['label'] }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ $num($row['logs']) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ $kg($row['core_kg']) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ $kg($row['skin_kg']) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ $kg($row['glue_kg']) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono font-semibold">{{ $kg($row['input_kg']) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono">
                                        {{ $kg($row['fg_kg']) }}
                                        <div class="text-[11px] text-gray-500 dark:text-gray-400">{{ $pct($share($row['fg_kg'], $row['input_kg'])) }}</div>
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono">
                                        {{ $kg($row['setup_kg']) }}
                                        <div class="text-[11px] text-gray-500 dark:text-gray-400">{{ $pct($share($row['setup_kg'], $row['input_kg'])) }}</div>
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono">
                                        {{ $kg($row['trim_kg']) }}
                                        <div class="text-[11px] text-gray-500 dark:text-gray-400">{{ $pct($share($row['trim_kg'], $row['input_kg'])) }}</div>
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono">
                                        {{ $kg($row['bs_kg']) }}
                                        <div class="text-[11px] text-gray-500 dark:text-gray-400">{{ $pct($share($row['bs_kg'], $row['input_kg'])) }}</div>
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono {{ $row['diff_kg'] < 0 ? 'text-red-600 dark:text-red-400' : 'text-gray-600 dark:text-gray-300' }}">
                                        {{ ($row['diff_kg'] >= 0 ? '+' : '') . $kg($row['diff_kg']) }}
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono whitespace-nowrap">
                                        {{ $num($row['run_minutes']) }} / {{ $num($row['planned_minutes']) }}
                                    </td>
                                    <td class="px-3 py-2.5 text-center">
                                        <span class="inline-block rounded-full px-2 py-0.5 font-mono text-xs font-bold {{ $utilBadge }}">{{ $pct($row['utilization']) }}</span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        @if ($totals && $groupBy !== 'total')
                            <tfoot>
                                <tr class="border-t-2 border-gray-300 bg-gray-50 font-semibold dark:border-gray-600 dark:bg-gray-800/60">
                                    <td class="px-3 py-2.5 whitespace-nowrap">Total periode</td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ $num($totals['logs']) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ $kg($totals['core_kg']) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ $kg($totals['skin_kg']) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ $kg($totals['glue_kg']) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ $kg($totals['input_kg']) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ $kg($totals['fg_kg']) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ $kg($totals['setup_kg']) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ $kg($totals['trim_kg']) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ $kg($totals['bs_kg']) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ ($totals['diff_kg'] >= 0 ? '+' : '') . $kg($totals['diff_kg']) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono whitespace-nowrap">
                                        {{ $num($totals['run_minutes']) }} / {{ $num($totals['planned_minutes']) }}
                                    </td>
                                    <td class="px-3 py-2.5 text-center font-mono">{{ $pct($totals['utilization']) }}</td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>

                <div class="mt-4 grid gap-2 text-xs text-gray-500 dark:text-gray-400 lg:grid-cols-2">
                    <p>
                        <strong>BS Setup</strong> = bahan terbuang saat setting/ganti ukuran sebelum produksi normal.
                        <strong>Potongan pinggir (trim)</strong> = sisa tepi saat pemotongan.
                        <strong>BS Produksi</strong> = produk gagal saat mesin sudah berjalan.
                    </p>
                    <p>
                        Persen di bawah setiap kolom dihitung terhadap <strong>total bahan masuk</strong> kelompok tersebut.
                        Kolom <strong>Selisih Neraca</strong> = (FG + BS setup + trim + BS produksi) − bahan masuk; nilai jauh dari nol berarti ada pemakaian yang belum tercatat.
                    </p>
                </div>
            @endif
        </x-filament::section>

        <x-filament::section heading="Analisis Kesulitan per Ukuran / Spesifikasi"
                             description="Ukuran diambil dari item pesanan, lalu master produk, lalu dimensi yang diisi operator. Diurutkan dari rate waste tertinggi.">
            @if ($specRows === [])
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    Belum ada laporan produksi yang diposting pada periode dan filter ini.
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1050px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-[11px] uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Spesifikasi Ukuran</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Batch</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Output FG (kg)</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Setup / Trim / BS (kg)</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Total Waste (kg)</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Rate Waste</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">BS Produksi (kg)</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Downtime (mnt)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($specRows as $row)
                                <tr class="align-top hover:bg-gray-50 dark:hover:bg-gray-800/50">
                                    <td class="px-3 py-2.5 font-mono font-medium whitespace-nowrap text-gray-800 dark:text-gray-200">{{ $row['spec'] }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ $num($row['batches']) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ $kg($row['fg_kg']) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono text-gray-600 dark:text-gray-300">
                                        {{ $kg($row['setup_kg']) }} / {{ $kg($row['trim_kg']) }} / {{ $kg($row['bs_kg']) }}
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono font-semibold">{{ $kg($row['waste_kg']) }}</td>
                                    <td class="px-3 py-2.5 text-right">
                                        @php
                                            $rate = $row['waste_rate'];
                                            $rateBadge = match (true) {
                                                $rate === null => 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300',
                                                $rate > 0.12 => 'bg-red-50 text-red-700 dark:bg-red-950/50 dark:text-red-300',
                                                default => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300',
                                            };
                                        @endphp
                                        <span class="inline-block rounded-full px-2 py-0.5 font-mono text-xs font-bold {{ $rateBadge }}">{{ $pct($rate) }}</span>
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ $kg($row['bs_kg']) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono text-amber-700 dark:text-amber-400">{{ $num($row['downtime_minutes']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                    <strong>Rate waste</strong> = (setup + trim + BS) ÷ (FG + setup + trim + BS) pada ukuran tersebut.
                    Ukuran dengan rate di atas 12% ditandai merah; angkanya bisa dipakai memutuskan ukuran mana yang perlu review harga atau setting mesin.
                </p>
            @endif
        </x-filament::section>

        <x-filament::section heading="Log Detail per Batch"
                             description="Satu baris per laporan shift yang sudah diposting, terbaru di atas.">
            @if ($detailRows === [])
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    Belum ada laporan produksi yang diposting pada periode dan filter ini.
                </p>
            @else
                <div class="max-h-[560px] overflow-auto">
                    <table class="w-full min-w-[1350px] text-left text-sm">
                        <thead class="sticky top-0 bg-white dark:bg-gray-900">
                            <tr class="border-b border-gray-200 text-[11px] uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Tanggal &amp; Shift</th>
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Batch</th>
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Mesin &amp; Lini</th>
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Leader &amp; SDM</th>
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">PO / Customer</th>
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Spesifikasi</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Output FG</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Setup / Trim / BS</th>
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Downtime &amp; Kendala</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($detailRows as $row)
                                <tr class="align-top hover:bg-gray-50 dark:hover:bg-gray-800/50">
                                    <td class="px-3 py-2.5 whitespace-nowrap">
                                        <div class="font-mono font-semibold text-gray-800 dark:text-gray-200">{{ $row['log_date']?->format('d/m/Y') ?? '—' }}</div>
                                        <div class="text-[11px] text-sky-600 dark:text-sky-400">{{ str_replace('_', ' ', (string) $row['shift']) }}</div>
                                    </td>
                                    <td class="px-3 py-2.5 font-mono whitespace-nowrap">
                                        @if ($row['batch_number'])
                                            <a href="{{ \App\Filament\Pages\BatchDetail::getUrl(['batchNumber' => $row['batch_number']]) }}"
                                               class="text-emerald-600 underline-offset-2 hover:underline dark:text-emerald-400">{{ $row['batch_number'] }}</a>
                                        @else
                                            —
                                        @endif
                                        <div class="text-[11px] text-gray-500 dark:text-gray-400">{{ $row['work_order'] ?: 'Tanpa SPK' }}</div>
                                    </td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">
                                        <div class="font-medium text-gray-800 dark:text-gray-200">{{ $row['machine_name'] ?: '—' }}</div>
                                        <div class="text-[11px] text-gray-500 dark:text-gray-400">{{ $row['line_name'] ?: 'Lini tidak dikenal' }}</div>
                                    </td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">
                                        <div class="text-gray-800 dark:text-gray-200">{{ $row['leader_name'] ?: '—' }}</div>
                                        <div class="text-[11px] text-gray-500 dark:text-gray-400">{{ $row['sdm'] ? $row['sdm'].' org' : 'SDM tidak diisi' }}</div>
                                    </td>
                                    <td class="px-3 py-2.5 whitespace-nowrap text-[11px]">
                                        <div class="text-gray-800 dark:text-gray-200">{{ $row['sales_order'] ?: '—' }}</div>
                                        <div class="text-gray-500 dark:text-gray-400">{{ $row['customer'] ?: 'Tanpa customer' }}</div>
                                        @if ($row['customer_po'])
                                            <div class="text-amber-700 dark:text-amber-400">PO {{ $row['customer_po'] }}</div>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2.5 font-mono text-[11px] whitespace-nowrap text-gray-600 dark:text-gray-300">{{ $row['spec'] }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono whitespace-nowrap">
                                        <div class="font-bold text-gray-900 dark:text-white">{{ $num($row['good_qty']) }} {{ $row['unit'] ?: 'pcs' }}</div>
                                        <div class="text-[11px] text-emerald-600 dark:text-emerald-400">{{ $kg($row['fg_kg']) }} kg</div>
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono text-[11px] whitespace-nowrap text-red-700 dark:text-red-400">
                                        {{ $kg($row['setup_kg']) }} / {{ $kg($row['trim_kg']) }} / {{ $kg($row['bs_kg']) }}
                                    </td>
                                    <td class="max-w-[280px] px-3 py-2.5 text-[11px]">
                                        <div class="font-mono text-amber-700 dark:text-amber-400">{{ $num($row['downtime_minutes']) }} mnt</div>
                                        <div class="text-gray-600 dark:text-gray-300">{{ $row['downtime_category'] ?: 'Tanpa kategori' }}</div>
                                        @if ($row['issue_notes'])
                                            <div class="text-gray-500 dark:text-gray-400">{{ \Illuminate\Support\Str::limit((string) $row['issue_notes'], 80) }}</div>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                    Nomor batch dapat diklik untuk membuka halaman QR batch. Nomor pallet belum ada di laporan produksi,
                    jadi identitas batch dipakai sebagai penanda fisik.
                </p>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
