{{--
    Bar progres mini untuk kolom tabel (Progres Produksi & Progres Kirim PO Customer).
    Dipakai dari CustomerPurchaseOrderResource lewat view()->render().

    Kelas warna ditulis literal di file ini supaya ikut ter-compile oleh
    report-theme.css (Tailwind hanya memindai resources/views/filament),
    dan hanya memakai kelas yang sudah dipakai halaman laporan lain.
--}}
@props(['value' => 0, 'total' => 0, 'variant' => 'emerald'])

@php
    $percent = (float) $total > 0 ? min(100, round((float) $value / (float) $total * 100, 1)) : 0;
    $barClass = match ($variant) {
        'sky' => 'bg-sky-500',
        default => 'bg-emerald-500',
    };
    $fmt = fn ($qty) => rtrim(rtrim(number_format((float) $qty, 2, ',', '.'), '0'), ',');
@endphp

<div class="flex items-center gap-2">
    <span class="whitespace-nowrap font-mono text-xs">{{ $fmt($value) }}/{{ $fmt($total) }}</span>
    <span class="block h-1.5 w-full overflow-hidden rounded bg-gray-100 dark:bg-gray-800">
        <span class="{{ $barClass }} block h-1.5 rounded" style="width: {{ $percent }}%"></span>
    </span>
</div>
