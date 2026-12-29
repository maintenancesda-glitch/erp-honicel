<?php

namespace Tests\Feature;

use App\Filament\Pages\PressBsReport;
use App\Models\PressBsForm;
use App\Models\ProductionLine;
use App\Models\ProductionLog;
use App\Models\User;
use App\Models\WorkOrder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Laporan Press BS: total sampah yang wajib dipress, hasil ball, dan
 * antreannya.
 *
 * Sisi waste memakai aturan yang sama dengan panel Waste/BS halaman OEE
 * (OeeService::wasteBreakdown), sedangkan sisi ball dihitung dari Form
 * Press BS yang diisi manual operator.
 */
class PressBsReportTest extends TestCase
{
    use RefreshDatabase;

    private ProductionLine $eckLine;

    private ProductionLine $sikuLine;

    private WorkOrder $eckWorkOrder;

    private WorkOrder $sikuWorkOrder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'admin@honicel.co.id')->firstOrFail());

        $this->eckLine = ProductionLine::create([
            'code' => 'ECK-PRESS-REPORT',
            'name' => 'Mesin ECK Press Report',
            'process_type' => 'ECK',
            'speed_avg' => 400,
            'efficiency_pct' => 80,
            'hours_per_day' => 8,
            'standard_sdm' => 2,
        ]);

        $this->sikuLine = ProductionLine::create([
            'code' => 'SIKU-PRESS-REPORT',
            'name' => 'Mesin Siku Press Report',
            'process_type' => 'ANGLEBOARD',
            'speed_avg' => 11,
            'efficiency_pct' => 80,
            'hours_per_day' => 8,
            'standard_sdm' => 2,
        ]);

        $this->eckWorkOrder = $this->workOrder('WO/PRESS/ECK', $this->eckLine, 'SPK papan');
        $this->sikuWorkOrder = $this->workOrder('WO/PRESS/SIKU', $this->sikuLine, 'SPK siku');
    }

    public function test_ringkasan_total_sampah_dan_hasil_ball(): void
    {
        // ECK: 12 kg waste wajib press + core 100 kg x 1,2% = 1,2 kg curah.
        $this->log($this->eckWorkOrder, $this->eckLine->name, [
            'setup_weight_kg' => 7,
            'trim_weight_kg' => 3,
            'reject_weight_kg' => 2,
            'core_paper_used_kg' => 100,
        ]);

        // Siku: 10 kg waste tetap curah, bukan bahan press.
        $this->log($this->sikuWorkOrder, $this->sikuLine->name, [
            'setup_weight_kg' => 6,
            'trim_weight_kg' => 4,
        ]);

        // Ball hasil press: diisi manual lewat Form Press BS (4 bal / 20 kg).
        $this->form([[5], [5], [5], [5]]);

        $summary = Livewire::test(PressBsReport::class)
            ->set('anchor', '2026-12-05')
            ->assertOk()
            ->assertSee('Laporan Press BS')
            ->instance()->summary;

        $this->assertEqualsWithDelta(12, $summary['pressable_kg'], 0.0001);
        $this->assertEqualsWithDelta(10, $summary['siku_kg'], 0.0001);
        $this->assertEqualsWithDelta(1.2, $summary['core_kg'], 0.0001);
        $this->assertEqualsWithDelta(11.2, $summary['curah_kg'], 0.0001);
        $this->assertEqualsWithDelta(20, $summary['pressed_kg'], 0.0001);
        $this->assertEqualsWithDelta(4, $summary['pressed_balls'], 0.0001);
        $this->assertEqualsWithDelta(0, $summary['unpressed_kg'], 0.0001);
        $this->assertEqualsWithDelta(23.2, $summary['total_waste_kg'], 0.0001);
        $this->assertEqualsWithDelta(5, $summary['kg_per_ball'], 0.0001);
        $this->assertSame(1, $summary['press_forms']);
    }

    public function test_antrean_waste_yang_belum_dipress_dihitung(): void
    {
        $this->log($this->eckWorkOrder, $this->eckLine->name, [
            'setup_weight_kg' => 30,
            'trim_weight_kg' => 20,
        ]);

        // Form Press BS: 2 bal @ 7,5 kg = 15 kg.
        $this->form([[7.5], [7.5]]);

        $component = Livewire::test(PressBsReport::class)->set('anchor', '2026-12-05')->assertOk();

        $summary = $component->instance()->summary;
        $this->assertEqualsWithDelta(50, $summary['pressable_kg'], 0.0001);
        $this->assertEqualsWithDelta(35, $summary['unpressed_kg'], 0.0001);
        $this->assertEqualsWithDelta(0.3, $summary['progress'], 0.0001);

        $daily = collect($component->instance()->dailyRows);
        $this->assertCount(1, $daily);
        $this->assertEqualsWithDelta(50, $daily[0]['cum_pressable_kg'], 0.0001);
        $this->assertEqualsWithDelta(15, $daily[0]['cum_pressed_kg'], 0.0001);
        $this->assertEqualsWithDelta(35, $daily[0]['queue_kg'], 0.0001);

        // Rincian press hanya memuat Form Press BS.
        $pressRows = collect($component->instance()->pressRows);
        $this->assertCount(1, $pressRows);
        $this->assertEquals(2, $pressRows[0]['balls']);
        $this->assertEqualsWithDelta(15, $pressRows[0]['kg'], 0.0001);
        $this->assertSame('Operator Press', $pressRows[0]['operator']);

        // Waste masuk per mesin hanya memuat laporan non-press.
        $wasteRows = collect($component->instance()->wasteRows);
        $this->assertCount(1, $wasteRows);
        $this->assertSame('ECK', $wasteRows[0]['process']);
    }

    public function test_dapat_diekspor_ke_excel_dan_pdf(): void
    {
        $this->form([[10], [10]]);

        Livewire::test(PressBsReport::class)
            ->set('anchor', '2026-12-05')
            ->call('exportExcel')
            ->assertFileDownloaded();

        Livewire::test(PressBsReport::class)
            ->set('anchor', '2026-12-05')
            ->call('exportPdf')
            ->assertFileDownloaded();
    }

    /** Laporan hanya untuk pengguna yang memantau kinerja produksi. */
    public function test_hanya_terbuka_untuk_pengguna_laporan(): void
    {
        $this->assertTrue(PressBsReport::canAccess());

        $this->actingAs(User::where('email', 'manager1@honicel.co.id')->firstOrFail());
        $this->assertTrue(PressBsReport::canAccess());

        $this->actingAs(User::where('email', 'ppic1@honicel.co.id')->firstOrFail());
        $this->assertFalse(PressBsReport::canAccess());
    }

    /**
     * Buat Form Press BS berisi beberapa bal.
     *
     * @param  array<int, array{0: float, 1?: string}>  $weights  [[kg, keterangan?], ...]
     * @param  array<string, mixed>  $attributes
     */
    private function form(array $weights, array $attributes = []): PressBsForm
    {
        return PressBsForm::create(array_merge([
            'log_date' => '2026-12-05',
            'shift' => 'SHIFT_1',
            'machine_name' => 'Press BS 1',
            'operator_name' => 'Operator Press',
            'ball_weights' => array_map(
                fn (array $row) => ['kg' => $row[0], 'note' => (string) ($row[1] ?? '')],
                $weights,
            ),
        ], $attributes));
    }

    private function workOrder(string $number, ProductionLine $line, string $description): WorkOrder
    {
        return WorkOrder::create([
            'number' => $number,
            'description' => $description,
            'target_qty' => 100,
            'produced_qty' => 0,
            'unit' => 'PCS',
            'scheduled_date' => '2026-12-05',
            'shift' => 'SHIFT_1',
            'production_line_id' => $line->id,
            'status' => 'IN_PROGRESS',
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function log(WorkOrder $workOrder, string $machineName, array $attributes = []): ProductionLog
    {
        return ProductionLog::create(array_merge([
            'work_order_id' => $workOrder->id,
            'log_date' => '2026-12-05',
            'shift' => 'SHIFT_1',
            'leader_name' => 'Wayan',
            'machine_name' => $machineName,
            'good_qty' => 0,
            'good_weight_kg' => 0,
            'status' => 'POSTED',
            'posted_at' => now(),
        ], $attributes));
    }
}
