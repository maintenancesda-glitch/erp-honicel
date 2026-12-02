<?php

namespace Tests\Feature;

use App\Filament\Resources\CustomerPurchaseOrderResource\Pages\ManageCustomerPurchaseOrders;
use App\Models\Customer;
use App\Models\CustomerPurchaseOrder;
use App\Models\DeliveryOrder;
use App\Models\Product;
use App\Models\SalesOrderItem;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Services\CustomerPurchaseOrderStatusService;
use App\Services\InventoryService;
use App\Services\SalesOrderService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class CustomerPurchaseOrderStatusSyncTest extends TestCase
{
    use RefreshDatabase;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'admin@honicel.co.id')->firstOrFail());

        $this->product = Product::create([
            'sku' => 'FG-TEST-CL-20',
            'name' => 'Honeycomb Board CL 20mm 1000x1600',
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
            'number' => 'PO/TEST/'.uniqid(),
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
            $this->product->unit_id, 'WO', null, null, 'Hasil produksi uji'
        );
    }

    public function test_stok_kurang_menjadi_produksi_dan_masuk_antrean(): void
    {
        $po = $this->makePo(100);
        $item = $po->items->first();

        $this->assertSame('PRODUKSI', $item->fresh()->stock_status);
        $this->assertSame('OPEN', $item->fresh()->fulfillment_status);
        $this->assertSame(100.0, (float) $item->fresh()->shortage_qty);
        $this->assertSame('PRODUKSI', $po->fresh()->stock_status);
        $this->assertSame('OPEN', $po->fresh()->fulfillment_status);
    }

    public function test_hasil_produksi_menambah_stok_dan_mengubah_status_menjadi_fg(): void
    {
        $po = $this->makePo(100);
        $this->assertSame('PRODUKSI', $po->items->first()->fresh()->stock_status);

        $this->addStock(120);

        $item = $po->items->first()->fresh();
        $this->assertSame('FG', $item->stock_status);
        $this->assertSame(0.0, (float) $item->shortage_qty);
        $this->assertSame('FG', $po->fresh()->stock_status);
    }

    public function test_surat_jalan_parsial_dan_penuh_mengubah_status_dua(): void
    {
        $po = $this->makePo(100);
        $this->addStock(150);

        $order = app(SalesOrderService::class)->createFromCustomerPurchaseOrder($po->fresh());
        $soItem = $order->items->first();
        $this->assertSame($po->items->first()->id, $soItem->customer_purchase_order_item_id);

        $this->postDelivery($po, $soItem, 60);
        $po->refresh();
        $this->assertSame(60.0, (float) $po->items->first()->delivered_quantity);
        $this->assertSame('OPEN', $po->fulfillment_status);
        $this->assertSame('FG', $po->items->first()->stock_status);

        $this->postDelivery($po, $soItem->fresh(), 40);
        $po->refresh();
        $this->assertSame(100.0, (float) $po->items->first()->delivered_quantity);
        $this->assertSame('CLOSED', $po->fulfillment_status);
        $this->assertSame('CLOSED', $po->items->first()->fulfillment_status);
    }

    public function test_qty_surat_jalan_tidak_boleh_melebihi_stok(): void
    {
        $po = $this->makePo(100);
        $this->addStock(30);

        $order = app(SalesOrderService::class)->createFromCustomerPurchaseOrder($po->fresh());

        $this->expectException(RuntimeException::class);
        $this->postDelivery($po, $order->items->first(), 50);
    }

    public function test_satuan_form_wajib_mengikuti_satuan_produk(): void
    {
        $service = app(CustomerPurchaseOrderStatusService::class);

        $this->assertNull($service->unitValidationMessage([
            'product_id' => $this->product->id,
            'item_type' => 'HONEYCOMB',
            'unit' => 'PCS',
        ]));

        $mismatch = $service->unitValidationMessage([
            'product_id' => $this->product->id,
            'item_type' => 'HONEYCOMB',
            'unit' => 'M2',
        ]);

        $this->assertNotNull($mismatch);
        $this->assertStringContainsString('PCS', $mismatch);
    }

    public function test_stok_m2_dikonversi_ke_satuan_pcs_item_berdasarkan_dimensi(): void
    {
        $product = Product::create([
            'sku' => 'FG-TEST-CORE-M2',
            'name' => 'Honeycomb Core 1000x1600',
            'category' => 'CORE',
            'unit_id' => Unit::where('code', 'M2')->firstOrFail()->id,
            'length_mm' => 1000,
            'width_mm' => 1600,
            'thickness_mm' => 20,
            'cell_size_mm' => 21,
            'is_active' => true,
        ]);

        $po = CustomerPurchaseOrder::create([
            'number' => 'PO/TEST/M2-'.uniqid(),
            'customer_id' => Customer::firstOrFail()->id,
            'order_date' => now(),
            'status' => 'PENDING',
        ]);

        // 50 lembar x (1,0 x 1,6 m) = 80 m2 kebutuhan FG.
        $po->items()->create([
            'product_id' => $product->id,
            'description' => 'Honeycomb Core 20mm',
            'item_type' => 'HONEYCOMB',
            'cell_code' => 'CL',
            'length_mm' => 1000,
            'width_mm' => 1600,
            'thickness_mm' => 20,
            'quantity' => 50,
            'unit' => 'PCS',
            'unit_price' => 100000,
        ]);

        $item = $po->items()->first();
        $this->assertSame('PRODUKSI', $item->stock_status);
        $this->assertSame(50.0, (float) $item->shortage_qty);

        app(InventoryService::class)->record(
            'PRODUCT', $product->id, 'PRODUCTION_OUTPUT', 160, null,
            $product->unit_id, 'WO', null, null, 'Hasil produksi 160 m2'
        );

        $item = $item->fresh();
        $this->assertSame('FG', $item->stock_status);
        $this->assertSame(100.0, (float) $item->stock_available_qty);
        $this->assertSame(0.0, (float) $item->shortage_qty);
    }

    public function test_posting_surat_jalan_memotong_stok_dalam_satuan_produk(): void
    {
        $product = Product::create([
            'sku' => 'FG-TEST-CORE-M2B',
            'name' => 'Honeycomb Core 1000x1600 B',
            'category' => 'CORE',
            'unit_id' => Unit::where('code', 'M2')->firstOrFail()->id,
            'length_mm' => 1000,
            'width_mm' => 1600,
            'thickness_mm' => 20,
            'cell_size_mm' => 21,
            'is_active' => true,
        ]);

        $po = CustomerPurchaseOrder::create([
            'number' => 'PO/TEST/M2B-'.uniqid(),
            'customer_id' => Customer::firstOrFail()->id,
            'order_date' => now(),
            'status' => 'PENDING',
        ]);

        $po->items()->create([
            'product_id' => $product->id,
            'description' => 'Honeycomb Core 20mm',
            'item_type' => 'HONEYCOMB',
            'cell_code' => 'CL',
            'length_mm' => 1000,
            'width_mm' => 1600,
            'thickness_mm' => 20,
            'quantity' => 50,
            'unit' => 'PCS',
            'unit_price' => 100000,
        ]);

        app(InventoryService::class)->record(
            'PRODUCT', $product->id, 'PRODUCTION_OUTPUT', 160, null,
            $product->unit_id, 'WO', null, null, 'Hasil produksi 160 m2'
        );

        $po->refresh();
        $order = app(SalesOrderService::class)->createFromCustomerPurchaseOrder($po);

        $this->postDelivery($po, $order->items->first(), 25);

        $out = StockMovement::query()
            ->where('item_type', 'PRODUCT')->where('item_id', $product->id)
            ->where('type', 'OUT')->latest('id')->first();

        $this->assertSame(40.0, (float) $out->qty, '25 PCS x 1,6 m2 harus keluar sebagai 40 m2');

        $po->refresh();
        $this->assertSame(25.0, (float) $po->items->first()->delivered_quantity);
        $this->assertSame('OPEN', $po->fulfillment_status);
        $this->assertSame(75.0, (float) $po->items->first()->stock_available_qty);
    }

    public function test_sinkronisasi_manual_menghitung_seluruh_po(): void
    {
        $this->makePo(10);
        $this->makePo(20);

        $count = app(CustomerPurchaseOrderStatusService::class)->syncOpenOrders();

        $this->assertSame(2, $count);
    }

    public function test_tabel_marketing_menampilkan_badge_dan_modal_detail(): void
    {
        $po = $this->makePo(100);

        Livewire::test(ManageCustomerPurchaseOrders::class)
            ->assertOk()
            ->assertSee('OPEN')
            ->mountTableAction('view', $po)
            ->assertSee('Status 1')
            ->assertSee('Status 2')
            ->assertSee('Riwayat Surat Jalan');
    }

    private function postDelivery(CustomerPurchaseOrder $po, SalesOrderItem $soItem, float $qty): void
    {
        $order = DeliveryOrder::create([
            'number' => 'DO/TEST/'.uniqid(),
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
}
