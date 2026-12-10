@extends('pdf.layout')

@section('title', 'Laporan Produksi '.$log->workOrder?->number)
@section('doc-title', 'LAPORAN PRODUKSI')
@section('doc-number', ($log->workOrder?->number ?? '-').' • '.str_replace('_', ' ', (string) $log->shift))
@section('doc-date', $log->log_date?->format('d/m/Y') ?? '-')

@php
    $num = fn ($value, int $decimals = 2) => number_format((float) $value, $decimals, ',', '.');
    $specLabels = [
        'cell_mm' => 'Ukuran Cell (mm)',
        'roll_width_mm' => 'Lebar Kertas (mm)',
        'cut_height_mm' => 'Tinggi Potong (mm)',
        'roll_count' => 'Jumlah Roll',
        'length_mm' => 'Panjang (mm)',
        'width_mm' => 'Lebar (mm)',
        'thickness_mm' => 'Tebal (mm)',
        'skin_gsm' => 'Gramatur Skin (GSM)',
        'cut_length_mm' => 'Panjang Potong (mm)',
        'cut_width_mm' => 'Lebar Potong (mm)',
        'cut_thickness_mm' => 'Tebal Papan (mm)',
        'side_a_mm' => 'Lebar Sisi A (mm)',
        'side_b_mm' => 'Lebar Sisi B (mm)',
        'actual_thickness_mm' => 'Tebal Aktual (mm)',
        'jumbo_width_mm' => 'Lebar Roll Jumbo (mm)',
        'slit_width_mm' => 'Lebar Hasil Slit (mm)',
        'blade_count' => 'Jumlah Pisau',
        'slit_gsm' => 'Gramatur (GSM)',
    ];
    $machineData = is_array($log->machine_data) ? $log->machine_data : [];
    $specRows = collect($machineData)
        ->filter(fn ($value, $key) => isset($specLabels[$key]) && filled($value))
        ->mapWithKeys(fn ($value, $key) => [$specLabels[$key] => $value]);
    $materialNames = \App\Models\Material::query()
        ->whereIn('id', array_filter([
            $machineData['core_material_id'] ?? null,
            $machineData['top_material_id'] ?? null,
            $machineData['bottom_material_id'] ?? null,
            $machineData['skin_material_id'] ?? null,
        ]))
        ->pluck('name', 'id');
    $balance = $log->massBalance();
    $oee = app(\App\Services\OeeService::class)->evaluate($log);
    $pct = fn ($value) => $value === null ? 'n/a' : number_format($value * 100, 1, ',', '.').'%';
@endphp

@section('content')
    <table class="grid">
        <tr>
            <td>
                <div class="section-title">Informasi Laporan</div>
                <div>SPK: <strong>{{ $log->workOrder?->number ?? '-' }}</strong></div>
                <div>Mesin / Lini: <strong>{{ $log->machine_name ?: '-' }}</strong></div>
                <div>Shift: {{ str_replace('_', ' ', (string) $log->shift) }}</div>
                <div>Kepala Regu: {{ $log->leader_name ?: '-' }}</div>
            </td>
            <td class="right">
                <div class="section-title">Status</div>
                <div>{{ $log->status === 'POSTED' ? 'DIPOSTING' : 'DRAFT' }}</div>
                <div>Diposting: {{ $log->posted_at?->format('d/m/Y H:i') ?? '-' }}</div>
                <div>Downtime: {{ $num($log->downtime_minutes, 0) }} menit</div>
                <div>Waktu Jalan: {{ $log->run_minutes !== null ? $num($log->run_minutes, 0).' menit' : 'tidak dicatat' }}</div>
            </td>
        </tr>
    </table>

    @if ($specRows->isNotEmpty())
        <div class="section-title">Spesifikasi Mesin</div>
        <table class="data">
            <tr>
                @foreach ($specRows as $label => $value)
                    <td><span class="muted">{{ $label }}</span><br /><strong>{{ $num($value, 1) }}</strong></td>
                @endforeach
            </tr>
        </table>
    @endif

    @if ($materialNames->isNotEmpty())
        <div class="section-title">Material Mesin</div>
        <div>
            @foreach ($materialNames as $name)
                <span class="badge">{{ $name }}</span>
            @endforeach
        </div>
    @endif

    <div class="section-title">Hasil Produksi</div>
    <table class="data">
        <thead>
            <tr>
                <th>Hasil FG</th>
                <th>Reject</th>
                <th>Berat FG (kg)</th>
                <th>Waste Setup (kg)</th>
                <th>Waste Trim (kg)</th>
                <th>Waste BS (kg)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>{{ $num($log->good_qty) }} {{ $oee['unit'] }}</td>
                <td>{{ $num($log->reject_qty) }} {{ $oee['unit'] }}</td>
                <td class="right">{{ $num($log->good_weight_kg, 4) }}</td>
                <td class="right">{{ $num($log->setup_weight_kg, 4) }}</td>
                <td class="right">{{ $num($log->trim_weight_kg, 4) }}</td>
                <td class="right">{{ $num($log->reject_weight_kg, 4) }}</td>
            </tr>
        </tbody>
    </table>

    <div class="section-title">Pemakaian Bahan Aktual</div>
    <table class="data">
        <thead>
            <tr>
                <th>Kertas Core (kg)</th>
                <th>Kertas Skin (kg)</th>
                <th>Lem (kg)</th>
                <th>Total Input (kg)</th>
                <th>Total Output (kg)</th>
                <th>Selisih</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>{{ $num($log->core_paper_used_kg, 4) }}</td>
                <td>{{ $num($log->skin_paper_used_kg, 4) }}</td>
                <td>{{ $num($log->glue_used_kg, 4) }}</td>
                <td class="right">{{ $num($balance['input'], 4) }}</td>
                <td class="right">{{ $num($balance['output'], 4) }}</td>
                <td class="right">
                    {{ $balance['skipped'] ? 'dilewati' : $num($balance['diff_pct'], 2).'%' }}
                </td>
            </tr>
        </tbody>
    </table>

    <div class="section-title">Ringkasan OEE</div>
    <table class="data">
        <thead>
            <tr>
                <th>Availability</th>
                <th>Performance</th>
                <th>Quality</th>
                <th>OEE</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>{{ $pct($oee['availability']) }}</td>
                <td>{{ $pct($oee['performance']) }}</td>
                <td>{{ $pct($oee['quality']) }}</td>
                <td><strong>{{ $pct($oee['oee']) }}</strong></td>
            </tr>
        </tbody>
    </table>

    @if ($log->downtime_category || $log->issue_notes || $log->diff_reason)
        <div class="section-title">Catatan</div>
        @if ($log->downtime_category)
            <div>Kategori Kendala: {{ $log->downtime_category }}</div>
        @endif
        @if ($log->issue_notes)
            <div>Kendala: {{ $log->issue_notes }}</div>
        @endif
        @if ($log->diff_reason)
            <div>Alasan Selisih Material: {{ $log->diff_reason }}</div>
        @endif
    @endif

    <table class="signature">
        <tr>
            <td><div class="line">Kepala Regu / Leader</div></td>
            <td><div class="line">Kepala Produksi</div></td>
            <td><div class="line">PPIC</div></td>
        </tr>
    </table>
@endsection
