@php
    $metrics = $this->metrics;
    $evaluations = $this->evaluations;
    $waste = $this->wastePanel;
    $pct = fn ($value) => $value === null ? 'n/a' : number_format($value * 100, 1, ',', '.').'%';
    $num = fn ($value, int $decimals = 0) => number_format((float) $value, $decimals, ',', '.');
    $groupLabel = match ($this->groupBy) {
        'line' => 'lini',
        'shift' => 'shift',
        default => 'mesin',
    };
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
                    <span class="text-gray-700 dark:text-gray-300">Kelompokkan</span>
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
                    Hanya laporan produksi berstatus <strong>Diposting</strong> yang dihitung.
                    Availability = waktu jalan ÷ 480 menit • Performance = hasil aktual ÷ (kecepatan standar × waktu jalan) • Quality = FG ÷ (FG + reject).
                </p>
            </div>
        </div>

        @php
            $dept = $this->deptSummary;
            $kpi = $this->overallKpi;
            $deptTone = [
                'sky' => 'border-sky-200 bg-sky-50/60 text-sky-700 dark:border-sky-800 dark:bg-sky-950/30 dark:text-sky-300',
                'emerald' => 'border-emerald-200 bg-emerald-50/60 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950/30 dark:text-emerald-300',
                'amber' => 'border-amber-200 bg-amber-50/60 text-amber-800 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-300',
                'violet' => 'border-violet-200 bg-violet-50/60 text-violet-700 dark:border-violet-800 dark:bg-violet-950/30 dark:text-violet-300',
                'rose' => 'border-rose-200 bg-rose-50/60 text-rose-700 dark:border-rose-800 dark:bg-rose-950/30 dark:text-rose-300',
            ];
        @endphp

        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
            @foreach ($dept as $card)
                <div class="rounded-xl border p-3 {{ $deptTone[$card['tone']] ?? 'border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-900' }}">
                    <div class="text-[10px] font-bold uppercase tracking-wide">{{ $card['label'] }}</div>
                    <div class="mt-0.5 font-mono text-sm font-extrabold text-gray-900 dark:text-white">{{ $card['value'] }}</div>
                    <div class="mt-0.5 text-[11px] text-gray-500 dark:text-gray-400">{{ $card['sub'] }}</div>
                </div>
            @endforeach
        </div>

        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
            <div class="rounded-xl border border-emerald-300 bg-emerald-50/60 p-4 dark:border-emerald-800 dark:bg-emerald-950/30">
                <div class="text-[11px] font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">Overall OEE Pabrik</div>
                <div class="mt-0.5 font-mono text-2xl font-extrabold text-emerald-600 dark:text-emerald-400">{{ $pct($kpi['oee']) }}</div>
                <div class="mt-0.5 text-[11px] text-gray-500 dark:text-gray-400">
                    A {{ $pct($kpi['availability']) }} · P {{ $pct($kpi['performance']) }} · Q {{ $pct($kpi['quality']) }}
                </div>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <div class="text-[11px] font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">Total Output FG</div>
                <div class="mt-0.5 font-mono text-2xl font-extrabold text-gray-900 dark:text-white">{{ $num($kpi['fg_kg']) }} kg</div>
                <div class="mt-0.5 text-[11px] text-emerald-600 dark:text-emerald-400">{{ $num($kpi['logs']) }} laporan shift</div>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <div class="text-[11px] font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">Total Waste &amp; BS</div>
                <div class="mt-0.5 font-mono text-2xl font-extrabold text-red-600 dark:text-red-400">{{ $num($kpi['waste_kg']) }} kg</div>
                <div class="mt-0.5 text-[11px] text-red-700 dark:text-red-300">
                    {{ $kpi['waste_pct'] === null ? 'Rasio tidak tersedia' : 'Rasio buang '.number_format((float) $kpi['waste_pct'], 1, ',', '.').'%' }}
                </div>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <div class="text-[11px] font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">Total Downtime</div>
                <div class="mt-0.5 font-mono text-2xl font-extrabold text-amber-600 dark:text-amber-400">{{ $num($kpi['downtime_minutes']) }} mnt</div>
                <div class="mt-0.5 text-[11px] text-gray-500 dark:text-gray-400">≈ {{ number_format((float) $kpi['downtime_hours'], 1, ',', '.') }} jam</div>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <div class="text-[11px] font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">Downtime Terbanyak</div>
                <div class="mt-1 line-clamp-2 text-xs font-bold text-rose-700 dark:text-rose-300">{{ $kpi['top_downtime_label'] ?: 'Tidak ada downtime' }}</div>
                <div class="mt-0.5 font-mono text-[11px] text-amber-600 dark:text-amber-400">{{ $num($kpi['top_downtime_minutes']) }} menit</div>
            </div>
        </div>

        <x-filament::section>
            @include('filament.partials.oee-gauges', [
                'metrics' => $metrics,
                'summary' => $this->summary,
                'groupLabel' => $groupLabel,
            ])
        </x-filament::section>

        @if ($waste['logs'] > 0)
            @php
                $ton = fn ($value) => number_format((float) $value / 1000, 2, ',', '.').' Ton';
                $kgPanel = fn ($value) => number_format((float) $value, 0, ',', '.').' kg';
            @endphp

            <x-filament::section heading="Monitoring Waste / BS → Press Ball → Penjualan (Ball vs Curah)"
                                 description="Waste produksi bisa dipress ball kecuali waste Mesin Siku dan paper core yang dijual curah.">
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                    <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                        <div class="text-[11px] font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">1. Waste wajib press ball</div>
                        <div class="mt-1 font-mono text-lg font-bold text-gray-900 dark:text-white">{{ $ton($waste['pressable_kg']) }}</div>
                        <div class="mt-1 text-[11px] text-gray-500 dark:text-gray-400">{{ $kgPanel($waste['pressable_kg']) }} non-siku &amp; core</div>
                    </div>
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50/60 p-4 dark:border-emerald-800 dark:bg-emerald-950/30">
                        <div class="text-[11px] font-bold uppercase tracking-wide text-emerald-700 dark:text-emerald-300">2. Sudah dipress (Press BS)</div>
                        <div class="mt-1 font-mono text-lg font-bold text-emerald-700 dark:text-emerald-300">{{ $ton($waste['pressed_kg']) }}</div>
                        <div class="mt-1 text-[11px] text-emerald-800 dark:text-emerald-400">{{ $num($waste['pressed_balls']) }} ball • {{ $kgPanel($waste['pressed_kg']) }}</div>
                    </div>
                    <div class="rounded-xl border border-amber-200 bg-amber-50/60 p-4 dark:border-amber-800 dark:bg-amber-950/30">
                        <div class="text-[11px] font-bold uppercase tracking-wide text-amber-800 dark:text-amber-300">3. Belum dipress (antrean)</div>
                        <div class="mt-1 font-mono text-lg font-bold text-amber-700 dark:text-amber-300">{{ $ton($waste['unpressed_kg']) }}</div>
                        <div class="mt-1 text-[11px] text-amber-900 dark:text-amber-400">{{ $kgPanel($waste['unpressed_kg']) }} belum di-ball</div>
                    </div>
                    <div class="rounded-xl border border-sky-200 bg-sky-50/60 p-4 dark:border-sky-800 dark:bg-sky-950/30">
                        <div class="text-[11px] font-bold uppercase tracking-wide text-sky-700 dark:text-sky-300">4. Waste curah (non-press)</div>
                        <div class="mt-1 font-mono text-lg font-bold text-sky-700 dark:text-sky-300">{{ $ton($waste['curah_kg']) }}</div>
                        <div class="mt-1 text-[11px] text-sky-900 dark:text-sky-400">Siku {{ $ton($waste['siku_kg']) }} • Core {{ $ton($waste['core_kg']) }}</div>
                    </div>
                    <div class="rounded-xl border border-violet-200 bg-violet-50/60 p-4 dark:border-violet-800 dark:bg-violet-950/30">
                        <div class="text-[11px] font-bold uppercase tracking-wide text-violet-700 dark:text-violet-300">5. Sudah dijual (outgoing)</div>
                        <div class="mt-1 font-mono text-lg font-bold text-violet-700 dark:text-violet-300">{{ $ton($waste['sold_kg']) }}</div>
                        <div class="mt-1 text-[11px] text-violet-900 dark:text-violet-400">Ball &amp; curah dari stok keluar</div>
                    </div>
                </div>

                <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                    Angka 1–4 berasal dari laporan produksi pada periode &amp; filter aktif.
                    Paper core dihitung {{ number_format((float) config('honeycomb.sim_params.paper_core_pct', 1.2), 1, ',', '.') }}%
                    dari berat kertas yang dipakai Mesin ECK, Laminating, dan Slitting.
                    @if ($waste['sold_kg'] <= 0)
                        <strong>Penjualan waste belum tercatat</strong> — aplikasi belum punya modul penjualan waste,
                        jadi kolom 5 akan tetap nol sampai barang waste dikeluarkan lewat stok gudang.
                    @endif
                </p>
            </x-filament::section>
        @endif

        @if ($evaluations->isNotEmpty())
            @php
                $summary = $this->summary;
                $maxOutput = max(1.0, collect($summary)->map(
                    fn (array $row) => (float) $row['good_qty'] + (float) $row['reject_qty']
                )->max() ?? 1.0);
            @endphp

            <x-filament::section heading="Output FG vs Reject per {{ $groupLabel }}">
                <div class="mb-4 flex flex-wrap items-center gap-4 text-xs text-gray-600 dark:text-gray-300">
                    <span class="flex items-center gap-1.5">
                        <span class="inline-block h-2.5 w-2.5 rounded-sm bg-emerald-500"></span> FG
                    </span>
                    <span class="flex items-center gap-1.5">
                        <span class="inline-block h-2.5 w-2.5 rounded-sm bg-red-500"></span> Reject / BS
                    </span>
                    <span class="text-gray-400 dark:text-gray-500">Panjang batang relatif terhadap output terbesar.</span>
                </div>

                <div class="space-y-3">
                    @foreach ($summary as $row)
                        @php
                            $good = (float) $row['good_qty'];
                            $reject = (float) $row['reject_qty'];
                            $goodWidth = $good / $maxOutput * 100;
                            $rejectWidth = $reject / $maxOutput * 100;
                        @endphp
                        <div>
                            <div class="flex flex-wrap items-baseline justify-between gap-2 text-xs">
                                <span class="font-medium text-gray-800 dark:text-gray-200">{{ $row['group_label'] }}</span>
                                <span class="font-mono text-gray-500 dark:text-gray-400">
                                    {{ $num($good) }} FG / {{ $num($reject) }} reject {{ $row['unit'] }}
                                </span>
                            </div>
                            <div class="mt-1 flex h-3 w-full overflow-hidden rounded bg-gray-100 dark:bg-gray-800">
                                <div class="bg-emerald-500" style="width: {{ round($goodWidth, 2) }}%"></div>
                                <div class="bg-red-500" style="width: {{ round($rejectWidth, 2) }}%"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-filament::section>

            <x-filament::section heading="Rincian per Laporan Shift">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1200px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Tanggal</th>
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Shift</th>
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Mesin</th>
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Lini</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">FG / Reject</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Waktu Jalan</th>
                                <th class="px-3 py-2 text-right font-semibold">A</th>
                                <th class="px-3 py-2 text-right font-semibold">P</th>
                                <th class="px-3 py-2 text-right font-semibold">Q</th>
                                <th class="px-3 py-2 text-center font-semibold">OEE</th>
                                <th class="px-3 py-2 font-semibold">Catatan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($evaluations as $row)
                                @php
                                    $notes = collect($row['notes'])
                                        ->reject(fn ($note) => str_contains($note, 'asumsi 480 menit'))
                                        ->implode(' ');
                                    $badge = match (true) {
                                        $row['oee'] === null => 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300',
                                        $row['oee'] >= 0.85 => 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300',
                                        $row['oee'] >= 0.60 => 'bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300',
                                        default => 'bg-red-50 text-red-700 dark:bg-red-950/50 dark:text-red-300',
                                    };
                                @endphp
                                <tr class="align-top hover:bg-gray-50 dark:hover:bg-gray-800/50">
                                    <td class="px-3 py-2.5 whitespace-nowrap">{{ $row['log_date']?->format('d/m/Y') ?? '—' }}</td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">{{ str_replace('_', ' ', (string) $row['shift']) }}</td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">{{ $row['machine_name'] ?: '—' }}</td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">{{ $row['line_name'] ?: '—' }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono whitespace-nowrap">
                                        {{ $num($row['good_qty']) }} / {{ $num($row['reject_qty']) }} {{ $row['unit'] }}
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono whitespace-nowrap">
                                        {{ $num($row['run_minutes']) }} / {{ $num($row['planned_minutes']) }} mnt{{ $row['run_estimated'] ? '*' : '' }}
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ $pct($row['availability']) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ $pct($row['performance']) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ $pct($row['quality']) }}</td>
                                    <td class="px-3 py-2.5 text-center">
                                        <span class="inline-block rounded-full px-2 py-0.5 font-mono text-xs font-bold {{ $badge }}">{{ $pct($row['oee']) }}</span>
                                    </td>
                                    <td class="max-w-[320px] px-3 py-2.5 text-xs leading-snug text-gray-500 dark:text-gray-400">
                                        @if ($notes !== '')
                                            <span title="{{ $notes }}">{{ \Illuminate\Support\Str::limit($notes, 85) }}</span>
                                        @else
                                            —
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($evaluations->contains('run_estimated', true))
                    <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                        <strong>*</strong> Waktu jalan masih asumsi 480 menit − downtime. Isi kolom
                        <strong>Waktu Jalan Mesin (menit)</strong> di Laporan Produksi agar performance dan OEE akurat.
                    </p>
                @endif
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
