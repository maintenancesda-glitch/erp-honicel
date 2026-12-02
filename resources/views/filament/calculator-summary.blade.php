<div class="grid grid-cols-2 gap-2 rounded-lg border border-emerald-300 bg-emerald-50 p-3 text-xs sm:grid-cols-4 dark:border-emerald-700 dark:bg-emerald-950">
    <div>
        <div class="font-semibold text-emerald-700 dark:text-emerald-300">Berat Core</div>
        <div class="font-mono text-sm font-bold text-gray-900 dark:text-white">{{ number_format($core, 4, ',', '.') }} kg</div>
    </div>
    <div>
        <div class="font-semibold text-emerald-700 dark:text-emerald-300">Berat Skin</div>
        <div class="font-mono text-sm font-bold text-gray-900 dark:text-white">{{ number_format($skin, 4, ',', '.') }} kg</div>
    </div>
    <div>
        <div class="font-semibold text-emerald-700 dark:text-emerald-300">Berat Lem</div>
        <div class="font-mono text-sm font-bold text-gray-900 dark:text-white">{{ number_format($glue, 4, ',', '.') }} kg</div>
    </div>
    <div>
        <div class="font-semibold text-emerald-700 dark:text-emerald-300">Total Berat / Unit</div>
        <div class="font-mono text-sm font-bold text-gray-900 dark:text-white">{{ number_format($total, 4, ',', '.') }} kg</div>
    </div>
    <div>
        <div class="font-semibold text-sky-700 dark:text-sky-300">HPP / Unit</div>
        <div class="font-mono text-sm font-bold text-gray-900 dark:text-white">Rp {{ number_format($hpp, 2, ',', '.') }}</div>
    </div>
    <div>
        <div class="font-semibold text-sky-700 dark:text-sky-300">Man-Hours</div>
        <div class="font-mono text-sm font-bold text-gray-900 dark:text-white">{{ number_format($manHours, 2, ',', '.') }}</div>
    </div>
    <div>
        <div class="font-semibold text-sky-700 dark:text-sky-300">Lead Time</div>
        <div class="font-mono text-sm font-bold text-gray-900 dark:text-white">{{ number_format($lead, 2, ',', '.') }} jam</div>
    </div>
</div>
