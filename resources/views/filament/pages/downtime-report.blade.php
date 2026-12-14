@php
    $stats = $this->stats;
    $frequent = $this->mostFrequent;
    $longest = $this->longest;
    $byMachine = $this->byMachine;
    $byLine = $this->byLine;
    $matrix = $this->matrix;
    $incidents = $this->topIncidents;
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

            <div class="mt-3 flex flex-wrap items-start gap-4 border-t border-gray-100 pt-3 dark:border-gray-800">
                <p class="text-sm font-semibold text-gray-800 dark:text-gray-200">
                    Periode: {{ $this->periodLabel }}
                </p>
                <p class="text-xs text-gray-500 dark:text-gray-400 sm:ml-auto">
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
                                    <td class="px-2 py-2 text-right font-mono font-bold">{{ $num($row['minutes']) }}</td>
                                    <td class="max-w-[360px] px-2 py-2 text-xs leading-snug text-gray-600 dark:text-gray-300">{{ $row['notes'] ?: '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <p class="mt-4 text-xs text-gray-500 dark:text-gray-400">
                    Satu laporan shift mencatat satu penyebab utama. Bila mesin berhenti beberapa kali dengan sebab berbeda dalam satu shift,
                    rinciannya belum terpisah — detail part mesin (pisau, belt, pipa) saat ini hanya terbaca dari catatan operator.
                </p>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
