@extends('pdf.layout')

@section('title', 'PO '.$purchaseOrder->number)
@section('doc-title', 'PURCHASE ORDER')
@section('doc-number', $purchaseOrder->number)
@section('doc-date', $purchaseOrder->order_date->format('d/m/Y'))

@section('content')
    <table class="grid">
        <tr>
            <td>
                <div class="section-title">Supplier</div>
                <div><strong>{{ $purchaseOrder->supplier->name }}</strong></div>
                <div class="muted">{!! nl2br(e($purchaseOrder->supplier->address ?? '-')) !!}</div>
                <div class="muted">Telp: {{ $purchaseOrder->supplier->phone ?? '-' }}</div>
            </td>
            <td class="right">
                <div>Perkiraan Datang: <strong>{{ $purchaseOrder->expected_date?->format('d/m/Y') ?? '-' }}</strong></div>
                <div>Termin: {{ $purchaseOrder->supplier->payment_term_days }} hari</div>
                <div>Status: <span class="badge">{{ $purchaseOrder->status }}</span></div>
            </td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>No</th>
                <th>Material</th>
                <th class="right">Qty</th>
                <th class="right">Harga Satuan</th>
                <th class="right">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($purchaseOrder->items as $index => $item)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $item->material?->name ?? '-' }} ({{ $item->material?->sku }})</td>
                    <td class="right">{{ number_format((float) $item->quantity, 2, ',', '.') }}</td>
                    <td class="right">Rp {{ number_format((float) $item->unit_price, 2, ',', '.') }}</td>
                    <td class="right">Rp {{ number_format((float) $item->subtotal, 2, ',', '.') }}</td>
                </tr>
            @endforeach
            <tr class="total-row">
                <td colspan="4" class="right">TOTAL PO</td>
                <td class="right">Rp {{ number_format((float) $purchaseOrder->total, 2, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>

    @if ($purchaseOrder->notes)
        <div class="section-title">Catatan</div>
        <div>{{ $purchaseOrder->notes }}</div>
    @endif

    <table class="signature">
        <tr>
            <td><div class="line">Purchasing</div></td>
            <td><div class="line">Manager</div></td>
            <td><div class="line">Supplier</div></td>
        </tr>
    </table>
@endsection
