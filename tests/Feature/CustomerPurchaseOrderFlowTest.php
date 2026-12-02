<?php

namespace Tests\Feature;

use App\Filament\Resources\CustomerPurchaseOrderResource\Pages\ManageCustomerPurchaseOrders;
use App\Models\Customer;
use App\Models\CustomerPurchaseOrder;
use App\Models\Product;
use App\Models\User;
use App\Services\SalesOrderService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class CustomerPurchaseOrderFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'admin@honicel.co.id')->firstOrFail());
    }

    public function test_po_customer_tersimpan_dengan_total_dan_sisa_otomatis(): void
    {
        $customer = Customer::firstOrFail();
        $product = Product::firstOrFail();

        $po = CustomerPurchaseOrder::create([
            'number' => 'PO/2026/11/089',
            'customer_id' => $customer->id,
            'order_date' => now(),
            'requested_delivery_date' => now()->addDays(7),
            'status' => 'PENDING',
            'sales_name' => 'Achmad',
            'pic_name' => 'Budi',
            'pic_phone' => '08123456789',
        ]);

        $po->items()->create([
            'product_id' => $product->id,
            'description' => 'Honeycomb Board BL 20mm',
            'item_type' => 'PAPAN',
            'cell_code' => 'BL',
            'length_mm' => 2440,
            'width_mm' => 1220,
            'thickness_mm' => 20,
            'quantity' => 100,
            'delivered_quantity' => 40,
            'unit' => 'PCS',
            'unit_price' => 150000,
        ]);

        $po->items()->create([
            'description' => 'Siku 50x50mm',
            'item_type' => 'SIKU',
            'length_mm' => 1000,
            'quantity' => 200,
            'unit' => 'PCS',
            'unit_price' => 5000,
        ]);

        $po->refresh();

        $this->assertSame(16000000.0, (float) $po->total);
        $this->assertSame(300.0, $po->totalQuantity());
        // Qty terkirim hanya boleh berasal dari Surat Jalan, bukan input manual.
        $this->assertSame(0.0, $po->deliveredQuantity());
        $this->assertSame(300.0, $po->remainingQuantity());
        $this->assertSame(0.0, $po->deliveryProgress());

        $this->get(route('customer-purchase-orders.pdf', $po))->assertOk();
    }

    public function test_po_customer_menjadi_sales_order_dan_tidak_bisa_dua_kali(): void
    {
        $customer = Customer::firstOrFail();
        $product = Product::firstOrFail();

        $po = CustomerPurchaseOrder::create([
            'number' => 'PO/2026/11/090',
            'customer_id' => $customer->id,
            'order_date' => now(),
            'requested_delivery_date' => now()->addDays(5),
            'status' => 'READY',
        ]);

        $po->items()->create([
            'product_id' => $product->id,
            'description' => 'Honeycomb Core AA 8mm',
            'item_type' => 'HONEYCOMB',
            'cell_code' => 'AA',
            'length_mm' => 2000,
            'width_mm' => 1000,
            'thickness_mm' => 8,
            'quantity' => 50,
            'unit' => 'PCS',
            'unit_price' => 75000,
        ]);

        $order = app(SalesOrderService::class)->createFromCustomerPurchaseOrder($po->refresh());

        $this->assertSame($po->id, $order->customer_purchase_order_id);
        $this->assertSame($customer->id, $order->customer_id);
        $this->assertSame('CONFIRMED', $order->status);
        $this->assertSame(3750000.0, (float) $order->total);
        $this->assertCount(1, $order->items);
        $this->assertSame('CORE', $order->items->first()->product_category);
        $this->assertSame('ON_PROGRESS', $po->refresh()->status);

        $this->expectException(RuntimeException::class);
        app(SalesOrderService::class)->createFromCustomerPurchaseOrder($po);
    }

    public function test_halaman_po_customer_dapat_dirender(): void
    {
        CustomerPurchaseOrder::create([
            'number' => 'PO/2026/11/091',
            'customer_id' => Customer::firstOrFail()->id,
            'order_date' => now(),
            'status' => 'PENDING',
        ]);

        Livewire::test(ManageCustomerPurchaseOrders::class)
            ->assertOk()
            ->assertSee('PO/2026/11/091');
    }
}
