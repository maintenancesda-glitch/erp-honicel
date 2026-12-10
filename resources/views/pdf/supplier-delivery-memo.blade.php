@extends('pdf.layout')

@section('title', 'Memo Pengiriman '.$supplierDeliveryMemo->number)
@section('doc-title', 'MEMO PENGIRIMAN BARANG')
@section('doc-number', $supplierDeliveryMemo->number)
@section('doc-date', $supplierDeliveryMemo->memo_date->format('d/m/Y'))

@section('content')
    <table class="grid">
        <tr>
            <td>
                <div class="section-title">Kepada</div>
                <div><strong>{{ $supplierDeliveryMemo->supplier->name }}</strong></div>
                <div class="muted">{!! nl2br(e($supplierDeliveryMemo->supplier->address ?? '-')) !!}</div>
                <div class="muted">Telp: {{ $supplierDeliveryMemo->supplier->phone ?? '-' }}</div>
                @if ($supplierDeliveryMemo->pic_name)
                    <div class="muted">PIC: {{ $supplierDeliveryMemo->pic_name }} {{ $supplierDeliveryMemo->pic_phone ? '('.$supplierDeliveryMemo->pic_phone.')' : '' }}</div>
                @endif
            </td>
            <td class="right">
                <div>No. PO: <strong>{{ $supplierDeliveryMemo->purchaseOrder?->number ?? '-' }}</strong></div>
                <div>Diminta Datang: <strong>{{ $supplierDeliveryMemo->requested_delivery_date?->format('d/m/Y') ?? 'Secepatnya' }}</strong></div>
                @if ($supplierDeliveryMemo->vehicle_info)
                    <div>Armada: {{ $supplierDeliveryMemo->vehicle_info }}</div>
                @endif
                <div>Status: <span class="badge">{{ $supplierDeliveryMemo->status }}</span></div>
            </td>
        </tr>
    </table>

    <div class="section-title">Alamat Pengiriman</div>
    <div>{!! nl2br(e($supplierDeliveryMemo->delivery_address ?? '-')) !!}</div>

    <table class="data">
        <thead>
            <tr>
                <th>No</th>
                <th>Material</th>
                <th class="right">Qty Diminta</th>
                <th>Satuan</th>
                <th>Catatan</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($supplierDeliveryMemo->items as $index => $item)
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $item->material?->name ?? '-' }} ({{ $item->material?->sku }})</td>
                    <td class="right">{{ number_format((float) $item->quantity, 2, ',', '.') }}</td>
                    <td>{{ $item->material?->unit?->code ?? 'KG' }}</td>
                    <td>{{ $item->notes ?? '-' }}</td>
                </tr>
            @endforeach
            <tr class="total-row">
                <td colspan="2" class="right">TOTAL DIMINTA</td>
                <td class="right">{{ number_format($supplierDeliveryMemo->requestedQuantity(), 2, ',', '.') }}</td>
                <td colspan="2"></td>
            </tr>
        </tbody>
    </table>

    @if ($supplierDeliveryMemo->notes)
        <div class="section-title">Instruksi</div>
        <div>{!! nl2br(e($supplierDeliveryMemo->notes)) !!}</div>
    @endif

    <div class="section-title">Catatan</div>
    <div>Memo ini merupakan permintaan pengiriman barang berdasarkan PO di atas. Barang yang dikirim harap disertai surat jalan supplier.</div>

    <table class="signature">
        <tr>
            <td><div class="line">Purchasing</div></td>
            <td><div class="line">Manager</div></td>
            <td><div class="line">Supplier / Penerima</div></td>
        </tr>
    </table>
@endsection
