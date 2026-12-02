@extends('pdf.layout')

@section('title', 'SPK '.$workOrder->number)
@section('doc-title', 'SURAT PERINTAH KERJA (SPK)')
@section('doc-number', $workOrder->number)
@section('doc-date', $workOrder->scheduled_date->format('d/m/Y'))

@section('content')
    <table class="grid">
        <tr>
            <td>
                <div class="section-title">Informasi Produksi</div>
                <div>Customer: <strong>{{ $workOrder->salesOrderItem?->salesOrder?->customer?->name ?? '-' }}</strong></div>
                <div>No. SO: {{ $workOrder->salesOrderItem?->salesOrder?->number ?? '-' }}</div>
                <div>Pekerjaan: {{ $workOrder->description }}</div>
                <div>Lini: {{ $workOrder->productionLine?->name ?? '-' }}</div>
            </td>
            <td class="right">
                <div class="section-title">Jadwal (24 Jam)</div>
                <div>{{ $workOrder->scheduled_date->format('d/m/Y') }} • {{ substr($workOrder->start_time, 0, 5) }} - {{ substr($workOrder->end_time, 0, 5) }}</div>
                <div>{{ str($workOrder->shift)->replace('_', ' ')->title() }}</div>
                <div>Target: <strong>{{ number_format((float) $workOrder->target_qty, 2, ',', '.') }} {{ $workOrder->unit }}</strong></div>
                <div>SDM: {{ $workOrder->sdm_count }} orang (termasuk Kepala Regu)</div>
            </td>
        </tr>
    </table>

    <div class="section-title">Kebutuhan Material (Estimasi)</div>
    <table class="data">
        <thead>
            <tr>
                <th>Material</th>
                <th>Kategori</th>
                <th class="right">Rencana (kg)</th>
                <th class="right">Aktual (kg)</th>
                <th>Satuan</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($workOrder->materials as $material)
                <tr>
                    <td>{{ $material->material?->name ?? '-' }}</td>
                    <td>{{ $material->material?->category ?? '-' }}</td>
                    <td class="right">{{ number_format((float) $material->planned_qty, 4, ',', '.') }}</td>
                    <td class="right">{{ number_format((float) $material->actual_qty, 4, ',', '.') }}</td>
                    <td>{{ $material->unit?->code ?? 'KG' }}</td>
                </tr>
            @empty
                <tr><td colspan="5">Belum ada kebutuhan material. Approve SPK untuk menghitung.</td></tr>
            @endforelse
        </tbody>
    </table>

    @if ($workOrder->calc_snapshot)
        @php($snap = $workOrder->calc_snapshot)
        <div class="section-title">Rincian Kalkulasi Teknis</div>
        <table class="data">
            <tr>
                <td>Berat Core: <strong>{{ number_format((float) ($snap['core_paper_gross_kg'] ?? 0), 4, ',', '.') }} kg</strong></td>
                <td>Berat Skin: <strong>{{ number_format((float) ($snap['skin_paper_gross_kg'] ?? 0), 4, ',', '.') }} kg</strong></td>
                <td>Berat Lem: <strong>{{ number_format((float) ($snap['glue_gross_kg'] ?? 0), 4, ',', '.') }} kg</strong></td>
                <td>Total: <strong>{{ number_format((float) ($snap['total_gross_material_kg'] ?? 0), 4, ',', '.') }} kg</strong></td>
            </tr>
            <tr>
                <td>Total Lead Time: {{ number_format((float) ($snap['total_lead_hours'] ?? 0), 2, ',', '.') }} jam</td>
                <td>Man-Hours: {{ number_format((float) ($snap['total_man_hours'] ?? 0), 2, ',', '.') }}</td>
                <td>Layer: {{ $snap['layers_rounded'] ?? '-' }}</td>
                <td>Palet: {{ $snap['packing']['status'] ?? '-' }}</td>
            </tr>
        </table>
    @endif

    @if ($workOrder->notes)
        <div class="section-title">Catatan PPIC</div>
        <div>{{ $workOrder->notes }}</div>
    @endif

    <table class="signature">
        <tr>
            <td><div class="line">PPIC</div></td>
            <td><div class="line">Kepala Produksi</div></td>
            <td><div class="line">Kepala Regu / Leader</div></td>
        </tr>
    </table>
@endsection
