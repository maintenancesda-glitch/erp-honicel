@php
    /** @var \App\Models\CustomerPurchaseOrder $po */
    $items = $po->items()->with('product')->get();
    $ordered = (float) $items->sum('quantity');
    $delivered = (float) $items->sum('delivered_quantity');
    $remaining = max(0, $ordered - $delivered);
    $stock = (float) $items->sum('stock_available_qty');
    $shortage = (float) $items->sum('shortage_qty');

    $sisOrder = $po->deliveryOrders()->with('items')->orderBy('delivery_date')->get();
    if ($sisOrder->isEmpty()) {
        $sisOrder = \App\Models\DeliveryOrder::query()
            ->whereIn('sales_order_id', $po->salesOrders()->pluck('id'))
            ->with('items')
            ->orderBy('delivery_date')
            ->get();
    }

    $money = fn ($value) => number_format((float) $value, 2, ',', '.');
    $statusColor = $po->fulfillment_status === 'CLOSED' ? '#059669' : '#b45309';
    $statusBg = $po->fulfillment_status === 'CLOSED' ? '#ecfdf5' : '#fffbeb';
@endphp

<div style="display:flex; flex-direction:column; gap:16px; font-size:13px;">
    <div style="display:grid; grid-template-columns:repeat(3, minmax(0,1fr)); gap:10px;">
        <div style="border:1px solid #e5e7eb; border-radius:8px; padding:10px 12px;">
            <div style="font-size:11px; color:#6b7280;">Qty Order</div>
            <div style="font-weight:700; font-size:16px;">{{ $money($ordered) }}</div>
        </div>
        <div style="border:1px solid #e5e7eb; border-radius:8px; padding:10px 12px;">
            <div style="font-size:11px; color:#6b7280;">Qty Terkirim</div>
            <div style="font-weight:700; font-size:16px;">{{ $money($delivered) }}</div>
        </div>
        <div style="border:1px solid #e5e7eb; border-radius:8px; padding:10px 12px;">
            <div style="font-size:11px; color:#6b7280;">Sisa Order</div>
            <div style="font-weight:700; font-size:16px;">{{ $money($remaining) }}</div>
        </div>
        <div style="border:1px solid #e5e7eb; border-radius:8px; padding:10px 12px;">
            <div style="font-size:11px; color:#6b7280;">Stok FG Tersedia</div>
            <div style="font-weight:700; font-size:16px;">{{ $money($stock) }}</div>
        </div>
        <div style="border:1px solid #e5e7eb; border-radius:8px; padding:10px 12px;">
            <div style="font-size:11px; color:#6b7280;">Status 1 (Alokasi Stok)</div>
            <div style="font-weight:700; font-size:14px;">{{ $po->stock_status ?: '-' }}</div>
            <div style="font-size:11px; color:#6b7280;">{{ $po->stockStatusLabel() }}</div>
        </div>
        <div style="border:1px solid {{ $statusColor }}33; border-radius:8px; padding:10px 12px; background:{{ $statusBg }}; color:{{ $statusColor }};">
            <div style="font-size:11px;">Status 2 (Eksekusi Kirim)</div>
            <div style="font-weight:700; font-size:14px;">{{ $po->fulfillment_status }}</div>
            <div style="font-size:11px;">Kekurangan produksi: {{ $money($shortage) }}</div>
        </div>
    </div>

    <div>
        <div style="font-weight:700; margin-bottom:6px;">Rincian Item</div>
        <table style="width:100%; border-collapse:collapse;">
            <thead>
                <tr style="text-align:left; color:#6b7280; font-size:11px;">
                    <th style="padding:6px 4px; border-bottom:1px solid #e5e7eb;">Deskripsi</th>
                    <th style="padding:6px 4px; border-bottom:1px solid #e5e7eb;">Spesifikasi</th>
                    <th style="padding:6px 4px; border-bottom:1px solid #e5e7eb; text-align:right;">Qty</th>
                    <th style="padding:6px 4px; border-bottom:1px solid #e5e7eb; text-align:right;">Terkirim</th>
                    <th style="padding:6px 4px; border-bottom:1px solid #e5e7eb; text-align:right;">Sisa</th>
                    <th style="padding:6px 4px; border-bottom:1px solid #e5e7eb; text-align:right;">Stok FG</th>
                    <th style="padding:6px 4px; border-bottom:1px solid #e5e7eb;">Status 1</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($items as $item)
                    <tr>
                        <td style="padding:6px 4px; border-bottom:1px solid #f3f4f6;">{{ $item->description }}</td>
                        <td style="padding:6px 4px; border-bottom:1px solid #f3f4f6; color:#6b7280;">
                            {{ $item->item_type }}
                            @if ($item->cell_code) / {{ $item->cell_code }} @endif
                            @if ((float) $item->thickness_mm > 0) / {{ rtrim(rtrim(number_format((float) $item->thickness_mm, 2, ',', '.'), '0'), ',') }} mm @endif
                            @if ((float) $item->length_mm > 0) / {{ rtrim(rtrim(number_format((float) $item->length_mm, 2, ',', '.'), '0'), ',') }} x {{ rtrim(rtrim(number_format((float) $item->width_mm, 2, ',', '.'), '0'), ',') }} mm @endif
                        </td>
                        <td style="padding:6px 4px; border-bottom:1px solid #f3f4f6; text-align:right;">{{ $money($item->quantity) }} {{ $item->unit }}</td>
                        <td style="padding:6px 4px; border-bottom:1px solid #f3f4f6; text-align:right;">{{ $money($item->delivered_quantity) }}</td>
                        <td style="padding:6px 4px; border-bottom:1px solid #f3f4f6; text-align:right;">{{ $money($item->remainingQty()) }}</td>
                        <td style="padding:6px 4px; border-bottom:1px solid #f3f4f6; text-align:right;">{{ $money($item->stock_available_qty) }}</td>
                        <td style="padding:6px 4px; border-bottom:1px solid #f3f4f6;">{{ $item->stock_status ?: '-' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" style="padding:8px 4px; color:#6b7280;">Belum ada item.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>
        <div style="font-weight:700; margin-bottom:6px;">Riwayat Surat Jalan</div>
        <table style="width:100%; border-collapse:collapse;">
            <thead>
                <tr style="text-align:left; color:#6b7280; font-size:11px;">
                    <th style="padding:6px 4px; border-bottom:1px solid #e5e7eb;">No. SJ</th>
                    <th style="padding:6px 4px; border-bottom:1px solid #e5e7eb;">Tanggal</th>
                    <th style="padding:6px 4px; border-bottom:1px solid #e5e7eb;">Status</th>
                    <th style="padding:6px 4px; border-bottom:1px solid #e5e7eb; text-align:right;">Total Qty</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($sisOrder as $sj)
                    <tr>
                        <td style="padding:6px 4px; border-bottom:1px solid #f3f4f6;">{{ $sj->number }}</td>
                        <td style="padding:6px 4px; border-bottom:1px solid #f3f4f6;">{{ $sj->delivery_date?->format('d/m/Y') }}</td>
                        <td style="padding:6px 4px; border-bottom:1px solid #f3f4f6;">{{ $sj->status }}</td>
                        <td style="padding:6px 4px; border-bottom:1px solid #f3f4f6; text-align:right;">{{ $money($sj->items->sum('quantity')) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" style="padding:8px 4px; color:#6b7280;">Belum ada Surat Jalan untuk PO ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
