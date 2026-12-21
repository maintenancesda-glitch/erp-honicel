@php
    $stats = $this->stats;
    $rows = $this->rows;
    $grouped = $this->groupedRows;
    $num = fn ($v) => number_format((float) $v, 0, ',', '.');
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 2, ',', '.');
    $partyLabel = $this->partyLabel();
@endphp

<x-filament-panels::page>
    <div class="mx-auto w-full min-w-0 max-w-[1600px] space-y-4">
        <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
            <div class="flex flex-wrap items-end gap-4">
                <label class="block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">Periode tagihan</span>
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
                    <span class="text-gray-700 dark:text-gray-300">{{ $partyLabel }}</span>
                    <select wire:model.live="party"
                            class="mt-1 block rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white">
                        <option value="">Semua {{ $partyLabel }}</option>
                        @foreach ($this->partyOptions() as $value => $name)
                            <option value="{{ $value }}">{{ $name }}</option>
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
                    Sumber: tagihan berstatus <strong>Belum Bayar / Bayar Sebagian / Jatuh Tempo</strong> yang terbit pada periode ini.
                    Umur dihitung dari jatuh tempo vs hari ini.
                </p>
            </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Total {{ strtolower($partyLabel) }}</div>
                <div class="mt-1 font-mono text-xl font-bold text-gray-900 dark:text-white">{{ $rp($stats['total']) }}</div>
                <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $num($stats['count']) }} tagihan terbuka</div>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Belum jatuh tempo</div>
                <div class="mt-1 font-mono text-xl font-bold text-emerald-600 dark:text-emerald-400">{{ $rp($stats['not_due']) }}</div>
                <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">masih dalam termin</div>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Lewat jatuh tempo</div>
                <div class="mt-1 font-mono text-xl font-bold text-amber-600 dark:text-amber-400">{{ $rp($stats['overdue']) }}</div>
                <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">terbagi 4 kantong umur di bawah</div>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Sudah dibayar</div>
                <div class="mt-1 font-mono text-xl font-bold text-sky-600 dark:text-sky-400">{{ $rp($stats['paid']) }}</div>
                <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">pembayaran tercatat</div>
            </div>
        </div>

        <x-filament::section heading="Umur Tagihan per Kantong Jatuh Tempo">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-[11px] uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                            <th class="px-2 py-2 font-semibold">Kantong</th>
                            <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Nilai (Rp)</th>
                            <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Porsi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @php
                            $buckets = [
                                'Belum jatuh tempo' => $stats['not_due'],
                                '0–30 hari' => $stats['b0_30'],
                                '31–60 hari' => $stats['b31_60'],
                                '61–90 hari' => $stats['b61_90'],
                                '>90 hari' => $stats['b90plus'],
                            ];
                        @endphp
                        @foreach ($buckets as $label => $value)
                            @php $share = $stats['total'] > 0 ? $value / $stats['total'] : 0; @endphp
                            <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50">
                                <td class="px-2 py-2 font-medium text-gray-800 dark:text-gray-200">{{ $label }}</td>
                                <td class="px-2 py-2 text-right font-mono">{{ $rp($value) }}</td>
                                <td class="px-2 py-2 text-right font-mono text-gray-600 dark:text-gray-300">
                                    {{ number_format($share * 100, 1, ',', '.') }}%
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>

        <x-filament::section heading="Rekap per {{ $partyLabel }}">
            @if ($grouped->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    Tidak ada tagihan terbuka pada periode dan filter ini.
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1100px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-[11px] uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                <th class="px-2 py-2 font-semibold">{{ $partyLabel }}</th>
                                <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Tagihan</th>
                                <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Total</th>
                                <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Dibayar</th>
                                <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Sisa</th>
                                <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Belum J Tempo</th>
                                <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">0–30</th>
                                <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">31–60</th>
                                <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">61–90</th>
                                <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">&gt;90</th>
                                <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Umur Terlama</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($grouped as $row)
                                <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50">
                                    <td class="px-2 py-2 font-medium text-gray-800 dark:text-gray-200">{{ $row['party'] }}</td>
                                    <td class="px-2 py-2 text-right font-mono">{{ $num($row['count']) }}</td>
                                    <td class="px-2 py-2 text-right font-mono">{{ $rp($row['total']) }}</td>
                                    <td class="px-2 py-2 text-right font-mono text-sky-700 dark:text-sky-400">{{ $rp($row['paid']) }}</td>
                                    <td class="px-2 py-2 text-right font-mono font-bold">{{ $rp($row['remaining']) }}</td>
                                    <td class="px-2 py-2 text-right font-mono text-emerald-700 dark:text-emerald-400">{{ $rp($row['not_due']) }}</td>
                                    <td class="px-2 py-2 text-right font-mono">{{ $rp($row['b0_30']) }}</td>
                                    <td class="px-2 py-2 text-right font-mono text-amber-700 dark:text-amber-400">{{ $rp($row['b31_60']) }}</td>
                                    <td class="px-2 py-2 text-right font-mono text-orange-700 dark:text-orange-400">{{ $rp($row['b61_90']) }}</td>
                                    <td class="px-2 py-2 text-right font-mono font-bold text-red-700 dark:text-red-400">{{ $rp($row['b90plus']) }}</td>
                                    <td class="px-2 py-2 text-right font-mono text-gray-600 dark:text-gray-300">
                                        {{ $row['oldest'] === null ? '—' : $row['oldest'] . ' hr' }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        <x-filament::section heading="Rincian Tagihan">
            @if ($rows->isEmpty())
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    Tidak ada tagihan terbuka pada periode dan filter ini.
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1000px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-[11px] uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                <th class="px-2 py-2 font-semibold whitespace-nowrap">No. Tagihan</th>
                                <th class="px-2 py-2 font-semibold">{{ $partyLabel }}</th>
                                <th class="px-2 py-2 font-semibold whitespace-nowrap">Tanggal</th>
                                <th class="px-2 py-2 font-semibold whitespace-nowrap">Jatuh Tempo</th>
                                <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Umur (hr)</th>
                                <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Total</th>
                                <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Dibayar</th>
                                <th class="px-2 py-2 text-right font-semibold whitespace-nowrap">Sisa</th>
                                <th class="px-2 py-2 font-semibold">Kantong</th>
                                <th class="px-2 py-2 font-semibold">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($rows as $row)
                                <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50">
                                    <td class="px-2 py-2 font-mono text-xs">{{ $row['number'] }}</td>
                                    <td class="px-2 py-2 font-medium text-gray-800 dark:text-gray-200">{{ $row['party'] }}</td>
                                    <td class="px-2 py-2 whitespace-nowrap">{{ $row['date']?->format('d/m/Y') ?? '—' }}</td>
                                    <td class="px-2 py-2 whitespace-nowrap">{{ $row['due']?->format('d/m/Y') ?? '—' }}</td>
                                    <td class="px-2 py-2 text-right font-mono {{ $row['days_overdue'] !== null ? 'font-bold text-red-700 dark:text-red-400' : 'text-gray-500' }}">
                                        {{ $row['days_overdue'] ?? '—' }}
                                    </td>
                                    <td class="px-2 py-2 text-right font-mono">{{ $rp($row['total']) }}</td>
                                    <td class="px-2 py-2 text-right font-mono text-sky-700 dark:text-sky-400">{{ $rp($row['paid']) }}</td>
                                    <td class="px-2 py-2 text-right font-mono font-bold">{{ $rp($row['remaining']) }}</td>
                                    <td class="px-2 py-2">
                                        @php
                                            $bucketLabels = ['not_due' => 'Belum tempo', '0-30' => '0–30', '31-60' => '31–60', '61-90' => '61–90', '>90' => '>90'];
                                            $bucketColors = ['not_due' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-400',
                                                '0-30' => 'bg-yellow-100 text-yellow-700 dark:bg-yellow-500/15 dark:text-yellow-400',
                                                '31-60' => 'bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-400',
                                                '61-90' => 'bg-orange-100 text-orange-700 dark:bg-orange-500/15 dark:text-orange-400',
                                                '>90' => 'bg-red-100 text-red-700 dark:bg-red-500/15 dark:text-red-400'];
                                        @endphp
                                        <span class="inline-block rounded px-2 py-0.5 text-[11px] font-semibold {{ $bucketColors[$row['bucket']] }}">
                                            {{ $bucketLabels[$row['bucket']] }}
                                        </span>
                                    </td>
                                    <td class="px-2 py-2">
                                        @php
                                            $statusLabels = ['UNPAID' => 'Belum Bayar', 'PARTIALLY_PAID' => 'Sebagian', 'PAID' => 'Lunas', 'OVERDUE' => 'Jatuh Tempo'];
                                            $statusColors = ['UNPAID' => 'bg-gray-100 text-gray-700 dark:bg-gray-500/15 dark:text-gray-300',
                                                'PARTIALLY_PAID' => 'bg-yellow-100 text-yellow-700 dark:bg-yellow-500/15 dark:text-yellow-400',
                                                'PAID' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-400',
                                                'OVERDUE' => 'bg-red-100 text-red-700 dark:bg-red-500/15 dark:text-red-400'];
                                        @endphp
                                        <span class="inline-block rounded px-2 py-0.5 text-[11px] font-semibold {{ $statusColors[$row['status']] ?? '' }}">
                                            {{ $statusLabels[$row['status']] ?? $row['status'] }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
