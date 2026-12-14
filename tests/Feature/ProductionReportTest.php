<?php

namespace Tests\Feature;

use App\Filament\Pages\DowntimeReport;
use App\Filament\Pages\ProductionReport;
use App\Models\ProductionLine;
use App\Models\ProductionLog;
use App\Models\User;
use App\Models\WorkOrder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProductionReportTest extends TestCase
{
    use RefreshDatabase;

    private ProductionLine $eckLine;

    private ProductionLine $lamLine;

    private WorkOrder $eckWorkOrder;

    private WorkOrder $lamWorkOrder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'admin@honicel.co.id')->firstOrFail());

        $this->eckLine = ProductionLine::create([
            'code' => 'ECK-REPORT',
            'name' => 'Mesin ECK Uji',
            'process_type' => 'ECK',
            'speed_avg' => 400,
        ]);

        $this->lamLine = ProductionLine::create([
            'code' => 'LAM-REPORT',
            'name' => 'Mesin Laminating Uji',
            'process_type' => 'LAMINATING',
            'speed_avg' => 20,
        ]);

        $this->eckWorkOrder = $this->workOrder($this->eckLine, 'WO/REPORT/ECK');
        $this->lamWorkOrder = $this->workOrder($this->lamLine, 'WO/REPORT/LAM');
    }

    private function workOrder(ProductionLine $line, string $number): WorkOrder
    {
        return WorkOrder::create([
            'number' => $number,
            'description' => 'SPK uji laporan produksi',
            'target_qty' => 1000,
            'scheduled_date' => '2026-12-05',
            'production_line_id' => $line->id,
            'unit' => 'PCS',
            'shift' => 'SHIFT_1',
            'status' => 'APPROVED',
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function log(array $attributes = []): ProductionLog
    {
        return ProductionLog::create(array_merge([
            'work_order_id' => $this->eckWorkOrder->id,
            'log_date' => '2026-12-05',
            'shift' => 'SHIFT_1',
            'leader_name' => 'Wayan',
            'machine_name' => $this->eckLine->name,
            'good_qty' => 1000,
            'good_weight_kg' => 100,
            'status' => 'POSTED',
            'posted_at' => now(),
        ], $attributes));
    }

    public function test_rekap_produksi_menjumlahkan_material_fg_dan_tiga_jenis_bs(): void
    {
        // Shift 1: waktu jalan diisi eksplisit (390 menit, downtime 90 menit).
        $this->log([
            'run_minutes' => 390,
            'downtime_minutes' => 90,
            'downtime_category' => 'Material (Kertas/Lem/HC)',
            'core_paper_used_kg' => 100,
            'skin_paper_used_kg' => 50,
            'glue_used_kg' => 5,
            'good_weight_kg' => 100,
            'setup_weight_kg' => 10,
            'trim_weight_kg' => 5,
            'reject_weight_kg' => 5,
        ]);

        // Shift 2: waktu jalan kosong -> 480 - 60 = 420 menit.
        $this->log([
            'shift' => 'SHIFT_2',
            'downtime_minutes' => 60,
            'downtime_category' => 'Mesin & Mekanikal',
            'core_paper_used_kg' => 50,
            'skin_paper_used_kg' => 25,
            'glue_used_kg' => 2.5,
            'good_weight_kg' => 50,
            'setup_weight_kg' => 5,
            'trim_weight_kg' => 2.5,
            'reject_weight_kg' => 2.5,
        ]);

        // Mesin lain pada lini yang sama, tanpa pemakaian bahan.
        $this->log([
            'machine_name' => 'Mesin ECK Uji 2',
            'shift' => 'SHIFT_3',
            'downtime_minutes' => 20,
            'downtime_category' => 'Mesin & Mekanikal',
        ]);

        $component = Livewire::test(ProductionReport::class)
            ->set('anchor', '2026-12-05')
            ->assertOk();

        $rows = $component->instance()->rows;
        $this->assertCount(2, $rows);

        $row = collect($rows)->firstWhere('label', 'Mesin ECK Uji');
        $this->assertSame(2, $row['logs']);
        $this->assertEqualsWithDelta(232.5, $row['input_kg'], 0.0001);
        $this->assertEqualsWithDelta(150, $row['fg_kg'], 0.0001);
        $this->assertEqualsWithDelta(15, $row['setup_kg'], 0.0001);
        $this->assertEqualsWithDelta(7.5, $row['trim_kg'], 0.0001);
        $this->assertEqualsWithDelta(7.5, $row['bs_kg'], 0.0001);
        $this->assertEqualsWithDelta(30, $row['waste_kg'], 0.0001);
        $this->assertEqualsWithDelta(810, $row['run_minutes'], 0.0001);
        $this->assertEqualsWithDelta(960, $row['planned_minutes'], 0.0001);
        $this->assertEqualsWithDelta(810 / 960, $row['utilization'], 0.0001);

        $totals = $component->instance()->totals;
        $this->assertSame(3, $totals['logs']);
        $this->assertEqualsWithDelta(1270, $totals['run_minutes'], 0.0001);
        $this->assertEqualsWithDelta(1440, $totals['planned_minutes'], 0.0001);
    }

    public function test_rekap_produksi_dapat_dikelompokkan_per_lini_dan_per_shift(): void
    {
        $this->log(['shift' => 'SHIFT_1']);
        $this->log([
            'work_order_id' => $this->lamWorkOrder->id,
            'machine_name' => $this->lamLine->name,
            'shift' => 'SHIFT_2',
        ]);

        $perLine = Livewire::test(ProductionReport::class)
            ->set('anchor', '2026-12-05')
            ->set('groupBy', 'line')
            ->assertOk();

        $labels = array_column($perLine->instance()->rows, 'label');
        $this->assertContains($this->eckLine->name, $labels);
        $this->assertContains($this->lamLine->name, $labels);

        $perShift = Livewire::test(ProductionReport::class)
            ->set('anchor', '2026-12-05')
            ->set('groupBy', 'shift')
            ->assertOk();

        $shiftLabels = array_column($perShift->instance()->rows, 'label');
        $this->assertContains('SHIFT 1', $shiftLabels);
        $this->assertContains('SHIFT 2', $shiftLabels);
    }

    public function test_analisa_downtime_membedakan_penyebab_paling_sering_dan_paling_lama(): void
    {
        // Material: 1 kejadian, 90 menit.
        $this->log([
            'downtime_minutes' => 90,
            'downtime_category' => 'Material (Kertas/Lem/HC)',
            'issue_notes' => 'Kertas putus di ECK',
        ]);

        // Mesin: 2 kejadian, total 80 menit.
        $this->log(['shift' => 'SHIFT_2', 'downtime_minutes' => 60, 'downtime_category' => 'Mesin & Mekanikal']);
        $this->log([
            'machine_name' => 'Mesin ECK Uji 2',
            'shift' => 'SHIFT_3',
            'downtime_minutes' => 20,
            'downtime_category' => 'Mesin & Mekanikal',
        ]);

        // Laporan tanpa downtime tidak boleh masuk analisa.
        $this->log(['shift' => 'SHIFT_1', 'downtime_minutes' => 0]);

        $component = Livewire::test(DowntimeReport::class)
            ->set('anchor', '2026-12-05')
            ->assertOk();

        $stats = $component->instance()->stats;
        $this->assertSame(3, $stats['incidents']);
        $this->assertEqualsWithDelta(170, $stats['minutes'], 0.0001);
        $this->assertSame(2, $stats['machines']);

        $frequent = $component->instance()->mostFrequent;
        $this->assertSame('Mesin & Mekanikal', $frequent[0]['label']);
        $this->assertSame(2, $frequent[0]['count']);
        $this->assertEqualsWithDelta(80, $frequent[0]['minutes'], 0.0001);

        $longest = $component->instance()->longest;
        $this->assertSame('Material (Kertas/Lem/HC)', $longest[0]['label']);
        $this->assertEqualsWithDelta(90, $longest[0]['minutes'], 0.0001);

        $incidents = $component->instance()->topIncidents;
        $this->assertSame(90, $incidents[0]['minutes']);
        $this->assertSame('Kertas putus di ECK', $incidents[0]['notes']);
    }

    public function test_filter_periode_harian_tidak_mengambil_laporan_tanggal_lain(): void
    {
        $this->log(['log_date' => '2026-12-05']);

        $sameDay = Livewire::test(ProductionReport::class)
            ->set('granularity', 'daily')
            ->set('anchor', '2026-12-05')
            ->assertOk();

        $this->assertCount(1, $sameDay->instance()->rows);

        // Tanggal lain pada bulan yang sama tidak boleh ikut terhitung.
        $otherDay = Livewire::test(ProductionReport::class)
            ->set('granularity', 'daily')
            ->set('anchor', '2026-12-06')
            ->assertOk();

        $this->assertSame([], $otherDay->instance()->rows);

        // Rentang bulanan tetap memuat laporan tanggal 5 Desember.
        $monthly = Livewire::test(ProductionReport::class)
            ->set('granularity', 'monthly')
            ->set('anchor', '2026-12-20')
            ->assertOk();

        $this->assertCount(1, $monthly->instance()->rows);
    }
}
