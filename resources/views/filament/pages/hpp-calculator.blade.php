@php($result = $this->result)
@php($calc = $result['calc'])
@php($cost = $result['cost'])
<x-filament-panels::page>
    <div class="mx-auto mb-4 flex max-w-[1600px] flex-wrap items-center justify-between gap-3">
        <p class="text-xs text-gray-500 dark:text-gray-400">
            Simpan simulasi HPP beserta spesifikasi, harga bahan, dan biaya mesin yang sedang aktif.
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
                        <option value="PAPAN_KECIL">Papan Potong Kecil</option>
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

                @php($isCore = $productCategory === 'CORE')
                @php($isSiku = $productCategory === 'EDGE_PROTECTOR')

                <label class="block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">Panjang (mm)</span>
                    <input type="number" wire:model.live.debounce.500ms="lengthMm" @disabled($isCore) class="mt-1 w-full rounded-lg border-gray-300 text-sm disabled:bg-gray-100 disabled:text-gray-500 dark:bg-gray-900 dark:text-white dark:disabled:bg-gray-800" />
                    @if ($isCore)
                        <span class="mt-1 block text-xs text-gray-500">Honeycomb Core dijual per m² — panjang tidak dipakai.</span>
                    @endif
                </label>

                @if ($isSiku)
                    <label class="block text-sm">
                        <span class="text-gray-700 dark:text-gray-300">Sisi A (mm)</span>
                        <input type="number" step="0.1" wire:model.live.debounce.500ms="sideAMm" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white" />
                    </label>
                    <label class="block text-sm">
                        <span class="text-gray-700 dark:text-gray-300">Sisi B (mm)</span>
                        <input type="number" step="0.1" wire:model.live.debounce.500ms="sideBMm" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white" />
                    </label>
                @else
                    <label class="block text-sm">
                        <span class="text-gray-700 dark:text-gray-300">Lebar (mm)</span>
                        <input type="number" wire:model.live.debounce.500ms="widthMm" @disabled($isCore) class="mt-1 w-full rounded-lg border-gray-300 text-sm disabled:bg-gray-100 disabled:text-gray-500 dark:bg-gray-900 dark:text-white dark:disabled:bg-gray-800" />
                        @if ($isCore)
                            <span class="mt-1 block text-xs text-gray-500">Honeycomb Core dijual per m² — lebar tidak dipakai.</span>
                        @endif
                    </label>
                @endif

                <label class="block text-sm">
                    <span class="text-gray-700 dark:text-gray-300">Tebal (mm)</span>
                    <input type="text" inputmode="decimal" placeholder="mis. 20,5" wire:model.live.debounce.500ms="thicknessMm" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white" />
                    <span class="mt-1 block text-xs text-gray-500">Boleh desimal, pakai koma (contoh: 20,5).</span>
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
                @if ($productCategory === 'PALLET')
                    <label class="block text-sm">
                        <span class="text-gray-700 dark:text-gray-300">Komponen/Set</span>
                        <input type="number" wire:model.live.debounce.500ms="componentPerSet" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:text-white" />
                        <span class="mt-1 block text-xs text-gray-500">Hanya dipakai Lini Assembling (pallet) untuk menghitung jumlah komponen per set.</span>
                    </label>
                @endif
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

        @php($layout = $calc['board_layout'] ?? null)
        @if ($layout && ! empty($layout['message']))
            <div class="md:col-span-2 rounded-2xl border-2 border-red-500 bg-red-50 p-4 text-sm dark:border-red-400 dark:bg-red-950/40">
                <div class="font-bold text-red-700 dark:text-red-300">Lebar produk vs lebar jadi ECK</div>
                <div class="mt-1 text-red-700 dark:text-red-200">{{ $layout['message'] }}</div>
                <div class="mt-1 text-xs text-red-600 dark:text-red-300">
                    Lebar jadi ECK (W_out): {{ number_format($layout['eck_width_mm'], 1, ',', '.') }} mm
                    • lebar papan: {{ number_format($layout['product_width_mm'], 0, ',', '.') }} mm
                    • jalur laminating: {{ $layout['lanes'] }} × {{ number_format($layout['laminating_width_mm'] / $layout['lanes'], 0, ',', '.') }} mm
                </div>
            </div>
        @endif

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
                <div class="mt-2 text-sm font-medium text-[oklch(0.555_0.202_259.061)] dark:text-[oklch(0.555_0.202_259.061)]">{{ $calc['packing']['total_pallets'] ?? $calc['pallets_total'] }} palet • {{ $calc['packing']['status'] }}</div>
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
                    <div class="text-xs text-gray-500">Lem Core / m² ( cell {{ number_format($calc['cell']['cell_size_mm'], 0, ',', '.') }} mm, garis {{ number_format($calc['glue_application']['glue_line_width_mm'], 1, ',', '.') }} mm )</div>
                    <div class="font-mono font-bold">{{ number_format($calc['glue_kg_per_m2'], 4, ',', '.') }} kg/m²</div>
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
                    <div class="text-xs text-gray-500">Luas Bahan (lebar ECK + trim)</div>
                    <div class="font-mono font-bold">{{ number_format($calc['material_area_m2'] ?? $calc['target_area_m2'], 2, ',', '.') }} m²</div>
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
                        <tr>
                            <th class="py-2">Stasiun</th>
                            <th class="py-2 text-right">Kecepatan</th>
                            <th class="py-2 text-right">Kapasitas</th>
                            <th class="py-2 text-right">Line</th>
                            <th class="py-2">Beban / Basis</th>
                            <th class="py-2 text-right">Jam</th>
                            <th class="py-2 text-right">SDM</th>
                            <th class="py-2 text-right">Man-Hours</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        @foreach ($calc['stations'] as $station)
                            <tr>
                                <td class="py-2">{{ $station['name'] }}</td>
                                <td class="py-2 text-right font-mono">{{ $station['speed'] ? number_format($station['speed'], 1, ',', '.').' '.$station['speed_unit'] : '—' }}</td>
                                <td class="py-2 text-right font-mono">{{ $station['capacity'] ? number_format($station['capacity'], 0, ',', '.').' '.$station['capacity_unit'] : '—' }}</td>
                                <td class="py-2 text-right font-mono">{{ $station['lines'] ?? '—' }}</td>
                                <td class="py-2 text-xs text-gray-600 dark:text-gray-400">{{ $station['extra'] ?? '—' }}</td>
                                <td class="py-2 text-right font-mono">{{ number_format($station['hours'], 2, ',', '.') }}</td>
                                <td class="py-2 text-right font-mono">{{ $station['sdm'] }}</td>
                                <td class="py-2 text-right font-mono">{{ number_format($station['hours'] * $station['sdm'], 2, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="border-t-2 border-gray-300 font-bold">
                        <tr>
                            <td class="py-2" colspan="5">Total Lead Time</td>
                            <td class="py-2 text-right font-mono">{{ number_format($calc['total_lead_hours'], 2, ',', '.') }}</td>
                            <td class="py-2 text-right font-mono">{{ $calc['total_sdm'] }}</td>
                            <td class="py-2 text-right font-mono">{{ number_format($calc['total_man_hours'], 2, ',', '.') }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <p class="mt-2 text-xs text-gray-500">Estimasi {{ $calc['lead_days'] }} hari kerja • {{ $calc['layers_rounded'] }} layer • {{ $calc['pallet_status'] }}. W_out: {{ number_format($calc['geometry']['width_out_mm'], 2, ',', '.') }} mm (shrink {{ $calc['geometry']['shrink_pct'] }}%).</p>
            @if ($layout)
                <p class="mt-1 text-xs text-gray-500">
                    Lebar jadi ECK: {{ number_format($layout['eck_width_mm'], 1, ',', '.') }} mm
                    • lebar laminating: {{ number_format($layout['laminating_width_mm'], 0, ',', '.') }} mm
                    @if ($layout['is_flat_board']) ({{ $layout['lanes'] }} jalur, trim {{ number_format($layout['trim_width_mm'], 0, ',', '.') }} mm/lembar) @endif
                    • luas bahan: {{ number_format($calc['material_area_m2'] ?? $calc['target_area_m2'], 2, ',', '.') }} m² (luas papan {{ number_format($calc['target_area_m2'], 2, ',', '.') }} m²)
                    @unless ($layout['fits'])
                        • <span class="font-bold text-red-600 dark:text-red-400">belum sesuai lebar ECK</span>
                    @endunless
                </p>
            @endif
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
                            <tr><td class="py-2">HPP / Pallet</td><td class="py-2 text-right font-mono">Rp {{ number_format($cost['hpp_per_pallet'], 0, ',', '.') }}</td></tr>
                            <tr><td class="py-2">Harga Jual / Pallet</td><td class="py-2 text-right font-mono">Rp {{ number_format($cost['selling_price_per_pallet'], 0, ',', '.') }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </x-filament::section>
        </div>
    </div>
</x-filament-panels::page>