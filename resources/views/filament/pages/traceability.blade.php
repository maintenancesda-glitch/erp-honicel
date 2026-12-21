@php
    $results = $this->results;
    $summary = $this->summary;
    $kg = fn ($value) => number_format((float) $value, 2, ',', '.');
    $num = fn ($value) => number_format((float) $value, 0, ',', '.');
@endphp

<x-filament-panels::page>
    <div class="mx-auto w-full min-w-0 max-w-[1600px] space-y-4">
        <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
            <label class="block text-sm">
                <span class="text-gray-700 dark:text-gray-300">Kata kunci</span>
                <input type="search"
                       wire:model.live.debounce.400ms="query"
                       placeholder="Nomor batch, SPK, PO customer, nama customer, mesin, lini, leader, ukuran, catatan kendala, atau tanggal (05/12/2026)"
                       class="mt-1 block w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white" />
            </label>

            <div class="mt-3 flex flex-wrap items-center gap-3 border-t border-gray-100 pt-3 dark:border-gray-800">
                <p class="max-w-3xl flex-1 text-xs text-gray-500 dark:text-gray-400">
                    Mencari pada nomor batch, mesin, lini, SPK, pesanan penjualan, customer, PO customer, produk,
                    leader, kategori downtime, catatan kendala, alasan selisih, dan tanggal laporan.
                    Laporan <strong>draft</strong> ikut dicari karena sudah dipakai di lantai produksi.
                </p>
                <div class="flex gap-2">
                    <x-filament::button wire:click="exportExcel" size="sm" color="gray" icon="heroicon-o-arrow-down-tray">
                        Excel
                    </x-filament::button>
                    <x-filament::button wire:click="exportPdf" size="sm" color="gray" icon="heroicon-o-document-arrow-down">
                        PDF
                    </x-filament::button>
                </div>
            </div>
        </div>

        @if (trim($this->query) === '')
            <x-filament::section>
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    Ketik kata kunci untuk mulai melacak. Contoh: nama customer, nomor PO, nomor batch,
                    “pipa mampet”, nama leader, atau ukuran “1200 × 800”.
                </p>
            </x-filament::section>
        @elseif ($results === [])
            <x-filament::section>
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    Tidak ada batch yang cocok dengan “{{ $this->query }}”.
                </p>
            </x-filament::section>
        @else
            <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                    <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Batch ditemukan</div>
                    <div class="mt-1 font-mono text-xl font-bold text-gray-900 dark:text-white">{{ $num($summary['batches']) }}</div>
                    <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">maksimal {{ \App\Filament\Pages\Traceability::RESULT_LIMIT }} baris ditampilkan</div>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                    <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Customer terlibat</div>
                    <div class="mt-1 font-mono text-xl font-bold text-sky-600 dark:text-sky-400">{{ $num($summary['customers']) }}</div>
                    <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $num($summary['machines']) }} mesin berbeda</div>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                    <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Output FG</div>
                    <div class="mt-1 font-mono text-xl font-bold text-emerald-600 dark:text-emerald-400">{{ $kg($summary['fg_kg']) }} kg</div>
                    <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">dari batch yang cocok</div>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                    <div class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Rentang tanggal</div>
                    <div class="mt-1 font-mono text-sm font-bold text-gray-900 dark:text-white">
                        {{ $summary['from']?->format('d/m/Y') ?? '—' }} – {{ $summary['to']?->format('d/m/Y') ?? '—' }}
                    </div>
                    <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">hanya batch yang cocok</div>
                </div>
            </div>

            <x-filament::section heading="Rantai Batch yang Cocok"
                                 description="Klik nomor batch untuk membuka halaman QR batch beserta identitasnya.">
                <div class="max-h-[620px] overflow-auto">
                    <table class="w-full min-w-[1400px] text-left text-sm">
                        <thead class="sticky top-0 bg-white dark:bg-gray-900">
                            <tr class="border-b border-gray-200 text-[11px] uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Tanggal &amp; Shift</th>
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Batch / SPK</th>
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Mesin &amp; Lini</th>
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Customer / PO</th>
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Spesifikasi</th>
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Material</th>
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Leader &amp; Tim</th>
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Hasil &amp; Kendala</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($results as $row)
                                <tr class="align-top hover:bg-gray-50 dark:hover:bg-gray-800/50">
                                    <td class="px-3 py-2.5 whitespace-nowrap">
                                        <div class="font-mono font-semibold text-gray-800 dark:text-gray-200">{{ $row['log_date']?->format('d/m/Y') ?? '—' }}</div>
                                        <div class="text-[11px] text-sky-600 dark:text-sky-400">{{ str_replace('_', ' ', (string) $row['shift']) }}</div>
                                        <div class="text-[11px] {{ $row['status'] === 'POSTED' ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400' }}">
                                            {{ $row['status'] === 'POSTED' ? 'Diposting' : 'Draft' }}
                                        </div>
                                    </td>
                                    <td class="px-3 py-2.5 font-mono whitespace-nowrap">
                                        @if ($row['batch_number'])
                                            <a href="{{ \App\Filament\Pages\BatchDetail::getUrl(['batchNumber' => $row['batch_number']]) }}"
                                               class="font-semibold text-emerald-600 underline-offset-2 hover:underline dark:text-emerald-400">{{ $row['batch_number'] }}</a>
                                        @else
                                            <span class="text-gray-400">Batch belum bernomor</span>
                                        @endif
                                        <div class="text-[11px] text-gray-500 dark:text-gray-400">{{ $row['work_order'] ?: 'Tanpa SPK' }}</div>
                                        @if ($row['batch_in_work_order'] > 1)
                                            <div class="text-[11px] text-gray-400 dark:text-gray-500">1 dari {{ $row['batch_in_work_order'] }} batch SPK ini</div>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">
                                        <div class="font-medium text-gray-800 dark:text-gray-200">{{ $row['machine_name'] ?: '—' }}</div>
                                        <div class="text-[11px] text-gray-500 dark:text-gray-400">{{ $row['line_name'] ?: 'Lini tidak dikenal' }}</div>
                                    </td>
                                    <td class="px-3 py-2.5 text-[11px] whitespace-nowrap">
                                        <div class="font-semibold text-gray-800 dark:text-gray-200">{{ $row['customer'] ?: 'Tanpa customer' }}</div>
                                        <div class="text-gray-500 dark:text-gray-400">{{ $row['sales_order'] ?: 'Tanpa pesanan' }}</div>
                                        @if ($row['customer_po'])
                                            <div class="text-amber-700 dark:text-amber-400">PO {{ $row['customer_po'] }}</div>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2.5 font-mono text-[11px] whitespace-nowrap text-gray-600 dark:text-gray-300">{{ $row['spec'] }}</td>
                                    <td class="px-3 py-2.5 text-[11px]">
                                        @forelse ($row['materials'] as $role => $name)
                                            <div class="whitespace-nowrap text-gray-600 dark:text-gray-300"><span class="text-gray-400">{{ $role }}</span> {{ $name }}</div>
                                        @empty
                                            <span class="text-gray-400">—</span>
                                        @endforelse
                                    </td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">
                                        <div class="text-gray-800 dark:text-gray-200">{{ $row['leader_name'] ?: '—' }}</div>
                                        <div class="text-[11px] text-gray-500 dark:text-gray-400">{{ $row['sdm'] ? $row['sdm'].' org' : 'SDM tidak diisi' }}</div>
                                    </td>
                                    <td class="max-w-[320px] px-3 py-2.5 text-[11px]">
                                        <div class="font-mono font-semibold text-gray-800 dark:text-gray-200">
                                            {{ $num($row['good_qty']) }} {{ $row['unit'] ?: 'pcs' }}
                                            <span class="font-normal text-emerald-600 dark:text-emerald-400">({{ $kg($row['fg_kg']) }} kg)</span>
                                        </div>
                                        <div class="font-mono text-red-700 dark:text-red-400">Waste {{ $kg($row['waste_kg']) }} kg</div>
                                        <div class="text-gray-600 dark:text-gray-300">{{ $row['downtime_category'] ?: 'Tanpa kendala tercatat' }}</div>
                                        @if ($row['issue_notes'])
                                            <div class="text-gray-500 dark:text-gray-400">{{ $row['issue_notes'] }}</div>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                    Nomor pallet dan pallet sumber belum disimpan di laporan produksi, jadi rantai antar pallet
                    belum bisa ditampilkan. Yang tersedia sekarang: batch → SPK → pesanan → customer → material.
                </p>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
