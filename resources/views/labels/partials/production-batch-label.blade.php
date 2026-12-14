@php
    $num = fn ($value, int $decimals = 2) => number_format((float) $value, $decimals, ',', '.');
    $logoPath = public_path('images/logo-honicel-transparent.png');
    $logo = is_file($logoPath)
        ? 'data:image/png;base64,'.base64_encode(file_get_contents($logoPath))
        : null;
@endphp

{{-- Isi label 100 × 150 mm. Semua ukuran memakai mm/pt dan tabel, supaya
     hasil cetak browser dan DomPDF sama. --}}
<div style="width:100mm;padding:4mm 5mm;box-sizing:border-box;">

    <table style="width:100%;border-collapse:collapse;">
        <tr>
            @if ($logo)
                <td style="width:12mm;vertical-align:middle;padding:0;">
                    <img src="{{ $logo }}" alt="Honicel" style="width:11mm;height:11mm;">
                </td>
            @endif
            <td style="vertical-align:middle;padding:0;">
                <div style="font-size:8.5pt;font-weight:bold;color:#0b86c2;letter-spacing:.3pt;">PT HONICEL INDONESIA</div>
                <div style="font-size:5.8pt;color:#6b7280;line-height:1.3;">Jl. Raya Panjunan No. 4, Sukodono, Sidoarjo</div>
            </td>
            <td style="vertical-align:middle;text-align:right;padding:0;">
                <div style="font-size:6pt;font-weight:bold;color:#374151;letter-spacing:.6pt;line-height:1.3;">LABEL HASIL<br>PRODUKSI</div>
            </td>
        </tr>
    </table>

    <div style="border-top:0.6mm solid #0b86c2;margin:2mm 0 2.5mm;height:0;font-size:0;line-height:0;">&nbsp;</div>

    <div style="font-size:6pt;letter-spacing:.8pt;color:#6b7280;">NOMOR BATCH</div>
    <div style="font-family:'DejaVu Sans Mono',monospace;font-size:12.5pt;font-weight:bold;letter-spacing:.3pt;color:#111827;line-height:1.15;margin-top:0.5mm;">
        {{ $log->batch_number ?? '—' }}
    </div>
    <div style="font-size:6.5pt;color:#4b5563;margin-top:0.5mm;">
        {{ $log->log_date?->format('d/m/Y') ?? '—' }} • {{ $log->machine_name ?: '—' }}
    </div>

    <table style="width:100%;border-collapse:collapse;margin:2.5mm 0 1.5mm;">
        <tr>
            <td style="text-align:center;padding:0;">
                <img src="{{ $qr }}" alt="QR {{ $log->batch_number ?? 'batch' }}" style="width:60mm;height:60mm;">
            </td>
        </tr>
    </table>

    <div style="font-size:8.5pt;font-weight:bold;text-align:center;line-height:1.25;color:#111827;">
        {{ $product }}
    </div>
    <div style="font-family:'DejaVu Sans Mono',monospace;font-size:6.8pt;color:#4b5563;text-align:center;margin-top:0.6mm;">
        {{ $sku }}
    </div>

    <table style="width:100%;border-collapse:collapse;font-size:6.8pt;color:#111827;margin-top:2.5mm;">
        <tr>
            <td style="width:50%;padding:1mm 0;border-top:0.2mm solid #e5e7eb;"><span style="color:#6b7280;">SPK</span><br><strong>{{ $log->workOrder?->number ?? '—' }}</strong></td>
            <td style="width:50%;padding:1mm 0;border-top:0.2mm solid #e5e7eb;"><span style="color:#6b7280;">Customer</span><br><strong>{{ $customer ?: '—' }}</strong></td>
        </tr>
        <tr>
            <td style="padding:1mm 0;border-top:0.2mm solid #e5e7eb;"><span style="color:#6b7280;">Shift</span><br><strong>{{ $shift ?: '—' }}</strong></td>
            <td style="padding:1mm 0;border-top:0.2mm solid #e5e7eb;"><span style="color:#6b7280;">Leader</span><br><strong>{{ $log->leader_name ?: '—' }}</strong></td>
        </tr>
        <tr>
            <td style="padding:1mm 0;border-top:0.2mm solid #e5e7eb;"><span style="color:#6b7280;">Hasil</span><br><strong>{{ $num($log->good_qty) }} {{ $unit }}</strong></td>
            <td style="padding:1mm 0;border-top:0.2mm solid #e5e7eb;"><span style="color:#6b7280;">Berat FG</span><br><strong>{{ $num($log->good_weight_kg) }} kg</strong></td>
        </tr>
    </table>

    <div style="font-size:5.8pt;color:#9ca3af;text-align:center;margin-top:3mm;">
        Pindai QR untuk membuka data batch • dicetak {{ now()->format('d/m/Y') }}
    </div>
</div>
