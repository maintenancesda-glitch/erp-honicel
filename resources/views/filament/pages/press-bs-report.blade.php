@php
    $summary = $this->summary;
    $daily = $this->dailyRows;
    $pressRows = $this->pressRows;
    $wasteRows = $this->wasteRows;

    $kg = fn ($value) => number_format((float) $value, 2, ',', '.').' kg';
    $num = fn ($value) => number_format((float) $value, 0, ',', '.');
    $pct = fn ($value) => number_format((float) $value * 100, 1, ',', '.').'%';
    $date = fn ($value) => \Carbon\Carbon::parse($value)->format('d/m/Y');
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
                    Sumber: <strong>sisi waste</strong> = laporan produksi berstatus <strong>Diposting</strong>;
                    <strong>sisi ball</strong> = <strong>Form Press BS</strong> (diisi manual operator);
                    terjual = stok keluar waste/BS/ball. Filter mesin, lini, dan shift berlaku untuk semua tabel.
                </p>
            </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Total sampah</div>
                <div class="mt-1 font-mono text-xl font-bold text-gray-900 dark:text-white">{{ $kg($summary['total_waste_kg']) }}</div>
                <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">dari {{ $num($summary['logs']) }} laporan shift</div>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Wajib press</div>
                <div class="mt-1 font-mono text-xl font-bold text-sky-700 dark:text-sky-300">{{ $kg($summary['pressable_kg']) }}</div>
                <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">waste selain siku &amp; core</div>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Sudah dipress</div>
                <div class="mt-1 font-mono text-xl font-bold text-emerald-700 dark:text-emerald-300">{{ $kg($summary['pressed_kg']) }}</div>
                <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                    {{ $num($summary['press_forms']) }} Form Press BS
                    @if ($summary['kg_per_ball'] !== null)
                        • {{ $kg($summary['kg_per_ball']) }}/ball
                    @endif
                </div>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Belum dipress</div>
                <div class="mt-1 font-mono text-xl font-bold text-amber-700 dark:text-amber-300">{{ $kg($summary['unpressed_kg']) }}</div>
                <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">antrean jadi ball</div>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Waste curah / terjual</div>
                <div class="mt-1 font-mono text-xl font-bold text-gray-900 dark:text-white">{{ $kg($summary['curah_kg']) }}</div>
                <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                    siku {{ $kg($summary['siku_kg']) }} • core {{ $kg($summary['core_kg']) }}
                </div>
            </div>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-sm font-semibold text-gray-800 dark:text-gray-200">
                    Progres press
                    @if ($summary['progress'] !== null)
                        {{ $pct($summary['progress']) }} dari waste wajib press
                    @endif
                </p>
                <p class="text-xs text-gray-500 dark:text-gray-400">
                    Sudah dijual (stok keluar waste/BS/ball): <strong>{{ $kg($summary['sold_kg']) }}</strong>
                </p>
            </div>
            <div class="mt-2 h-3 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
                <div class="h-3 rounded-full bg-emerald-500 transition-all"
                     style="width: {{ min(100, (float) ($summary['progress'] ?? 0) * 100) }}%"></div>
            </div>
            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                Aturan: semua waste produksi (setup, trim, BS) wajib press ball, kecuali waste Mesin Siku dan paper core
                yang dijual curah. Sudah dipress diambil dari Form Press BS yang diisi manual operator.
            </p>
        </div>

        <x-filament::section heading="Rekap harian — total sampah vs ball" description="Antrean kumulatif = waste wajib press periode berjalan dikurangi yang sudah dipress.">
            @if ($daily === [])
                <p class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">
                    Tidak ada laporan produksi maupun Form Press BS pada filter ini.
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-left text-xs uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                <th class="py-2 pr-4">Tanggal</th>
                                <th class="py-2 pr-4 text-right">Form press</th>
                                <th class="py-2 pr-4 text-right">Hasil ball</th>
                                <th class="py-2 pr-4 text-right">Dipress (kg)</th>
                                <th class="py-2 pr-4 text-right">Waste wajib press (kg)</th>
                                <th class="py-2 pr-4 text-right">Waste curah (kg)</th>
                                <th class="py-2 pr-4 text-right">Antrean kumulatif (kg)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($daily as $row)
                                <tr class="border-b border-gray-100 dark:border-gray-800">
                                    <td class="py-2 pr-4">{{ $date($row['date']) }}</td>
                                    <td class="py-2 pr-4 text-right font-mono">{{ $num($row['press_forms']) }}</td>
                                    <td class="py-2 pr-4 text-right font-mono">{{ $num($row['balls']) }}</td>
                                    <td class="py-2 pr-4 text-right font-mono">{{ $kg($row['pressed_kg']) }}</td>
                                    <td class="py-2 pr-4 text-right font-mono">{{ $kg($row['pressable_kg']) }}</td>
                                    <td class="py-2 pr-4 text-right font-mono">{{ $kg($row['curah_kg']) }}</td>
                                    <td class="py-2 pr-4 text-right font-mono">{{ $kg($row['queue_kg']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="border-t border-gray-200 font-semibold dark:border-gray-700">
                                <td class="py-2 pr-4">TOTAL periode</td>
                                <td class="py-2 pr-4 text-right font-mono">{{ $num($summary['press_forms']) }}</td>
                                <td class="py-2 pr-4 text-right font-mono">{{ $num($summary['pressed_balls']) }}</td>
                                <td class="py-2 pr-4 text-right font-mono">{{ $kg($summary['pressed_kg']) }}</td>
                                <td class="py-2 pr-4 text-right font-mono">{{ $kg($summary['pressable_kg']) }}</td>
                                <td class="py-2 pr-4 text-right font-mono">{{ $kg($summary['curah_kg']) }}</td>
                                <td class="py-2 pr-4 text-right font-mono">{{ $kg($summary['unpressed_kg']) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
        </x-filament::section>

        <x-filament::section heading="Hasil press per Form Press BS" description="Rincian form yang diisi operator: nomor mesin, nama operator, jumlah ball, dan berat tiap form. Klik Cetak Form untuk membuka PDF-nya.">
            @if ($pressRows === [])
                <p class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">
                    Belum ada Form Press BS pada filter ini.
                    Tambahkan lewat menu <strong>Form Press BS</strong> (grup Perencanaan &amp; Produksi).
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-left text-xs uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                <th class="py-2 pr-4">Tanggal</th>
                                <th class="py-2 pr-4">Shift</th>
                                <th class="py-2 pr-4">Mesin</th>
                                <th class="py-2 pr-4">Operator</th>
                                <th class="py-2 pr-4 text-right">Ball</th>
                                <th class="py-2 pr-4 text-right">Berat (kg)</th>
                                <th class="py-2 pr-4 text-right">kg/ball</th>
                                <th class="py-2 pr-4">Catatan</th>
                                <th class="py-2 pr-4">Form</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($pressRows as $row)
                                <tr class="border-b border-gray-100 dark:border-gray-800">
                                    <td class="py-2 pr-4">{{ $date($row['date']) }}</td>
                                    <td class="py-2 pr-4">{{ $row['shift'] }}</td>
                                    <td class="py-2 pr-4">{{ $row['machine'] }}</td>
                                    <td class="py-2 pr-4">{{ $row['operator'] }}</td>
                                    <td class="py-2 pr-4 text-right font-mono">{{ $num($row['balls']) }}</td>
                                    <td class="py-2 pr-4 text-right font-mono">{{ $kg($row['kg']) }}</td>
                                    <td class="py-2 pr-4 text-right font-mono">{{ $row['kg_per_ball'] === null ? '—' : $kg($row['kg_per_ball']) }}</td>
                                    <td class="py-2 pr-4 text-xs text-gray-500 dark:text-gray-400">{{ $row['notes'] }}</td>
                                    <td class="py-2 pr-4">
                                        <a href="{{ route('press-bs-forms.pdf', $row['id']) }}"
                                           target="_blank" rel="noopener"
                                           class="text-sm font-medium text-primary-600 hover:underline dark:text-primary-400">
                                            Cetak PDF
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        <x-filament::section heading="Waste masuk per mesin" description="Sumber bahan press: waste yang wajib dipress, serta siku & core yang dijual curah.">
            @if ($wasteRows === [])
                <p class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">
                    Tidak ada waste tercatat pada filter ini (atau filter mesin menunjuk mesin Press).
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-left text-xs uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                <th class="py-2 pr-4">Mesin</th>
                                <th class="py-2 pr-4">Proses</th>
                                <th class="py-2 pr-4 text-right">Laporan</th>
                                <th class="py-2 pr-4 text-right">Wajib press (kg)</th>
                                <th class="py-2 pr-4 text-right">Siku / curah (kg)</th>
                                <th class="py-2 pr-4 text-right">Core / curah (kg)</th>
                                <th class="py-2 pr-4 text-right">Total (kg)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($wasteRows as $row)
                                <tr class="border-b border-gray-100 dark:border-gray-800">
                                    <td class="py-2 pr-4">{{ $row['machine'] }}</td>
                                    <td class="py-2 pr-4">{{ $row['process'] }}</td>
                                    <td class="py-2 pr-4 text-right font-mono">{{ $num($row['logs']) }}</td>
                                    <td class="py-2 pr-4 text-right font-mono">{{ $kg($row['pressable_kg']) }}</td>
                                    <td class="py-2 pr-4 text-right font-mono">{{ $kg($row['siku_kg']) }}</td>
                                    <td class="py-2 pr-4 text-right font-mono">{{ $kg($row['core_kg']) }}</td>
                                    <td class="py-2 pr-4 text-right font-mono font-semibold">{{ $kg($row['total_kg']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
