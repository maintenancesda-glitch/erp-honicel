<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\DeliveryOrder;
use App\Models\Material;
use App\Models\Product;
use App\Models\ProductionLog;
use App\Models\Quotation;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\QuotationService;
use App\Services\SalesOrderService;
use App\Services\WorkOrderService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManufacturingFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'admin@honicel.co.id')->firstOrFail());
    }

    public function test_alur_quotation_sampai_pengiriman(): void
    {
        $customer = Customer::firstOrFail();
        $core = Material::where('paper_type', 'MEDIUM')->where('gsm', 140)->firstOrFail();
        $top = Material::where('paper_type', 'KRAFT')->where('gsm', 200)->firstOrFail();
        $glue = Material::where('category', 'GLUE')->firstOrFail();
        $product = Product::where('category', 'BOARD')->firstOrFail();

        $quotation = Quotation::create([
            'number' => 'QT/TEST/01',
            'customer_id' => $customer->id,
            'quote_date' => now(),
            'valid_until' => now()->addDays(30),
            'status' => 'SENT',
            'tax_percentage' => 11,
            'discount_percentage' => 0,
        ]);

        $quotation->items()->create([
            'product_id' => $product->id,
            'description' => 'Honeycomb Board BL 20mm',
            'product_category' => 'BOARD',
            'length_mm' => 2000,
            'width_mm' => 1200,
            'thickness_mm' => 20,
            'cell_code' => 'BL',
            'cell_size_mm' => 15,
            'roll_width_mm' => 1300,
            'core_paper_material_id' => $core->id,
            'top_paper_material_id' => $top->id,
            'bottom_paper_material_id' => $top->id,
            'glue_material_id' => $glue->id,
            'quantity' => 10,
            'unit' => 'PCS',
            'component_per_set' => 1,
            'waste_percentage' => 10,
            'margin_percentage' => 25,
        ]);

        $quotation = app(QuotationService::class)->recalculate($quotation);
        $this->assertGreaterThan(0, (float) $quotation->items->first()->est_total_weight_kg);
        $this->assertGreaterThan(0, (float) $quotation->total);

        // Quotation -> Sales Order
        $order = app(SalesOrderService::class)->createFromQuotation($quotation);
        $this->get(route('quotations.pdf', $quotation))->assertOk();

        $this->assertSame('CONVERTED', $quotation->refresh()->status);
        $this->assertCount(1, $order->items);

        /** @var SalesOrderItem $soItem */
        $soItem = $order->items->first();
        $this->assertGreaterThan(0, (float) $soItem->total_weight_kg);

        // Stock bahan baku masuk lewat ledger
        $inventory = app(InventoryService::class);
        foreach ([[$core, 1000], [$top, 1000], [$glue, 500]] as [$material, $weight]) {
            $inventory->record('MATERIAL', $material->id, 'IN', $weight, $weight, $material->unit_id, 'TEST', null, null, 'Stok awal uji');
        }

        // Sales Order -> SPK
        $workOrder = app(WorkOrderService::class)->createFromSalesOrderItem($soItem, [
            'target_qty' => 10,
            'unit' => 'PCS',
            'sdm_count' => 4,
        ]);

        $this->assertSame('APPROVED', $workOrder->status);
        $this->get(route('work-orders.pdf', $workOrder))->assertOk();
        $this->assertGreaterThan(0, $workOrder->materials()->count());
        $this->assertGreaterThan(0, (float) $workOrder->est_material_kg);

        // Laporan produksi -> posting (potong bahan + tambah FG)
        $log = ProductionLog::create([
            'work_order_id' => $workOrder->id,
            'log_date' => now(),
            'shift' => 'SHIFT_1',
            'leader_name' => 'Wayan',
            'good_qty' => 10,
            'reject_qty' => 0,
            'good_weight_kg' => (float) $soItem->total_weight_kg,
            'core_paper_used_kg' => (float) $workOrder->calc_snapshot['core_paper_gross_kg'],
            'skin_paper_used_kg' => (float) $workOrder->calc_snapshot['skin_paper_gross_kg'],
            'glue_used_kg' => (float) $workOrder->calc_snapshot['glue_gross_kg'],
            'diff_reason' => 'Selisih karena input memakai estimasi gross bahan sedangkan output FG net (tanpa waste yang sebenarnya).',
            'status' => 'DRAFT',
        ]);

        app(WorkOrderService::class)->postProductionLog($log);

        $this->assertSame('POSTED', $log->refresh()->status);
        $this->assertSame(10.0, (float) $workOrder->refresh()->produced_qty);
        $this->assertDatabaseHas('stock_movements', [
            'item_type' => 'MATERIAL', 'type' => 'PRODUCTION_USE', 'reference_type' => 'WO',
        ]);
        $this->assertDatabaseHas('stock_movements', [
            'item_type' => 'PRODUCT', 'type' => 'PRODUCTION_OUTPUT', 'item_id' => $product->id,
        ]);
        $this->assertEqualsWithDelta(10, $product->stockQty(), 0.001);

        // Surat jalan -> potong stok produk & update SO
        $delivery = DeliveryOrder::create([
            'number' => 'DO/TEST/01',
            'sales_order_id' => $order->id,
            'customer_id' => $customer->id,
            'delivery_date' => now(),
            'total_weight_kg' => (float) $soItem->total_weight_kg,
            'status' => 'DRAFT',
        ]);

        $delivery->items()->create([
            'sales_order_item_id' => $soItem->id,
            'product_id' => $product->id,
            'description' => $soItem->description,
            'quantity' => 10,
            'weight_kg' => (float) $soItem->total_weight_kg,
        ]);

        $inventory->postDeliveryOrder($delivery);

        $this->assertSame('SHIPPED', $delivery->refresh()->status);
        $this->get(route('delivery-orders.pdf', $delivery))->assertOk();
        $this->assertEqualsWithDelta(0, $product->stockQty(), 0.001);
        $this->assertSame('COMPLETED', $order->refresh()->status);
    }

    public function test_spk_selesai_sebagian_menyinkronkan_status_dan_sisa_qty_sales_order(): void
    {
        $customer = Customer::firstOrFail();
        $product = Product::where('category', 'BOARD')->firstOrFail();

        $order = SalesOrder::create([
            'number' => 'SO/TEST/PARTIAL',
            'customer_id' => $customer->id,
            'order_date' => now(),
            'status' => 'CONFIRMED',
            'total' => 0,
        ]);

        $item = $order->items()->create([
            'product_id' => $product->id,
            'description' => 'Honeycomb Board uji partial',
            'product_category' => 'BOARD',
            'length_mm' => 2000,
            'width_mm' => 1200,
            'thickness_mm' => 20,
            'quantity' => 10,
            'unit' => 'PCS',
            'waste_percentage' => 10,
        ]);

        $workOrder = app(WorkOrderService::class)->createFromSalesOrderItem($item, [
            'target_qty' => 10,
            'unit' => 'PCS',
        ]);

        $log = ProductionLog::create([
            'work_order_id' => $workOrder->id,
            'log_date' => now(),
            'shift' => 'SHIFT_1',
            'leader_name' => 'Wayan',
            'machine_name' => 'Mesin Laminating',
            'good_qty' => 4,
            'reject_qty' => 0,
            'good_weight_kg' => 96,
            'core_paper_used_kg' => 100,
            'trim_weight_kg' => 4,
            'status' => 'DRAFT',
        ]);

        app(WorkOrderService::class)->postProductionLog($log);

        $this->assertSame('PARTIAL', $workOrder->refresh()->status);
        $this->assertSame('IN_PRODUCTION', $order->refresh()->status);
        $this->assertSame(4.0, (float) $item->refresh()->produced_quantity);
        $this->assertSame(6.0, (float) $item->remainingToProduceQty());

        // SPK berikutnya otomatis memakai sisa qty produksi, bukan qty order penuh.
        $nextWorkOrder = app(WorkOrderService::class)->createFromSalesOrderItem($item->refresh(), []);
        $this->assertSame(6.0, (float) $nextWorkOrder->target_qty);
    }

    public function test_mutasi_stok_tercatat_meski_item_tanpa_produk_master(): void
    {
        $customer = Customer::firstOrFail();
        $product = Product::where('category', 'BOARD')->firstOrFail();

        // Item SO tanpa product_id — seperti data nyata: alur Quotation tidak
        // menempelkan produk master ke item.
        $order = SalesOrder::create([
            'number' => 'SO/TEST/NO-PRODUCT',
            'customer_id' => $customer->id,
            'order_date' => now(),
            'status' => 'CONFIRMED',
            'total' => 0,
        ]);

        $item = $order->items()->create([
            'description' => 'Honeycomb Board 2000x1000x20',
            'product_category' => 'BOARD',
            'length_mm' => 2000,
            'width_mm' => 1000,
            'thickness_mm' => 20,
            'quantity' => 10,
            'unit' => 'PCS',
            'waste_percentage' => 10,
        ]);

        $this->assertNull($item->product_id);

        $workOrder = app(WorkOrderService::class)->createFromSalesOrderItem($item, [
            'target_qty' => 10,
            'unit' => 'PCS',
        ]);
        $this->assertNull($workOrder->product_id);

        $log = ProductionLog::create([
            'work_order_id' => $workOrder->id,
            'log_date' => now(),
            'shift' => 'SHIFT_1',
            'leader_name' => 'Wayan',
            'machine_name' => 'Mesin Laminating',
            'good_qty' => 10,
            'reject_qty' => 0,
            'good_weight_kg' => 96,
            'core_paper_used_kg' => 100,
            'trim_weight_kg' => 4,
            'status' => 'DRAFT',
        ]);

        app(WorkOrderService::class)->postProductionLog($log);

        // IN tercatat lewat produk wakil hasil resolve kategori item SO.
        $this->assertSame('POSTED', $log->refresh()->status);
        $this->assertSame($product->id, (int) $workOrder->refresh()->product_id);
        $this->assertDatabaseHas('stock_movements', [
            'item_type' => 'PRODUCT', 'type' => 'PRODUCTION_OUTPUT', 'item_id' => $product->id,
        ]);

        // Kirim Surat Jalan — item juga tanpa product_id.
        $delivery = DeliveryOrder::create([
            'number' => 'DO/TEST/NO-PRODUCT',
            'sales_order_id' => $order->id,
            'customer_id' => $customer->id,
            'delivery_date' => now(),
            'status' => 'DRAFT',
        ]);

        $delivery->items()->create([
            'sales_order_item_id' => $item->id,
            'description' => $item->description,
            'quantity' => 10,
            'weight_kg' => 96,
        ]);

        $this->assertNull($delivery->items()->first()->product_id);

        app(InventoryService::class)->postDeliveryOrder($delivery->refresh());

        $this->assertSame('SHIPPED', $delivery->refresh()->status);
        $this->assertSame($product->id, (int) $delivery->items()->first()->product_id);
        $this->assertDatabaseHas('stock_movements', [
            'item_type' => 'PRODUCT', 'type' => 'OUT', 'reference_type' => 'DO', 'reference_id' => $delivery->id,
        ]);

        // IN 10 − OUT 10 = 0 (produk BOARD bersatuan PCS, tanpa konversi).
        $this->assertEqualsWithDelta(0.0, $product->stockQty(), 0.001);
    }
}
