<?php

namespace Tests\Feature;

use App\Filament\Resources\CustomerPurchaseOrderResource\Pages\ManageCustomerPurchaseOrders;
use App\Filament\Widgets\OpenPoSummaryWidget;
use App\Filament\Widgets\PocustomerStatusSummary;
use App\Filament\Widgets\PoProgressWidget;
use App\Models\Customer;
use App\Models\CustomerPurchaseOrder;
use App\Models\DeliveryOrder;
use App\Models\Product;
use App\Models\ProductionLine;
use App\Models\SalesOrderItem;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\CustomerPurchaseOrderStatusService;
use App\Services\InventoryService;
use App\Services\SalesOrderService;
use App\Services\WorkOrderService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Tes progres bertahap PO Customer: sisa produksi dari SPK, riwayat
 * "Kirim ke-N" dengan sisa berjalan, status otomatis per tahap, dan
 * tampilan kolom progres di tabel PO serta widget dashboard.
 */
class CustomerPurchaseOrderProgressTest extends TestCase
{
    use RefreshDatabase;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'admin@honicel.co.id')->firstOrFail());

        $this->product = Product::create([
            'sku' => 'FG-TEST-PROGRES',
            'name' => 'Honeycomb Board CL 20mm Progres',
            'category' => 'CORE',
            'unit_id' => Unit::where('code', 'PCS')->firstOrFail()->id,
            'length_mm' => 1000,
            'width_mm' => 1600,
            'thickness_mm' => 20,
            'cell_size_mm' => 21,
            'std_selling_price' => 100000,
            'is_active' => true,
        ]);
    }

    private function makePo(float $qty = 100): CustomerPurchaseOrder
    {
        $po = CustomerPurchaseOrder::create([
            'number' => 'PO/PROGRES/'.uniqid(),
            'customer_id' => Customer::firstOrFail()->id,
            'order_date' => now(),
            'requested_delivery_date' => now()->addDays(7),
            'status' => 'PENDING',
        ]);

        $po->items()->create([
            'product_id' => $this->product->id,
            'description' => 'Honeycomb Board CL 20mm',
            'item_type' => 'HONEYCOMB',
            'cell_code' => 'CL',
            'length_mm' => 1000,
            'width_mm' => 1600,
            'thickness_mm' => 20,
            'quantity' => $qty,
            'unit' => 'PCS',
            'unit_price' => 100000,
        ]);

        return $po->refresh();
    }

    private function addStock(float $qty): void
    {
        app(InventoryService::class)->record(
            'PRODUCT', $this->product->id, 'PRODUCTION_OUTPUT', $qty, null,
            $this->product->unit_id, 'WO', null, null, 'Hasil produksi uji progres'
        );
    }

    private function postDelivery(CustomerPurchaseOrder $po, SalesOrderItem $soItem, float $qty): void
    {
        $order = DeliveryOrder::create([
            'number' => 'DO/PROGRES/'.uniqid(),
            'sales_order_id' => $soItem->sales_order_id,
            'customer_purchase_order_id' => $po->id,
            'customer_id' => $po->customer_id,
            'delivery_date' => now(),
            'status' => 'DRAFT',
        ]);

        $order->items()->create([
            'sales_order_item_id' => $soItem->id,
            'product_id' => $soItem->product_id,
            'description' => $soItem->description,
            'quantity' => $qty,
            'weight_kg' => 0,
        ]);

        app(InventoryService::class)->postDeliveryOrder($order->refresh());
    }

    public function test_produced_qty_dan_sisa_produksi_per_item_dan_po(): void
    {
        $po = $this->makePo(100);
        $order = app(SalesOrderService::class)->createFromCustomerPurchaseOrder($po->fresh());
        $soItem = $order->items->first();

        $this->assertSame(0.0, $po->fresh()->producedQuantity());
        $this->assertSame(100.0, $po->fresh()->remainingToProduceQty());
        $this->assertSame(0.0, $po->fresh()->productionProgress());

        $soItem->update(['produced_quantity' => 30]);

        $po->refresh();
        $this->assertSame(30.0, $po->producedQuantity());
        $this->assertSame(70.0, $po->remainingToProduceQty());
        $this->assertEqualsWithDelta(30.0, $po->productionProgress(), 0.001);

        $item = $po->items->first();
        $this->assertSame(30.0, $item->producedQty());
        $this->assertSame(70.0, $item->remainingToProduceQty());
    }

    public function test_status_otomatis_berpindah_mengikuti_tahapan(): void
    {
        // 1. PO baru, stok kosong, belum ada SO -> Tidak Ada Material.
        $po = $this->makePo(100);
        $this->assertSame('NO_MATERIAL', $po->fresh()->status);

        // 2. Stok FG mencukupi -> material siap, tinggal kirim.
        $this->addStock(120);
        $this->assertSame('READY', $po->fresh()->status);

        // 3. Masuk Sales Order -> On Progress (dalam pengerjaan).
        $order = app(SalesOrderService::class)->createFromCustomerPurchaseOrder($po->fresh());
        $this->assertSame('ON_PROGRESS', $po->fresh()->status);

        // 4. Produksi penuh lewat hook SPK -> Ready (siap kirim).
        $workOrder = $this->makeWorkOrder($order->items->first(), 100);
        app(WorkOrderService::class)->syncSalesOrder($workOrder);
        $this->assertSame('READY', $po->fresh()->status);
        $this->assertSame(100.0, (float) $order->items->first()->fresh()->produced_quantity);

        // 5. Kirim sebagian -> tetap Ready (produksi selesai, sisa kirim).
        $this->postDelivery($po, $order->items->first(), 60);
        $this->assertSame('READY', $po->fresh()->status);

        // 6. Kirim penuh -> Sudah Kirim.
        $this->postDelivery($po, $order->items->first()->fresh(), 40);
        $this->assertSame('SHIPPED', $po->fresh()->status);
        $this->assertSame('CLOSED', $po->fresh()->fulfillment_status);
    }

    public function test_hold_dan_cancelled_tidak_ditimpa_status_otomatis(): void
    {
        $po = $this->makePo(100);
        $po->update(['status' => 'HOLD']);

        app(CustomerPurchaseOrderStatusService::class)->syncAutoStatus($po->fresh());
        $this->assertSame('HOLD', $po->fresh()->status);

        // Perubahan item memicu sync penuh lewat observer, tetap tidak ditimpa.
        $po->items()->first()->update(['quantity' => 110]);
        $this->assertSame('HOLD', $po->fresh()->status);

        $po->update(['status' => 'CANCELLED']);
        $po->items()->first()->update(['quantity' => 120]);
        $this->assertSame('CANCELLED', $po->fresh()->status);
    }

    public function test_riwayat_kirim_bertahap_dengan_sisa_berjalan(): void
    {
        $po = $this->makePo(100);
        $this->addStock(150);
        $order = app(SalesOrderService::class)->createFromCustomerPurchaseOrder($po->fresh());
        $soItem = $order->items->first();

        $this->assertSame([], $po->fresh()->shipments());

        $this->postDelivery($po, $soItem, 40);
        $this->postDelivery($po, $soItem->fresh(), 35);

        $po->refresh();
        $shipments = $po->shipments();

        $this->assertCount(2, $shipments);
        $this->assertSame(1, $shipments[0]['seq']);
        $this->assertSame(40.0, $shipments[0]['qty']);
        $this->assertSame(60.0, $shipments[0]['remaining_after']);
        $this->assertSame(2, $shipments[1]['seq']);
        $this->assertSame(35.0, $shipments[1]['qty']);
        $this->assertSame(25.0, $shipments[1]['remaining_after']);

        $tooltip = $po->shipmentsTooltip();
        $this->assertStringContainsString('Kirim ke-1', $tooltip);
        $this->assertStringContainsString('Kirim ke-2', $tooltip);
        $this->assertStringContainsString('sisa 25', $tooltip);

        $sentence = $po->progressSentence();
        $this->assertStringContainsString('Sudah kirim 75', $sentence);
        $this->assertStringContainsString('kurang 25', $sentence);
        $this->assertStringContainsString('produksi 0/100 PCS', $sentence);
    }

    public function test_tabel_po_dan_widget_dashboard_menampilkan_progres(): void
    {
        $po = $this->makePo(100);
        $this->addStock(150);
        $order = app(SalesOrderService::class)->createFromCustomerPurchaseOrder($po->fresh());
        $this->postDelivery($po, $order->items->first(), 40);

        Livewire::test(ManageCustomerPurchaseOrders::class)
            ->assertOk()
            ->assertSee('Progres Produksi')
            ->assertSee('Progres Kirim')
            ->assertSee('Sisa Produksi')
            ->assertSee('Status Progress');

        Livewire::test(PoProgressWidget::class)
            ->assertOk()
            ->assertSee($po->number);

        Livewire::test(OpenPoSummaryWidget::class)->assertOk();
        Livewire::test(PocustomerStatusSummary::class)->assertOk();
    }

    private function makeWorkOrder(SalesOrderItem $soItem, float $producedQty): WorkOrder
    {
        $line = ProductionLine::create([
            'code' => 'ECK-PROGRES',
            'name' => 'Mesin ECK Progres',
            'process_type' => 'ECK',
            'speed_avg' => 400,
        ]);

        return WorkOrder::create([
            'number' => 'WO/PROGRES/'.uniqid(),
            'sales_order_item_id' => $soItem->id,
            'description' => 'SPK uji progres PO',
            'target_qty' => 100,
            'produced_qty' => $producedQty,
            'production_line_id' => $line->id,
            'unit' => 'PCS',
            'shift' => 'SHIFT_1',
            'scheduled_date' => now()->toDateString(),
            'status' => 'APPROVED',
        ]);
    }
}
