@php
    $rows = $this->rows;
    $num = fn ($value, int $decimals = 0) => number_format((float) $value, $decimals, ',', '.');
    $totalQty = $rows->sum('qty');
    $totalWeight = $rows->sum('weight_kg');
    $latest = $rows->pluck('last_date')->filter()->sortDesc()->first();
@endphp

<x-filament-panels::page>
    <div class="mx-auto max-w-[1600px] space-y-4">
        <div class="rounded-xl border border-gray-200 bg-white p-4 text-xs text-gray-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-400">
            Stok dihitung otomatis dari laporan produksi berstatus <strong>Diposting</strong>.
            SKU dan deskripsi mengikuti spesifikasi pada laporan (ukuran, cell, tebal), bukan master produk.
        </div>

        @if ($rows->isEmpty())
            <x-filament::section>
                <div class="py-6 text-center text-sm text-gray-500 dark:text-gray-400">
                    Belum ada hasil produksi yang diposting, sehingga stok barang jadi masih kosong.
                </div>
            </x-filament::section>
        @else
            <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
                <div class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                    <div class="text-[10px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Jenis SKU</div>
                    <div class="font-mono text-2xl font-extrabold text-gray-900 dark:text-white">{{ $num($rows->count()) }}</div>
                </div>
                <div class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                    <div class="text-[10px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Total Hasil</div>
                    <div class="font-mono text-2xl font-extrabold text-gray-900 dark:text-white">{{ $num($totalQty, 2) }}</div>
                    <div class="text-[10px] text-gray-500 dark:text-gray-400">satuan campuran</div>
                </div>
                <div class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                    <div class="text-[10px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Berat FG</div>
                    <div class="font-mono text-2xl font-extrabold text-gray-900 dark:text-white">{{ $num($totalWeight, 2) }}</div>
                    <div class="text-[10px] text-gray-500 dark:text-gray-400">kg</div>
                </div>
                <div class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                    <div class="text-[10px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Laporan Terakhir</div>
                    <div class="font-mono text-2xl font-extrabold text-gray-900 dark:text-white">{{ $latest ?? '—' }}</div>
                </div>
            </div>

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
        @endif
    </div>
</x-filament-panels::page>
