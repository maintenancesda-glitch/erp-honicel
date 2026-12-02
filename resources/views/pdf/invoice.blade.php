@extends('pdf.layout')

@section('title', 'Invoice '.$invoice->number)
@section('doc-title', 'INVOICE')
@section('doc-number', $invoice->number)
@section('doc-date', $invoice->invoice_date->format('d/m/Y'))

@section('content')
    <table class="grid">
        <tr>
            <td>
                <div class="section-title">Ditagihkan Kepada</div>
                <div><strong>{{ $invoice->customer->name }}</strong></div>
                <div class="muted">{!! nl2br(e($invoice->customer->address ?? '-')) !!}</div>
                <div class="muted">NPWP: {{ $invoice->customer->npwp ?? '-' }}</div>
            </td>
            <td class="right">
                <div>Jatuh Tempo: <strong>{{ $invoice->due_date?->format('d/m/Y') ?? '-' }}</strong></div>
                <div>No. Surat Jalan: {{ $invoice->deliveryOrder?->number ?? '-' }}</div>
                <div>Status: <span class="badge">{{ $invoice->status }}</span></div>
            </td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>No</th>
                <th>Deskripsi</th>
                <th class="right">Qty</th>
                <th class="right">Berat (kg)</th>
            </tr>
        </thead>
        <tbody>
            @foreach (($invoice->deliveryOrder?->items ?? collect()) as $index => $item)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $item->description }}</td>
                    <td class="right">{{ number_format((float) $item->quantity, 2, ',', '.') }}</td>
                    <td class="right">{{ number_format((float) $item->weight_kg, 2, ',', '.') }}</td>
                </tr>
            @endforeach
            <tr>
                <td colspan="3" class="right">Subtotal</td>
                <td class="right">Rp {{ number_format((float) $invoice->subtotal, 2, ',', '.') }}</td>
            </tr>
            <tr>
                <td colspan="3" class="right">PPN ({{ number_format((float) $invoice->tax_percentage, 2) }}%)</td>
                <td class="right">Rp {{ number_format((float) $invoice->total - (float) $invoice->subtotal, 2, ',', '.') }}</td>
            </tr>
            <tr class="total-row">
                <td colspan="3" class="right">TOTAL TAGIHAN</td>
                <td class="right">Rp {{ number_format((float) $invoice->total, 2, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>

    @if ($invoice->notes)
        <div class="section-title">Catatan</div>
        <div>{{ $invoice->notes }}</div>
    @endif

    <p class="muted">Pembayaran ditransfer ke rekening perusahaan. Mohon cantumkan nomor invoice pada berita transfer.</p>

    <table class="signature">
        <tr>
            <td><div class="line">Finance</div></td>
            <td><div class="line">Manager</div></td>
            <td><div class="line">Customer</div></td>
        </tr>
    </table>
@endsection
