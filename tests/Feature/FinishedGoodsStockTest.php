<?php

namespace Tests\Feature;

use App\Filament\Pages\FinishedGoodsStock;
use App\Filament\Resources\ProductionLogResource\Pages\ManageProductionLogs;
use App\Filament\Widgets\FgStockLevelWidget;
use App\Models\Customer;
use App\Models\DeliveryOrder;
use App\Models\ProductionLine;
use App\Models\ProductionLog;
use App\Models\SalesOrder;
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

        Livewire::test(FgStockLevelWidget::class)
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

        Livewire::test(ManageProductionLogs::class)
            ->assertTableActionVisible('view', $log)
            ->assertTableActionHidden('edit', $log)
            ->callTableAction('view', $log)
            ->assertOk()
            ->assertHasNoTableActionErrors();
    }

    /**
     * Buat Surat Jalan berstatus terkirim untuk satu item SO — kategori
     * produknya diwarisi dari Quotation lewat `sales_order_items.product_category`.
     */
    private function shipItem(string $category, float $quantity, float $weightKg, string $unit = 'PCS'): void
    {
        $customer = Customer::firstOrFail();

        $order = SalesOrder::create([
            'number' => 'SO/TEST/'.uniqid(),
            'customer_id' => $customer->id,
            'order_date' => now()->toDateString(),
            'status' => 'CONFIRMED',
            'total' => 0,
            'created_by' => auth()->id(),
        ]);

        $item = $order->items()->create([
            'description' => 'Item test '.$category,
            'product_category' => $category,
            'length_mm' => 2000,
            'width_mm' => 1000,
            'thickness_mm' => 20,
            'quantity' => $quantity,
            'unit' => $unit,
            'unit_price' => 0,
            'subtotal' => 0,
        ]);

        $delivery = DeliveryOrder::create([
            'number' => 'DO/TEST/'.uniqid(),
            'sales_order_id' => $order->id,
            'customer_id' => $customer->id,
            'delivery_date' => now()->toDateString(),
            'status' => 'SHIPPED',
        ]);

        $delivery->items()->create([
            'sales_order_item_id' => $item->id,
            'description' => $item->description,
            'quantity' => $quantity,
            'weight_kg' => $weightKg,
        ]);
    }

    public function test_pengiriman_sj_mengurangi_stok_barang_jadi(): void
    {
        $this->postedLog([
            'cell_mm' => 15,
            'length_mm' => 2000,
            'width_mm' => 1000,
            'thickness_mm' => 20,
        ], 600);

        $service = app(FinishedGoodsStockService::class);

        // Kirim 250 kg pada kategori BOARD (kategori dari Quotation/SO).
        $this->shipItem('BOARD', 100, 250.0);

        $bruto = $service->rows()->first();
        $netto = $service->netRows()->first();

        $this->assertEquals(600, $bruto['qty'], 'Rows bruto tidak boleh berubah oleh pengiriman.');

        // Rasio pengiriman = 250 / 1510 kg -> qty netto 600 × (1 − 0,1656) ≈ 500,66.
        $this->assertEqualsWithDelta(600 * (1 - 250 / 1510), $netto['qty'], 0.01);
        $this->assertEqualsWithDelta(1510 - 250, $netto['weight_kg'], 0.01);
        $this->assertSame('PCS', $service->shippedByCategory()->get('BOARD')['unit']);

        // Halaman & widget memakai angka netto.
        Livewire::test(FinishedGoodsStock::class)
            ->assertOk()
            ->assertSee('BOARD-2000X1000X20-C15');
    }

    public function test_pengiriman_pada_kategori_lain_tidak_mengurangi_kategori_lain(): void
    {
        $this->postedLog([
            'cell_mm' => 15,
            'length_mm' => 2000,
            'width_mm' => 1000,
            'thickness_mm' => 20,
        ], 600);

        $this->shipItem('EDGE_PROTECTOR', 5, 50.0);

        $service = app(FinishedGoodsStockService::class);

        $this->assertEquals(600, $service->netRows()->first()['qty']);
        $this->assertNotEmpty($service->shippedByCategory()->get('EDGE_PROTECTOR'));
        $this->assertNull($service->shippedByCategory()->get('BOARD'));
    }

    public function test_surat_jalan_draft_belum_mengurangi_stok(): void
    {
        $this->postedLog([
            'cell_mm' => 15,
            'length_mm' => 2000,
            'width_mm' => 1000,
            'thickness_mm' => 20,
        ], 600);

        $customer = Customer::firstOrFail();
        $order = SalesOrder::create([
            'number' => 'SO/TEST/'.uniqid(),
            'customer_id' => $customer->id,
            'order_date' => now()->toDateString(),
            'status' => 'CONFIRMED',
            'total' => 0,
            'created_by' => auth()->id(),
        ]);
        $item = $order->items()->create([
            'description' => 'Item draft',
            'product_category' => 'BOARD',
            'length_mm' => 2000,
            'width_mm' => 1000,
            'thickness_mm' => 20,
            'quantity' => 100,
            'unit' => 'PCS',
            'unit_price' => 0,
            'subtotal' => 0,
        ]);

        // Draft belum dihitung pengiriman.
        $delivery = DeliveryOrder::create([
            'number' => 'DO/TEST/'.uniqid(),
            'sales_order_id' => $order->id,
            'customer_id' => $customer->id,
            'delivery_date' => now()->toDateString(),
            'status' => 'DRAFT',
        ]);
        $delivery->items()->create([
            'sales_order_item_id' => $item->id,
            'description' => $item->description,
            'quantity' => 100,
            'weight_kg' => 250.0,
        ]);

        $service = app(FinishedGoodsStockService::class);

        $this->assertEmpty($service->shippedByCategory());
        $this->assertEquals(600, $service->netRows()->first()['qty']);
    }
}
