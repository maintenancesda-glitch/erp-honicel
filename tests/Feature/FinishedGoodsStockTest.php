<?php

namespace Tests\Feature;

use App\Filament\Pages\FinishedGoodsStock;
use App\Models\ProductionLine;
use App\Models\ProductionLog;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\FinishedGoodsStockService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FinishedGoodsStockTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'admin@honicel.co.id')->firstOrFail());
    }

    private function postedLog(array $machineData, float $goodQty = 600): ProductionLog
    {
        $line = ProductionLine::where('process_type', 'LAMINATING')->firstOrFail();

        $workOrder = WorkOrder::create([
            'number' => 'WO/FG/TEST-'.(WorkOrder::count() + 1),
            'description' => 'Test stok barang jadi',
            'target_qty' => 1000,
            'scheduled_date' => now()->toDateString(),
            'production_line_id' => $line->id,
            'unit' => 'PCS',
            'shift' => 'SHIFT_1',
            'status' => 'APPROVED',
            'produced_qty' => $goodQty,
        ]);

        return ProductionLog::create([
            'work_order_id' => $workOrder->id,
            'log_date' => now()->toDateString(),
            'shift' => 'SHIFT_1',
            'leader_name' => 'Wayan',
            'machine_name' => $line->name,
            'good_qty' => $goodQty,
            'good_weight_kg' => 1510,
            'machine_data' => $machineData,
            'status' => 'POSTED',
            'posted_at' => now(),
        ]);
    }

    public function test_stok_barang_jadi_memakai_hasil_aktual_dan_spek_laporan(): void
    {
        $this->postedLog([
            'cell_mm' => 15,
            'length_mm' => 2000,
            'width_mm' => 1000,
            'thickness_mm' => 20,
        ]);

        // Draft tidak boleh menambah stok.
        $log = $this->postedLog(['length_mm' => 2440, 'width_mm' => 1220, 'thickness_mm' => 20], 50);
        $log->update(['status' => 'DRAFT']);

        $rows = app(FinishedGoodsStockService::class)->rows();

        $this->assertCount(1, $rows);
        $row = $rows->first();

        $this->assertSame('BOARD-2000X1000X20-C15', $row['sku']);
        $this->assertSame('Honeycomb Board 2000 × 1000 × 20 mm (Cell 15 mm)', $row['name']);
        $this->assertEquals(600, $row['qty']);
        $this->assertEquals(1510, $row['weight_kg']);
    }

    public function test_halaman_stok_barang_jadi_dan_pdf_laporan_dapat_dibuka(): void
    {
        $log = $this->postedLog([
            'cell_mm' => 15,
            'length_mm' => 2000,
            'width_mm' => 1000,
            'thickness_mm' => 20,
        ]);

        Livewire::test(FinishedGoodsStock::class)
            ->assertOk()
            ->assertSee('BOARD-2000X1000X20-C15');

        $this->get(route('production-logs.pdf', $log))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_widget_stok_fg_di_dashboard_memakai_data_laporan_produksi(): void
    {
        $this->postedLog([
            'cell_mm' => 15,
            'length_mm' => 2000,
            'width_mm' => 1000,
            'thickness_mm' => 20,
        ]);

        Livewire::test(\App\Filament\Widgets\FgStockLevelWidget::class)
            ->assertOk()
            ->assertSee('BOARD-2000X1000X20-C15')
            ->assertSee('Honeycomb Board 2000 × 1000 × 20 mm (Cell 15 mm)', escape: false);
    }

    public function test_laporan_produksi_posted_bisa_dilihat_tanpa_diedit(): void
    {
        $log = $this->postedLog([
            'cell_mm' => 15,
            'length_mm' => 2000,
            'width_mm' => 1000,
            'thickness_mm' => 20,
        ]);

        Livewire::test(\App\Filament\Resources\ProductionLogResource\Pages\ManageProductionLogs::class)
            ->assertTableActionVisible('view', $log)
            ->assertTableActionHidden('edit', $log)
            ->callTableAction('view', $log)
            ->assertOk()
            ->assertHasNoTableActionErrors();
    }
}
