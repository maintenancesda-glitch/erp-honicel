@php
    $cards = $this->cards;
@endphp

<x-filament-widgets::widget>
    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
        @foreach ($cards as $card)
            <div class="rounded-xl border p-6 text-center {{ $card['warning']
                ? 'border-red-300 bg-red-50/60 dark:border-red-800 dark:bg-red-950/30'
                : 'border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-900' }}">
                <div class="text-sm font-semibold text-gray-700 dark:text-gray-200">{{ $card['label'] }}</div>
                <div class="mt-3 font-mono text-3xl font-extrabold text-gray-900 dark:text-white">{{ $card['value'] }}</div>
                <div class="mt-3 text-xs font-bold uppercase tracking-wide {{ $card['warning']
                    ? 'text-red-600 dark:text-red-400'
                    : 'text-emerald-600 dark:text-emerald-400' }}">
                    {{ $card['warning'] ? 'WARNING!' : 'AMAN' }}
                </div>
            </div>
        @endforeach
    </div>
</x-filament-widgets::widget>
