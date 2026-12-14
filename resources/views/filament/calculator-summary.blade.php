<div style="display:flex;flex-wrap:wrap;gap:12px;border:1px solid #6ee7b7;background:#ecfdf5;border-radius:10px;padding:12px 14px;">
    @foreach ([
        ['Berat Core', number_format($core, 4, ',', '.').' kg', '#047857'],
        ['Berat Skin', number_format($skin, 4, ',', '.').' kg', '#047857'],
        ['Berat Lem', number_format($glue, 4, ',', '.').' kg', '#047857'],
        ['Total Berat / Unit', number_format($total, 4, ',', '.').' kg', '#047857'],
        ['HPP / Unit', 'Rp '.number_format($hpp, 2, ',', '.'), '#0369a1'],
        ['Man-Hours', number_format($manHours, 2, ',', '.'), '#0369a1'],
        ['Lead Time', number_format($lead, 2, ',', '.').' jam', '#0369a1'],
    ] as [$label, $value, $color])
        <div style="flex:1 1 120px;min-width:120px;">
            <div style="font-size:12px;font-weight:600;color:{{ $color }};white-space:nowrap;">{{ $label }}</div>
            <div style="font-size:17px;font-weight:700;color:#111827;line-height:1.3;">{{ $value }}</div>
        </div>
    @endforeach
</div>
