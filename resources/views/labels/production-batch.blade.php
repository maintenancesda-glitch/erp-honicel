<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Label {{ $log->batch_number ?? 'batch' }}</title>
    <style>
        @page { size: 100mm 150mm; margin: 0; }
        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body {
            font-family: DejaVu Sans, Arial, sans-serif;
            color: #111827;
            background: #e5e7eb;
        }
        .toolbar {
            position: fixed;
            top: 0; left: 0; right: 0;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
            padding: 10px 16px;
            background: #111827;
            color: #f9fafb;
            font-size: 13px;
            z-index: 10;
        }
        .toolbar .spacer { flex: 1; }
        .toolbar a, .toolbar button {
            display: inline-block;
            padding: 7px 14px;
            border-radius: 6px;
            border: 1px solid transparent;
            font: inherit;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
        }
        .toolbar .primary { background: #0b86c2; color: #fff; }
        .toolbar .secondary { background: #374151; color: #f9fafb; }
        .sheet {
            width: 100mm;
            height: 150mm;
            margin: 76px auto 40px;
            background: #fff;
            box-shadow: 0 6px 24px rgba(0, 0, 0, .25);
            overflow: hidden;
        }
        @media print {
            html, body { background: #fff; }
            .toolbar { display: none !important; }
            .sheet {
                margin: 0;
                box-shadow: none;
                page-break-after: avoid;
                break-after: avoid;
            }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <strong>Label batch {{ $log->batch_number ?? '—' }}</strong>
        <span class="spacer"></span>
        <button type="button" class="primary" onclick="window.print()">Cetak / Simpan PDF</button>
        <a class="secondary" href="{{ route('production-logs.label.pdf', $log) }}">Unduh PDF</a>
        <a class="secondary" href="{{ route('production-logs.pdf', $log) }}">Laporan A4</a>
    </div>

    <div class="sheet">
        @include('labels.partials.production-batch-label')
    </div>
</body>
</html>
