<?php

namespace Tests\Feature;

use App\Filament\Pages\DowntimeReport;
use App\Filament\Pages\OeeReport;
use App\Filament\Pages\ProductionCalculator;
use App\Filament\Resources\MachinePartResource\Pages\ManageMachineParts;
use App\Models\MachinePart;
use App\Models\ProductionDowntimeEvent;
use App\Models\ProductionLine;
use App\Models\ProductionLog;
use App\Models\User;
use App\Models\WorkOrder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Tes paket P4: kartu 5 departemen + KPI Overall OEE, kalkulator produksi
 * (packing palet, siku & slitting, optimizer roll), serta downtime per
 * kejadian dengan master part mesin.
 */
class ManagerP4Test extends TestCase
{
    use RefreshDatabase;

    private ProductionLine $eckLine;

    private WorkOrder $workOrder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'admin@honicel.co.id')->firstOrFail());

        $this->eckLine = ProductionLine::create([
            'code' => 'ECK-P4',
            'name' => 'Mesin ECK P4',
            'process_type' => 'ECK',
            'speed_avg' => 400,
            'efficiency_pct' => 80,
            'hours_per_day' => 8,
            'standard_sdm' => 2,
        ]);

        $this->workOrder = WorkOrder::create([
            'number' => 'WO/P4/001',
            'production_line_id' => $this->eckLine->id,
            'description' => 'SPK uji P4',
            'target_qty' => 1000,
            'produced_qty' => 0,
            'unit' => 'PCS',
            'scheduled_date' => '2026-12-05',
            'shift' => 'SHIFT_1',
            'status' => 'IN_PROGRESS',
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function log(array $attributes = []): ProductionLog
    {
        return ProductionLog::create(array_merge([
            'work_order_id' => $this->workOrder->id,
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

    public function test_ringkasan_departemen_dan_kpi_overall_oee_tampil(): void
    {
        $this->log([
            'setup_weight_kg' => 5,
            'trim_weight_kg' => 5,
            'downtime_minutes' => 30,
            'downtime_category' => 'Mesin & Mekanikal',
            'issue_notes' => 'Pipa mampet di ECK',
        ]);

        $component = Livewire::test(OeeReport::class)
            ->set('anchor', '2026-12-05')
            ->assertOk()
            ->assertSee('Overall OEE Pabrik')
            ->assertSee('PO Aktif');

        $dept = $component->instance()->deptSummary;
        $this->assertCount(5, $dept);
        $this->assertSame('1. Marketing', $dept[0]['label']);
        $this->assertSame('2. Produksi', $dept[1]['label']);
        $this->assertStringContainsString('1 Batch', $dept[1]['value']);
        $this->assertSame('3. Warehouse', $dept[2]['label']);
        $this->assertSame('4. PPIC', $dept[3]['label']);
        $this->assertSame('5. Purchasing', $dept[4]['label']);

        $kpi = $component->instance()->overallKpi;
        $this->assertEqualsWithDelta(100, $kpi['fg_kg'], 0.0001);
        $this->assertEqualsWithDelta(10, $kpi['waste_kg'], 0.0001);
        $this->assertSame(30, $kpi['downtime_minutes']);
        $this->assertSame('Pipa mampet di ECK', $kpi['top_downtime_label']);
        $this->assertSame(30, $kpi['top_downtime_minutes']);
    }

    public function test_kalkulator_packing_palet_menghitung_isi_dan_jumlah_palet(): void
    {
        $component = Livewire::test(ProductionCalculator::class)
            ->set('palletType', 'BOARD')
            ->set('palletQty', 500)
            ->set('palletLength', 1200)
            ->set('palletWidth', 1000)
            ->set('palletThickness', 20)
            ->assertOk()
            ->assertSee('Kalkulator Packing Palet');

        $result = $component->instance()->palletResult;

        // 1 kolom per lapis, tinggi 1000 / 20 mm = 50 lapis -> 50 pcs per palet.
        $this->assertSame(1, $result['columns_per_layer']);
        $this->assertSame(50, $result['max_layers']);
        $this->assertSame(50, $result['max_per_pallet']);
        $this->assertSame(10, $result['total_pallets']);
        $this->assertSame(0, $result['remaining_units']);
        $this->assertSame('Pcs', $result['unit_label']);
        $this->assertStringContainsString('10 palet pas', $result['status']);
    }

    public function test_kalkulator_siku_menghitung_lebar_slit_dan_kebutuhan_bahan(): void
    {
        $component = Livewire::test(ProductionCalculator::class)
            ->set('sikuSideA', 50)
            ->set('sikuSideB', 50)
            ->set('sikuLength', 1000)
            ->set('sikuQty', 2000)
            ->set('sikuPlies', 7)
            ->assertOk()
            ->assertSee('Kalkulator Mesin Siku');

        $result = $component->instance()->sikuResult;

        // Tabel acuan lapangan: 50 x 50 mm -> chip 92 mm, linear 200 mm.
        $this->assertEqualsWithDelta(92, $result['chip_mm'], 0.001);
        $this->assertEqualsWithDelta(200, $result['linear_mm'], 0.001);

        // Tebal = 7 x (0,640 + 0,06) + 2 x 0,220 = 5,34 mm.
        $this->assertEqualsWithDelta(5.34, $result['thickness_mm'], 0.001);

        // 2000 pcs x 1 m + waste 10% = 2200 m lari.
        $this->assertEqualsWithDelta(2200, $result['length_m'], 0.5);
        $this->assertGreaterThan(0, $result['chip_kg']);
        $this->assertGreaterThan(0, $result['skin_kg']);

        // Roll jumbo 1600 mm: 1600 / 92 = 17 potong chip, trim 36 mm.
        $this->assertSame(17, $result['chip_cuts_per_jumbo']);
        $this->assertEqualsWithDelta(36, $result['chip_trim_mm'], 0.001);
        $this->assertSame(8, $result['linear_cuts_per_jumbo']);
    }

    public function test_optimizer_roll_membandingkan_semua_lebar_standar(): void
    {
        $component = Livewire::test(ProductionCalculator::class)
            ->set('optLength', 2440)
            ->set('optWidth', 1220)
            ->set('optThickness', 20)
            ->set('optQty', 500)
            ->assertOk()
            ->assertSee('Optimizer Lebar Roll');

        $result = $component->instance()->optimizerResult;
        $this->assertCount(6, $result['rows']);
        $this->assertNotNull($result['best']);
        $this->assertGreaterThan(0, $result['best']['eff_pct']);

        // Volume blok: 2,44 m x 1,22 m x 0,02 m x 500 pcs.
        $this->assertEqualsWithDelta(29.768, $result['volume_m3'], 0.01);

        // Roll yang tidak muat tetap tampil dengan 0 jalur, bukan error.
        $narrow = collect($result['rows'])->firstWhere('roll_mm', 1000);
        $this->assertSame(0, $narrow['lanes']);
        $this->assertSame('Tidak muat', $narrow['orientation']);
    }

    public function test_kejadian_downtime_menjumlahkan_menit_dan_meranking_part(): void
    {
        $log = $this->log(['downtime_minutes' => 0, 'run_minutes' => 450]);

        $part = MachinePart::create([
            'production_line_id' => $this->eckLine->id,
            'code' => 'PISAU-01',
            'name' => 'Pisau Potong',
            'is_active' => true,
        ]);

        ProductionDowntimeEvent::create([
            'production_log_id' => $log->id,
            'minutes' => 30,
            'category' => 'Mesin & Mekanikal',
            'machine_part_id' => $part->id,
            'cause_detail' => 'Pisau aus',
        ]);

        ProductionDowntimeEvent::create([
            'production_log_id' => $log->id,
            'minutes' => 20,
            'category' => 'Mesin & Mekanikal',
            'machine_part_id' => $part->id,
            'cause_detail' => 'Pisau pecah',
        ]);

        // Laporan lama tanpa rincian kejadian tetap dihitung.
        $legacy = $this->log([
            'shift' => 'SHIFT_2',
            'downtime_minutes' => 60,
            'downtime_category' => 'Material (Kertas/Lem/HC)',
        ]);

        $log->refresh();
        $this->assertSame(50, (int) $log->downtime_minutes);
        $this->assertSame('Mesin & Mekanikal', $log->downtime_category);
        $this->assertSame(60, (int) $legacy->downtime_minutes);

        $component = Livewire::test(DowntimeReport::class)
            ->set('anchor', '2026-12-05')
            ->assertOk()
            ->assertSee('Part Mesin Paling Sering Bermasalah');

        $stats = $component->instance()->stats;
        $this->assertSame(3, $stats['incidents']);
        $this->assertEqualsWithDelta(110, $stats['minutes'], 0.0001);

        $parts = $component->instance()->parts;
        $this->assertCount(1, $parts);
        $this->assertSame('Pisau Potong', $parts[0]['part']);
        $this->assertSame(2, $parts[0]['count']);
        $this->assertEqualsWithDelta(50, $parts[0]['minutes'], 0.0001);

        $coverage = $component->instance()->eventCoverage;
        $this->assertSame(2, $coverage['detailed_incidents']);
        $this->assertSame(1, $coverage['logs_without_detail']);
    }

    public function test_halaman_master_part_mesin_dapat_dirender(): void
    {
        MachinePart::create(['name' => 'Belt Conveyor', 'is_active' => true]);

        Livewire::test(ManageMachineParts::class)
            ->assertOk()
            ->assertSee('Belt Conveyor');
    }
}
