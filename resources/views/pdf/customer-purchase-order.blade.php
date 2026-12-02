@extends('pdf.layout')

@section('title', 'PO Customer '.$customerPurchaseOrder->number)
@section('doc-title', 'KONFIRMASI PO CUSTOMER')
@section('doc-number', $customerPurchaseOrder->number)
@section('doc-date', $customerPurchaseOrder->order_date->format('d/m/Y'))

@section('content')
    <table class="grid">
        <tr>
            <td>
                <div class="section-title">Customer</div>
                <div><strong>{{ $customerPurchaseOrder->customer->name }}</strong></div>
                <div class="muted">{!! nl2br(e($customerPurchaseOrder->customer->address ?? '-')) !!}</div>
                <div class="muted">PIC: {{ $customerPurchaseOrder->pic_name ?? '-' }} • {{ $customerPurchaseOrder->pic_phone ?? '-' }}</div>
            </td>
            <td class="right">
                <div>Tanggal Masuk: <strong>{{ $customerPurchaseOrder->order_date->format('d/m/Y') }}</strong></div>
                <div>Diminta Kirim: <strong>{{ $customerPurchaseOrder->requested_delivery_date?->format('d/m/Y') ?? '-' }}</strong></div>
                <div>Sales: {{ $customerPurchaseOrder->sales_name ?? '-' }}</div>
                <div>Status: <span class="badge">{{ \App\Filament\Resources\CustomerPurchaseOrderResource::statusOptions()[$customerPurchaseOrder->status] ?? $customerPurchaseOrder->status }}</span></div>
            </td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>No</th>
                <th>Barang & Spesifikasi</th>
                <th class="right">Qty PO</th>
                <th class="right">Terkirim</th>
                <th class="right">Sisa</th>
                <th class="right">Harga Satuan</th>
                <th class="right">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($customerPurchaseOrder->items as $index => $item)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>
                        <strong>{{ $item->description }}</strong><br>
                        <span class="muted">
                            {{ str_replace('_', ' ', $item->item_type) }}
                            @if ((float) $item->length_mm > 0 || (float) $item->width_mm > 0)
                                • {{ number_format((float) $item->length_mm, 0) }} x {{ number_format((float) $item->width_mm, 0) }} x {{ number_format((float) $item->thickness_mm, 1) }} mm
                            @endif
                            @if ($item->cell_code) • Cell {{ $item->cell_code }} @endif
                        </span>
                    </td>
                    <td class="right">{{ number_format((float) $item->quantity, 2, ',', '.') }} {{ $item->unit }}</td>
                    <td class="right">{{ number_format((float) $item->delivered_quantity, 2, ',', '.') }}</td>
                    <td class="right">{{ number_format($item->remainingQty(), 2, ',', '.') }}</td>
                    <td class="right">Rp {{ number_format((float) $item->unit_price, 2, ',', '.') }}</td>
                    <td class="right">Rp {{ number_format((float) $item->subtotal, 2, ',', '.') }}</td>
                </tr>
            @endforeach
            <tr class="total-row">
                <td colspan="6" class="right">TOTAL PO</td>
                <td class="right">Rp {{ number_format((float) $customerPurchaseOrder->total, 2, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>

    <p class="muted">
        Progress pengiriman: {{ number_format($customerPurchaseOrder->deliveryProgress(), 1, ',', '.') }}% •
        Sisa belum terkirim: {{ number_format($customerPurchaseOrder->remainingQuantity(), 2, ',', '.') }} (satuan per item).
    </p>

    @if ($customerPurchaseOrder->notes)
        <div class="section-title">Catatan</div>
        <div>{{ $customerPurchaseOrder->notes }}</div>
    @endif

    <table class="signature">
        <tr>
            <td><div class="line">Marketing</div></td>
            <td><div class="line">PPIC</div></td>
            <td><div class="line">Customer</div></td>
        </tr>
    </table>
@endsection
