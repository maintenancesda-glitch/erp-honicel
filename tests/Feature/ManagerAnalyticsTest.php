<?php

namespace Tests\Feature;

use App\Filament\Pages\CapacitySimulator;
use App\Filament\Pages\OeeReport;
use App\Filament\Pages\ProductionReport;
use App\Filament\Pages\Traceability;
use App\Models\Customer;
use App\Models\ProductionLine;
use App\Models\ProductionLog;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use App\Models\WorkOrder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Tes fitur analisis manager: rekap multi-periode & log detail, analisis per
 * ukuran, lacak batch, panel waste/press ball, dan simulator kapasitas.
 */
class ManagerAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private ProductionLine $eckLine;

    private ProductionLine $sikuLine;

    private ProductionLine $pressLine;

    private WorkOrder $eckWorkOrder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'admin@honicel.co.id')->firstOrFail());

        $this->eckLine = ProductionLine::create([
            'code' => 'ECK-ANALYTICS',
            'name' => 'Mesin ECK Analitik',
            'process_type' => 'ECK',
            'speed_avg' => 400,
            'efficiency_pct' => 80,
            'hours_per_day' => 8,
            'standard_sdm' => 2,
        ]);

        $this->sikuLine = ProductionLine::create([
            'code' => 'SIKU-ANALYTICS',
            'name' => 'Mesin Siku Analitik',
            'process_type' => 'ANGLEBOARD',
            'speed_avg' => 11,
            'efficiency_pct' => 80,
            'hours_per_day' => 8,
            'standard_sdm' => 2,
        ]);

        $this->pressLine = ProductionLine::create([
            'code' => 'PRESS-ANALYTICS',
            'name' => 'Press BS Analitik',
            'process_type' => 'PRESS',
            'speed_avg' => 350,
            'efficiency_pct' => 85,
            'hours_per_day' => 8,
            'standard_sdm' => 2,
        ]);

        $customer = Customer::create([
            'code' => 'CUST-TRACE',
            'name' => 'PT Sumber Kemas',
            'is_active' => true,
        ]);

        $salesOrder = SalesOrder::create([
            'number' => 'SO/TRACE/001',
            'customer_id' => $customer->id,
            'order_date' => '2026-12-01',
            'status' => 'CONFIRMED',
        ]);

        $item = SalesOrderItem::create([
            'sales_order_id' => $salesOrder->id,
            'description' => 'Papan honeycomb 1200x800x20',
            'product_category' => 'BOARD',
            'length_mm' => 1200,
            'width_mm' => 800,
            'thickness_mm' => 20,
            'quantity' => 1000,
            'unit' => 'PCS',
        ]);

        $this->eckWorkOrder = WorkOrder::create([
            'number' => 'WO/TRACE/001',
            'sales_order_item_id' => $item->id,
            'production_line_id' => $this->eckLine->id,
            'description' => 'SPK papan honeycomb uji traceability',
            'target_qty' => 1000,
            'produced_qty' => 400,
            'unit' => 'PCS',
            'scheduled_date' => '2026-12-05',
            'shift' => 'SHIFT_1',
            'sdm_count' => 3,
            'est_lead_time_hours' => 40,
            'est_man_hours' => 120,
            'status' => 'IN_PROGRESS',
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

    public function test_analisis_per_ukuran_menghitung_rate_waste(): void
    {
        $this->log([
            'good_weight_kg' => 100,
            'setup_weight_kg' => 10,
            'trim_weight_kg' => 5,
            'reject_weight_kg' => 5,
            'downtime_minutes' => 30,
        ]);

        $component = Livewire::test(ProductionReport::class)
            ->set('anchor', '2026-12-05')
            ->assertOk();

        $rows = $component->instance()->specRows;
        $this->assertCount(1, $rows);

        $row = $rows[0];
        $this->assertSame('1.200 mm × 800 mm × 20 mm', $row['spec']);
        $this->assertSame(1, $row['batches']);
        $this->assertEqualsWithDelta(100, $row['fg_kg'], 0.0001);
        $this->assertEqualsWithDelta(20, $row['waste_kg'], 0.0001);
        $this->assertEqualsWithDelta(20 / 120, $row['waste_rate'], 0.0001);
        $this->assertSame(30, $row['downtime_minutes']);
    }

    public function test_log_detail_per_batch_memuat_identitas_spk_dan_kendala(): void
    {
        $this->log([
            'batch_number' => 'BATCH-TRACE-01',
            'downtime_minutes' => 45,
            'downtime_category' => 'Mesin & Mekanikal',
            'issue_notes' => 'Pipa mampet di ECK',
        ]);

        $component = Livewire::test(ProductionReport::class)
            ->set('anchor', '2026-12-05')
            ->assertOk()
            ->assertSee('Log Detail per Batch');

        $rows = $component->instance()->detailRows;
        $this->assertCount(1, $rows);

        $row = $rows[0];
        $this->assertSame('BATCH-TRACE-01', $row['batch_number']);
        $this->assertSame('WO/TRACE/001', $row['work_order']);
        $this->assertSame('SO/TRACE/001', $row['sales_order']);
        $this->assertSame('PT Sumber Kemas', $row['customer']);
        $this->assertSame('Wayan', $row['leader_name']);
        $this->assertSame(3, $row['sdm']);
        $this->assertSame('Pipa mampet di ECK', $row['issue_notes']);
    }

    public function test_rekap_dapat_dikelompokkan_per_hari_minggu_bulan_dan_tahun(): void
    {
        $this->log(['log_date' => '2026-12-05']);
        $this->log(['log_date' => '2026-12-12', 'shift' => 'SHIFT_2']);

        $daily = Livewire::test(ProductionReport::class)
            ->set('granularity', 'daily')
            ->set('anchor', '2026-12-05')
            ->set('groupBy', 'day')
            ->assertOk();

        $this->assertCount(1, $daily->instance()->rows);

        $monthly = Livewire::test(ProductionReport::class)
            ->set('anchor', '2026-12-05')
            ->set('groupBy', 'month')
            ->assertOk();

        $monthlyRows = $monthly->instance()->rows;
        $this->assertCount(1, $monthlyRows);
        $this->assertSame('Desember 2026', $monthlyRows[0]['label']);
        $this->assertSame(2, $monthlyRows[0]['logs']);

        $weekly = Livewire::test(ProductionReport::class)
            ->set('anchor', '2026-12-05')
            ->set('groupBy', 'week')
            ->assertOk();

        $this->assertCount(2, $weekly->instance()->rows);
        $this->assertStringStartsWith('Mgg 2026-W', $weekly->instance()->rows[0]['label']);

        $yearly = Livewire::test(ProductionReport::class)
            ->set('anchor', '2026-12-05')
            ->set('groupBy', 'year')
            ->assertOk();

        $this->assertSame('2026', $yearly->instance()->rows[0]['label']);
    }

    public function test_lacak_batch_menemukan_lewat_customer_po_batch_dan_tanggal(): void
    {
        $this->log(['batch_number' => 'BATCH-TRACE-02', 'issue_notes' => 'Pipa mampet']);

        $byCustomer = Livewire::test(Traceability::class)
            ->set('query', 'Sumber Kemas')
            ->assertOk();

        $results = $byCustomer->instance()->results;
        $this->assertCount(1, $results);
        $this->assertSame('PT Sumber Kemas', $results[0]['customer']);
        $this->assertSame('WO/TRACE/001', $results[0]['work_order']);

        $byBatch = Livewire::test(Traceability::class)
            ->set('query', 'BATCH-TRACE-02');

        $this->assertCount(1, $byBatch->instance()->results);

        $byIssue = Livewire::test(Traceability::class)
            ->set('query', 'pipa');

        $this->assertCount(1, $byIssue->instance()->results);

        $byDate = Livewire::test(Traceability::class)
            ->set('query', '05/12/2026');

        $this->assertCount(1, $byDate->instance()->results);

        $noMatch = Livewire::test(Traceability::class)
            ->set('query', 'tidak-ada-yang-cocok');

        $this->assertSame([], $noMatch->instance()->results);
    }

    public function test_panel_waste_memisahkan_press_ball_dan_curah(): void
    {
        // ECK: waste 20 kg, kertas 100 kg -> paper core 1,2 kg.
        $this->log([
            'core_paper_used_kg' => 100,
            'good_weight_kg' => 100,
            'setup_weight_kg' => 10,
            'trim_weight_kg' => 5,
            'reject_weight_kg' => 5,
        ]);

        // Siku: seluruh waste-nya curah.
        $sikuWorkOrder = WorkOrder::create([
            'number' => 'WO/TRACE/SIKU',
            'description' => 'SPK siku uji',
            'target_qty' => 500,
            'produced_qty' => 0,
            'unit' => 'PCS',
            'scheduled_date' => '2026-12-05',
            'shift' => 'SHIFT_1',
            'production_line_id' => $this->sikuLine->id,
            'status' => 'APPROVED',
        ]);

        $this->log([
            'work_order_id' => $sikuWorkOrder->id,
            'machine_name' => $this->sikuLine->name,
            'good_weight_kg' => 50,
            'setup_weight_kg' => 4,
            'trim_weight_kg' => 3,
            'reject_weight_kg' => 3,
        ]);

        // Press: 20 kg waste jadi ball.
        $pressWorkOrder = WorkOrder::create([
            'number' => 'WO/TRACE/PRESS',
            'description' => 'SPK press uji',
            'target_qty' => 10,
            'unit' => 'PALLET',
            'scheduled_date' => '2026-12-05',
            'shift' => 'SHIFT_1',
            'production_line_id' => $this->pressLine->id,
            'status' => 'IN_PROGRESS',
        ]);

        $this->log([
            'work_order_id' => $pressWorkOrder->id,
            'machine_name' => $this->pressLine->name,
            'good_qty' => 4,
            'good_weight_kg' => 20,
        ]);

        $panel = Livewire::test(OeeReport::class)
            ->set('anchor', '2026-12-05')
            ->assertOk()
            ->assertSee('Press Ball')
            ->instance()->wastePanel;

        $this->assertEqualsWithDelta(20, $panel['pressable_kg'], 0.0001);
        $this->assertEqualsWithDelta(10, $panel['siku_kg'], 0.0001);
        $this->assertEqualsWithDelta(1.2, $panel['core_kg'], 0.0001);
        $this->assertEqualsWithDelta(11.2, $panel['curah_kg'], 0.0001);
        $this->assertEqualsWithDelta(20, $panel['pressed_kg'], 0.0001);
        $this->assertEqualsWithDelta(4, $panel['pressed_balls'], 0.0001);
        $this->assertEqualsWithDelta(0, $panel['unpressed_kg'], 0.0001);
        $this->assertEqualsWithDelta(0, $panel['sold_kg'], 0.0001);
    }

    public function test_simulator_kapasitas_menghitung_kapasitas_dan_estimasi_selesai(): void
    {
        $component = Livewire::test(CapacitySimulator::class)
            ->assertOk()
            ->assertSee('Simulasi Speed, SDM &amp; Kapasitas Lini', false);

        $rows = collect($component->instance()->rows);
        $eck = $rows->firstWhere('id', $this->eckLine->id);

        $this->assertNotNull($eck);
        // 400 potong/menit x 60 x 8 jam x 80% = 153.600 potong/hari.
        $this->assertEqualsWithDelta(153600, $eck['capacity'], 0.5);
        $this->assertSame('potong/hari', $eck['capacity_unit']);
        // 40 jam mesin / (8 jam x 80%) = 6,25 hari mesin, tetapi 120 jam orang
        // dibagi 2 SDM x 8 jam = 7,5 hari, sehingga SDM yang jadi pembatas.
        $this->assertEqualsWithDelta(7.5, $eck['days'], 0.01);
        $this->assertSame('SDM', $eck['limiter']);
        $this->assertSame($this->eckWorkOrder->number, $component->instance()->orderRows[0]['number']);

        // Speed diturunkan separuh -> estimasi hari dua kali lipat.
        $slower = Livewire::test(CapacitySimulator::class)
            ->set('params.'.$this->eckLine->id.'.speed', 200);

        $slowerEck = collect($slower->instance()->rows)->firstWhere('id', $this->eckLine->id);
        $this->assertEqualsWithDelta(12.5, $slowerEck['days'], 0.01);
        $this->assertEqualsWithDelta(76800, $slowerEck['capacity'], 0.5);
    }
}
