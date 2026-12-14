@php
    use App\Models\User;

    $log = $this->record;
    $workOrder = $log->workOrder;
    $salesOrder = $workOrder?->salesOrderItem?->salesOrder;
    $num = fn ($value, int $decimals = 2) => number_format((float) $value, $decimals, ',', '.');
    $shiftLabel = [
        'SHIFT_1' => 'Shift 1 (00:00-08:00)',
        'SHIFT_2' => 'Shift 2 (08:00-16:00)',
        'SHIFT_3' => 'Shift 3 (16:00-24:00)',
    ][(string) $log->shift] ?? (string) $log->shift;
    $creator = $log->created_by ? User::find($log->created_by)?->name : null;
    $isPosted = $log->status === 'POSTED';
    $balance = $log->massBalance();
    $stockRows = $this->stockRows();

    $specLabels = [
        'cell_mm' => 'Cell (mm)',
        'length_mm' => 'Panjang (mm)',
        'width_mm' => 'Lebar (mm)',
        'thickness_mm' => 'Tebal (mm)',
        'roll_width_mm' => 'Lebar Roll (mm)',
        'cut_height_mm' => 'Tinggi Potong (mm)',
        'cut_length_mm' => 'Panjang Potong (mm)',
        'cut_width_mm' => 'Lebar Potong (mm)',
        'cut_thickness_mm' => 'Tebal Potong (mm)',
        'side_a_mm' => 'Sisi A (mm)',
        'side_b_mm' => 'Sisi B (mm)',
        'slit_gsm' => 'GSM Kertas Slit',
        'slitting_cuts' => 'Hasil Potong Slitting',
    ];
    $specData = (array) ($log->machine_data ?? []);
@endphp

<x-filament-panels::page>
    <div class="flex flex-col gap-4">
        <x-filament::section>
            <div style="display:flex;flex-wrap:wrap;gap:24px;align-items:flex-start;justify-content:space-between;">
                <div style="flex:1 1 420px;min-width:280px;">
                    <div class="text-xs text-gray-500">Nomor Batch</div>
                    <div class="font-mono text-xl font-semibold">{{ $log->batch_number ?? '—' }}</div>

                    <div class="flex items-center gap-2 mt-1">
                        <x-filament::badge :color="$isPosted ? 'success' : 'gray'">
                            {{ $isPosted ? 'Diposting' : 'Draft' }}
                        </x-filament::badge>
                        <span class="text-xs text-gray-500">
                            {{ $log->log_date?->format('d/m/Y') }} • {{ $shiftLabel }} • {{ $log->machine_name ?: '—' }}
                        </span>
                    </div>

                    <table class="w-full text-sm mt-1" style="margin-top:12px;">
                        <tbody>
                            <tr class="border-b border-gray-200">
                                <td class="text-xs text-gray-500" style="width:150px;padding:6px 0;">Leader shift</td>
                                <td style="padding:6px 0;">{{ $log->leader_name ?: '—' }}</td>
                            </tr>
                            <tr class="border-b border-gray-200">
                                <td class="text-xs text-gray-500" style="padding:6px 0;">Lini produksi</td>
                                <td style="padding:6px 0;">{{ $workOrder?->productionLine?->name ?? $log->machine_name ?? '—' }}</td>
                            </tr>
                            <tr class="border-b border-gray-200">
                                <td class="text-xs text-gray-500" style="padding:6px 0;">SPK</td>
                                <td style="padding:6px 0;">{{ $workOrder?->number ?? '—' }}</td>
                            </tr>
                            <tr class="border-b border-gray-200">
                                <td class="text-xs text-gray-500" style="padding:6px 0;">Customer / SO</td>
                                <td style="padding:6px 0;">
                                    {{ $salesOrder?->customer?->name ?? '—' }}
                                    @if ($salesOrder?->number)
                                        <span class="text-xs text-gray-500">• {{ $salesOrder->number }}</span>
                                    @endif
                                </td>
                            </tr>
                            <tr class="border-b border-gray-200">
                                <td class="text-xs text-gray-500" style="padding:6px 0;">Diposting</td>
                                <td style="padding:6px 0;">
                                    {{ $log->posted_at?->format('d/m/Y H:i') ?? '—' }}
                                    @if ($creator)
                                        <span class="text-xs text-gray-500">• oleh {{ $creator }}</span>
                                    @endif
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div style="flex:0 0 auto;text-align:center;">
                    <div style="background:#fff;border:1px solid #e5e7eb;border-radius:10px;padding:8px;width:180px;height:180px;">
                        {!! $this->qrSvg() !!}
                    </div>
                    <div class="font-mono text-xs mt-1">{{ $log->batch_number ?? '—' }}</div>
                    <div class="text-xs text-gray-500">Pindai untuk membuka batch ini</div>
                </div>
            </div>
        </x-filament::section>

        <x-filament::section heading="Produk & Hasil Produksi">
            @if ($stockRows->isEmpty())
                <div class="text-sm text-gray-500">Belum ada baris hasil produksi pada batch ini.</div>
            @else
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-xs text-gray-500">
                            <th class="text-left" style="padding:6px 8px;">SKU</th>
                            <th class="text-left" style="padding:6px 8px;">Deskripsi</th>
                            <th class="text-left" style="padding:6px 8px;">Kategori</th>
                            <th class="text-right" style="padding:6px 8px;">Hasil</th>
                            <th class="text-right" style="padding:6px 8px;">Berat (kg)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($stockRows as $row)
                            <tr class="border-b border-gray-200">
                                <td class="font-mono text-xs" style="padding:6px 8px;">{{ $row['sku'] }}</td>
                                <td style="padding:6px 8px;">{{ $row['name'] }}</td>
                                <td class="text-xs" style="padding:6px 8px;">{{ $row['category_label'] }}</td>
                                <td class="text-right font-mono" style="padding:6px 8px;">{{ $num($row['qty']) }} {{ $row['unit'] }}</td>
                                <td class="text-right font-mono" style="padding:6px 8px;">{{ $num($row['weight_kg']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <div class="text-xs text-gray-500 mt-1" style="margin-top:8px;">
                    Hasil tercatat: {{ $num($log->good_qty) }} • reject {{ $num($log->reject_qty) }} • berat FG {{ $num($log->good_weight_kg) }} kg
                </div>
            @endif
        </x-filament::section>

        <x-filament::section heading="Material, Waste & Downtime">
            <table class="w-full text-sm">
                <tbody>
                    <tr class="border-b border-gray-200">
                        <td class="text-xs text-gray-500" style="padding:6px 0;width:220px;">Kertas core terpakai</td>
                        <td class="font-mono" style="padding:6px 0;">{{ $num($log->core_paper_used_kg) }} kg</td>
                        <td class="text-xs text-gray-500" style="padding:6px 0;width:220px;">Waste setup</td>
                        <td class="font-mono" style="padding:6px 0;">{{ $num($log->setup_weight_kg) }} kg</td>
                    </tr>
                    <tr class="border-b border-gray-200">
                        <td class="text-xs text-gray-500" style="padding:6px 0;">Kertas skin terpakai</td>
                        <td class="font-mono" style="padding:6px 0;">{{ $num($log->skin_paper_used_kg) }} kg</td>
                        <td class="text-xs text-gray-500" style="padding:6px 0;">Waste trim</td>
                        <td class="font-mono" style="padding:6px 0;">{{ $num($log->trim_weight_kg) }} kg</td>
                    </tr>
                    <tr class="border-b border-gray-200">
                        <td class="text-xs text-gray-500" style="padding:6px 0;">Lem terpakai</td>
                        <td class="font-mono" style="padding:6px 0;">{{ $num($log->glue_used_kg) }} kg</td>
                        <td class="text-xs text-gray-500" style="padding:6px 0;">Waste BS / reject</td>
                        <td class="font-mono" style="padding:6px 0;">{{ $num($log->reject_weight_kg) }} kg</td>
                    </tr>
                    <tr class="border-b border-gray-200">
                        <td class="text-xs text-gray-500" style="padding:6px 0;">Downtime</td>
                        <td style="padding:6px 0;">
                            {{ (int) $log->downtime_minutes }} menit
                            <span class="text-xs text-gray-500">• {{ $log->downtime_category ?: 'tanpa kategori' }}</span>
                        </td>
                        <td class="text-xs text-gray-500" style="padding:6px 0;">Waktu jalan mesin</td>
                        <td style="padding:6px 0;">{{ $log->run_minutes !== null ? (int) $log->run_minutes.' menit' : '—' }}</td>
                    </tr>
                    <tr class="border-b border-gray-200">
                        <td class="text-xs text-gray-500" style="padding:6px 0;">Neraca massa</td>
                        <td colspan="3" style="padding:6px 0;">
                            @if ($balance['skipped'])
                                <span class="text-xs text-gray-500">Tidak dihitung untuk mesin press.</span>
                            @else
                                <span class="font-mono">{{ $num($balance['input']) }} kg masuk → {{ $num($balance['output']) }} kg keluar</span>
                                <span class="text-xs {{ $balance['within_tolerance'] ? 'text-gray-500' : '' }}" style="margin-left:8px;">
                                    selisih {{ $num($balance['diff_kg']) }} kg ({{ $num($balance['diff_pct']) }}%)
                                    {{ $balance['within_tolerance'] ? '• masih toleransi' : '• di luar toleransi' }}
                                </span>
                            @endif
                        </td>
                    </tr>
                    @if (filled($log->issue_notes))
                        <tr class="border-b border-gray-200">
                            <td class="text-xs text-gray-500" style="padding:6px 0;">Kendala / catatan</td>
                            <td colspan="3" style="padding:6px 0;">{{ $log->issue_notes }}</td>
                        </tr>
                    @endif
                    @if (filled($log->diff_reason))
                        <tr>
                            <td class="text-xs text-gray-500" style="padding:6px 0;">Alasan selisih</td>
                            <td colspan="3" style="padding:6px 0;">{{ $log->diff_reason }}</td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </x-filament::section>

        @if ($specData !== [])
            <x-filament::section heading="Spesifikasi Saat Produksi">
                <table class="w-full text-sm">
                    <tbody>
                        @foreach ($specData as $key => $value)
                            <tr class="border-b border-gray-200">
                                <td class="text-xs text-gray-500" style="padding:6px 0;width:220px;">{{ $specLabels[$key] ?? str($key)->replace('_', ' ')->title() }}</td>
                                <td class="font-mono" style="padding:6px 0;">
                                    @if (is_array($value))
                                        @foreach ($value as $item)
                                            <div>
                                                @if (is_array($item))
                                                    {{ collect($item)->map(fn ($v, $k) => str($k)->replace('_', ' ').': '.$v)->implode(' • ') }}
                                                @else
                                                    {{ $item }}
                                                @endif
                                            </div>
                                        @endforeach
                                    @elseif (is_bool($value))
                                        {{ $value ? 'Ya' : 'Tidak' }}
                                    @else
                                        {{ $value === null || $value === '' ? '—' : $value }}
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-filament::section>
        @endif
    </div>
</x-filament-panels::page>
