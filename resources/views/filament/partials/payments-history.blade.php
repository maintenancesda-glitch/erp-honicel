@php
    $fmt = fn ($v) => 'Rp ' . number_format((float) $v, 2, ',', '.');
@endphp

<div class="space-y-4">
    <div class="grid grid-cols-2 gap-3">
        <div class="rounded-lg bg-gray-50 p-3 dark:bg-white/5">
            <div class="text-xs uppercase text-gray-500">Total Dibayar</div>
            <div class="font-mono text-lg font-bold text-success-600">{{ $fmt($paid) }}</div>
        </div>
        <div class="rounded-lg bg-gray-50 p-3 dark:bg-white/5">
            <div class="text-xs uppercase text-gray-500">Sisa Tagihan</div>
            <div class="font-mono text-lg font-bold text-danger-600">{{ $fmt($remaining) }}</div>
        </div>
    </div>

    @if ($payments->isEmpty())
        <p class="text-sm text-gray-500">Belum ada pembayaran tercatat untuk tagihan ini.</p>
    @else
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b text-left text-xs uppercase text-gray-500">
                        <th class="py-2 pr-3">No. Bayar</th>
                        <th class="py-2 pr-3">Tanggal</th>
                        <th class="py-2 pr-3 text-right">Jumlah</th>
                        <th class="py-2 pr-3">Metode</th>
                        <th class="py-2 pr-3">No. Bukti</th>
                        <th class="py-2">Petugas</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($payments as $payment)
                        <tr class="border-b border-gray-100 dark:border-white/10">
                            <td class="py-2 pr-3 font-mono text-xs">{{ $payment->payment_number }}</td>
                            <td class="py-2 pr-3">{{ $payment->payment_date?->format('d/m/Y') }}</td>
                            <td class="py-2 pr-3 text-right font-mono">{{ $fmt($payment->amount) }}</td>
                            <td class="py-2 pr-3">{{ \App\Models\Payment::METHODS[$payment->method] ?? $payment->method }}</td>
                            <td class="py-2 pr-3">{{ $payment->reference_number ?: '—' }}</td>
                            <td class="py-2">{{ $payment->creator?->name ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
