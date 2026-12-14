@php
    $metrics = $this->metrics;
    $evaluations = $this->evaluations;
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

            <div class="mt-3 flex flex-wrap items-start gap-4 border-t border-gray-100 pt-3 dark:border-gray-800">
                <p class="text-sm font-semibold text-gray-800 dark:text-gray-200">
                    Periode: {{ $this->periodLabel }}
                </p>
                <p class="text-xs text-gray-500 dark:text-gray-400 sm:ml-auto">
                    Hanya laporan produksi berstatus <strong>Diposting</strong> yang dihitung.<br />
                    Availability = waktu jalan ÷ 480 menit • Performance = hasil aktual ÷ (kecepatan standar × waktu jalan) • Quality = FG ÷ (FG + reject).
                </p>
            </div>
        </div>

        <x-filament::section>
            @include('filament.partials.oee-gauges', [
                'metrics' => $metrics,
                'summary' => $this->summary,
                'groupLabel' => $groupLabel,
            ])
        </x-filament::section>

        @if ($evaluations->isNotEmpty())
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
