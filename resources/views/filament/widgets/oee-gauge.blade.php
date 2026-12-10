@php
    $metrics = $this->metrics;
@endphp

<x-filament-widgets::widget>
    <x-filament::section>
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h3 class="text-base font-bold text-gray-900 dark:text-white">OEE Produksi</h3>
                <p class="text-xs text-gray-500 dark:text-gray-400">
                    {{ $this->periodLabel }} • {{ $metrics['logs'] }} laporan diposting dari {{ $metrics['machines'] }} mesin
                </p>
            </div>
            <div class="flex flex-wrap items-end gap-3">
                <label class="block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">Periode</span>
                    <input type="month" wire:model.live="month"
                           class="mt-1 block rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white" />
                </label>
                <label class="block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">Mesin / Lini</span>
                    <select wire:model.live="machine"
                            class="mt-1 block rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white">
                        <option value="ALL">Semua mesin</option>
                        @foreach ($this->machineOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
        </div>

        <div class="mt-6">
            @include('filament.partials.oee-gauges', ['metrics' => $metrics, 'summary' => $this->summary])
        </div>

        @if ($metrics['logs'] > 0)
            <p class="mt-4 text-[11px] text-gray-500 dark:text-gray-400">
                Availability = waktu jalan ÷ 480 menit • Performance = hasil aktual ÷ (kecepatan standar × waktu jalan) •
                Quality = FG ÷ (FG + reject). OEE gabungan dihitung dari total menit dan total hasil, bukan rata-rata persen.
            </p>
        @endif
    </x-filament::section>
</x-filament-widgets::widget>
