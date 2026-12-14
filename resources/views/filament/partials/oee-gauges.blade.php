@php
    /**
     * Gauge OEE bersama untuk widget dashboard dan halaman OEE Produksi.
     * Parameter: $metrics (OeeService::aggregate), $summary (OeeService::summarize).
     */

    // Geometri gauge: setengah lingkaran, 0% di kiri (180°) dan 100% di kanan (0°).
    $cx = 110.0;
    $cy = 100.0;
    $r = 72.0;
    $stroke = 22.0;
    $gap = 0.014; // celah putih antar segmen (dalam fraksi 0-100%)

    $point = function (float $t) use ($cx, $cy, $r): array {
        $rad = deg2rad(180 - $t * 180);

        return [round($cx + $r * cos($rad), 2), round($cy - $r * sin($rad), 2)];
    };

    $arc = function (float $from, float $to) use ($point, $r): string {
        [$x1, $y1] = $point($from);
        [$x2, $y2] = $point($to);

        // Busur selalu < 180°, jadi large-arc = 0. Sweep = 1 agar busur
        // melengkung di atas garis tengah (searah jarum jam di layar).
        return sprintf('M %s %s A %s %s 0 0 1 %s %s', $x1, $y1, $r, $r, $x2, $y2);
    };

    // Segmen skala: rendah (merah), di bawah standar (oranye), cukup (kuning), baik (hijau).
    $zones = [
        ['from' => 0.00, 'to' => 0.60, 'color' => '#ef4444'],
        ['from' => 0.60, 'to' => 0.70, 'color' => '#f97316'],
        ['from' => 0.70, 'to' => 0.85, 'color' => '#facc15'],
        ['from' => 0.85, 'to' => 1.00, 'color' => '#22c55e'],
    ];

    $color = fn (?float $value) => match (true) {
        $value === null => '#9ca3af',
        $value >= 0.85 => '#16a34a',
        $value >= 0.70 => '#ca8a04',
        $value >= 0.60 => '#ea580c',
        default => '#dc2626',
    };
    $pct = fn ($value) => $value === null ? 'n/a' : number_format($value * 100, 1, ',', '.').'%';

    // Judul tabel ringkasan mengikuti pengelompokan halaman (mesin/lini/shift).
    $groupLabel ??= 'machine';

    $gauges = [
        ['label' => 'OEE', 'value' => $metrics['oee']],
        ['label' => 'Availability', 'value' => $metrics['availability']],
        ['label' => 'Performance', 'value' => $metrics['performance']],
        ['label' => 'Quality', 'value' => $metrics['quality']],
    ];
@endphp

<style>
    /* Ditulis sebagai CSS biasa, bukan utilitas responsif Tailwind, karena
       varian md:/lg: tidak tersedia di CSS Filament yang dikompilasi. */
    .oee-gauge-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 0.75rem; }
    .oee-gauge-grid > div { min-width: 0; }
    .oee-gauge-grid svg { display: block; width: 100%; height: auto; }
    .oee-gauge-label { font-size: 13px; font-weight: 700; line-height: 1.2; }
    .oee-gauge-value { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 800; font-size: 15px; margin-top: 2px; }
    .oee-detail-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: 1.25rem; margin-top: 1.25rem; }
    @media (min-width: 1024px) { .oee-detail-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
</style>

<div class="oee-gauge-grid">
    @foreach ($gauges as $gauge)
        @php
            $value = $gauge['value'];
            $valueColor = $color($value);
            $filled = $value === null ? null : max(0.0, min(1.0, (float) $value));
            $angle = $filled === null ? -90 : ($filled - 0.5) * 180;
        @endphp
        <div class="flex min-w-0 flex-col items-center">
            <div class="oee-gauge-label w-full truncate text-center text-gray-900 dark:text-white">
                {{ $gauge['label'] }}
            </div>
            <svg viewBox="0 0 220 118" class="w-full" role="img"
                 aria-label="{{ $gauge['label'] }} {{ $pct($value) }}">
                {{-- Cincin skala dengan celah putih antar segmen --}}
                @foreach ($zones as $zone)
                    <path d="{{ $arc($zone['from'] + $gap, $zone['to'] - $gap) }}" fill="none"
                          stroke="{{ $zone['color'] }}" stroke-width="{{ $stroke }}" stroke-linecap="butt" />
                @endforeach

                {{-- Jarum penunjuk --}}
                @if ($filled !== null)
                    <g transform="rotate({{ number_format($angle, 2, '.', '') }} {{ $cx }} {{ $cy }})">
                        <line x1="{{ $cx }}" y1="{{ $cy }}" x2="{{ $cx }}" y2="{{ $cy - 54 }}"
                              stroke="currentColor" stroke-width="5" stroke-linecap="round"
                              class="text-gray-900 dark:text-gray-100" />
                    </g>
                @endif
                <circle cx="{{ $cx }}" cy="{{ $cy }}" r="8" fill="currentColor"
                        class="text-gray-900 dark:text-gray-100" />
            </svg>

            <div class="oee-gauge-value truncate" style="color: {{ $valueColor }}">
                {{ $pct($value) }}
            </div>
        </div>
    @endforeach
</div>

@if (($metrics['logs'] ?? 0) === 0)
    <div class="mt-4 text-center text-sm text-gray-500 dark:text-gray-400">
        Belum ada laporan produksi yang diposting pada periode ini.
    </div>
@else
    <div class="oee-detail-grid">
        <div>
            <h4 class="text-sm font-bold text-gray-900 dark:text-white">OEE per {{ $groupLabel }}</h4>
            <div class="mt-2 overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-[10px] uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                            <th class="px-2 py-2 font-semibold">{{ ucfirst($groupLabel) }}</th>
                            <th class="px-2 py-2 font-semibold">OEE</th>
                            <th class="px-2 py-2 text-right font-semibold">A</th>
                            <th class="px-2 py-2 text-right font-semibold">P</th>
                            <th class="px-2 py-2 text-right font-semibold">Q</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($summary as $row)
                            @php $rowColor = $color($row['oee']); @endphp
                            <tr>
                                <td class="max-w-[160px] truncate px-2 py-2 font-medium text-gray-800 dark:text-gray-200"
                                    title="{{ $row['machine_name'] }}">
                                    {{ $row['machine_name'] }}
                                </td>
                                <td class="px-2 py-2">
                                    <div class="flex items-center gap-2">
                                        <div class="h-1.5 w-20 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700">
                                            <div class="h-full rounded-full"
                                                 style="width: {{ round(($row['oee'] ?? 0) * 100) }}%; background: {{ $rowColor }}"></div>
                                        </div>
                                        <span class="font-mono text-xs font-bold" style="color: {{ $rowColor }}">
                                            {{ $pct($row['oee']) }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-2 py-2 text-right font-mono text-xs text-gray-600 dark:text-gray-300">{{ $pct($row['availability']) }}</td>
                                <td class="px-2 py-2 text-right font-mono text-xs text-gray-600 dark:text-gray-300">{{ $pct($row['performance']) }}</td>
                                <td class="px-2 py-2 text-right font-mono text-xs text-gray-600 dark:text-gray-300">{{ $pct($row['quality']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div>
            <h4 class="text-sm font-bold text-gray-900 dark:text-white">Grafik OEE per {{ $groupLabel }}</h4>
            <div class="mt-3 flex h-44 items-end gap-3 overflow-x-auto border-b border-gray-200 pb-1 dark:border-gray-700">
                @foreach ($summary as $row)
                    @php $rowColor = $color($row['oee']); @endphp
                    <div class="flex h-full min-w-[54px] flex-1 flex-col items-center justify-end">
                        <span class="mb-1 font-mono text-[10px] font-bold" style="color: {{ $rowColor }}">
                            {{ $pct($row['oee']) }}
                        </span>
                        <div class="w-full max-w-[42px] rounded-t-md"
                             style="height: {{ round(($row['oee'] ?? 0) * 100) }}%; background: {{ $rowColor }}"></div>
                        <div class="mt-1 w-full truncate text-center text-[9px] text-gray-500 dark:text-gray-400"
                             title="{{ $row['machine_name'] }}">
                            {{ $row['machine_name'] }}
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
@endif
