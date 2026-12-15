@extends('pdf.layout')

@section('title', $title)
@section('doc-title', $title)
@section('doc-number', $period)
@section('doc-date', now()->format('d/m/Y'))

@section('content')
    <div class="muted" style="margin-bottom: 6px;">{{ $filters }}</div>

    @if (empty($rows))
        <p class="muted">Belum ada laporan produksi yang diposting pada periode dan filter ini.</p>
    @else
        <table class="data">
            <thead>
                <tr>
                    @foreach ($headings as $heading)
                        <th>{{ $heading }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        @foreach ($row as $cell)
                            <td>{{ $cell }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="notes">
        <table>
            <tr>
                <td class="notes-title">Catatan</td>
                <td>
                    Hanya laporan produksi berstatus Diposting yang dihitung.
                    Angka OEE: Availability = waktu jalan ÷ 480 menit, Performance = hasil aktual ÷
                    (kecepatan standar × waktu jalan), Quality = FG ÷ (FG + reject).
                </td>
            </tr>
        </table>
    </div>
@endsection
