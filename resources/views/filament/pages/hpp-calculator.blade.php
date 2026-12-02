@php($result = $this->result)
@php($calc = $result['calc'])
@php($cost = $result['cost'])
<x-filament-panels::page>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 max-w-[1600px] mx-auto">
        {{-- Spesifikasi Produk --}}
        <x-filament::section heading="Spesifikasi Produk">
            <div class="grid grid-cols-2 gap-3">
                <label class="col-span-2 block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">Jenis Produk</span>
                    <select wire:model.live="productCategory" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white">
                        <option value="CORE">Honeycomb Core</option>
                        <option value="BOARD">Honeycomb Board</option>
                        <option value="PALLET">Paper Pallet</option>
                        <option value="EDGE_PROTECTOR">Edge Protector / Siku</option>
                        <option value="DIE_CUT">Die-Cut Packaging</option>
                    </select>
                </label>
                <label class="block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">Kode Cell</span>
                    <select wire:model.live="cellCode" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white">
                        @foreach ($this->cellOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">Qty</span>
                    <input type="number" wire:model.live.debounce.500ms="quantity" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white" />
                </label>

                @if ($productCategory === 'EDGE_PROTECTOR')
                    <label class="block text-sm">
                        <span class="text-gray-700 dark:text-gray-300">Sisi A (mm)</span>
                        <input type="number" wire:model.live.debounce.500ms="sideAMm" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white" />
                    </label>
                    <label class="block text-sm">
                        <span class="text-gray-700 dark:text-gray-300">Sisi B (mm)</span>
                        <input type="number" wire:model.live.debounce.500ms="sideBMm" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white" />
                    </label>
                @endif

                <label class="block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">Panjang (mm)</span>
                    <input type="number" wire:model.live.debounce.500ms="lengthMm" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white" />
                </label>
                <label class="block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">Lebar (mm)</span>
                    <input type="number" wire:model.live.debounce.500ms="widthMm" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white" />
                </label>
                <label class="block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">Tebal (mm)</span>
                    <input type="number" step="0.1" wire:model.live.debounce.500ms="thicknessMm" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white" />
                </label>
                <label class="block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">Lebar Roll (mm)</span>
                    <input type="number" wire:model.live.debounce.500ms="rollWidthMm" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white" />
                </label>
                <label class="block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">Satuan</span>
                    <select wire:model.live="unit" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white">
                        <option value="PCS">Pcs</option>
                        <option value="SET">Set</option>
                        <option value="M2">m²</option>
                        <option value="METER">Meter</option>
                        <option value="LAYER">Layer</option>
                        <option value="PALLET">Pallet</option>
                    </select>
                </label>
                <label class="block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">Waste (%)</span>
                    <input type="number" wire:model.live.debounce.500ms="wastePercentage" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white" />
                </label>
                <label class="block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">Komponen/Set</span>
                    <input type="number" wire:model.live.debounce.500ms="componentPerSet" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white" />
                </label>
            </div>
        </x-filament::section>

        {{-- Material & Harga --}}
        <x-filament::section heading="Material & Harga">
            <div class="space-y-3">
                <label class="block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">Kertas Core / Chipboard</span>
                    <select wire:model.live="corePaperId" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white">
                        @foreach ($this->paperOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">Kertas Atas (Top)</span>
                    <select wire:model.live="topPaperId" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white">
                        @foreach ($this->paperOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">Kertas Bawah (Bottom)</span>
                    <select wire:model.live="bottomPaperId" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white">
                        @foreach ($this->paperOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">Lem</span>
                    <select wire:model.live="glueId" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white">
                        @foreach ($this->glueOptions as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="grid grid-cols-2 gap-3">
                    <label class="block text-sm">
                        <span class="text-gray-700 dark:text-gray-300">Harga Core (Rp/kg)</span>
                        <input type="number" wire:model.live.debounce.500ms="corePaperPrice" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white" />
                    </label>
                    <label class="block text-sm">
                        <span class="text-gray-700 dark:text-gray-300">Harga Liner (Rp/kg)</span>
                        <input type="number" wire:model.live.debounce.500ms="linerPaperPrice" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white" />
                    </label>
                    <label class="block text-sm">
                        <span class="text-gray-700 dark:text-gray-300">Harga Lem (Rp/kg)</span>
                        <input type="number" wire:model.live.debounce.500ms="gluePrice" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white" />
                    </label>
                    <label class="block text-sm">
                        <span class="text-gray-700 dark:text-gray-300">Margin (%)</span>
                        <input type="number" wire:model.live.debounce.500ms="marginPercentage" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white" />
                    </label>
                    <label class="block text-sm">
                        <span class="text-gray-700 dark:text-gray-300">Upah SDM (Rp/jam)</span>
                        <input type="number" wire:model.live.debounce.500ms="laborRate" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white" />
                    </label>
                    <label class="block text-sm">
                        <span class="text-gray-700 dark:text-gray-300">PPN (%)</span>
                        <input type="number" wire:model.live.debounce.500ms="taxPercentage" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white" />
                    </label>
                    <label class="block text-sm">
                        <span class="text-gray-700 dark:text-gray-300">OPEX Mesin (Rp/jam)</span>
                        <input type="number" wire:model.live.debounce.500ms="opexPerHour" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white" />
                    </label>
                    <label class="block text-sm">
                        <span class="text-gray-700 dark:text-gray-300">CAPEX Mesin (Rp/jam)</span>
                        <input type="number" wire:model.live.debounce.500ms="capexPerHour" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white" />
                    </label>
                    <label class="col-span-2 block text-sm">
                        <span class="text-gray-700 dark:text-gray-300">Ongkos Kirim Total (Rp)</span>
                        <input type="number" wire:model.live.debounce.500ms="shippingCost" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white" />
                    </label>
                </div>
            </div>
        </x-filament::section>

        {{-- KPI Cards - 2 kolom, font besar, warna highlight --}}
        <div class="md:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="rounded-2xl border-2 border-[oklch(0.555_0.202_259.061)] bg-gradient-to-br from-[oklch(0.555_0.202_259.061/0.1)] to-white p-6 dark:from-[oklch(0.555_0.202_259.061/0.3)] dark:to-gray-900 shadow-sm">
                <div class="flex items-center gap-2">
                    <span class="inline-block h-3 w-3 rounded-full bg-[oklch(0.555_0.202_259.061)]"></span>
                    <div class="text-sm font-bold uppercase tracking-wide text-[oklch(0.555_0.202_259.061)] dark:text-[oklch(0.555_0.202_259.061)]">Harga Jual / {{ $cost['unit_label'] }}</div>
                </div>
                <div class="mt-3 font-mono text-3xl font-extrabold text-[oklch(0.555_0.202_259.061)] dark:text-[oklch(0.555_0.202_259.061)]">Rp {{ number_format($cost['selling_price_per_unit'], 0, ',', '.') }}</div>
                <div class="mt-2 text-sm font-medium text-[oklch(0.555_0.202_259.061)] dark:text-[oklch(0.555_0.202_259.061)]">+PPN: Rp {{ number_format($cost['selling_price_inc_tax'], 0, ',', '.') }}</div>
            </div>
            <div class="rounded-2xl border-2 border-[oklch(0.555_0.202_259.061)] bg-gradient-to-br from-[oklch(0.555_0.202_259.061/0.1)] to-white p-6 dark:from-[oklch(0.555_0.202_259.061/0.3)] dark:to-gray-900 shadow-sm">
                <div class="flex items-center gap-2">
                    <span class="inline-block h-3 w-3 rounded-full bg-[oklch(0.555_0.202_259.061)]"></span>
                    <div class="text-sm font-bold uppercase tracking-wide text-[oklch(0.555_0.202_259.061)] dark:text-[oklch(0.555_0.202_259.061)]">HPP / {{ $cost['unit_label'] }}</div>
                </div>
                <div class="mt-3 font-mono text-3xl font-extrabold text-[oklch(0.555_0.202_259.061)] dark:text-[oklch(0.555_0.202_259.061)]">Rp {{ number_format($cost['hpp_per_unit'], 0, ',', '.') }}</div>
                <div class="mt-2 text-sm font-medium text-[oklch(0.555_0.202_259.061)] dark:text-[oklch(0.555_0.202_259.061)]">Rp {{ number_format($cost['hpp_per_kg'], 0, ',', '.') }}/kg</div>
            </div>
            <div class="rounded-2xl border-2 border-[oklch(0.555_0.202_259.061)] bg-gradient-to-br from-[oklch(0.555_0.202_259.061/0.1)] to-white p-6 dark:from-[oklch(0.555_0.202_259.061/0.3)] dark:to-gray-900 shadow-sm">
                <div class="flex items-center gap-2">
                    <span class="inline-block h-3 w-3 rounded-full bg-[oklch(0.555_0.202_259.061)]"></span>
                    <div class="text-sm font-bold uppercase tracking-wide text-[oklch(0.555_0.202_259.061)] dark:text-[oklch(0.555_0.202_259.061)]">Total Penawaran</div>
                </div>
                <div class="mt-3 font-mono text-3xl font-extrabold text-[oklch(0.555_0.202_259.061)] dark:text-[oklch(0.555_0.202_259.061)]">Rp {{ number_format($cost['total_order_ex_tax'], 0, ',', '.') }}</div>
                <div class="mt-2 text-sm font-medium text-[oklch(0.555_0.202_259.061)] dark:text-[oklch(0.555_0.202_259.061)]">Profit: Rp {{ number_format($cost['total_profit'], 0, ',', '.') }}</div>
            </div>
            <div class="rounded-2xl border-2 border-[oklch(0.555_0.202_259.061)] bg-gradient-to-br from-[oklch(0.555_0.202_259.061/0.1)] to-white p-6 dark:from-[oklch(0.555_0.202_259.061/0.3)] dark:to-gray-900 shadow-sm">
                <div class="flex items-center gap-2">
                    <span class="inline-block h-3 w-3 rounded-full bg-[oklch(0.555_0.202_259.061)]"></span>
                    <div class="text-sm font-bold uppercase tracking-wide text-[oklch(0.555_0.202_259.061)] dark:text-[oklch(0.555_0.202_259.061)]">Total Berat & Tonase</div>
                </div>
                <div class="mt-3 font-mono text-3xl font-extrabold text-[oklch(0.555_0.202_259.061)] dark:text-[oklch(0.555_0.202_259.061)]">{{ number_format($calc['total_net_fg_kg'], 2, ',', '.') }} kg</div>
                <div class="mt-2 text-sm font-medium text-[oklch(0.555_0.202_259.061)] dark:text-[oklch(0.555_0.202_259.061)]">{{ $calc['pallets_total'] }} palet • {{ $calc['packing']['status'] }}</div>
            </div>
        </div>

        {{-- Rincian Berat & Kebutuhan Material --}}
        <x-filament::section heading="Rincian Berat & Kebutuhan Material">
            <div class="grid grid-cols-2 gap-3 text-sm lg:grid-cols-4">
                <div>
                    <div class="text-xs text-gray-500">Berat Core</div>
                    <div class="font-mono font-bold">{{ number_format($calc['core_paper_net_kg'], 4, ',', '.') }} kg</div>
                </div>
                <div>
                    <div class="text-xs text-gray-500">Berat Skin</div>
                    <div class="font-mono font-bold">{{ number_format($calc['skin_paper_net_kg'], 4, ',', '.') }} kg</div>
                </div>
                <div>
                    <div class="text-xs text-gray-500">Berat Lem</div>
                    <div class="font-mono font-bold">{{ number_format($calc['glue_net_kg'], 4, ',', '.') }} kg</div>
                </div>
                <div>
                    <div class="text-xs text-gray-500">Total Berat / Unit</div>
                    <div class="font-mono font-bold">{{ number_format($calc['total_net_fg_kg'], 4, ',', '.') }} kg</div>
                </div>
                <div>
                    <div class="text-xs text-gray-500">Luas Papan / Order</div>
                    <div class="font-mono font-bold">{{ number_format($calc['target_area_m2'], 2, ',', '.') }} m²</div>
                </div>
                <div>
                    <div class="text-xs text-gray-500">Berat Bruto (dgn Waste)</div>
                    <div class="font-mono font-bold">{{ number_format($calc['total_gross_material_kg'], 2, ',', '.') }} kg</div>
                </div>
                <div>
                    <div class="text-xs text-gray-500">Total Waste</div>
                    <div class="font-mono font-bold">{{ number_format($calc['waste_kg'], 2, ',', '.') }} kg</div>
                </div>
                <div>
                    <div class="text-xs text-gray-500">Total Man-Hours</div>
                    <div class="font-mono font-bold">{{ number_format($calc['total_man_hours'], 2, ',', '.') }} MH</div>
                </div>
            </div>
        </x-filament::section>

        {{-- Kapasitas Mesin & Lead Time --}}
        <x-filament::section heading="Kapasitas Mesin & Lead Time">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="text-xs uppercase text-gray-500">
                        <tr><th class="py-2">Stasiun</th><th class="py-2 text-right">Jam</th><th class="py-2 text-right">SDM</th><th class="py-2 text-right">Man-Hours</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        @foreach ($calc['stations'] as $station)
                            <tr><td class="py-2">{{ $station['name'] }}</td><td class="py-2 text-right font-mono">{{ number_format($station['hours'], 2, ',', '.') }}</td><td class="py-2 text-right font-mono">{{ $station['sdm'] }}</td><td class="py-2 text-right font-mono">{{ number_format($station['hours'] * $station['sdm'], 2, ',', '.') }}</td></tr>
                        @endforeach
                    </tbody>
                    <tfoot class="border-t-2 border-gray-300 font-bold">
                        <tr><td class="py-2">Total Lead Time</td><td class="py-2 text-right font-mono">{{ number_format($calc['total_lead_hours'], 2, ',', '.') }}</td><td class="py-2 text-right font-mono">{{ $calc['total_sdm'] }}</td><td class="py-2 text-right font-mono">{{ number_format($calc['total_man_hours'], 2, ',', '.') }}</td></tr>
                    </tfoot>
                </table>
            </div>
            <p class="mt-2 text-xs text-gray-500">Estimasi {{ $calc['lead_days'] }} hari kerja • {{ $calc['layers_rounded'] }} layer • {{ $calc['pallet_status'] }}. W_out: {{ number_format($calc['geometry']['width_out_mm'], 2, ',', '.') }} mm (shrink {{ $calc['geometry']['shrink_pct'] }}%).</p>
        </x-filament::section>

        {{-- Struktur HPP (OPEX + CAPEX) - span full width --}}
        <div class="md:col-span-2">
            <x-filament::section heading="Struktur HPP (OPEX + CAPEX)">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                            <tr><td class="py-1.5">Kertas Core ({{ number_format($calc['core_paper_gross_kg'], 2, ',', '.') }} kg)</td><td class="py-1.5 text-right font-mono">Rp {{ number_format($cost['cost_core_paper'], 0, ',', '.') }}</td></tr>
                            <tr><td class="py-1.5">Kertas Skin ({{ number_format($calc['skin_paper_gross_kg'], 2, ',', '.') }} kg)</td><td class="py-1.5 text-right font-mono">Rp {{ number_format($cost['cost_liner_paper'], 0, ',', '.') }}</td></tr>
                            <tr><td class="py-1.5">Lem ({{ number_format($calc['glue_gross_kg'], 2, ',', '.') }} kg)</td><td class="py-1.5 text-right font-mono">Rp {{ number_format($cost['cost_glue'], 0, ',', '.') }}</td></tr>
                            <tr><td class="py-1.5">Tenaga Kerja Langsung ({{ number_format($calc['total_man_hours'], 2, ',', '.') }} MH)</td><td class="py-1.5 text-right font-mono">Rp {{ number_format($cost['cost_direct_labor'], 0, ',', '.') }}</td></tr>
                            <tr><td class="py-1.5">OPEX Mesin</td><td class="py-1.5 text-right font-mono">Rp {{ number_format($cost['cost_opex_machine'], 0, ',', '.') }}</td></tr>
                            <tr><td class="py-1.5">Packing Palet + Overhead</td><td class="py-1.5 text-right font-mono">Rp {{ number_format($cost['cost_pallet'] + $cost['cost_indirect_opex'], 0, ',', '.') }}</td></tr>
                            <tr class="font-bold text-amber-800 dark:text-amber-300"><td class="py-1.5">Subtotal OPEX</td><td class="py-1.5 text-right font-mono">Rp {{ number_format($cost['total_opex'], 0, ',', '.') }}</td></tr>
                            <tr><td class="py-1.5">CAPEX / Depresiasi Mesin</td><td class="py-1.5 text-right font-mono">Rp {{ number_format($cost['total_capex'], 0, ',', '.') }}</td></tr>
                            <tr class="border-t-2 border-gray-300 font-extrabold"><td class="py-2">TOTAL HPP</td><td class="py-2 text-right font-mono">Rp {{ number_format($cost['total_hpp'], 0, ',', '.') }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </x-filament::section>
        </div>
    </div>
</x-filament-panels::page>