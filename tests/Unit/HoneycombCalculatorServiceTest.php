<?php

namespace Tests\Unit;

use App\Services\HoneycombCalculatorService;
use App\Services\ProductionCostService;
use Tests\TestCase;

class HoneycombCalculatorServiceTest extends TestCase
{
    private HoneycombCalculatorService $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = new HoneycombCalculatorService();
    }

    private function boardSpec(array $overrides = []): array
    {
        return array_merge([
            'product_type' => 'BOARD',
            'length_mm' => 2000,
            'width_mm' => 1200,
            'thickness_mm' => 20,
            'roll_width_mm' => 1300,
            'cell_code' => 'BL',
            'core_paper' => [
                'gsm' => 140, 'caliper_mm' => 0.225, 'd_alpha' => -0.20, 'k_factor' => 0.993,
            ],
            'top_paper' => ['gsm' => 200, 'caliper_mm' => 0.300],
            'bottom_paper' => ['gsm' => 200, 'caliper_mm' => 0.300],
            'quantity' => 100,
            'unit' => 'PCS',
            'component_per_set' => 1,
            'side_a_mm' => 50,
            'side_b_mm' => 50,
            'waste_percentage' => 10,
        ], $overrides);
    }

    public function test_geometri_ekspansi_honeycomb_sesuai_prototipe(): void
    {
        $result = $this->calculator->calculate($this->boardSpec());

        // W_out = W_in * (b + f*cos(alpha+dAlpha)) / (b+f) * kFactor
        $this->assertSame('BL', $result['cell']['code']);
        $this->assertEqualsWithDelta(59.3, $result['geometry']['effective_alpha_deg'], 0.0001);
        $this->assertEqualsWithDelta(906.4, $result['geometry']['width_out_mm'], 1.0);
        $this->assertEqualsWithDelta(31.05, $result['geometry']['area_per_layer_m2'], 0.2);
        $this->assertGreaterThan(0, $result['geometry']['shrink_pct']);
        $this->assertSame(12, $result['layers_rounded']);
        $this->assertSame(240.0, $result['target_area_m2']);
        // Luas bahan ikut lebar jadi ECK: 1.200 mm dengan W_out 907 mm = 2 jalur.
        $this->assertEqualsWithDelta(362.81, $result['material_area_m2'], 0.05);
    }

    public function test_lebar_papan_dicek_terhadap_lebar_jadi_eck(): void
    {
        // Roll 1.300 mm hanya menghasilkan lebar jadi ECK ± 907 mm, sehingga
        // papan 1.200 mm tidak bisa satu lembar (harus 2 jalur / roll lebih lebar).
        $result = $this->calculator->calculate($this->boardSpec());
        $layout = $result['board_layout'];

        $this->assertFalse($layout['fits']);
        $this->assertSame(2, $layout['lanes']);
        $this->assertEqualsWithDelta(907.03, $layout['eck_width_mm'], 0.1);
        $this->assertSame(1720, $layout['required_roll_mm']);
        $this->assertNotNull($layout['message']);

        // Roll 2.000 mm menghasilkan W_out ± 1.395 mm -> papan 1.200 mm pas 1 jalur.
        $fit = $this->calculator->calculate($this->boardSpec(['roll_width_mm' => 2000]));
        $this->assertTrue($fit['board_layout']['fits']);
        $this->assertSame(1, $fit['board_layout']['lanes']);
        $this->assertNull($fit['board_layout']['message']);
        $this->assertEqualsWithDelta(
            $fit['board_layout']['laminating_width_mm'] / 1000 * 2 * 100,
            $fit['material_area_m2'],
            1.0
        );
    }

    public function test_berat_core_skin_dan_lem_papan(): void
    {
        $result = $this->calculator->calculate($this->boardSpec());

        // Skin = luas bahan (362,81 m2, sudah termasuk trim lebar ECK) * 400 gsm / 1000
        $this->assertEqualsWithDelta(145.12, $result['skin_paper_net_kg'], 0.05);

        // Total net = core + skin + lem
        $expectedTotal = $result['core_paper_net_kg'] + $result['skin_paper_net_kg'] + $result['glue_net_kg'];
        $this->assertEqualsWithDelta($expectedTotal, $result['total_net_fg_kg'], 0.001);
        $this->assertGreaterThan(100, $result['core_paper_net_kg']);
        $this->assertGreaterThan(15, $result['glue_net_kg']);

        // Bruto harus lebih besar dari neto karena waste 10% + compound laminating.
        $this->assertGreaterThan($result['total_net_fg_kg'], $result['total_gross_material_kg']);
    }

    public function test_produk_core_tidak_memakai_skin(): void
    {
        $result = $this->calculator->calculate($this->boardSpec([
            'product_type' => 'CORE',
            'unit' => 'M2',
            'quantity' => 240,
            'top_paper' => [],
            'bottom_paper' => [],
        ]));

        $this->assertSame(0.0, (float) $result['skin_paper_net_kg']);
        $this->assertSame(0.0, (float) $result['laminating']['paper_gross_kg']);
        $this->assertGreaterThan(0, $result['core_paper_net_kg']);
    }

    public function test_pallet_packing_dan_deteksi_oversize(): void
    {
        $result = $this->calculator->calculate($this->boardSpec([
            'length_mm' => 2000,
            'width_mm' => 1200,
            'quantity' => 120,
        ]));

        $this->assertTrue($result['packing']['is_oversize']);
        $this->assertSame(50, $result['packing']['max_per_pallet']);
        $this->assertSame(3, $result['packing']['total_pallets']);
        $this->assertStringContainsString('palet', $result['packing']['status']);
    }

    public function test_palet_core_eck_memakai_jumlah_layer_bukan_m2(): void
    {
        // 1.000 m2 core tebal 18,5 mm = 33 layer; 800 / 18,5 = 43 layer per palet.
        $result = $this->calculator->calculate($this->boardSpec([
            'product_type' => 'CORE',
            'unit' => 'M2',
            'quantity' => 1000,
            'thickness_mm' => 18.5,
            'top_paper' => [],
            'bottom_paper' => [],
        ]));

        $this->assertSame(33, $result['layers_rounded']);
        $this->assertSame(43, $result['packing']['max_layers']);
        $this->assertSame(33, $result['packing']['remaining_units']);
        $this->assertSame(1, $result['packing']['total_pallets']);
        $this->assertSame(1, $result['pallets_total']);
        $this->assertStringContainsString('1 palet', $result['packing']['status']);

        // 3 palet penuh pada satuan PALLET tetap 3 palet.
        $pallet = $this->calculator->calculate($this->boardSpec([
            'product_type' => 'CORE',
            'unit' => 'PALLET',
            'quantity' => 3,
            'thickness_mm' => 18.5,
            'top_paper' => [],
            'bottom_paper' => [],
        ]));

        $this->assertSame(129, $pallet['layers_rounded']);
        $this->assertSame(3, $pallet['packing']['total_pallets']);
        $this->assertStringContainsString('3 palet pas', $pallet['packing']['status']);
    }

    public function test_siku_menggunakan_tabel_lebar_acuan(): void
    {
        $widths = $this->calculator->sikuMaterialWidths(50, 50);
        $this->assertEqualsWithDelta(92, $widths['chip_mm'], 0.001);
        $this->assertEqualsWithDelta(200, $widths['linear_mm'], 0.001);

        $result = $this->calculator->calculate($this->boardSpec([
            'product_type' => 'EDGE_PROTECTOR',
            'length_mm' => 1000,
            'width_mm' => 50,
            'thickness_mm' => 5,
            'quantity' => 100,
            'unit' => 'PCS',
            'core_paper' => ['gsm' => 450, 'caliper_mm' => 0.640, 'd_alpha' => -2.0, 'k_factor' => 0.996],
            'top_paper' => ['gsm' => 150, 'caliper_mm' => 0.220],
        ]));

        $this->assertEqualsWithDelta(92, $result['siku']['chip_width_mm'], 0.001);
        $this->assertEqualsWithDelta(200, $result['siku']['linear_width_mm'], 0.001);
        $this->assertGreaterThan(0, $result['siku']['plies']);
        $this->assertGreaterThan(0, $result['siku']['chip_kg']);
        $this->assertSame('ANGLEBOARD', $result['stations'][0]['process']);
    }

    public function test_man_hours_dan_lead_time_multi_stasiun(): void
    {
        $result = $this->calculator->calculate($this->boardSpec([
            'product_type' => 'PALLET',
            'quantity' => 50,
            'unit' => 'SET',
        ]));

        $processes = array_column($result['stations'], 'process');
        $this->assertContains('ECK', $processes);
        $this->assertContains('LAMINATING', $processes);
        $this->assertContains('CUTTING', $processes);
        $this->assertContains('ASSEMBLING', $processes);

        $expectedManHours = array_sum(array_map(
            fn ($station) => $station['hours'] * $station['sdm'],
            $result['stations']
        ));
        $this->assertEqualsWithDelta($expectedManHours, $result['total_man_hours'], 0.001);
        $this->assertGreaterThan(0, $result['total_lead_hours']);
        $this->assertGreaterThan(0, $result['total_sdm']);
    }

    public function test_hpp_dan_harga_jual_dari_production_cost_service(): void
    {
        $calc = $this->calculator->calculate($this->boardSpec());
        $cost = (new ProductionCostService($this->calculator))->calculate($calc, [
            'margin_percentage' => 25,
            'tax_percentage' => 11,
            'shipping_cost' => 500000,
        ]);

        $this->assertGreaterThan(0, $cost['total_hpp']);
        $this->assertGreaterThan($cost['hpp_per_unit'], $cost['selling_price_per_unit']);
        $this->assertEqualsWithDelta(
            $cost['selling_price_per_unit'] * 1.11,
            $cost['selling_price_inc_tax'],
            0.05
        );
        $this->assertEqualsWithDelta(
            $cost['total_opex'] + $cost['total_capex'],
            $cost['total_hpp'],
            0.05
        );
        $this->assertGreaterThan(0, $cost['total_profit']);
        $this->assertEqualsWithDelta(
            $cost['selling_price_per_unit'] * 100,
            $cost['total_order_ex_tax'],
            0.5
        );
    }
}
