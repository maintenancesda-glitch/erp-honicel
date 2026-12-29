<?php

namespace Tests\Feature;

use App\Filament\Pages\DowntimeReport;
use App\Filament\Pages\HppCalculator;
use App\Filament\Pages\OeeReport;
use App\Filament\Pages\PressBsReport;
use App\Filament\Pages\ProductionReport;
use App\Filament\Resources\CoreCellFactorResource;
use App\Filament\Resources\CustomerPurchaseOrderResource;
use App\Filament\Resources\DeliveryOrderResource;
use App\Filament\Resources\DeliveryOrderResource\Pages\ManageDeliveryOrders;
use App\Filament\Resources\GoodsReceiptResource;
use App\Filament\Resources\GoodsReceiptResource\Pages\ManageGoodsReceipts;
use App\Filament\Resources\InvoiceResource\Pages\ManageInvoices;
use App\Filament\Resources\MaterialResource\Pages\ManageMaterials;
use App\Filament\Resources\ProductionLineResource;
use App\Filament\Resources\ProductionLogResource;
use App\Filament\Resources\ProductionLogResource\Pages\ManageProductionLogs;
use App\Filament\Resources\PurchaseOrderResource;
use App\Filament\Resources\PurchaseOrderResource\Pages\ManagePurchaseOrders;
use App\Filament\Resources\QuotationResource\Pages\ListQuotations;
use App\Filament\Resources\SalesOrderResource;
use App\Filament\Resources\SalesOrderResource\Pages\ListSalesOrders;
use App\Filament\Resources\WorkOrderResource;
use App\Filament\Resources\WorkOrderResource\Pages\ManageWorkOrders;
use App\Filament\Widgets\OeeGaugeWidget;
use App\Models\CoreCellFactor;
use App\Models\Customer;
use App\Models\CustomerPurchaseOrder;
use App\Models\GoodsReceipt;
use App\Models\Material;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FilamentSmokeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'admin@honicel.co.id')->firstOrFail());
    }

    public function test_kalkulator_hpp_dapat_dirender_dan_menghitung(): void
    {
        Livewire::test(HppCalculator::class)
            ->assertOk()
            ->assertSee('Kalkulator Simulasi HPP')
            ->assertSee('Struktur HPP')
            ->set('quantity', 100)
            ->assertOk();
    }

    public function test_kalkulator_hpp_tetap_jalan_saat_input_dikosongkan(): void
    {
        // Regresi: input angka yang dikosongkan membuat Livewire meng-unset properti
        // bertipe float, sehingga halaman error PropertyNotFoundException.
        Livewire::test(HppCalculator::class)
            ->set('widthMm', '')
            ->set('lengthMm', '')
            ->set('quantity', '')
            ->assertOk();
    }

    public function test_kalkulator_hpp_menerima_tebal_desimal_berkoma(): void
    {
        // Operator mengetik desimal dengan koma ("20,5"), bukan titik.
        $component = Livewire::test(HppCalculator::class)
            ->set('thicknessMm', '20,5')
            ->assertOk();

        $this->assertEqualsWithDelta(20.5, $component->get('result')['calc']['input']['thickness_mm'], 0.0001);
    }

    public function test_kalkulator_hpp_mengikuti_skema_kategori_quotation(): void
    {
        // Honeycomb Core: Panjang/Lebar tidak dipakai dan satuan otomatis m².
        Livewire::test(HppCalculator::class)
            ->set('productCategory', 'CORE')
            ->assertOk()
            ->assertSee('panjang tidak dipakai')
            ->assertSee('lebar tidak dipakai')
            ->assertSet('unit', 'M2');

        // Siku: field Lebar diganti Sisi A / Sisi B.
        Livewire::test(HppCalculator::class)
            ->set('productCategory', 'EDGE_PROTECTOR')
            ->assertOk()
            ->assertSee('Sisi A (mm)')
            ->assertSee('Sisi B (mm)')
            ->assertDontSee('Lebar (mm)');
    }

    public function test_deskripsi_item_quotation_terisi_otomatis_dari_spesifikasi(): void
    {
        $component = Livewire::test(ListQuotations::class)->mountAction('create')
            ->set('mountedActionsData.0.items.0.length_mm', 2000)
            ->set('mountedActionsData.0.items.0.width_mm', 1200)
            ->set('mountedActionsData.0.items.0.thickness_mm', 20)
            ->set('mountedActionsData.0.items.0.cell_code', 'BL')
            ->set('mountedActionsData.0.items.0.top_paper_material_id', Material::where('name', 'Kraft 150 GSM')->value('id'));

        $this->assertSame(
            'HCB - 2000 x 1200 - T.20 BL - Kraft 150 GSM',
            $component->get('mountedActionsData.0.items.0.description')
        );
    }

    public function test_kategori_papan_potong_kecil_membuat_deskripsi_ppk(): void
    {
        $component = Livewire::test(ListQuotations::class)->mountAction('create')
            ->set('mountedActionsData.0.items.0.product_category', 'PAPAN_KECIL')
            ->set('mountedActionsData.0.items.0.length_mm', 600)
            ->set('mountedActionsData.0.items.0.width_mm', 400)
            ->set('mountedActionsData.0.items.0.thickness_mm', 20);

        $this->assertSame('PPK - 600 x 400 x 20', $component->get('mountedActionsData.0.items.0.description'));
        $this->assertSame('PCS', $component->get('mountedActionsData.0.items.0.unit'));
    }

    public function test_tombol_hapus_hanya_muncul_untuk_role_yang_punya_izin(): void
    {
        $material = Material::query()->firstOrFail();

        // Super admin (via Gate::before) boleh menghapus.
        Livewire::test(ManageMaterials::class)
            ->assertTableActionVisible('delete', $material);

        // Manager hanya boleh lihat/ubah, tanpa izin hapus.
        $this->actingAs(User::where('email', 'manager1@honicel.co.id')->firstOrFail());

        Livewire::test(ManageMaterials::class)
            ->assertTableActionHidden('delete', $material);
    }

    public function test_role_purchasing_dan_gudang_dapat_membuka_menu_pengadaan(): void
    {
        // Regresi: policy memakai nama izin Shield ("purchase::order") yang tidak
        // pernah di-seed, sehingga menu PO & penerimaan barang tersembunyi.
        foreach (['purchasing1@honicel.co.id', 'gudang1@honicel.co.id'] as $email) {
            $this->actingAs(User::where('email', $email)->firstOrFail());

            $this->assertTrue(PurchaseOrderResource::canViewAny());
            $this->assertTrue(GoodsReceiptResource::canViewAny());
            Livewire::test(ManagePurchaseOrders::class)->assertOk();
            Livewire::test(ManageGoodsReceipts::class)->assertOk();
        }

        // Semua menu kini terlihat untuk semua role, tetapi hak ubah tetap dibatasi.
        $this->actingAs(User::where('email', 'produksi1@honicel.co.id')->firstOrFail());
        $this->assertTrue(PurchaseOrderResource::canViewAny());
        $this->assertTrue(GoodsReceiptResource::canViewAny());
        $this->assertFalse(PurchaseOrderResource::canEdit(new PurchaseOrder));
        $this->assertFalse(GoodsReceiptResource::canEdit(new GoodsReceipt));
    }

    public function test_role_operasional_dapat_membuka_menu_sesuai_tugasnya(): void
    {
        // Regresi: policy dengan nama izin Shield membuat menu penjualan,
        // SPK, surat jalan, dan laporan produksi hilang untuk role terkait.
        $pages = [
            'marketing1@honicel.co.id' => [SalesOrderResource::class, ListSalesOrders::class],
            'ppic1@honicel.co.id' => [WorkOrderResource::class, ManageWorkOrders::class],
            'produksi1@honicel.co.id' => [ProductionLogResource::class, ManageProductionLogs::class],
            // Produksi perlu membuka daftar SO untuk menerbitkan SPK (view only).
            'produksi2@honicel.co.id' => [SalesOrderResource::class, ListSalesOrders::class],
            'gudang1@honicel.co.id' => [DeliveryOrderResource::class, ManageDeliveryOrders::class],
        ];

        foreach ($pages as $email => [$resource, $page]) {
            $this->actingAs(User::where('email', $email)->firstOrFail());

            $this->assertTrue($resource::canViewAny(), class_basename($resource).' harus tampil untuk '.$email);
            Livewire::test($page)->assertOk();
        }
    }

    public function test_item_so_baru_tampil_di_form_spk(): void
    {
        $so = SalesOrder::create([
            'number' => 'SO/TMP/SPK-1',
            'customer_id' => Customer::firstOrFail()->id,
            'order_date' => now()->toDateString(),
            'status' => 'CONFIRMED',
        ]);

        SalesOrderItem::create([
            'sales_order_id' => $so->id,
            'description' => 'Item SO baru untuk SPK',
            'length_mm' => 1000,
            'width_mm' => 1000,
            'thickness_mm' => 10,
            'quantity' => 10,
            'unit' => 'PCS',
        ]);

        Livewire::test(ManageWorkOrders::class)
            ->mountAction('create')
            ->assertSee('Item SO baru untuk SPK')
            ->assertSee('sisa 10,00 PCS');
    }

    public function test_produksi_dapat_menerbitkan_spk_dari_menu_spk(): void
    {
        $this->actingAs(User::where('email', 'produksi1@honicel.co.id')->firstOrFail());

        $this->assertTrue(WorkOrderResource::canCreate());
        Livewire::test(ManageWorkOrders::class)
            ->assertOk()
            ->assertSee('Terbitkan SPK');
    }

    public function test_customer_po_dan_master_terlihat_tetapi_tidak_semua_bisa_mengubah(): void
    {
        // Semua role boleh melihat semua menu; hak ubah tetap sesuai role.
        $this->actingAs(User::where('email', 'produksi1@honicel.co.id')->firstOrFail());
        $this->assertTrue(CustomerPurchaseOrderResource::canViewAny());
        $this->assertFalse(CustomerPurchaseOrderResource::canEdit(new CustomerPurchaseOrder));

        $this->actingAs(User::where('email', 'marketing1@honicel.co.id')->firstOrFail());
        $this->assertTrue(CustomerPurchaseOrderResource::canViewAny());

        $this->actingAs(User::where('email', 'manager1@honicel.co.id')->firstOrFail());
        $this->assertTrue(CustomerPurchaseOrderResource::canViewAny());
        $this->assertTrue(ProductionLineResource::canViewAny());
        $this->assertTrue(CoreCellFactorResource::canViewAny());

        $this->actingAs(User::where('email', 'ppic1@honicel.co.id')->firstOrFail());
        $this->assertTrue(ProductionLineResource::canViewAny());
        $this->assertTrue(CoreCellFactorResource::canViewAny());
        $this->assertFalse(CoreCellFactorResource::canEdit(new CoreCellFactor));
    }

    public function test_halaman_oee_produksi_dapat_dirender(): void
    {
        Livewire::test(OeeReport::class)
            ->assertOk()
            ->assertSee('OEE')
            ->set('anchor', '2026-12-12')
            ->set('machine', 'ALL')
            ->set('groupBy', 'line')
            ->assertOk()
            ->set('groupBy', 'shift')
            ->assertOk()
            ->set('granularity', 'yearly')
            ->assertOk();
    }

    public function test_halaman_rekap_produksi_dan_analisa_downtime_dapat_dirender(): void
    {
        Livewire::test(ProductionReport::class)
            ->assertOk()
            ->assertSee('Rekap')
            ->set('granularity', 'weekly')
            ->assertOk();

        Livewire::test(DowntimeReport::class)
            ->assertOk()
            ->assertSee('Downtime')
            ->set('granularity', 'daily')
            ->assertOk();
    }

    public function test_halaman_laporan_hanya_untuk_admin_supervisor_dan_manager(): void
    {
        $pages = [OeeReport::class, ProductionReport::class, DowntimeReport::class, PressBsReport::class];

        foreach (['admin@honicel.co.id', 'supervisor@honicel.co.id', 'manager1@honicel.co.id'] as $email) {
            $this->actingAs(User::where('email', $email)->firstOrFail());

            foreach ($pages as $page) {
                $this->assertTrue($page::canAccess(), class_basename($page).' harus terbuka untuk '.$email);
            }
        }

        foreach (['produksi1@honicel.co.id', 'ppic1@honicel.co.id', 'marketing1@honicel.co.id', 'gudang1@honicel.co.id', 'purchasing1@honicel.co.id'] as $email) {
            $this->actingAs(User::where('email', $email)->firstOrFail());

            foreach ($pages as $page) {
                $this->assertFalse($page::canAccess(), class_basename($page).' tidak boleh terbuka untuk '.$email);
            }
        }
    }

    public function test_widget_gauge_oee_dapat_dirender_dengan_filter_mesin(): void
    {
        Livewire::test(OeeGaugeWidget::class)
            ->assertOk()
            ->assertSee('OEE')
            ->assertSee('Availability')
            ->set('machine', 'ALL')
            ->assertOk();
    }

    public function test_dashboard_terautentikasi_dapat_dirender(): void
    {
        // Regresi: ikon navigasi yang tidak ada di set heroicons membuat layout 500.
        $this->get('/admin')->assertOk();
    }

    public function test_halaman_quotation_dan_master_dapat_dirender(): void
    {
        Livewire::test(ListQuotations::class)->assertOk();
        // Quotation & Invoice dibuat lewat modal, bukan halaman terpisah.
        Livewire::test(ListQuotations::class)->mountAction('create')->assertOk();
        Livewire::test(ManageInvoices::class)->mountAction('create')->assertOk();
        Livewire::test(ManageWorkOrders::class)->assertOk();
        Livewire::test(ManageProductionLogs::class)->assertOk();
        Livewire::test(ManageDeliveryOrders::class)->assertOk();
        Livewire::test(ManageDeliveryOrders::class)->mountAction('create')->assertOk();
    }
}
