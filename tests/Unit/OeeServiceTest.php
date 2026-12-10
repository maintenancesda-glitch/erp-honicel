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
        $this->service = new OeeService();
    }

    private function log(array $attributes, string $process = 'ECK', float $speed = 400): ProductionLog
    {
        $line = new ProductionLine([
            'name' => 'Lini Uji',
            'process_type' => $process,
            'speed_avg' => $speed,
        ]);

        $workOrder = new WorkOrder();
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

    public function test_mesin_tanpa_konversi_satuan_tidak_memiliki_oee(): void
    {
        $result = $this->service->evaluate($this->log([
            'run_minutes' => 200,
            'good_qty' => 400,
        ], 'CUTTING', 15));

        $this->assertNull($result['performance']);
        $this->assertNull($result['oee']);
        $this->assertStringContainsString('belum terkonversi', implode(' ', $result['notes']));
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
