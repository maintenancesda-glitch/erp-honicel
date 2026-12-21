@php
    $rows = $this->rows;
    $num = fn ($value, int $decimals = 0) => number_format((float) $value, $decimals, ',', '.');
    $totalQty = $rows->sum('qty');
    $totalWeight = $rows->sum('weight_kg');
    $latest = $rows->pluck('last_date')->filter()->sortDesc()->first();
@endphp

<x-filament-panels::page>
    <div class="mx-auto flex max-w-[1600px] flex-col gap-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="rounded-xl border border-gray-200 bg-white p-4 text-xs text-gray-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-400">
                Stok dihitung otomatis dari laporan produksi berstatus <strong>Diposting</strong>, lalu
                <strong>dikurangi pengiriman Surat Jalan</strong> (dialokasikan per kategori produk).
                SKU dan deskripsi mengikuti spesifikasi pada laporan (ukuran, cell, tebal), bukan master produk.
            </div>
            <div class="flex gap-2">
                <x-filament::button wire:click="exportExcel" size="sm" color="gray" icon="heroicon-o-arrow-down-tray">
                    Excel
                </x-filament::button>
                <x-filament::button wire:click="exportPdf" size="sm" color="gray" icon="heroicon-o-document-arrow-down">
                    PDF
                </x-filament::button>
            </div>
        </div>

        @if ($rows->isEmpty())
            <x-filament::section>
                <div class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">
                    Belum ada hasil produksi yang diposting, sehingga stok barang jadi masih kosong.
                </div>
            </x-filament::section>
        @else
            <x-filament::grid default="2" md="4" class="gap-4">
                <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                    <div class="text-xs font-semibold text-gray-500 dark:text-gray-400">Jenis SKU</div>
                    <div class="font-mono text-2xl font-extrabold">{{ $num($rows->count()) }}</div>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                    <div class="text-xs font-semibold text-gray-500 dark:text-gray-400">Total Hasil</div>
                    <div class="font-mono text-2xl font-extrabold">{{ $num($totalQty, 2) }}</div>
                    <div class="text-xs text-gray-500 dark:text-gray-400">satuan campuran</div>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                    <div class="text-xs font-semibold text-gray-500 dark:text-gray-400">Berat FG</div>
                    <div class="font-mono text-2xl font-extrabold">{{ $num($totalWeight, 2) }}</div>
                    <div class="text-xs text-gray-500 dark:text-gray-400">kg</div>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                    <div class="text-xs font-semibold text-gray-500 dark:text-gray-400">Laporan Terakhir</div>
                    <div class="font-mono text-2xl font-extrabold">{{ $latest ?? '—' }}</div>
                </div>
            </x-filament::grid>

            <x-filament::section heading="Stok per Spesifikasi">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[1050px] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">SKU</th>
                                <th class="px-3 py-2 font-semibold">Deskripsi Produk</th>
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Kategori</th>
                                <th class="px-3 py-2 font-semibold">Mesin / Lini</th>
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Satuan</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Stok</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Berat (kg)</th>
                                <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Laporan</th>
                                <th class="px-3 py-2 font-semibold whitespace-nowrap">Terakhir</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($rows as $row)
                                <tr class="align-top hover:bg-gray-50 dark:hover:bg-gray-800/50">
                                    <td class="px-3 py-2.5 font-mono text-xs whitespace-nowrap text-gray-700 dark:text-gray-300">{{ $row['sku'] }}</td>
                                    <td class="px-3 py-2.5">{{ $row['name'] }}</td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">
                                        <span class="inline-block rounded-full bg-primary-50 px-2 py-0.5 text-xs font-semibold text-primary-700 dark:bg-primary-950/50 dark:text-primary-300">
                                            {{ $row['category_label'] }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-2.5 text-xs text-gray-600 dark:text-gray-400">{{ $row['machines'] ?: '—' }}</td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">{{ $row['unit'] }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono font-bold whitespace-nowrap">
                                        <span class="inline-block rounded-full px-2 py-0.5 text-xs {{ $row['qty'] > 0 ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300' : 'bg-red-50 text-red-700 dark:bg-red-950/50 dark:text-red-300' }}">
                                            {{ $num($row['qty'], 2) }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-2.5 text-right font-mono whitespace-nowrap">{{ $num($row['weight_kg'], 2) }}</td>
                                    <td class="px-3 py-2.5 text-right font-mono whitespace-nowrap">{{ $num($row['logs']) }}</td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">{{ $row['last_date'] ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-filament::section>

            @php
                $batches = $this->batches;
            @endphp

            <x-filament::section heading="Label QR per Batch Produksi"
                description="Satu batch = satu laporan produksi yang sudah diposting. Pindai QR untuk membuka detail batch; klik nomor batch untuk membuka kartu batch.">
                @if ($batches->isEmpty())
                    <div class="py-4 text-center text-sm text-gray-500 dark:text-gray-400">
                        Belum ada batch yang diposting.
                    </div>
                @else
                    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:12px;">
                        @foreach ($batches as $batch)
                            <div class="rounded-xl border border-gray-200 bg-white p-3 text-center dark:border-gray-700 dark:bg-gray-900">
                                <a href="{{ $batch['detail_url'] }}" target="_blank" rel="noopener" style="display:inline-block;">
                                    <img src="{{ $batch['url'] }}" alt="QR {{ $batch['batch'] }}"
                                        style="width:120px;height:120px;display:block;margin:0 auto;background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:4px;">
                                </a>

                                <a href="{{ $batch['detail_url'] }}" target="_blank" rel="noopener"
                                    class="font-mono text-xs font-semibold" style="display:block;margin-top:6px;">
                                    {{ $batch['batch'] }}
                                </a>

                                <div class="text-xs text-gray-500 dark:text-gray-400" style="margin-top:2px;">
                                    {{ $batch['date'] }} • {{ $batch['machine'] }}
                                    @if ($batch['shift'])
                                        • {{ str_replace('SHIFT_', 'S', (string) $batch['shift']) }}
                                    @endif
                                </div>

                                @foreach ($batch['items'] as $item)
                                    <div class="text-xs" style="margin-top:4px;">
                                        <span class="font-mono">{{ $item['sku'] }}</span>
                                        <span class="text-gray-500 dark:text-gray-400">· {{ $num($item['qty'], 2) }} {{ $item['unit'] }}</span>
                                    </div>
                                @endforeach

                                <a href="{{ $batch['label_url'] }}" target="_blank" rel="noopener"
                                    class="text-xs font-semibold" style="display:inline-block;margin-top:8px;">
                                    Cetak label 100×150 mm
                                </a>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
