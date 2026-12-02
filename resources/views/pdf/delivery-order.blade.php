@extends('pdf.layout')

@section('title', 'Surat Jalan '.$deliveryOrder->number)
@section('doc-title', 'SURAT JALAN')
@section('doc-number', $deliveryOrder->number)
@section('doc-date', $deliveryOrder->delivery_date->format('d/m/Y'))

@section('content')
    <table class="grid">
        <tr>
            <td>
                <div class="section-title">Kepada</div>
                <div><strong>{{ $deliveryOrder->customer->name }}</strong></div>
                <div class="muted">{!! nl2br(e($deliveryOrder->customer->shipping_address ?? $deliveryOrder->customer->address ?? '-')) !!}</div>
            </td>
            <td class="right">
                <div class="section-title">Pengiriman</div>
                <div>No. SO: {{ $deliveryOrder->salesOrder?->number ?? '-' }}</div>
                <div>Kendaraan: {{ $deliveryOrder->vehicle_number ?? '-' }}</div>
                <div>Driver: {{ $deliveryOrder->driver_name ?? '-' }}</div>
                <div>Total Muatan: <strong>{{ number_format((float) $deliveryOrder->total_weight_kg, 2, ',', '.') }} kg</strong></div>
            </td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>No</th>
                <th>Deskripsi Barang</th>
                <th class="right">Qty</th>
                <th class="right">Berat (kg)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($deliveryOrder->items as $index => $item)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $item->description }}</td>
                    <td class="right">{{ number_format((float) $item->quantity, 2, ',', '.') }}</td>
                    <td class="right">{{ number_format((float) $item->weight_kg, 2, ',', '.') }}</td>
                </tr>
            @endforeach
            <tr class="total-row">
                <td colspan="3" class="right">TOTAL MUATAN</td>
                <td class="right">{{ number_format((float) $deliveryOrder->total_weight_kg, 2, ',', '.') }} kg</td>
            </tr>
        </tbody>
    </table>

    <p class="muted">Barang diterima dalam keadaan baik dan jumlah sesuai dengan surat jalan ini.</p>

    <table class="signature">
        <tr>
            <td><div class="line">Hormat Kami (Gudang)</div></td>
            <td><div class="line">Driver</div></td>
            <td><div class="line">Penerima</div></td>
        </tr>
    </table>
@endsection
