@extends('pdf.layout')

@section('title', 'Quotation '.$quotation->number)
@section('doc-title', 'PENAWARAN HARGA')
@section('doc-number', $quotation->number)
@section('doc-date', $quotation->quote_date->format('d/m/Y'))

@section('content')
    <table class="grid">
        <tr>
            <td>
                <div class="section-title">Kepada</div>
                <div><strong>{{ $quotation->customer->name }}</strong></div>
                <div class="muted">{!! nl2br(e($quotation->customer->address ?? '-')) !!}</div>
                <div class="muted">NPWP: {{ $quotation->customer->npwp ?? '-' }}</div>
            </td>
            <td class="right">
                <div class="section-title">Berlaku Sampai</div>
                <div>{{ $quotation->valid_until?->format('d/m/Y') ?? '-' }}</div>
                <div class="muted">Status: {{ $quotation->status }}</div>
            </td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>No</th>
                <th>Deskripsi & Spesifikasi</th>
                <th class="right">Qty</th>
                <th class="right">Berat/Unit (kg)</th>
                <th class="right">HPP/Unit (Rp)</th>
                <th class="right">Harga/Unit (Rp)</th>
                <th class="right">Subtotal (Rp)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($quotation->items as $index => $item)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>
                        <strong>{{ $item->description }}</strong><br>
                        <span class="muted">
                            @if ($item->product_category === 'CORE')
                                Honeycomb Core • Tebal {{ number_format((float) $item->thickness_mm, 1) }} mm
                                • Cell {{ $item->cell_code ?? '-' }} ({{ number_format((float) $item->cell_size_mm, 0) }} mm)
                                • Kertas Core: {{ $item->corePaper?->name ?? '-' }}
                            @elseif ($item->product_category === 'EDGE_PROTECTOR')
                                Siku {{ number_format((float) $item->side_a_mm, 0) }} x {{ number_format((float) $item->side_b_mm, 0) }} x {{ number_format((float) $item->thickness_mm, 1) }} mm
                                • Panjang {{ number_format((float) $item->length_mm, 0) }} mm
                                • Chip: {{ $item->corePaper?->name ?? '-' }}
                                @if ($item->topPaper) • Linear: {{ $item->topPaper->name }} @endif
                            @else
                                {{ number_format((float) $item->length_mm, 0) }} x {{ number_format((float) $item->width_mm, 0) }} x {{ number_format((float) $item->thickness_mm, 1) }} mm
                                • Cell {{ $item->cell_code ?? '-' }} ({{ number_format((float) $item->cell_size_mm, 0) }} mm)
                                • Core: {{ $item->corePaper?->name ?? '-' }}
                                @if ($item->topPaper) • Top: {{ $item->topPaper->name }} @endif
                                @if ($item->bottomPaper) • Bottom: {{ $item->bottomPaper->name }} @endif
                            @endif
                        </span>
                    </td>
                    <td class="right">{{ number_format((float) $item->quantity, 2, ',', '.') }} {{ ['M2' => 'm²', 'SET' => 'Set', 'PCS' => 'Pcs', 'METER' => 'Meter', 'LAYER' => 'Layer', 'PALLET' => 'Pallet'][$item->unit] ?? $item->unit }}</td>
                    <td class="right">{{ number_format((float) $item->est_total_weight_kg, 4, ',', '.') }}</td>
                    <td class="right">{{ number_format((float) $item->est_hpp_per_pcs, 2, ',', '.') }}</td>
                    <td class="right">{{ number_format((float) $item->selling_price_per_pcs, 2, ',', '.') }}</td>
                    <td class="right">{{ number_format((float) $item->subtotal, 2, ',', '.') }}</td>
                </tr>
            @endforeach
            <tr>
                <td colspan="6" class="right">Subtotal</td>
                <td class="right">{{ number_format((float) $quotation->subtotal, 2, ',', '.') }}</td>
            </tr>
            <tr>
                <td colspan="6" class="right">Diskon ({{ number_format((float) $quotation->discount_percentage, 2) }}%)</td>
                <td class="right">-</td>
            </tr>
            <tr>
                <td colspan="6" class="right">PPN ({{ number_format((float) $quotation->tax_percentage, 2) }}%)</td>
                <td class="right">{{ number_format((float) $quotation->total - (float) $quotation->subtotal * (1 - (float) $quotation->discount_percentage / 100), 2, ',', '.') }}</td>
            </tr>
            <tr class="total-row">
                <td colspan="6" class="right">TOTAL PENAWARAN</td>
                <td class="right">Rp {{ number_format((float) $quotation->total, 2, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>

    <p class="muted">
        Total tonase: {{ number_format($quotation->totalWeightKg(), 2, ',', '.') }} kg.
        Harga belum termasuk PPN dan ongkos kirim. Estimasi berat dihitung otomatis dari parameter teknis
        (fisika ekspansi core, gramatur kertas, lem, dan waste).
    </p>

    @if ($quotation->notes)
        <div class="section-title">Catatan</div>
        <div>{{ $quotation->notes }}</div>
    @endif

    <table class="signature">
        <tr>
            <td><div class="line">Marketing</div></td>
            <td><div class="line">PPIC</div></td>
            <td><div class="line">Customer</div></td>
        </tr>
    </table>
@endsection
