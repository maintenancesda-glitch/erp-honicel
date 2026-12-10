@php
    $company = [
        'name' => 'PT HONICEL INDONESIA',
        'address' => 'Jl. Raya Panjunan No. 4, Babatan, Sukodono, Sidoarjo 61258',
        'phone' => '0852-5939-8309',
        'email' => 'info@honicelindonesia.co.id',
    ];
    $logoPath = public_path('images/logo-honicel-transparent.png');
    $logo = is_file($logoPath)
        ? 'data:image/png;base64,'.base64_encode(file_get_contents($logoPath))
        : null;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>@yield('title')</title>
    <style>
        @page { margin: 28px 32px; }
        * { box-sizing: border-box; }
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 10px; color: #111827; }
        .header { border-bottom: 2px solid #0b86c2; padding-bottom: 8px; margin-bottom: 12px; }
        .header table { width: 100%; }
        .header table.brand { width: auto; }
        .header table.brand td { vertical-align: middle; }
        .logo { width: 46px; height: 46px; margin-right: 10px; }
        .company { font-size: 16px; font-weight: bold; color: #0b86c2; letter-spacing: .5px; }
        .muted { color: #6b7280; }
        .doc-title { font-size: 14px; font-weight: bold; text-align: right; }
        table.data { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.data th { background: #e6f1f9; color: #075e87; font-size: 9px; text-transform: uppercase; padding: 5px 6px; border: 1px solid #d1d5db; text-align: left; }
        table.data td { padding: 5px 6px; border: 1px solid #d1d5db; vertical-align: top; }
        .right { text-align: right; }
        .section-title { font-weight: bold; font-size: 10px; margin: 12px 0 4px; color: #075e87; text-transform: uppercase; }
        .grid { width: 100%; }
        .grid td { vertical-align: top; padding: 2px 0; }
        .total-row { font-weight: bold; background: #eff7fc; }
        .signature { margin-top: 20px; width: 100%; }
        .signature td { width: 33%; text-align: center; padding-top: 34px; vertical-align: bottom; }
        .signature.signature-doc td { padding-top: 0; vertical-align: top; }
        .signature.signature-doc tr.sign-line-row td { padding-top: 62px; }
        .signature-label { font-weight: bold; }
        .line { border-top: 1px solid #374151; width: 80%; margin: 0 auto; padding-top: 3px; }
        .notes { width: 100%; margin-top: 14px; font-size: 8.5px; }
        .notes td { vertical-align: top; }
        .notes .notes-title { font-weight: bold; width: 70px; }
        .notes ol { margin: 0 0 0 12px; padding: 0; }
        .notes li { margin-bottom: 5px; text-transform: uppercase; text-align: justify; }
        .sign-line { white-space: nowrap; }
        .sign-line .rule { display: inline-block; width: 160px; border-bottom: 1px solid #111827; height: 10px; }
        .copy-note { width: 100%; margin-top: 14px; font-size: 8.5px; font-weight: bold; }
        .copy-note td { width: 25%; }
        .badge { display: inline-block; padding: 2px 6px; border-radius: 3px; background: #e6f1f9; color: #0b86c2; font-weight: bold; }
        .footer { position: fixed; bottom: 0; left: 0; right: 0; font-size: 8px; color: #9ca3af; text-align: center; border-top: 1px solid #e5e7eb; padding-top: 4px; }
    </style>
</head>
<body>
    <div class="header">
        <table>
            <tr>
                <td>
                    <table class="brand">
                        <tr>
                            @if ($logo)
                                <td><img src="{{ $logo }}" class="logo" alt="Logo Honicel"></td>
                            @endif
                            <td>
                                <div class="company">{{ $company['name'] }}</div>
                                <div class="muted">{{ $company['address'] }}</div>
                                <div class="muted">Telp. {{ $company['phone'] }} • {{ $company['email'] }}</div>
                            </td>
                        </tr>
                    </table>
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
