<?php

namespace Tests\Feature;

use App\Models\ProductionLog;
use App\Models\User;
use App\Services\WorkOrderService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductionMassBalanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'admin@honicel.co.id')->firstOrFail());
    }

    public function test_mass_balance_seimbang_lolos(): void
    {
        $log = new ProductionLog([
            'machine_name' => 'Mesin Laminating',
            'core_paper_used_kg' => 100,
            'skin_paper_used_kg' => 0,
            'glue_used_kg' => 0,
            'good_weight_kg' => 95,
            'setup_weight_kg' => 3,
            'trim_weight_kg' => 2,
            'reject_weight_kg' => 0,
        ]);

        $balance = $log->massBalance();

        $this->assertSame(100.0, $balance['input']);
        $this->assertSame(100.0, $balance['output']);
        $this->assertTrue($balance['within_tolerance']);
        $this->assertFalse($log->requiresDiffReason());
    }

    public function test_mass_balance_selisih_5_persen_lolos(): void
    {
        $log = new ProductionLog([
            'machine_name' => 'Mesin Laminating',
            'core_paper_used_kg' => 100,
            'good_weight_kg' => 105,
        ]);

        $balance = $log->massBalance();

        $this->assertSame(5.0, $balance['diff_pct']);
        $this->assertTrue($balance['within_tolerance']);
    }

    public function test_posting_ditolak_bila_pemakaian_bahan_aktual_kosong(): void
    {
        $wo = \App\Models\WorkOrder::create([
            'number' => 'WO/MAS/TEST-NO-USAGE',
            'description' => 'Test WO',
            'product_id' => null,
            'target_qty' => 10,
            'scheduled_date' => now()->toDateString(),
            'status' => 'APPROVED',
            'produced_qty' => 0,
            'materials' => [],
        ]);

        $log = ProductionLog::create([
            'work_order_id' => $wo->id,
            'log_date' => now(),
            'shift' => 'SHIFT_1',
            'leader_name' => 'Wayan',
            'machine_name' => 'Mesin Laminating',
            'good_qty' => 1,
            'good_weight_kg' => 1,
            'status' => 'DRAFT',
        ]);

        $this->expectException(\App\Exceptions\DomainValidationException::class);
        $this->expectExceptionMessage('Pemakaian bahan aktual belum diisi');

        app(WorkOrderService::class)->postProductionLog($log);
    }

    public function test_posting_press_bs_tidak_butuh_pemakaian_bahan(): void
    {
        $wo = \App\Models\WorkOrder::create([
            'number' => 'WO/MAS/TEST-PRESS',
            'description' => 'Test WO Press',
            'product_id' => null,
            'target_qty' => 10,
            'scheduled_date' => now()->toDateString(),
            'status' => 'APPROVED',
            'produced_qty' => 0,
            'materials' => [],
        ]);

        $log = ProductionLog::create([
            'work_order_id' => $wo->id,
            'log_date' => now(),
            'shift' => 'SHIFT_1',
            'leader_name' => 'Wayan',
            'machine_name' => 'Mesin Press BS 1',
            'good_qty' => 1,
            'good_weight_kg' => 10,
            'status' => 'DRAFT',
        ]);

        app(WorkOrderService::class)->postProductionLog($log);

        $this->assertSame('POSTED', $log->refresh()->status);
    }

    public function test_mass_balance_selisih_lebih_dari_5_persen_tanpa_alasan_ditolak(): void
    {
        $wo = \App\Models\WorkOrder::create([
            'number' => 'WO/MAS/TEST-NO-REASON',
            'description' => 'Test WO',
            'product_id' => null,
            'target_qty' => 10,
            'scheduled_date' => now()->toDateString(),
            'status' => 'APPROVED',
            'produced_qty' => 0,
            'materials' => [],
        ]);

        $log = ProductionLog::create([
            'work_order_id' => $wo->id,
            'log_date' => now(),
            'shift' => 'SHIFT_1',
            'leader_name' => 'Wayan',
            'machine_name' => 'Mesin Laminating',
            'good_qty' => 10,
            'good_weight_kg' => 106,
            'core_paper_used_kg' => 100,
            'status' => 'DRAFT',
        ]);

        $this->assertTrue($log->requiresDiffReason());

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('melebihi toleransi');
        app(WorkOrderService::class)->postProductionLog($log);
    }

    public function test_mass_balance_selisih_lebih_dari_5_persen_dengan_alasan_lolos(): void
    {
        $wo = \App\Models\WorkOrder::create([
            'number' => 'WO/MAS/TEST-REASON',
            'description' => 'Test WO',
            'product_id' => null,
            'target_qty' => 10,
            'scheduled_date' => now()->toDateString(),
            'status' => 'APPROVED',
            'produced_qty' => 0,
            'materials' => [],
        ]);

        $log = ProductionLog::create([
            'work_order_id' => $wo->id,
            'log_date' => now(),
            'shift' => 'SHIFT_1',
            'leader_name' => 'Wayan',
            'machine_name' => 'Mesin Laminating',
            'good_qty' => 10,
            'good_weight_kg' => 106,
            'core_paper_used_kg' => 100,
            'diff_reason' => 'Waste tidak tercatat karena timbangan rusak.',
            'status' => 'DRAFT',
        ]);

        $this->assertFalse($log->requiresDiffReason());
        $this->assertFalse($log->massBalance()['within_tolerance']);
    }

    public function test_mass_balance_press_bs_dikecualikan(): void
    {
        $log = new ProductionLog([
            'machine_name' => 'Press BS',
            'core_paper_used_kg' => 100,
            'good_weight_kg' => 500,
        ]);

        $balance = $log->massBalance();

        $this->assertTrue($balance['skipped']);
        $this->assertTrue($balance['within_tolerance']);
        $this->assertFalse($log->requiresDiffReason());
    }

    public function test_mass_balance_for_static_method(): void
    {
        $balance = ProductionLog::massBalanceFor([
            'machine_name' => 'Mesin Laminating',
            'core_paper_used_kg' => 50,
            'skin_paper_used_kg' => 25,
            'glue_used_kg' => 5,
            'good_weight_kg' => 70,
            'setup_weight_kg' => 5,
            'trim_weight_kg' => 3,
            'reject_weight_kg' => 2,
        ]);

        $this->assertSame(80.0, $balance['input']);
        $this->assertSame(80.0, $balance['output']);
        $this->assertTrue($balance['within_tolerance']);
    }

    public function test_mass_balance_press_pallet_dikecualikan(): void
    {
        // Nama mesin dari lini produksi "Mesin Press Pallet" juga menandai mesin Press BS.
        $log = new ProductionLog([
            'machine_name' => 'Mesin Press Pallet',
            'core_paper_used_kg' => 100,
            'good_weight_kg' => 500,
        ]);

        $balance = $log->massBalance();

        $this->assertTrue($balance['skipped']);
        $this->assertTrue($balance['within_tolerance']);
    }
}
