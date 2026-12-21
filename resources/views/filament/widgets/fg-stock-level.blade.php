@php
    $rows = $this->rows;
    $num = fn ($value, int $decimals = 0) => number_format((float) $value, $decimals, ',', '.');
@endphp

<x-filament-widgets::widget>
<x-filament::section>
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h3 class="text-base font-bold text-gray-900 dark:text-white">Stok Barang Jadi (FG)</h3>
            <p class="text-xs text-gray-500 dark:text-gray-400">
                Dihitung dari laporan produksi yang diposting, dikurangi pengiriman Surat Jalan &bull; {{ $rows->count() }} SKU
            </p>
        </div>
        <a href="{{ $this->stockUrl }}"
           class="text-xs font-semibold text-primary-600 hover:underline dark:text-primary-400">
            Lihat detail stok &rarr;
        </a>
    </div>

    @if ($rows->isEmpty())
        <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">
            Belum ada hasil produksi yang diposting, sehingga stok barang jadi masih kosong.
        </p>
    @else
        <div class="mt-4 overflow-x-auto">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead>
                    <tr class="border-b border-gray-200 text-xs uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                        <th class="px-3 py-2 font-semibold whitespace-nowrap">SKU</th>
                        <th class="px-3 py-2 font-semibold">Deskripsi Produk</th>
                        <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Stok</th>
                        <th class="px-3 py-2 font-semibold whitespace-nowrap">Satuan</th>
                        <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Berat (kg)</th>
                        <th class="px-3 py-2 font-semibold whitespace-nowrap">Mesin / Lini</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    @foreach ($rows as $row)
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50">
                            <td class="px-3 py-2 font-mono text-xs whitespace-nowrap text-gray-700 dark:text-gray-300">{{ $row['sku'] }}</td>
                            <td class="px-3 py-2">{{ $row['name'] }}</td>
                            <td class="px-3 py-2 text-right font-mono font-bold whitespace-nowrap">{{ $num($row['qty'], 2) }}</td>
                            <td class="px-3 py-2 whitespace-nowrap">{{ $row['unit'] }}</td>
                            <td class="px-3 py-2 text-right font-mono whitespace-nowrap">{{ $num($row['weight_kg'], 2) }}</td>
                            <td class="px-3 py-2 text-xs text-gray-600 dark:text-gray-400">{{ $row['machines'] ?: '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-filament::section>
</x-filament-widgets::widget>
