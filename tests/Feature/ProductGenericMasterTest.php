<?php

namespace Tests\Feature;

use App\Filament\Resources\ProductResource;
use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use App\Services\CustomerPurchaseOrderStatusService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Master Produk kini hanya menyimpan *jenis* produk generik per kategori.
 * Menu sidebar disembunyikan; SKU & spek ukuran lengkap terbaca di halaman
 * Stok Barang Jadi. Produk wakil untuk mutasi stok dibuat otomatis bila
 * kategorinya belum punya baris.
 */
class ProductGenericMasterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'admin@honicel.co.id')->firstOrFail());
    }

    public function test_menu_produk_jadi_tidak_terdaftar_di_sidebar(): void
    {
        $this->assertFalse(ProductResource::shouldRegisterNavigation());

        // Halaman tetap ada sebagai jaring pengaman (buka langsung /admin/products).
        $this->assertTrue(ProductResource::canViewAny());
    }

    public function test_produk_kategori_dibuat_otomatis_saat_belum_ada(): void
    {
        $this->assertSame(0, Product::where('category', 'PAPAN_KECIL')->count());

        $service = app(CustomerPurchaseOrderStatusService::class);

        $product = $service->productForCategory('PAPAN_KECIL');
        $this->assertNotNull($product);
        $this->assertSame('PAPAN_KECIL', $product->sku);
        $this->assertSame('Papan Potong Kecil', $product->name);
        $this->assertNotNull($product->unit_id);

        // Panggilan berikutnya memakai baris yang sama, tidak dobel.
        $this->assertSame($product->id, $service->productForCategory('PAPAN_KECIL')?->id);
        $this->assertSame(1, Product::where('category', 'PAPAN_KECIL')->count());
    }

    public function test_resolve_product_membuat_produk_wakil_untuk_kategori_kosong(): void
    {
        Product::where('category', 'BOARD')->delete();

        $order = SalesOrder::create([
            'number' => 'SO/GEN/1',
            'customer_id' => Customer::firstOrFail()->id,
            'order_date' => now()->toDateString(),
            'status' => 'CONFIRMED',
        ]);

        $item = SalesOrderItem::create([
            'sales_order_id' => $order->id,
            'description' => 'Honeycomb Board uji',
            'product_category' => 'BOARD',
            'length_mm' => 1200,
            'width_mm' => 1000,
            'thickness_mm' => 15,
            'quantity' => 5,
            'unit' => 'PCS',
        ]);

        $this->assertNull($item->product_id);

        $service = app(CustomerPurchaseOrderStatusService::class);

        $product = $service->resolveProductFor($item);
        $this->assertNotNull($product);
        $this->assertSame('BOARD', $product->category);
        $this->assertSame('Honeycomb Board', $product->name);

        // Kedua kalinya memakai baris yang sama (stok tidak terpecah dua).
        $this->assertSame($product->id, $service->resolveProductFor($item)?->id);
        $this->assertSame(1, Product::where('category', 'BOARD')->count());
    }

    public function test_produk_tanpa_speksifikasi_cocok_dengan_seluruh_kategori(): void
    {
        $service = app(CustomerPurchaseOrderStatusService::class);

        // Dimensi yang tidak cocok dengan produk mana pun tetap menemukan
        // produk kategorinya, jadi stok FG tetap terhitung.
        $products = $service->productsForSpec([
            'item_type' => 'HONEYCOMB',
            'length_mm' => 999,
            'width_mm' => 999,
            'thickness_mm' => 7,
        ]);

        $this->assertNotEmpty($products);
        $this->assertTrue($products->every(fn (Product $product) => $product->category === 'CORE'));
    }
}
