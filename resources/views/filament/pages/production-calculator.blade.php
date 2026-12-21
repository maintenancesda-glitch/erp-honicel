@php
    $pallet = $this->palletResult;
    $siku = $this->sikuResult;
    $opt = $this->optimizerResult;

    $num = fn ($value, int $decimals = 0) => number_format((float) $value, $decimals, ',', '.');
    $dec = fn ($value, int $decimals = 1) => number_format((float) $value, $decimals, ',', '.');
    $inputClass = 'mt-1 block w-full rounded-lg border-gray-300 text-sm font-mono dark:bg-gray-900 dark:text-white';
    $labelClass = 'block text-xs font-medium text-gray-600 dark:text-gray-300';
@endphp

<x-filament-panels::page>
    <div class="mx-auto w-full min-w-0 max-w-[1600px] space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
            <p class="max-w-3xl text-xs text-gray-500 dark:text-gray-400">
                Simpan hasil packing palet, mesin siku &amp; slitting, serta optimizer lebar roll
                beserta parameter yang sedang aktif (angkanya sama dengan kalkulator HPP saat SPK dibuat).
            </p>
            <div class="flex gap-2">
                <x-filament::button wire:click="exportExcel" size="sm" color="gray" icon="heroicon-o-arrow-down-tray">
                    Excel
                </x-filament::button>
                <x-filament::button wire:click="exportPdf" size="sm" color="gray" icon="heroicon-o-document-arrow-down">
                    PDF
                </x-filament::button>
            </div>
        </div>

        {{-- 1. PACKING PALET --}}
        <x-filament::section heading="Kalkulator Packing Palet Standar (1200 × 1000 × 1000 mm)"
                             description="Hitung isi per palet, jumlah palet, dan sisa unit. Produk yang lebih besar dari lantai palet memakai batas tinggi 1000 mm; Honeycomb ECK dibatasi 800 mm.">
            <div class="grid gap-4 lg:grid-cols-12">
                <div class="grid gap-3 sm:grid-cols-2 lg:col-span-4">
                    <label class="{{ $labelClass }} sm:col-span-2">
                        Jenis Produk
                        <select wire:model.live="palletType" class="{{ $inputClass }} font-sans">
                            @foreach ($this->palletTypeOptions as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="{{ $labelClass }}">
                        Jumlah Order ({{ $pallet['unit_label'] === 'Set' ? 'Set' : ($pallet['unit_label'] === 'layer' ? 'Layer' : 'Pcs') }})
                        <input type="number" min="0" step="1" wire:model.live.debounce.500ms="palletQty" class="{{ $inputClass }}" />
                    </label>
                    <label class="{{ $labelClass }}">
                        Panjang (mm)
                        <input type="number" min="1" wire:model.live.debounce.500ms="palletLength" class="{{ $inputClass }}" />
                    </label>
                    <label class="{{ $labelClass }}">
                        Lebar (mm)
                        <input type="number" min="1" wire:model.live.debounce.500ms="palletWidth" class="{{ $inputClass }}" />
                    </label>
                    <label class="{{ $labelClass }}">
                        Tebal (mm)
                        <input type="number" min="0.5" step="0.5" wire:model.live.debounce.500ms="palletThickness" class="{{ $inputClass }}" />
                    </label>
                    @if ($this->palletType === 'EDGE_PROTECTOR')
                        <label class="{{ $labelClass }}">
                            Sisi A (mm)
                            <input type="number" min="1" wire:model.live.debounce.500ms="palletSideA" class="{{ $inputClass }}" />
                        </label>
                        <label class="{{ $labelClass }}">
                            Sisi B (mm)
                            <input type="number" min="1" wire:model.live.debounce.500ms="palletSideB" class="{{ $inputClass }}" />
                        </label>
                    @endif
                </div>

                <div class="lg:col-span-8">
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        <div class="rounded-xl border border-violet-200 bg-violet-50/60 p-3 dark:border-violet-800 dark:bg-violet-950/30">
                            <div class="text-[11px] font-bold uppercase tracking-wide text-violet-700 dark:text-violet-300">Status Palet &amp; Sisa</div>
                            <div class="mt-0.5 font-mono text-sm font-extrabold text-violet-700 dark:text-violet-300">{{ $pallet['status'] }}</div>
                            <div class="mt-0.5 text-[11px] text-gray-500 dark:text-gray-400">Total siapkan {{ $num($pallet['total_pallets']) }} palet</div>
                        </div>
                        <div class="rounded-xl border border-emerald-200 bg-emerald-50/60 p-3 dark:border-emerald-800 dark:bg-emerald-950/30">
                            <div class="text-[11px] font-bold uppercase tracking-wide text-emerald-700 dark:text-emerald-300">Isi Maksimal / Palet</div>
                            <div class="mt-0.5 font-mono text-base font-extrabold text-emerald-700 dark:text-emerald-300">{{ $num($pallet['max_per_pallet']) }} {{ $pallet['unit_label'] }}</div>
                            <div class="mt-0.5 text-[11px] text-gray-500 dark:text-gray-400">{{ $num($pallet['columns_per_layer']) }} kolom × {{ $num($pallet['max_layers']) }} tumpuk</div>
                        </div>
                        <div class="rounded-xl border border-sky-200 bg-sky-50/60 p-3 dark:border-sky-800 dark:bg-sky-950/30">
                            <div class="text-[11px] font-bold uppercase tracking-wide text-sky-700 dark:text-sky-300">Tinggi Tumpukan Aktual</div>
                            <div class="mt-0.5 font-mono text-base font-extrabold text-sky-700 dark:text-sky-300">{{ $dec($pallet['height_actual_mm']) }} / {{ $num($pallet['max_height_mm']) }} mm</div>
                            <div class="mt-0.5 text-[11px] text-gray-500 dark:text-gray-400">Dari lantai palet</div>
                        </div>
                        <div class="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900">
                            <div class="text-[11px] font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">Standar Palet</div>
                            <div class="mt-0.5 font-mono text-xs font-bold text-gray-800 dark:text-gray-200">{{ $pallet['pallet_size'] }}</div>
                            <div class="mt-0.5 text-[11px] text-gray-500 dark:text-gray-400">
                                {{ $pallet['is_oversize'] ? 'Mode oversize (batas tinggi)' : 'Muat di 1200 × 1000 mm' }}
                            </div>
                        </div>
                    </div>

                    <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                        Palet penuh: <strong>{{ $num($pallet['full_pallets']) }}</strong> • Sisa:
                        <strong>{{ $num($pallet['remaining_units']) }} {{ $pallet['unit_label'] }}</strong> •
                        Jenis: <strong>{{ $pallet['type_label'] }}</strong> • Qty: <strong>{{ $num($pallet['qty']) }}</strong>
                    </p>
                </div>
            </div>
        </x-filament::section>

        {{-- 2. SIKU & SLITTING --}}
        <x-filament::section heading="Kalkulator Mesin Siku (Angleboard) &amp; Slitting"
                             description="Ukuran sisi bebas, jumlah lapisan kertas bebas. Lebar slit chip & linear mengikuti tabel acuan lapangan; tebal jadi = jumlah lapisan × (tebal chip + lem 0,06 mm) + 2 lapis kertas linear.">
            <div class="grid gap-4 lg:grid-cols-12">
                <div class="grid gap-3 sm:grid-cols-3 lg:col-span-5">
                    <label class="{{ $labelClass }}">
                        Sisi A (mm)
                        <input type="number" min="1" wire:model.live.debounce.500ms="sikuSideA" class="{{ $inputClass }}" />
                    </label>
                    <label class="{{ $labelClass }}">
                        Sisi B (mm)
                        <input type="number" min="1" wire:model.live.debounce.500ms="sikuSideB" class="{{ $inputClass }}" />
                    </label>
                    <label class="{{ $labelClass }}">
                        Panjang Siku (mm)
                        <input type="number" min="1" wire:model.live.debounce.500ms="sikuLength" class="{{ $inputClass }}" />
                    </label>
                    <label class="{{ $labelClass }}">
                        Kertas Chip (inti)
                        <select wire:model.live="sikuChipPaper" class="{{ $inputClass }} font-sans">
                            @foreach ($this->paperOptions as $name => $paperLabel)
                                <option value="{{ $name }}">{{ $paperLabel }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="{{ $labelClass }}">
                        Kertas Linear (luar)
                        <select wire:model.live="sikuLinearPaper" class="{{ $inputClass }} font-sans">
                            @foreach ($this->paperOptions as $name => $paperLabel)
                                <option value="{{ $name }}">{{ $paperLabel }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="{{ $labelClass }}">
                        Lebar Roll Jumbo (mm)
                        <select wire:model.live="sikuJumbo" class="{{ $inputClass }}">
                            @foreach ([1000, 1250, 1300, 1600, 1800, 2000] as $jumbo)
                                <option value="{{ $jumbo }}">{{ $jumbo }} mm</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="{{ $labelClass }}">
                        Jumlah Lapisan Chip
                        <input type="number" min="1" step="1" wire:model.live.debounce.500ms="sikuPlies" class="{{ $inputClass }}" />
                    </label>
                    <label class="{{ $labelClass }}">
                        Target Order (Pcs)
                        <input type="number" min="1" step="1" wire:model.live.debounce.500ms="sikuQty" class="{{ $inputClass }}" />
                    </label>
                    <label class="{{ $labelClass }}">
                        Line Siku Aktif
                        <input type="number" min="1" max="8" step="1" wire:model.live.debounce.500ms="sikuLines" class="{{ $inputClass }}" />
                    </label>
                    <label class="{{ $labelClass }}">
                        Efisiensi (%)
                        <input type="number" min="10" max="100" wire:model.live.debounce.500ms="sikuEff" class="{{ $inputClass }}" />
                    </label>
                    <label class="{{ $labelClass }}">
                        Jam Kerja / Hari
                        <input type="number" min="1" max="24" wire:model.live.debounce.500ms="sikuHours" class="{{ $inputClass }}" />
                    </label>
                </div>

                <div class="space-y-3 lg:col-span-7">
                    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        <div class="rounded-xl border border-emerald-200 bg-emerald-50/60 p-3 dark:border-emerald-800 dark:bg-emerald-950/30">
                            <div class="text-[11px] font-bold uppercase tracking-wide text-emerald-700 dark:text-emerald-300">Lebar Slit Chip</div>
                            <div class="mt-0.5 font-mono text-lg font-extrabold text-emerald-700 dark:text-emerald-300">{{ $dec($siku['chip_mm']) }} mm</div>
                            <div class="mt-0.5 text-[11px] text-gray-500 dark:text-gray-400">{{ $siku['plies'] }} lapis kertas chip</div>
                        </div>
                        <div class="rounded-xl border border-sky-200 bg-sky-50/60 p-3 dark:border-sky-800 dark:bg-sky-950/30">
                            <div class="text-[11px] font-bold uppercase tracking-wide text-sky-700 dark:text-sky-300">Lebar Slit Linear</div>
                            <div class="mt-0.5 font-mono text-lg font-extrabold text-sky-700 dark:text-sky-300">{{ $dec($siku['linear_mm']) }} mm</div>
                            <div class="mt-0.5 text-[11px] text-gray-500 dark:text-gray-400">Bungkus luar (2 sisi)</div>
                        </div>
                        <div class="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900">
                            <div class="text-[11px] font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">Estimasi Tebal Siku</div>
                            <div class="mt-0.5 font-mono text-lg font-extrabold text-gray-900 dark:text-white">± {{ $dec($siku['thickness_mm'], 2) }} mm</div>
                            <div class="mt-0.5 text-[11px] text-gray-500 dark:text-gray-400">Dari {{ $siku['plies'] }} ply + lem</div>
                        </div>
                        <div class="rounded-xl border border-amber-200 bg-amber-50/60 p-3 dark:border-amber-800 dark:bg-amber-950/30">
                            <div class="text-[11px] font-bold uppercase tracking-wide text-amber-800 dark:text-amber-300">Estimasi Lead Time</div>
                            <div class="mt-0.5 font-mono text-lg font-extrabold text-amber-700 dark:text-amber-300">{{ $dec($siku['hours']) }} jam</div>
                            <div class="mt-0.5 text-[11px] text-gray-500 dark:text-gray-400">
                                ≈ {{ $siku['days'] === null ? 'n/a' : $dec($siku['days'], 2).' hari' }} @ {{ $siku['lines'] }} line • {{ $num($siku['eff']) }}%
                            </div>
                        </div>
                    </div>

                    <div class="grid gap-3 text-xs sm:grid-cols-2">
                        <div class="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900">
                            <div class="font-bold text-gray-800 dark:text-gray-200">Kebutuhan Material (+waste 10%)</div>
                            <div class="mt-1 font-mono text-emerald-700 dark:text-emerald-300">Chip: <strong>{{ $num($siku['chip_kg']) }} kg</strong></div>
                            <div class="font-mono text-sky-700 dark:text-sky-300">Linear: <strong>{{ $num($siku['skin_kg']) }} kg</strong></div>
                            <div class="font-mono text-amber-700 dark:text-amber-300">Lem: <strong>{{ $num($siku['glue_kg']) }} kg</strong></div>
                            <div class="mt-1 font-mono text-gray-600 dark:text-gray-300">Lari total: {{ $num($siku['length_m']) }} m • speed {{ $dec($siku['speed_m_per_min']) }} m/menit</div>
                        </div>
                        <div class="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900">
                            <div class="font-bold text-gray-800 dark:text-gray-200">Simulasi Potong Roll Jumbo ({{ $num($siku['jumbo_mm']) }} mm)</div>
                            <div class="mt-1 font-mono text-gray-700 dark:text-gray-300">
                                Chip {{ $dec($siku['chip_mm']) }} mm: <strong>{{ $num($siku['chip_cuts_per_jumbo']) }} roll/jumbo</strong>
                                (trim {{ $dec($siku['chip_trim_mm']) }} mm)
                            </div>
                            <div class="font-mono text-gray-700 dark:text-gray-300">
                                Linear {{ $dec($siku['linear_mm']) }} mm: <strong>{{ $num($siku['linear_cuts_per_jumbo']) }} roll/jumbo</strong>
                                (trim {{ $dec($siku['linear_trim_mm']) }} mm)
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </x-filament::section>

        {{-- 3. OPTIMIZER LEBAR ROLL --}}
        <x-filament::section heading="Optimizer Lebar Roll Honeycomb Core — Simulasi 2D &amp; 4D"
                             description="Bandingkan seluruh lebar roll standar (1000–2000 mm): lebar hasil ekspansi, jalur papan, trim terbuang, dan efisiensi. 4D menampilkan volume blok (P × L × T × qty) dan estimasi jam proses.">
            <div class="grid gap-4 lg:grid-cols-12">
                <div class="grid gap-3 sm:grid-cols-2 lg:col-span-4">
                    <label class="{{ $labelClass }}">
                        Panjang Papan (mm)
                        <input type="number" min="1" wire:model.live.debounce.500ms="optLength" class="{{ $inputClass }}" />
                    </label>
                    <label class="{{ $labelClass }}">
                        Lebar Papan (mm)
                        <input type="number" min="1" wire:model.live.debounce.500ms="optWidth" class="{{ $inputClass }}" />
                    </label>
                    <label class="{{ $labelClass }}">
                        Tebal Core (mm)
                        <input type="number" min="0.5" step="0.5" wire:model.live.debounce.500ms="optThickness" class="{{ $inputClass }}" />
                    </label>
                    <label class="{{ $labelClass }}">
                        Qty Order (Pcs)
                        <input type="number" min="1" step="1" wire:model.live.debounce.500ms="optQty" class="{{ $inputClass }}" />
                    </label>
                    <label class="{{ $labelClass }}">
                        Kode Cell
                        <select wire:model.live="optCell" class="{{ $inputClass }} font-sans">
                            @foreach ($this->cellOptions as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="{{ $labelClass }}">
                        Kertas Core
                        <select wire:model.live="optCorePaper" class="{{ $inputClass }} font-sans">
                            @foreach ($this->paperOptions as $name => $paperLabel)
                                <option value="{{ $name }}">{{ $paperLabel }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div class="rounded-xl border border-sky-200 bg-sky-50/60 p-3 text-xs sm:col-span-2 dark:border-sky-800 dark:bg-sky-950/30">
                        <div class="font-bold uppercase tracking-wide text-sky-700 dark:text-sky-300">Dimensi ke-4 (4D)</div>
                        <div class="mt-1 font-mono text-gray-700 dark:text-gray-300">
                            Volume blok: <strong>{{ $dec($opt['volume_m3'], 2) }} m³</strong> ({{ $num($this->optQty) }} pcs)
                        </div>
                        <div class="font-mono text-gray-700 dark:text-gray-300">
                            Estimasi total jam proses mengikuti baris terpilih di tabel.
                        </div>
                    </div>
                </div>

                <div class="lg:col-span-8">
                    @if ($opt['best'] !== null)
                        <div class="mb-3 rounded-xl border border-emerald-200 bg-emerald-50/60 p-3 text-xs dark:border-emerald-800 dark:bg-emerald-950/30">
                            <div class="font-bold uppercase tracking-wide text-emerald-700 dark:text-emerald-300">Rekomendasi Lebar Roll</div>
                            <div class="mt-1 font-mono text-gray-700 dark:text-gray-300">
                                <strong>{{ $num($opt['best']['roll_mm']) }} mm</strong> →
                                {{ $num($opt['best']['lanes']) }} jalur {{ $opt['best']['orientation'] }},
                                efisiensi <strong>{{ $dec($opt['best']['eff_pct']) }}%</strong>,
                                trim {{ $dec($opt['best']['trim_mm'] ?? 0) }} mm
                                ({{ $dec($opt['best']['trim_pct'] ?? 0) }}%).
                            </div>
                        </div>
                    @else
                        <div class="mb-3 rounded-xl border border-red-200 bg-red-50/60 p-3 text-xs text-red-700 dark:border-red-800 dark:bg-red-950/30 dark:text-red-300">
                            Tidak ada lebar roll standar yang muat untuk papan {{ $num($this->optLength) }} × {{ $num($this->optWidth) }} mm.
                            Kecilkan ukuran papan atau gunakan roll yang lebih lebar.
                        </div>
                    @endif

                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[900px] text-left text-sm">
                            <thead>
                                <tr class="border-b border-gray-200 text-[11px] uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                    <th class="px-3 py-2 font-semibold whitespace-nowrap">Lebar Roll</th>
                                    <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Lebar Ekspansi</th>
                                    <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Susut</th>
                                    <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Jalur</th>
                                    <th class="px-3 py-2 font-semibold whitespace-nowrap">Posisi</th>
                                    <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Terpakai (mm)</th>
                                    <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Trim (mm)</th>
                                    <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Efisiensi</th>
                                    <th class="px-3 py-2 text-right font-semibold whitespace-nowrap">Estimasi jam</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @foreach ($opt['rows'] as $row)
                                    @php
                                        $isBest = $opt['best'] !== null && $opt['best']['roll_mm'] === $row['roll_mm'];
                                    @endphp
                                    <tr class="align-middle hover:bg-gray-50 dark:hover:bg-gray-800/50 {{ $isBest ? 'bg-emerald-50/60 dark:bg-emerald-950/30' : '' }}">
                                        <td class="px-3 py-2.5 font-mono font-semibold whitespace-nowrap">
                                            {{ $num($row['roll_mm']) }} mm
                                            @if ($isBest)
                                                <span class="ml-1 rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-700 dark:bg-emerald-900 dark:text-emerald-300">TERBAIK</span>
                                            @endif
                                        </td>
                                        <td class="px-3 py-2.5 text-right font-mono whitespace-nowrap">{{ $dec($row['width_out_mm']) }} mm</td>
                                        <td class="px-3 py-2.5 text-right font-mono whitespace-nowrap text-gray-600 dark:text-gray-300">{{ $dec($row['shrink_pct'], 2) }}%</td>
                                        <td class="px-3 py-2.5 text-right font-mono">{{ $num($row['lanes']) }}</td>
                                        <td class="px-3 py-2.5 whitespace-nowrap text-xs">{{ $row['orientation'] }}</td>
                                        <td class="px-3 py-2.5 text-right font-mono whitespace-nowrap">{{ $dec($row['used_mm']) }}</td>
                                        <td class="px-3 py-2.5 text-right font-mono whitespace-nowrap {{ ($row['trim_mm'] ?? 0) > 0 ? 'text-red-600 dark:text-red-400' : 'text-gray-500 dark:text-gray-400' }}">
                                            {{ $row['trim_mm'] === null ? '—' : $dec($row['trim_mm']).' ('.$dec($row['trim_pct'] ?? 0).'%)' }}
                                        </td>
                                        <td class="px-3 py-2.5 text-right font-mono font-bold whitespace-nowrap {{ $row['lanes'] > 0 ? 'text-emerald-700 dark:text-emerald-300' : 'text-gray-400' }}">
                                            {{ $dec($row['eff_pct']) }}%
                                        </td>
                                        <td class="px-3 py-2.5 text-right font-mono whitespace-nowrap">{{ $dec($row['lead_hours']) }} jam</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">
                        Lebar ekspansi (W_out) dihitung dari geometri hexagonal cell &amp; kertas core memakai rumus yang sama dengan kalkulator HPP.
                        Trim = sisa lebar roll setelah dipotong jalur papan. Estimasi jam memakai parameter simulasi standar, sama seperti SPK.
                    </p>
                </div>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
