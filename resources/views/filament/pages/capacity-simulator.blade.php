@php
    $rows = $this->rows;
    $orders = $this->orderRows;
    $summary = $this->summary;
    $num = fn ($value) => number_format((float) $value, 0, ',', '.');
    $dec = fn ($value) => number_format((float) $value, 1, ',', '.');
    $inputClass = 'w-20 rounded-lg border-gray-300 px-2 py-1 text-right font-mono text-sm dark:bg-gray-900 dark:text-white';
@endphp

<x-filament-panels::page>
    <div class="mx-auto w-full min-w-0 max-w-[1600px] space-y-4">
        <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-sm font-bold uppercase tracking-wide text-gray-800 dark:text-gray-200">
                        Simulasi parameter speed, SDM &amp; kapasitas per lini
                    </h2>
                    <p class="mt-1 max-w-3xl text-xs text-gray-500 dark:text-gray-400">
                        Ubah <strong>speed</strong>, <strong>efisiensi</strong>, <strong>jam kerja/hari</strong>, dan
                        <strong>jumlah SDM</strong> untuk melihat kapasitas harian serta perkiraan hari selesai SPK aktif.
                        Simulasi tidak mengubah master lini produksi.
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <x-filament::button wire:click="exportExcel" size="sm" color="gray" icon="heroicon-o-arrow-down-tray">
                        Excel
                    </x-filament::button>
                    <x-filament::button wire:click="exportPdf" size="sm" color="gray" icon="heroicon-o-document-arrow-down">
                        PDF
                    </x-filament::button>
                    <x-filament::button wire:click="resetParams" size="sm" color="gray" icon="heroicon-o-arrow-path">
                        Kembalikan ke angka master
                    </x-filament::button>
                </div>
            </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Lini disimulasikan</div>
                <div class="mt-1 font-mono text-xl font-bold text-gray-900 dark:text-white">{{ $num($summary['lines']) }}</div>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">SPK aktif</div>
                <div class="mt-1 font-mono text-xl font-bold text-sky-600 dark:text-sky-400">{{ $num($summary['orders']) }}</div>
                <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">Disetujui / berjalan / sebagian</div>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Estimasi jam mesin</div>
                <div class="mt-1 font-mono text-xl font-bold text-gray-900 dark:text-white">{{ $num($summary['machine_hours']) }} jam</div>
                <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">Dari est_lead_time SPK</div>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Estimasi jam orang</div>
                <div class="mt-1 font-mono text-xl font-bold text-gray-900 dark:text-white">{{ $num($summary['man_hours']) }} jam</div>
                <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">Dari est_man_hours SPK</div>
            </div>
            <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Selesai paling lama</div>
                <div class="mt-1 font-mono text-xl font-bold text-amber-600 dark:text-amber-400">
                    {{ $summary['longest_days'] === null ? 'n/a' : $dec($summary['longest_days']).' hari' }}
                </div>
                <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                    {{ $summary['finish_date']?->format('d/m/Y') ?? 'Belum bisa dihitung' }}
                </div>
            </div>
        </div>

        <x-filament::section heading="Kapasitas per Lini Produksi"
                             description="Kapasitas harian = speed standar × 60 × jam kerja × efisiensi. Estimasi hari memakai jam mesin dan jam orang dari SPK aktif.">
            @if ($rows === [])
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    Belum ada lini produksi pada master. Isi menu Lini Produksi terlebih dahulu.
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1350px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-[11px] uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Lini</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Speed standar</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Speed simulasi</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Efisiensi (%)</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Jam/hari</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">SDM</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Kapasitas/hari</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">SPK aktif</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Sisa qty</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Estimasi hari</th>
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Perkiraan selesai</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($rows as $row)
                                <tr class="align-middle hover:bg-gray-50 dark:hover:bg-gray-800/50">
                                    <td class="px-3 py-2.5 whitespace-nowrap">
                                        <div class="font-medium text-gray-800 dark:text-gray-200">{{ $row['name'] }}</div>
                                        <div class="text-[11px] uppercase text-gray-500 dark:text-gray-400">{{ $row['process_type'] ?: 'LAIN' }}</div>
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono whitespace-nowrap text-gray-600 dark:text-gray-300">
                                        {{ $dec($row['base_speed']) }}
                                    </td>
                                    <td class="px-3 py-2.5 text-right">
                                        <input type="number" step="0.1" min="0"
                                               wire:model.live.debounce.600ms="params.{{ $row['id'] }}.speed"
                                               class="{{ $inputClass }}" />
                                    </td>
                                    <td class="px-3 py-2.5 text-right">
                                        <input type="number" step="1" min="0" max="100"
                                               wire:model.live.debounce.600ms="params.{{ $row['id'] }}.efficiency"
                                               class="{{ $inputClass }}" />
                                    </td>
                                    <td class="px-3 py-2.5 text-right">
                                        <input type="number" step="0.5" min="0" max="24"
                                               wire:model.live.debounce.600ms="params.{{ $row['id'] }}.hours"
                                               class="{{ $inputClass }}" />
                                    </td>
                                    <td class="px-3 py-2.5 text-right">
                                        <input type="number" step="1" min="1"
                                               wire:model.live.debounce.600ms="params.{{ $row['id'] }}.sdm"
                                               class="{{ $inputClass }}" />
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono whitespace-nowrap">
                                        <div class="font-semibold text-gray-900 dark:text-white">{{ $num($row['capacity']) }}</div>
                                        <div class="text-[11px] text-gray-500 dark:text-gray-400">{{ $row['capacity_unit'] }}</div>
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono">{{ $num($row['orders']) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono whitespace-nowrap">
                                        {{ $num($row['remaining_qty']) }}
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono whitespace-nowrap">
                                        @if ($row['days'] === null)
                                            <span class="text-gray-400">n/a</span>
                                        @else
                                            <span class="font-bold {{ $row['days'] > 7 ? 'text-red-600 dark:text-red-400' : 'text-emerald-600 dark:text-emerald-400' }}">
                                                {{ $dec($row['days']) }} hari
                                            </span>
                                            <div class="text-[11px] text-gray-500 dark:text-gray-400">dibatasi {{ $row['limiter'] }}</div>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2.5 font-mono whitespace-nowrap text-gray-700 dark:text-gray-300">
                                        {{ $row['finish_date']?->format('d/m/Y') ?? '—' }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                    Kapasitas memakai satuan speed master tiap proses (potong/menit untuk ECK, m/menit untuk Laminating,
                    CNC, Siku dan Slitting, kg/jam untuk Press, serta menit per set untuk Assembling).
                    Speed simulasi di atas/bawah standar menskalakan estimasi jam mesin; SDM menskalakan estimasi jam orang.
                    Tanggal selesai dihitung dari hari ini dengan melewati Sabtu–Minggu.
                </p>
            @endif
        </x-filament::section>

        <x-filament::section heading="SPK Aktif & Perkiraan Selesai"
                             description="Diurutkan dari yang paling lama selesai. Sisa qty = target − sudah diproduksi.">
            @if ($orders === [])
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    Tidak ada SPK berstatus disetujui, berjalan, atau selesai sebagian.
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1100px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-[11px] uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">SPK</th>
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Lini</th>
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Status</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Target</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Sudah jadi</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Sisa</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Jam mesin</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Jam orang</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Estimasi hari</th>
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Perkiraan selesai</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($orders as $row)
                                <tr class="align-top hover:bg-gray-50 dark:hover:bg-gray-800/50">
                                    <td class="px-3 py-2.5 whitespace-nowrap">
                                        <div class="font-mono font-semibold text-gray-800 dark:text-gray-200">{{ $row['number'] }}</div>
                                        <div class="text-[11px] text-gray-500 dark:text-gray-400">{{ \Illuminate\Support\Str::limit($row['description'], 45) }}</div>
                                    </td>
                                    <td class="px-3 py-2.5 whitespace-nowrap text-gray-700 dark:text-gray-300">{{ $row['line_name'] ?: '—' }}</td>
                                    <td class="px-3 py-2.5 whitespace-nowrap text-[11px] uppercase text-gray-600 dark:text-gray-300">
                                        {{ str_replace('_', ' ', $row['status']) }}
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono whitespace-nowrap">{{ $num($row['target_qty']) }} {{ $row['unit'] }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono whitespace-nowrap">{{ $num($row['produced_qty']) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono font-bold whitespace-nowrap">{{ $num($row['remaining_qty']) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono whitespace-nowrap">{{ $dec($row['lead_hours']) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono whitespace-nowrap">{{ $dec($row['man_hours']) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono whitespace-nowrap">
                                        @if ($row['days'] === null)
                                            <span class="text-gray-400">n/a</span>
                                        @else
                                            <span class="font-bold {{ $row['days'] > 7 ? 'text-red-600 dark:text-red-400' : 'text-emerald-600 dark:text-emerald-400' }}">
                                                {{ $dec($row['days']) }} hari
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2.5 font-mono whitespace-nowrap text-gray-700 dark:text-gray-300">
                                        {{ $row['finish_date']?->format('d/m/Y') ?? '—' }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                    Estimasi jam mesin/orang berasal dari kalkulator HPP saat SPK dibuat. Bila SPK belum punya
                    estimasi (jam = 0), kolom hari menampilkan <strong>n/a</strong>.
                </p>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
