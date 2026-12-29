<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerPurchaseOrder;
use App\Models\DeliveryOrder;
use App\Models\GoodsReceipt;
use App\Models\Invoice;
use App\Models\Material;
use App\Models\MaterialRoll;
use App\Models\PressBsForm;
use App\Models\Product;
use App\Models\ProductionDowntimeEvent;
use App\Models\ProductionLog;
use App\Models\PurchaseOrder;
use App\Models\Quotation;
use App\Models\SalesOrder;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierDeliveryMemo;
use App\Models\SupplierInvoice;
use App\Models\Unit;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderMaterial;
use App\Services\PaymentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class KosongkanTransaksiTest extends TestCase
{
    use RefreshDatabase;

    /** Salinan daftar tabel yang harus ikut kosong (diuji secara independen). */
    private const DOKUMEN = [
        'payments',
        'supplier_invoices',
        'supplier_delivery_memo_items',
        'supplier_delivery_memos',
        'goods_receipt_items',
        'goods_receipts',
        'purchase_order_items',
        'purchase_orders',
        'quotation_items',
        'sales_order_items',
        'delivery_order_items',
        'invoices',
        'delivery_orders',
        'quotations',
        'sales_orders',
        'customer_purchase_order_items',
        'customer_purchase_orders',
        'press_bs_forms',
        'production_downtime_events',
        'production_logs',
        'work_order_materials',
        'work_orders',
    ];

    /** Tabel yang dijamin tetap ada. */
    private const DIPERTAHANKAN = [
        'customers',
        'suppliers',
        'materials',
        'products',
        'users',
        'stock_movements',
        'material_rolls',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'admin@honicel.co.id')->firstOrFail());
    }

    /**
     * Isi seluruh dokumen pembelian, penjualan, AR/AP, stok, dan satu SPK.
     */
    private function isiDokumen(): void
    {
        $supplier = Supplier::firstOrFail();
        $customer = Customer::firstOrFail();
        $material = Material::where('category', 'PAPER_ROLL')->firstOrFail();
        $product = Product::firstOrFail();
        $unit = Unit::firstOrFail();
        $me = auth()->id();

        // --- Pembelian ---
        $po = PurchaseOrder::create([
            'number' => 'PO/TEST/'.uniqid(),
            'supplier_id' => $supplier->id,
            'order_date' => now()->toDateString(),
            'status' => 'ORDERED',
            'total' => 1_000_000,
            'created_by' => $me,
        ]);
        $poItem = $po->items()->create([
            'material_id' => $material->id,
            'quantity' => 100,
            'unit_price' => 10_000,
            'subtotal' => 1_000_000,
        ]);

        $memo = SupplierDeliveryMemo::create([
            'number' => 'MDP/TEST/'.uniqid(),
            'purchase_order_id' => $po->id,
            'supplier_id' => $supplier->id,
            'memo_date' => now()->toDateString(),
            'status' => 'SENT',
            'created_by' => $me,
        ]);
        $memo->items()->create([
            'purchase_order_item_id' => $poItem->id,
            'material_id' => $material->id,
            'quantity' => 100,
        ]);

        $gr = GoodsReceipt::create([
            'number' => 'GR/TEST/'.uniqid(),
            'purchase_order_id' => $po->id,
            'receipt_date' => now()->toDateString(),
            'status' => 'POSTED',
            'created_by' => $me,
        ]);
        $gr->items()->create([
            'purchase_order_item_id' => $poItem->id,
            'material_id' => $material->id,
            'quantity' => 100,
            'weight_kg' => 100,
            'unit_price' => 10_000,
        ]);

        SupplierInvoice::create([
            'number' => 'SUP/TEST/'.uniqid(),
            'purchase_order_id' => $po->id,
            'supplier_id' => $supplier->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'subtotal' => 1_000_000,
            'tax_percentage' => 0,
            'total' => 1_000_000,
            'status' => 'UNPAID',
            'created_by' => $me,
        ]);

        // --- Penjualan ---
        $cpo = CustomerPurchaseOrder::create([
            'number' => 'CPO-TEST-'.uniqid(),
            'customer_id' => $customer->id,
            'order_date' => now()->toDateString(),
            'status' => 'ON_PROGRESS',
            'total' => 10_000_000,
            'created_by' => $me,
        ]);
        $cpo->items()->create([
            'product_id' => $product->id,
            'description' => 'Honeycomb Board BL 20mm',
            'item_type' => 'HONEYCOMB',
            'length_mm' => 2000,
            'width_mm' => 1200,
            'thickness_mm' => 20,
            'quantity' => 10,
            'unit' => 'PCS',
            'unit_price' => 1_000_000,
            'subtotal' => 10_000_000,
        ]);

        $quotation = Quotation::create([
            'number' => 'QT/TEST/'.uniqid(),
            'customer_id' => $customer->id,
            'quote_date' => now()->toDateString(),
            'valid_until' => now()->addDays(30)->toDateString(),
            'status' => 'ACCEPTED',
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
            'quantity' => 10,
            'unit' => 'PCS',
        ]);

        $so = SalesOrder::create([
            'number' => 'SO/TEST/'.uniqid(),
            'customer_id' => $customer->id,
            'customer_purchase_order_id' => $cpo->id,
            'quotation_id' => $quotation->id,
            'order_date' => now()->toDateString(),
            'status' => 'IN_PRODUCTION',
            'total' => 10_000_000,
            'created_by' => $me,
        ]);
        $soItem = $so->items()->create([
            'product_id' => $product->id,
            'description' => 'Honeycomb Board BL 20mm',
            'product_category' => 'BOARD',
            'length_mm' => 2000,
            'width_mm' => 1200,
            'thickness_mm' => 20,
            'quantity' => 10,
            'unit' => 'PCS',
            'unit_price' => 1_000_000,
            'subtotal' => 10_000_000,
        ]);

        $delivery = DeliveryOrder::create([
            'number' => 'DO/TEST/'.uniqid(),
            'sales_order_id' => $so->id,
            'customer_id' => $customer->id,
            'delivery_date' => now()->toDateString(),
            'status' => 'SHIPPED',
            'created_by' => $me,
        ]);
        $delivery->items()->create([
            'sales_order_item_id' => $soItem->id,
            'product_id' => $product->id,
            'description' => 'Honeycomb Board BL 20mm',
            'quantity' => 10,
        ]);

        $invoice = Invoice::create([
            'number' => 'INV/TEST/'.uniqid(),
            'delivery_order_id' => $delivery->id,
            'customer_id' => $customer->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'subtotal' => 9_009_009,
            'tax_percentage' => 11,
            'total' => 10_000_000,
            'status' => 'UNPAID',
            'created_by' => $me,
        ]);

        // Piutang dibayar sebagian supaya `payments` ikut terisi.
        app(PaymentService::class)->record($invoice, [
            'payment_date' => now()->toDateString(),
            'amount' => 5_000_000,
            'method' => 'TRANSFER',
            'reference_number' => 'TRF-'.uniqid(),
        ], $me);

        // --- Produksi: SPK beserta bahan, laporan, dan event downtime ---
        // Semuanya harus ikut terhapus bersama SPK.
        $workOrder = WorkOrder::create([
            'number' => 'WO/TEST/'.uniqid(),
            'sales_order_item_id' => $soItem->id,
            'product_id' => $product->id,
            'description' => 'SPK uji',
            'target_qty' => 10,
            'scheduled_date' => now()->toDateString(),
            'status' => 'APPROVED',
            'created_by' => $me,
        ]);

        WorkOrderMaterial::create([
            'work_order_id' => $workOrder->id,
            'material_id' => $material->id,
            'planned_qty' => 50,
            'actual_qty' => 45,
            'unit_id' => $unit->id,
        ]);

        $log = ProductionLog::create([
            'work_order_id' => $workOrder->id,
            'log_date' => now()->toDateString(),
            'shift' => 'SHIFT_1',
            'leader_name' => 'Operator Uji',
            'machine_name' => 'HC-1',
            'good_qty' => 10,
            'status' => 'POSTED',
            'created_by' => $me,
        ]);

        ProductionDowntimeEvent::create([
            'production_log_id' => $log->id,
            'started_at' => '08:00:00',
            'minutes' => 15,
            'category' => 'Mesin & Mekanikal',
            'cause_detail' => 'Uji downtime',
        ]);

        PressBsForm::create([
            'log_date' => now()->toDateString(),
            'shift' => 'SHIFT_1',
            'machine_name' => 'Press BS 1',
            'operator_name' => 'Operator Uji',
            'ball_weights' => [['kg' => 100, 'note' => '']],
            'created_by' => $me,
        ]);

        // --- Yang harus TETAP ada ---

        MaterialRoll::create([
            'material_id' => $material->id,
            'roll_code' => 'ROLL-TEST-'.uniqid(),
            'initial_weight_kg' => 1000,
            'current_weight_kg' => 800,
            'status' => 'AVAILABLE',
        ]);

        StockMovement::create([
            'item_type' => 'MATERIAL',
            'item_id' => $material->id,
            'type' => 'IN',
            'qty' => 100,
            'unit_id' => $unit->id,
            'reference_type' => 'App\Models\GoodsReceipt',
            'created_by' => $me,
        ]);
    }

    public function test_kosongkan_menghapus_seluruh_dokumen(): void
    {
        $this->isiDokumen();

        foreach (self::DOKUMEN as $tabel) {
            $this->assertGreaterThan(0, DB::table($tabel)->count(), "{$tabel} seharusnya terisi dulu.");
        }

        $this->artisan('transaksi:kosongkan', ['--force' => true, '--no-backup' => true])
            ->assertExitCode(0);

        foreach (self::DOKUMEN as $tabel) {
            $this->assertSame(0, DB::table($tabel)->count(), "{$tabel} seharusnya kosong.");
        }
    }

    public function test_stok_roll_dan_master_tidak_disentuh(): void
    {
        $this->isiDokumen();

        $jumlahSebelum = collect(self::DIPERTAHANKAN)
            ->mapWithKeys(fn (string $t) => [$t => DB::table($t)->count()]);

        $this->artisan('transaksi:kosongkan', ['--force' => true, '--no-backup' => true])
            ->assertExitCode(0);

        foreach ($jumlahSebelum as $tabel => $jumlah) {
            $this->assertSame((int) $jumlah, DB::table($tabel)->count(), "{$tabel} tidak boleh berubah.");
        }

        // Ledger stok tetap utuh meski dokumen rujukannya sudah tidak ada.
        $this->assertSame('App\Models\GoodsReceipt', StockMovement::firstOrFail()->reference_type);
        $this->assertSame('800.0000', (string) MaterialRoll::firstOrFail()->current_weight_kg);
    }

    public function test_spk_dan_laporan_produksi_ikut_terhapus(): void
    {
        $this->isiDokumen();

        // Urutan anak-dulu wajib benar: production_logs punya FK NOT NULL ke
        // work_orders (NO ACTION), jadi kalau urutannya salah transaksi gagal.
        $this->assertGreaterThan(0, WorkOrder::count());
        $this->assertGreaterThan(0, ProductionLog::count());
        $this->assertGreaterThan(0, DB::table('work_order_materials')->count());
        $this->assertGreaterThan(0, DB::table('production_downtime_events')->count());

        $this->artisan('transaksi:kosongkan', ['--force' => true, '--no-backup' => true])
            ->assertExitCode(0);

        $this->assertSame(0, WorkOrder::count(), 'SPK seharusnya kosong.');
        $this->assertSame(0, ProductionLog::count(), 'Laporan produksi seharusnya kosong.');
        $this->assertSame(0, DB::table('work_order_materials')->count());
        $this->assertSame(0, DB::table('production_downtime_events')->count());
    }

    public function test_backup_gagal_membatalkan_pengosongan(): void
    {
        $this->isiDokumen();

        // Database tes memakai :memory:, jadi backup:database pasti gagal.
        $this->artisan('transaksi:kosongkan', ['--force' => true])
            ->assertExitCode(1);

        foreach (self::DOKUMEN as $tabel) {
            $this->assertGreaterThan(0, DB::table($tabel)->count(), "{$tabel} tidak boleh terhapus bila backup gagal.");
        }
    }

    public function test_tanpa_force_dan_tanpa_jawaban_ya_membatalkan(): void
    {
        $this->isiDokumen();

        $this->artisan('transaksi:kosongkan', ['--no-backup' => true])
            ->expectsConfirmation('Hapus SEMUA dokumen pembelian, penjualan, pembayaran, SPK, dan laporan produksi?', 'no')
            ->assertExitCode(1);

        foreach (self::DOKUMEN as $tabel) {
            $this->assertGreaterThan(0, DB::table($tabel)->count());
        }
    }
}
