<?php

namespace Tests\Unit;

use App\Models\ProductionLine;
use App\Models\ProductionLog;
use App\Models\WorkOrder;
use App\Services\OeeService;
use Tests\TestCase;

class OeeServiceTest extends TestCase
{
    private OeeService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new OeeService;
    }

    private function log(array $attributes, string $process = 'ECK', float $speed = 400, array $snapshot = []): ProductionLog
    {
        $line = new ProductionLine([
            'name' => 'Lini Uji',
            'process_type' => $process,
            'speed_avg' => $speed,
        ]);

        $workOrder = new WorkOrder;
        $workOrder->calc_snapshot = $snapshot;
        $workOrder->setRelation('productionLine', $line);

        $log = new ProductionLog(array_merge([
            'log_date' => '2026-12-10',
            'shift' => 'SHIFT_1',
            'machine_name' => 'Lini Uji',
            'good_qty' => 0,
            'reject_qty' => 0,
            'downtime_minutes' => 0,
            'machine_data' => [],
        ], $attributes));

        $log->setRelation('workOrder', $workOrder);

        return $log;
    }

    public function test_meck_performance_dihitung_dari_potong_per_menit(): void
    {
        // 400 potong/menit = 400 layer/menit; tebal 20 mm -> 8 m/menit.
        $result = $this->service->evaluate($this->log([
            'run_minutes' => 400,
            'downtime_minutes' => 80,
            'good_qty' => 80000,
            'machine_data' => ['cut_height_mm' => 20],
        ]));

        $this->assertEqualsWithDelta(400 / 480, $result['availability'], 0.0001);
        $this->assertEqualsWithDelta(0.5, $result['performance'], 0.0001);
        $this->assertEqualsWithDelta(1.0, $result['quality'], 0.0001);
        $this->assertEqualsWithDelta((400 / 480) * 0.5, $result['oee'], 0.0001);
        $this->assertStringContainsString('8,00 m/menit', implode(' ', $result['notes']));
    }

    public function test_performance_dibatasi_seratus_persen_dan_diberi_catatan(): void
    {
        $result = $this->service->evaluate($this->log([
            'run_minutes' => 100,
            'good_qty' => 90000,
            'machine_data' => ['cut_height_mm' => 20],
        ]));

        $this->assertSame(1.0, $result['performance']);
        $this->assertStringContainsString('melebihi standar', implode(' ', $result['notes']));
    }

    public function test_waktu_jalan_dipakai_dari_downtime_bila_kolom_kosong(): void
    {
        $result = $this->service->evaluate($this->log([
            'downtime_minutes' => 120,
            'good_qty' => 144000,
        ]));

        $this->assertSame(360, $result['run_minutes']);
        $this->assertEqualsWithDelta(0.75, $result['availability'], 0.0001);
        $this->assertEqualsWithDelta(1.0, $result['performance'], 0.0001);
        $this->assertStringContainsString('asumsi 480 menit', implode(' ', $result['notes']));
    }

    public function test_laminating_mengubah_meter_per_menit_menjadi_pcs_per_menit(): void
    {
        $result = $this->service->evaluate($this->log([
            'run_minutes' => 300,
            'good_qty' => 1500,
            'reject_qty' => 60,
            'machine_data' => ['length_mm' => 2000],
        ], 'LAMINATING', 11));

        // 11 m/menit ÷ 2 m/papan = 5,5 pcs/menit; 300 menit -> 1.650 pcs.
        $this->assertEqualsWithDelta(1500 / 1650, $result['performance'], 0.0001);
        $this->assertEqualsWithDelta(1500 / 1560, $result['quality'], 0.0001);
        $this->assertStringContainsString('5,50 pcs/menit', implode(' ', $result['notes']));
    }

    public function test_press_memakai_berat_sebagai_dasar_performance(): void
    {
        $result = $this->service->evaluate($this->log([
            'run_minutes' => 300,
            'good_weight_kg' => 1050,
            'good_qty' => 30,
        ], 'PRESS', 350));

        // 350 kg/jam -> 1.750 kg per 300 menit.
        $this->assertEqualsWithDelta(1050 / 1750, $result['performance'], 0.0001);
    }

    public function test_potong_memakai_yield_papan_induk_dari_snapshot_spk(): void
    {
        $result = $this->service->evaluate($this->log([
            'run_minutes' => 300,
            'good_qty' => 4000,
            'machine_data' => [
                'cut_length_mm' => 1000,
                'cut_width_mm' => 200,
                'cut_thickness_mm' => 20,
            ],
        ], 'CUTTING', 15, ['geometry' => ['width_out_mm' => 2440]]));

        // Papan 2440 mm: 24 pcs/papan, 6,44 m lintasan, speed 11,8 m/menit,
        // handling 1,25 menit -> 13,36 pcs/menit.
        $this->assertEqualsWithDelta(13.3646, $result['ideal_rate'], 0.001);
        $this->assertEqualsWithDelta(4000 / (13.3646 * 300), $result['performance'], 0.001);
        $this->assertStringContainsString('24 pcs/papan', implode(' ', $result['notes']));
    }

    public function test_potong_tanpa_lebar_papan_induk_tidak_memiliki_oee(): void
    {
        $result = $this->service->evaluate($this->log([
            'run_minutes' => 200,
            'good_qty' => 400,
            'machine_data' => [
                'cut_length_mm' => 1000,
                'cut_width_mm' => 200,
                'cut_thickness_mm' => 20,
            ],
        ], 'CUTTING', 15));

        $this->assertNull($result['performance']);
        $this->assertNull($result['oee']);
        $this->assertStringContainsString('papan induk', implode(' ', $result['notes']));
    }

    public function test_siku_mengubah_speed_umpan_menjadi_pcs_per_menit(): void
    {
        $result = $this->service->evaluate($this->log([
            'run_minutes' => 200,
            'good_qty' => 1760,
            'machine_data' => ['length_mm' => 1000, 'actual_thickness_mm' => 5],
        ], 'ANGLEBOARD', 11));

        // 1000 mm, tebal 5 mm -> speed 8,8 m/menit -> 8,8 pcs/menit (1 m/pcs).
        $this->assertEqualsWithDelta(8.8, $result['ideal_rate'], 0.0001);
        $this->assertEqualsWithDelta(1.0, $result['performance'], 0.0001);
        $this->assertStringContainsString('8,8 m/menit', implode(' ', $result['notes']));
    }

    public function test_cnc_memakai_keliling_lintasan_per_pcs(): void
    {
        $result = $this->service->evaluate($this->log([
            'run_minutes' => 100,
            'good_qty' => 65,
            'machine_data' => ['length_mm' => 1200, 'width_mm' => 800],
        ], 'CNC', 6));

        // Keliling 4 m x faktor 1,15 = 4,6 m/pcs; 6 m/menit -> 1,30 pcs/menit.
        $this->assertEqualsWithDelta(6 / 4.6, $result['ideal_rate'], 0.0001);
        $this->assertEqualsWithDelta(65 / (6 / 4.6 * 100), $result['performance'], 0.0001);
    }

    public function test_slitting_memakai_panjang_roll_hasil_slit(): void
    {
        $result = $this->service->evaluate($this->log([
            'run_minutes' => 200,
            'good_qty' => 5,
            'machine_data' => [
                'slit_gsm' => 400,
                'slitting_cuts' => [
                    ['width_mm' => 120, 'qty_roll' => 1, 'weight_kg' => 24],
                ],
            ],
        ], 'SLITTING', 25));

        // 24 kg / (0,12 m x 400 gsm) = 500 m per roll; 25 m/menit -> 0,05 roll/menit.
        $this->assertEqualsWithDelta(0.05, $result['ideal_rate'], 0.0001);
        $this->assertEqualsWithDelta(0.5, $result['performance'], 0.0001);
    }

    public function test_slitting_tanpa_gramatur_tidak_memiliki_oee(): void
    {
        $result = $this->service->evaluate($this->log([
            'run_minutes' => 200,
            'good_qty' => 5,
            'machine_data' => ['slitting_cuts' => [['width_mm' => 120, 'qty_roll' => 1, 'weight_kg' => 24]]],
        ], 'SLITTING', 25));

        $this->assertNull($result['performance']);
        $this->assertStringContainsString('Gramatur', implode(' ', $result['notes']));
    }

    public function test_ringkasan_per_mesin_menjumlahkan_waktu_dan_hasil(): void
    {
        $rows = collect([
            $this->service->evaluate($this->log(['run_minutes' => 240, 'good_qty' => 48000], 'ECK', 400)),
            $this->service->evaluate($this->log(['run_minutes' => 360, 'good_qty' => 108000, 'reject_qty' => 12000], 'ECK', 400)),
        ]);

        $summary = $this->service->summarize($rows);

        $this->assertCount(1, $summary);
        $this->assertSame(600.0, $summary[0]['run_minutes']);
        $this->assertEqualsWithDelta(0.625, $summary[0]['availability'], 0.0001);
        $this->assertEqualsWithDelta(156000 / 240000, $summary[0]['performance'], 0.0001);
        $this->assertEqualsWithDelta(156000 / 168000, $summary[0]['quality'], 0.0001);
    }
}
