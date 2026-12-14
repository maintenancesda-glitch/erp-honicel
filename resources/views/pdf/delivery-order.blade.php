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

    <table class="notes">
        <tr>
            <td class="notes-title">Catatan :</td>
            <td>
                <ol>
                    <li>Barang yang sudah di luar PT Honicel Indonesia sudah bukan menjadi tanggung jawab kami.</li>
                    <li>Jika customer atau supir ekspedisi yang mengambil barang telah menandatangani surat jalan ini, maka berarti barang dalam keadaan baik dan tidak ada kerusakan apapun.</li>
                    <li>Bahwa semua supply Honicel berlaku mengikuti syarat dan ketentuan umum penjualan dan pengiriman Honicel Indonesia.</li>
                </ol>
            </td>
        </tr>
    </table>

    <table class="signature signature-doc">
        <tr>
            <td>
                <div class="signature-label">Diterima Oleh</div>
                <div class="signature-label">Customer / Pengemudi</div>
            </td>
            <td>
                <div class="signature-label">Admin</div>
            </td>
            <td>
                <div class="signature-label">Hormat Kami,</div>
                <div class="signature-label">PT Honicel Indonesia</div>
            </td>
        </tr>
        <tr class="sign-line-row">
            @for ($i = 0; $i < 3; $i++)
                <td><div class="sign-line">(<span class="rule"></span>)</div></td>
            @endfor
        </tr>
    </table>

    <table class="copy-note">
        <tr>
            <td>Note : - Putih (Kembali)</td>
            <td>- Merah (Customer)</td>
            <td>- Kuning (Security)</td>
            <td>- Biru &amp; Hijau (Arsip)</td>
        </tr>
    </table>
@endsection
