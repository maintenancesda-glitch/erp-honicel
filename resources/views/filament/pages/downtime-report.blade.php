@php
    $stats = $this->stats;
    $frequent = $this->mostFrequent;
    $longest = $this->longest;
    $byMachine = $this->byMachine;
    $byLine = $this->byLine;
    $byCategory = $this->byCategory;
    $matrix = $this->matrix;
    $incidents = $this->topIncidents;
    $pareto = $this->pareto;
    $paretoMissing = $this->paretoMissing;
    $parts = $this->parts;
    $coverage = $this->eventCoverage;
    $num = fn ($value) => number_format((float) $value, 0, ',', '.');
    $dec = fn ($value) => number_format((float) $value, 1, ',', '.');
    $pct = fn ($value) => $value === null ? 'n/a' : number_format($value * 100, 1, ',', '.').'%';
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
                    Sumber: kategori kendala &amp; menit downtime pada laporan produksi berstatus <strong>Diposting</strong>.
                </p>
            </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Total downtime</div>
                <div class="mt-1 font-mono text-xl font-bold text-red-600 dark:text-red-400">{{ $num($stats['minutes']) }} menit</div>
                <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $num($stats['minutes'] / 60) }} jam pada periode ini</div>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Jumlah kejadian</div>
                <div class="mt-1 font-mono text-xl font-bold text-gray-900 dark:text-white">{{ $num($stats['incidents']) }}</div>
                <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">dari {{ $num($stats['logs']) }} laporan shift</div>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Rata-rata per kejadian</div>
                <div class="mt-1 font-mono text-xl font-bold text-gray-900 dark:text-white">{{ $stats['avg_minutes'] === null ? 'n/a' : $dec($stats['avg_minutes']).' menit' }}</div>
                <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $num($stats['machines']) }} mesin terdampak</div>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Kehilangan waktu produksi</div>
                <div class="mt-1 font-mono text-xl font-bold text-amber-600 dark:text-amber-400">{{ $pct($stats['share']) }}</div>
                <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                    {{ $num($stats['minutes']) }} dari {{ $num($stats['planned_minutes']) }} menit tersedia
                </div>
            </div>
        </div>

        @if ($byCategory !== [])
            @php
                $colors = ['#0ea5e9', '#f59e0b', '#ef4444', '#10b981', '#8b5cf6', '#64748b', '#ec4899', '#14b8a6'];
                $segments = [];
                $cursor = 0.0;
                foreach ($byCategory as $index => $row) {
                    $share = (float) ($row['share'] ?? 0);
                    if ($share <= 0) {
                        continue;
                    }
                    $from = $cursor * 100;
                    $cursor += $share;
                    $segments[] = $colors[$index % count($colors)].' '.round($from, 2).'% '.round($cursor * 100, 2).'%';
                }
                $gradient = $segments !== [] ? 'conic-gradient('.implode(', ', $segments).')' : null;
            @endphp

            <x-filament::section heading="Proporsi Downtime per Kategori">
                <div class="flex flex-col items-center gap-6 sm:flex-row">
                    <div class="relative h-44 w-44 shrink-0 rounded-full {{ $gradient === null ? 'bg-gray-200 dark:bg-gray-700' : '' }}"
                         style="{{ $gradient !== null ? 'background: '.$gradient : '' }}">
                        <div class="absolute inset-4 flex flex-col items-center justify-center rounded-full bg-white dark:bg-gray-900">
                            <span class="font-mono text-lg font-bold text-gray-900 dark:text-white">{{ $num($stats['minutes']) }}</span>
                            <span class="text-[10px] uppercase tracking-wide text-gray-500 dark:text-gray-400">menit</span>
                        </div>
                    </div>
                    <ul class="w-full space-y-2 text-sm">
                        @foreach ($byCategory as $index => $row)
                            <li class="flex items-center gap-2">
                                <span class="inline-block h-3 w-3 shrink-0 rounded-sm" style="background: {{ $colors[$index % count($colors)] }}"></span>
                                <span class="flex-1 text-gray-700 dark:text-gray-200">{{ $row['label'] }}</span>
                                <span class="font-mono text-gray-600 dark:text-gray-300">{{ $num($row['minutes']) }} mnt</span>
                                <span class="w-14 text-right font-mono text-gray-500 dark:text-gray-400">{{ $pct($row['share']) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </x-filament::section>
        @endif

        @if ($frequent === [])
            <x-filament::section>
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    Tidak ada downtime yang tercatat pada periode dan filter ini.
                </p>
            </x-filament::section>
        @else
            <div class="grid gap-4 xl:grid-cols-2">
                <x-filament::section heading="Paling Sering Terjadi (jumlah kejadian)">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr class="border-b border-gray-200 text-[11px] uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                    <th class="px-2 py-2 font-semibold">Penyebab</th>
                                    <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Kejadian</th>
                                    <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Total (mnt)</th>
                                    <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Rata-rata</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @foreach ($frequent as $row)
                                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50">
                                        <td class="px-2 py-2 font-medium text-gray-800 dark:text-gray-200">{{ $row['label'] }}</td>
                                        <td class="px-2 py-2 text-right font-mono font-bold">{{ $num($row['count']) }}×</td>
                                        <td class="px-2 py-2 text-right font-mono">{{ $num($row['minutes']) }}</td>
                                        <td class="px-2 py-2 text-right font-mono text-gray-600 dark:text-gray-300">{{ $dec($row['avg']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-filament::section>

                <x-filament::section heading="Paling Banyak Makan Waktu (total menit)">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr class="border-b border-gray-200 text-[11px] uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                    <th class="px-2 py-2 font-semibold">Penyebab</th>
                                    <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Total (mnt)</th>
                                    <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Porsi</th>
                                    <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Terlama</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @foreach ($longest as $row)
                                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50">
                                        <td class="px-2 py-2 font-medium text-gray-800 dark:text-gray-200">{{ $row['label'] }}</td>
                                        <td class="px-2 py-2 text-right font-mono font-bold">{{ $num($row['minutes']) }}</td>
                                        <td class="px-2 py-2 text-right font-mono text-gray-600 dark:text-gray-300">{{ $pct($row['share']) }}</td>
                                        <td class="px-2 py-2 text-right font-mono text-gray-600 dark:text-gray-300">{{ $num($row['max']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-filament::section>
            </div>

            <x-filament::section heading="Matriks Mesin × Penyebab (menit downtime)">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[900px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-[11px] uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                <th class="px-2 py-2 font-semibold">Mesin</th>
                                @foreach ($matrix['categories'] as $category)
                                    <th class="px-2 py-2 text-right font-semibold">{{ $category }}</th>
                                @endforeach
                                <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($matrix['machines'] as $machine)
                                <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50">
                                    <td class="px-2 py-2 font-medium whitespace-nowrap text-gray-800 dark:text-gray-200">{{ $machine }}</td>
                                    @foreach ($matrix['categories'] as $category)
                                        @php $cell = $matrix['cells'][$machine][$category] ?? null; @endphp
                                        <td class="px-2 py-2 text-right font-mono">
                                            @if ($cell)
                                                {{ $num($cell['minutes']) }}
                                                <div class="text-[11px] text-gray-500 dark:text-gray-400">{{ $cell['count'] }}×</div>
                                            @else
                                                <span class="text-gray-300 dark:text-gray-600">—</span>
                                            @endif
                                        </td>
                                    @endforeach
                                    @php
                                        $machineTotal = collect($matrix['cells'][$machine] ?? [])->sum('minutes');
                                    @endphp
                                    <td class="px-2 py-2 text-right font-mono font-bold">{{ $num($machineTotal) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-filament::section>

            <div class="grid gap-4 xl:grid-cols-2">
                <x-filament::section heading="Downtime per Mesin">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr class="border-b border-gray-200 text-[11px] uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                    <th class="px-2 py-2 font-semibold">Mesin</th>
                                    <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Kejadian</th>
                                    <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Total (mnt)</th>
                                    <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Porsi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @foreach ($byMachine as $row)
                                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50">
                                        <td class="px-2 py-2 font-medium text-gray-800 dark:text-gray-200">{{ $row['label'] }}</td>
                                        <td class="px-2 py-2 text-right font-mono">{{ $num($row['count']) }}</td>
                                        <td class="px-2 py-2 text-right font-mono font-bold">{{ $num($row['minutes']) }}</td>
                                        <td class="px-2 py-2 text-right font-mono text-gray-600 dark:text-gray-300">{{ $pct($row['share']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-filament::section>

                <x-filament::section heading="Downtime per Lini Produksi">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead>
                                <tr class="border-b border-gray-200 text-[11px] uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                    <th class="px-2 py-2 font-semibold">Lini</th>
                                    <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Kejadian</th>
                                    <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Total (mnt)</th>
                                    <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Porsi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @foreach ($byLine as $row)
                                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50">
                                        <td class="px-2 py-2 font-medium text-gray-800 dark:text-gray-200">{{ $row['label'] }}</td>
                                        <td class="px-2 py-2 text-right font-mono">{{ $num($row['count']) }}</td>
                                        <td class="px-2 py-2 text-right font-mono font-bold">{{ $num($row['minutes']) }}</td>
                                        <td class="px-2 py-2 text-right font-mono text-gray-600 dark:text-gray-300">{{ $pct($row['share']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-filament::section>
            </div>

            <x-filament::section heading="Part Mesin Paling Sering Bermasalah"
                                 description="Dihitung dari rincian kejadian downtime (jam, kategori, part mesin) yang diisi di Laporan Produksi. Laporan yang belum dirinci tidak masuk ranking ini.">
                @if ($parts === [])
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        Belum ada kejadian downtime yang menyebut part mesin. Isi bagian
                        <strong>Rincian Kejadian Downtime</strong> di Laporan Produksi, lalu pilih part dari master
                        <strong>Master Data → Part Mesin</strong>.
                        @if ($coverage['logs_with_downtime'] > 0)
                                Saat ini {{ $num($coverage['logs_with_downtime']) }} laporan shift masih memakai isian tunggal.
                        @endif
                    </p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[640px] text-left text-sm">
                            <thead>
                                <tr class="border-b border-gray-200 text-[11px] uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                    <th class="px-2 py-2 font-semibold">Part Mesin</th>
                                    <th class="px-2 py-2 font-semibold">Mesin</th>
                                    <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Frekuensi</th>
                                    <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Total (mnt)</th>
                                    <th class="px-2 py-2 font-semibold whitespace-nowrap">Porsi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @foreach ($parts as $row)
                                    <tr class="align-top hover:bg-gray-50 dark:hover:bg-gray-800/50">
                                        <td class="px-2 py-2 font-medium text-rose-700 dark:text-rose-300">{{ $row['part'] }}</td>
                                        <td class="px-2 py-2 whitespace-nowrap">{{ $row['machine'] }}</td>
                                        <td class="px-2 py-2 text-right font-mono font-bold">{{ $num($row['count']) }}×</td>
                                        <td class="px-2 py-2 text-right font-mono">{{ $num($row['minutes']) }}</td>
                                        <td class="px-2 py-2 font-mono">{{ $pct($row['share']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                        Rincian: {{ $num($coverage['detailed_incidents']) }} kejadian dari {{ $num($coverage['detail_logs']) }} laporan.
                        @if ($coverage['logs_without_detail'] > 0)
                            {{ $num($coverage['logs_without_detail']) }} laporan shift masih memakai isian tunggal (kategori utama saja).
                        @endif
                    </p>
                @endif
            </x-filament::section>

            <x-filament::section heading="Pareto Kendala per Catatan Operator"
                                 description="Dikelompokkan dari teks catatan yang sama pada mesin yang sama. Dipakai sebelum master part mesin tersedia.">
                @if ($pareto === [])
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        Belum ada downtime yang disertai catatan kendala pada periode ini.
                    </p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[900px] text-left text-sm">
                            <thead>
                                <tr class="border-b border-gray-200 text-[11px] uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                    <th class="px-2 py-2 font-semibold">Masalah</th>
                                    <th class="px-2 py-2 font-semibold">Mesin</th>
                                    <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Kejadian</th>
                                    <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Total (mnt)</th>
                                    <th class="px-2 py-2 font-semibold whitespace-nowrap">Porsi</th>
                                    <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Kumulatif</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @foreach ($pareto as $row)
                                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50">
                                        <td class="max-w-[380px] px-2 py-2 font-medium text-gray-800 dark:text-gray-200">{{ $row['issue'] }}</td>
                                        <td class="px-2 py-2 whitespace-nowrap text-gray-600 dark:text-gray-300">{{ $row['machine'] }}</td>
                                        <td class="px-2 py-2 text-right font-mono">{{ $num($row['count']) }}×</td>
                                        <td class="px-2 py-2 text-right font-mono font-bold">{{ $num($row['minutes']) }}</td>
                                        <td class="px-2 py-2 whitespace-nowrap">
                                            <div class="flex items-center gap-2">
                                                <div class="h-1.5 w-24 rounded bg-gray-100 dark:bg-gray-800">
                                                    <div class="h-1.5 rounded bg-sky-500" style="width: {{ round((float) $row['share'] * 100, 1) }}%"></div>
                                                </div>
                                                <span class="font-mono text-xs text-gray-600 dark:text-gray-300">{{ $pct($row['share']) }}</span>
                                            </div>
                                        </td>
                                        <td class="px-2 py-2 text-right font-mono text-gray-600 dark:text-gray-300">{{ $pct($row['cumulative']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if ($paretoMissing > 0)
                        <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                            {{ $num($paretoMissing) }} kejadian downtime tidak punya catatan kendala, sehingga tidak masuk pareto.
                        </p>
                    @endif
                @endif
            </x-filament::section>

            <x-filament::section heading="10 Kejadian Downtime Terlama" description="Catatan kendala ditampilkan apa adanya dari laporan operator.">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1000px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-[11px] uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                <th class="px-2 py-2 font-semibold whitespace-nowrap">Tanggal</th>
                                <th class="px-2 py-2 font-semibold whitespace-nowrap">Shift</th>
                                <th class="px-2 py-2 font-semibold whitespace-nowrap">Mesin</th>
                                <th class="px-2 py-2 font-semibold whitespace-nowrap">Lini</th>
                                <th class="px-2 py-2 font-semibold">Penyebab</th>
                                <th class="px-2 py-2 font-semibold whitespace-nowrap">Part</th>
                                <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Menit</th>
                                <th class="px-2 py-2 font-semibold">Catatan Operator</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($incidents as $row)
                                <tr class="align-top hover:bg-gray-50 dark:hover:bg-gray-800/50">
                                    <td class="px-2 py-2 whitespace-nowrap">{{ $row['date']?->format('d/m/Y') ?? '—' }}</td>
                                    <td class="px-2 py-2 whitespace-nowrap">{{ str_replace('_', ' ', (string) $row['shift']) }}</td>
                                    <td class="px-2 py-2 whitespace-nowrap">{{ $row['machine'] ?: '—' }}</td>
                                    <td class="px-2 py-2 whitespace-nowrap">{{ $row['line'] ?: '—' }}</td>
                                    <td class="px-2 py-2">{{ $row['category'] }}</td>
                                    <td class="px-2 py-2 whitespace-nowrap">{{ $row['part'] ?? '—' }}</td>
                                    <td class="px-2 py-2 text-right font-mono font-bold">{{ $num($row['minutes']) }}</td>
                                    <td class="max-w-[360px] px-2 py-2 text-xs leading-snug text-gray-600 dark:text-gray-300">{{ $row['notes'] ?: '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <p class="mt-4 text-xs text-gray-500 dark:text-gray-400">
                    Kejadian dihitung per baris: laporan yang sudah diisi <strong>Rincian Kejadian Downtime</strong> memecah satu shift menjadi
                    beberapa kejadian (jam, menit, kategori, part mesin). Laporan lama yang hanya punya satu penyebab utama tetap dihitung satu kejadian.
                </p>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
