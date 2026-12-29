@extends('pdf.layout')

@php
    $num = fn ($value, int $decimals = 2) => number_format((float) $value, $decimals, ',', '.');
    $shiftLabel = match ($form->shift) {
        'SHIFT_1' => '1 (Satu)',
        'SHIFT_2' => '2 (Dua)',
        'SHIFT_3' => '3 (Tiga)',
        default => (string) $form->shift,
    };

    // Baris terisi + baris kosong, supaya mirip form kertas: minimal 8 baris.
    $weights = $form->ballWeights();
    $minRows = 8;
    $padRows = max(0, $minRows - count($weights));
@endphp

@section('title', 'Form Press BS '.$form->log_date?->format('d-m-Y'))
@section('doc-title', 'FORM PRESS BS')
@section('doc-number', $form->machine_name.' • Shift '.$shiftLabel)
@section('doc-date', $form->log_date?->format('d/m/Y') ?? '-')

<table class="grid" style="margin-top: 4px;">
    <tr>
        <td style="width: 110px;">TGL</td>
        <td style="width: 12px;">:</td>
        <td>{{ \Illuminate\Support\Carbon::parse($form->log_date)->translatedFormat('d F Y') }}</td>
    </tr>
    <tr>
        <td>NO. MESIN</td>
        <td>:</td>
        <td>{{ $form->machine_name }}</td>
    </tr>
    <tr>
        <td>NAMA</td>
        <td>:</td>
        <td>{{ $form->operator_name }}</td>
    </tr>
    <tr>
        <td>SHIFT</td>
        <td>:</td>
        <td>{{ $shiftLabel }}</td>
    </tr>
    @if (filled($form->notes))
        <tr>
            <td>CATATAN</td>
            <td>:</td>
            <td>{{ $form->notes }}</td>
        </tr>
    @endif
</table>

<table class="data" style="margin-top: 10px;">
    <thead>
        <tr>
            <th style="width: 44px; text-align: center;">NO</th>
            <th style="width: 130px; text-align: center;">BERAT (KG)</th>
            <th>KETERANGAN</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($weights as $index => $row)
            <tr>
                <td style="text-align: center;">{{ $index + 1 }}</td>
                <td style="text-align: right;">{{ $num($row['kg']) }}</td>
                <td>{{ $row['note'] }}</td>
            </tr>
        @endforeach
        @for ($i = 0; $i < $padRows; $i++)
            <tr>
                <td style="text-align: center;">{{ count($weights) + $i + 1 }}</td>
                <td>&nbsp;</td>
                <td>&nbsp;</td>
            </tr>
        @endfor
        <tr class="total-row">
            <td style="text-align: center; vertical-align: middle;">TOTAL BAL</td>
            <td style="text-align: right; vertical-align: middle;">{{ $form->totalBallsWords() }}</td>
            <td>&nbsp;</td>
        </tr>
        <tr class="total-row">
            <td style="text-align: center; vertical-align: middle;">TOTAL KG</td>
            <td style="text-align: right; vertical-align: middle;">{{ $num($form->totalKg()) }}</td>
            <td>&nbsp;</td>
        </tr>
    </tbody>
</table>

<table class="signature">
    <tr>
        <td>
            <div class="signature-label">Dibuat Oleh,</div>
            <div class="sign-line" style="margin-top: 34px;">
                <span class="rule"></span>
            </div>
            <div>( Operator Mesin BS )</div>
        </td>
        <td></td>
        <td>
            <div class="signature-label">Diketahui / Disetujui Oleh,</div>
            <div class="sign-line" style="margin-top: 34px;">
                <span class="rule"></span>
            </div>
            <div>( Leader / Supervisor Produksi )</div>
        </td>
    </tr>
</table>

@if (filled($form->notes))
    <table class="notes">
        <tr>
            <td class="notes-title">Catatan</td>
            <td>{{ $form->notes }}</td>
        </tr>
    </table>
@endif
