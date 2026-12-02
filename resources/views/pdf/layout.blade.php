@php($company = [
    'name' => 'PT HONICEL INDONESIA',
    'address' => 'Kawasan Industri Honicel, Jl. Raya Pabrik No. 1, Indonesia',
    'phone' => '(021) 000-0000',
    'email' => 'sales@honicel.co.id',
])
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>@yield('title')</title>
    <style>
        @page { margin: 28px 32px; }
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 10px; color: #111827; }
        .header { border-bottom: 2px solid #047857; padding-bottom: 8px; margin-bottom: 12px; }
        .header table { width: 100%; }
        .company { font-size: 16px; font-weight: bold; color: #047857; letter-spacing: .5px; }
        .muted { color: #6b7280; }
        .doc-title { font-size: 14px; font-weight: bold; text-align: right; }
        table.data { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.data th { background: #ecfdf5; color: #065f46; font-size: 9px; text-transform: uppercase; padding: 5px 6px; border: 1px solid #d1d5db; text-align: left; }
        table.data td { padding: 5px 6px; border: 1px solid #d1d5db; vertical-align: top; }
        .right { text-align: right; }
        .section-title { font-weight: bold; font-size: 10px; margin: 12px 0 4px; color: #065f46; text-transform: uppercase; }
        .grid { width: 100%; }
        .grid td { vertical-align: top; padding: 2px 0; }
        .total-row { font-weight: bold; background: #f0fdf4; }
        .signature { margin-top: 28px; width: 100%; }
        .signature td { width: 33%; text-align: center; padding-top: 34px; }
        .line { border-top: 1px solid #374151; width: 80%; margin: 0 auto; padding-top: 3px; }
        .badge { display: inline-block; padding: 2px 6px; border-radius: 3px; background: #ecfdf5; color: #047857; font-weight: bold; }
        .footer { position: fixed; bottom: 0; left: 0; right: 0; font-size: 8px; color: #9ca3af; text-align: center; border-top: 1px solid #e5e7eb; padding-top: 4px; }
    </style>
</head>
<body>
    <div class="header">
        <table>
            <tr>
                <td>
                    <div class="company">{{ $company['name'] }}</div>
                    <div class="muted">{{ $company['address'] }}</div>
                    <div class="muted">Telp. {{ $company['phone'] }} • {{ $company['email'] }}</div>
                </td>
                <td style="text-align: right;">
                    <div class="doc-title">@yield('doc-title')</div>
                    <div>@yield('doc-number')</div>
                    <div class="muted">Tanggal: @yield('doc-date')</div>
                </td>
            </tr>
        </table>
    </div>

    @yield('content')

    <div class="footer">Dokumen dicetak dari Honicel ERP pada {{ now()->format('d/m/Y H:i') }} WIB</div>
</body>
</html>
