<?php

namespace Tests\Feature;

use App\Filament\Pages\CapacitySimulator;
use App\Filament\Pages\DowntimeReport;
use App\Filament\Pages\FinishedGoodsStock;
use App\Filament\Pages\HppCalculator;
use App\Filament\Pages\OeeReport;
use App\Filament\Pages\ProductionCalculator;
use App\Filament\Pages\ProductionReport;
use App\Filament\Pages\Traceability;
use App\Models\ProductionLine;
use App\Models\ProductionLog;
use App\Models\User;
use App\Models\WorkOrder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReportExportTest extends TestCase
{
    use RefreshDatabase;

    private ProductionLine $line;

    private WorkOrder $workOrder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'admin@honicel.co.id')->firstOrFail());

        $this->line = ProductionLine::create([
            'code' => 'ECK-EXPORT',
            'name' => 'Mesin ECK Ekspor',
            'process_type' => 'ECK',
            'speed_avg' => 400,
        ]);

        $this->workOrder = WorkOrder::create([
            'number' => 'WO/EXPORT/ECK',
            'description' => 'SPK uji ekspor laporan',
            'target_qty' => 1000,
            'scheduled_date' => '2026-12-05',
            'production_line_id' => $this->line->id,
            'unit' => 'PCS',
            'shift' => 'SHIFT_1',
            'status' => 'APPROVED',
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
            'machine_name' => $this->line->name,
            'good_qty' => 4000,
            'good_weight_kg' => 100,
            'core_paper_used_kg' => 100,
            'run_minutes' => 400,
            'status' => 'POSTED',
            'posted_at' => now(),
        ], $attributes));
    }

    public function test_oee_dapat_diekspor_ke_excel_dan_pdf(): void
    {
        $this->log();

        Livewire::test(OeeReport::class)
            ->set('anchor', '2026-12-05')
            ->call('exportExcel')
            ->assertFileDownloaded();

        Livewire::test(OeeReport::class)
            ->set('anchor', '2026-12-05')
            ->call('exportPdf')
            ->assertFileDownloaded();
    }

    public function test_rekap_produksi_dan_downtime_dapat_diekspor(): void
    {
        $this->log(['downtime_minutes' => 80, 'issue_notes' => 'Pisau aus di ECK']);

        Livewire::test(ProductionReport::class)
            ->set('anchor', '2026-12-05')
            ->call('exportExcel')
            ->assertFileDownloaded();

        Livewire::test(ProductionReport::class)
            ->set('anchor', '2026-12-05')
            ->call('exportPdf')
            ->assertFileDownloaded();

        Livewire::test(DowntimeReport::class)
            ->set('anchor', '2026-12-05')
            ->call('exportExcel')
            ->assertFileDownloaded();

        Livewire::test(DowntimeReport::class)
            ->set('anchor', '2026-12-05')
            ->call('exportPdf')
            ->assertFileDownloaded();
    }

    /** Halaman simulasi, kalkulator, stok, dan lacak batch juga punya ekspor Excel/PDF. */
    public function test_simulasi_kapasitas_dapat_diekspor(): void
    {
        Livewire::test(CapacitySimulator::class)
            ->call('exportExcel')
            ->assertFileDownloaded();

        Livewire::test(CapacitySimulator::class)
            ->call('exportPdf')
            ->assertFileDownloaded();
    }

    public function test_lacak_batch_dapat_diekspor(): void
    {
        Livewire::test(Traceability::class)
            ->set('query', 'ECK')
            ->call('exportExcel')
            ->assertFileDownloaded();

        Livewire::test(Traceability::class)
            ->set('query', 'ECK')
            ->call('exportPdf')
            ->assertFileDownloaded();
    }

    public function test_kalkulator_hpp_dapat_diekspor(): void
    {
        Livewire::test(HppCalculator::class)
            ->call('exportExcel')
            ->assertFileDownloaded();

        Livewire::test(HppCalculator::class)
            ->call('exportPdf')
            ->assertFileDownloaded();
    }

    public function test_kalkulator_produksi_dapat_diekspor(): void
    {
        Livewire::test(ProductionCalculator::class)
            ->call('exportExcel')
            ->assertFileDownloaded();

        Livewire::test(ProductionCalculator::class)
            ->call('exportPdf')
            ->assertFileDownloaded();
    }

    public function test_stok_barang_jadi_dapat_diekspor(): void
    {
        Livewire::test(FinishedGoodsStock::class)
            ->call('exportExcel')
            ->assertFileDownloaded();

        Livewire::test(FinishedGoodsStock::class)
            ->call('exportPdf')
            ->assertFileDownloaded();
    }

    public function test_pareto_mengelompokkan_catatan_sama_pada_mesin_yang_sama(): void
    {
        $this->log(['downtime_minutes' => 60, 'issue_notes' => 'Pisau aus']);
        $this->log(['shift' => 'SHIFT_2', 'downtime_minutes' => 30, 'issue_notes' => '  pisau AUS ']);
        $this->log(['shift' => 'SHIFT_3', 'downtime_minutes' => 10, 'issue_notes' => 'Belt putus']);
        $this->log(['machine_name' => 'Mesin ECK Lain', 'downtime_minutes' => 20, 'issue_notes' => 'Pisau aus']);
        $this->log(['machine_name' => 'Mesin ECK Tanpa Catatan', 'downtime_minutes' => 5]);

        $component = Livewire::test(DowntimeReport::class)
            ->set('anchor', '2026-12-05')
            ->assertOk();

        $pareto = $component->instance()->pareto;

        $this->assertCount(3, $pareto);
        $this->assertSame('Pisau aus', $pareto[0]['issue']);
        $this->assertSame($this->line->name, $pareto[0]['machine']);
        $this->assertSame(2, $pareto[0]['count']);
        $this->assertEqualsWithDelta(90, $pareto[0]['minutes'], 0.0001);
        // Porsi dihitung dari downtime yang punya catatan (60+30+10+20 = 120 menit).
        $this->assertEqualsWithDelta(90 / 120, $pareto[0]['share'], 0.0001);
        $this->assertEqualsWithDelta(90 / 120, $pareto[0]['cumulative'], 0.0001);
        $this->assertEqualsWithDelta(1.0, $pareto[2]['cumulative'], 0.0001);

        $this->assertSame(1, $component->instance()->paretoMissing);
    }
}
