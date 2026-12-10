<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Material;
use App\Models\ProductionLine;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\WorkOrder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProductionLogAutoCalcTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'admin@honicel.co.id')->firstOrFail());
    }

    private function laminatingWorkOrder(): WorkOrder
    {
        $line = ProductionLine::where('code', 'LN-LAM-1')->firstOrFail();

        return WorkOrder::create([
            'number' => 'WO/AUTO/01',
            'description' => 'Auto test',
            'target_qty' => 10,
            'scheduled_date' => now()->toDateString(),
            'status' => 'APPROVED',
            'production_line_id' => $line->id,
            'unit' => 'PCS',
            'shift' => 'SHIFT_1',
            'calc_snapshot' => [
                'core_paper_gross_kg' => 100.5,
                'skin_paper_gross_kg' => 250.25,
                'glue_gross_kg' => 12.0,
            ],
        ]);
    }

    private function mountCreateForm()
    {
        return Livewire::test(\App\Filament\Resources\ProductionLogResource\Pages\ManageProductionLogs::class)
            ->mountAction('create');
    }

    public function test_pilih_spk_mengisi_spesifikasi_machine_data(): void
    {
        $wo = $this->laminatingWorkOrder();

        $component = $this->mountCreateForm();
        $component->set('mountedActionsData.0.work_order_id', $wo->id);

        $data = $component->get('mountedActionsData.0');

        $this->assertSame($wo->id, $data['work_order_id']);
        $this->assertSame('Mesin Laminating Lini 1', $data['machine_name']);
        $this->assertSame('SHIFT_1', $data['shift']);
        $this->assertSame(15, $data['machine_data']['cell_mm']);
        $this->assertSame(2440, $data['machine_data']['length_mm']);
        $this->assertSame(1220, $data['machine_data']['width_mm']);
        $this->assertSame(20, $data['machine_data']['thickness_mm']);
        $this->assertSame(200, $data['machine_data']['skin_gsm']);
    }

    public function test_pilih_spk_mengambil_ukuran_dan_material_dari_item_sales_order(): void
    {
        $line = ProductionLine::where('code', 'LN-LAM-1')->firstOrFail();
        $core = Material::where('paper_type', 'MEDIUM')->firstOrFail();
        $top = Material::where('paper_type', 'KRAFT')->firstOrFail();

        $order = SalesOrder::create([
            'number' => 'SO/AUTO/01',
            'customer_id' => Customer::firstOrFail()->id,
            'order_date' => now()->toDateString(),
            'status' => 'CONFIRMED',
        ]);

        $item = $order->items()->create([
            'description' => 'Board ukuran khusus',
            'product_category' => 'BOARD',
            'length_mm' => 2100,
            'width_mm' => 1100,
            'thickness_mm' => 25,
            'cell_size_mm' => 18,
            'roll_width_mm' => 1400,
            'core_paper_material_id' => $core->id,
            'top_paper_material_id' => $top->id,
            'bottom_paper_material_id' => $top->id,
            'quantity' => 10,
            'unit' => 'PCS',
        ]);

        $wo = WorkOrder::create([
            'number' => 'WO/AUTO/02',
            'sales_order_item_id' => $item->id,
            'description' => 'Auto test ukuran SPK',
            'target_qty' => 10,
            'scheduled_date' => now()->toDateString(),
            'status' => 'APPROVED',
            'production_line_id' => $line->id,
            'unit' => 'PCS',
            'shift' => 'SHIFT_1',
        ]);

        $component = $this->mountCreateForm();
        $component->set('mountedActionsData.0.work_order_id', $wo->id);

        $data = $component->get('mountedActionsData.0')['machine_data'];

        $this->assertEqualsWithDelta(18, (float) $data['cell_mm'], 0.0001);
        $this->assertEqualsWithDelta(2100, (float) $data['length_mm'], 0.0001);
        $this->assertEqualsWithDelta(1100, (float) $data['width_mm'], 0.0001);
        $this->assertEqualsWithDelta(25, (float) $data['thickness_mm'], 0.0001);
        $this->assertEqualsWithDelta((float) $top->gsm * 2, (float) $data['skin_gsm'], 0.0001);
        $this->assertSame((string) $core->id, (string) $data['core_material_id']);
        $this->assertSame((string) $top->id, (string) $data['top_material_id']);
        $this->assertSame((string) $top->id, (string) $data['bottom_material_id']);
    }

    public function test_pilih_spk_tidak_mengisi_pemakaian_bahan_aktual(): void
    {
        $wo = $this->laminatingWorkOrder();

        $component = $this->mountCreateForm();
        $component->set('mountedActionsData.0.work_order_id', $wo->id);

        $data = $component->get('mountedActionsData.0');

        // Rencana material SPK (calc_snapshot) tidak dipakai otomatis.
        $this->assertEqualsWithDelta(0, (float) $data['core_paper_used_kg'], 0.0001);
        $this->assertEqualsWithDelta(0, (float) $data['skin_paper_used_kg'], 0.0001);
        $this->assertEqualsWithDelta(0, (float) $data['glue_used_kg'], 0.0001);

        // Nilai aktual diisi manual oleh operator.
        $component->set('mountedActionsData.0.core_paper_used_kg', '100.5');
        $component->set('mountedActionsData.0.skin_paper_used_kg', '250.25');
        $component->set('mountedActionsData.0.glue_used_kg', '12');

        $data = $component->get('mountedActionsData.0');
        $this->assertEqualsWithDelta(100.5, (float) $data['core_paper_used_kg'], 0.0001);
        $this->assertEqualsWithDelta(250.25, (float) $data['skin_paper_used_kg'], 0.0001);
        $this->assertEqualsWithDelta(12.0, (float) $data['glue_used_kg'], 0.0001);
    }

    public function test_berat_fg_tidak_dihitung_otomatis_dari_good_qty(): void
    {
        $wo = $this->laminatingWorkOrder();

        $component = $this->mountCreateForm();
        $component->set('mountedActionsData.0.work_order_id', $wo->id);
        $component->set('mountedActionsData.0.good_qty', '10');

        $data = $component->get('mountedActionsData.0');
        $this->assertNull($data['good_weight_kg']);

        // Berat aktual diisi manual dan tidak ditimpa saat qty berubah.
        $component->set('mountedActionsData.0.good_weight_kg', '120.5');
        $component->set('mountedActionsData.0.good_qty', '20');

        $data = $component->get('mountedActionsData.0');
        $this->assertEqualsWithDelta(120.5, (float) $data['good_weight_kg'], 0.0001);
    }

    public function test_good_qty_mengurangi_sisa_target_pada_ringkasan_spk(): void
    {
        $wo = $this->laminatingWorkOrder();

        $component = $this->mountCreateForm();
        $component->set('mountedActionsData.0.work_order_id', $wo->id);
        $component->assertSee('10 PCS');

        $component->set('mountedActionsData.0.good_qty', '4');
        $component->assertSee('6 PCS');

        $component->set('mountedActionsData.0.good_qty', '12');
        $component->assertSee('0 PCS');
    }

    public function test_mass_balance_banner_menampilkan_total_input_output(): void
    {
        $wo = $this->laminatingWorkOrder();

        $component = $this->mountCreateForm();
        $component->set('mountedActionsData.0.work_order_id', $wo->id);
        $component->set('mountedActionsData.0.good_qty', '10');

        $component->assertSee('Pemakaian bahan aktual belum diisi');

        $component->set('mountedActionsData.0.core_paper_used_kg', '100.5');
        $component->set('mountedActionsData.0.skin_paper_used_kg', '250.25');
        $component->set('mountedActionsData.0.glue_used_kg', '12');

        $component->assertSee('Total Input Material: 362,75 Kg');
    }
}
