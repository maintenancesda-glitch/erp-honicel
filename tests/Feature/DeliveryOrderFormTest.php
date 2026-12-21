<?php

namespace Tests\Feature;

use App\Filament\Resources\DeliveryOrderResource\Pages\ManageDeliveryOrders;
use App\Models\Customer;
use App\Models\DeliveryOrder;
use App\Models\ProductionLog;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\User;
use App\Models\WorkOrder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class DeliveryOrderFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'admin@honicel.co.id')->firstOrFail());

        // Stok produksi BOARD: 100 pcs / 250 kg — agar validasi stok
        // tidak menolak DO uji yang qty-nya 10.
        $this->seedProduction(100, 250);
    }

    public function test_simpan_dengan_berat_kosong_ditolak_validasi_bukan_error_500(): void
    {
        $item = $this->makeSalesOrderItem();
        $component = $this->mountCreateForm('DO/TEST/BERAT-KOSONG');

        // Sebelumnya field weight_kg bisa bernilai null dan kolom DB NOT NULL →
        // simpan gagal QueryException 500. Sekarang harus tertangkap validasi.
        $component
            ->set($this->itemPath($component, 'sales_order_item_id'), $item->id)
            ->set($this->itemPath($component, 'weight_kg'), null)
            ->callMountedAction()
            ->assertHasActionErrors([$this->itemPath($component, 'weight_kg', withPrefix: false)]);

        $this->assertDatabaseMissing('delivery_orders', ['number' => 'DO/TEST/BERAT-KOSONG']);
    }

    public function test_surat_jalan_baru_tersimpan_dengan_berat_dan_total(): void
    {
        $item = $this->makeSalesOrderItem();
        $component = $this->mountCreateForm('DO/TEST/LENGKAP');

        // Pilih item SO: qty & berat terisi otomatis dari unit_weight_kg.
        $component
            ->set($this->itemPath($component, 'sales_order_item_id'), $item->id)
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $deliveryOrder = DeliveryOrder::where('number', 'DO/TEST/LENGKAP')->firstOrFail();
        $row = $deliveryOrder->items()->sole();

        $this->assertSame($item->id, (int) $row->sales_order_item_id);
        $this->assertEqualsWithDelta(10.0, (float) $row->quantity, 0.001);
        // Auto-fill: unit_weight_kg 2.5 x qty 10.
        $this->assertEqualsWithDelta(25.0, (float) $row->weight_kg, 0.001);
        $this->assertEqualsWithDelta(25.0, (float) $deliveryOrder->total_weight_kg, 0.001);
    }

    /** @return Testable */
    public function test_berat_ikut_berubah_ketika_qty_kirim_diubah(): void
    {
        $item = $this->makeSalesOrderItem();
        $component = $this->mountCreateForm('DO/TEST/QTY-UBAH');

        $component
            ->set($this->itemPath($component, 'sales_order_item_id'), $item->id)
            // Auto-fill saat pilih item: qty 10 x 2.5 kg = 25 kg.
            ->assertSet($this->itemPath($component, 'weight_kg'), 25.0);

        $component->set($this->itemPath($component, 'quantity'), 5);

        $component
            ->assertSet($this->itemPath($component, 'weight_kg'), 12.5)
            ->assertSet('mountedActionsData.0.total_weight_kg', 12.5)
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $deliveryOrder = DeliveryOrder::where('number', 'DO/TEST/QTY-UBAH')->firstOrFail();
        $row = $deliveryOrder->items()->sole();

        $this->assertEqualsWithDelta(5.0, (float) $row->quantity, 0.001);
        $this->assertEqualsWithDelta(12.5, (float) $row->weight_kg, 0.001);
        $this->assertEqualsWithDelta(12.5, (float) $deliveryOrder->total_weight_kg, 0.001);
    }

    public function test_surat_jalan_ditolak_ketika_qty_melebihi_stok_produksi(): void
    {
        // Stok produksi BOARD 100 pcs, sudah terkirim 0 — qty 150 pasti lewat.
        $item = $this->makeSalesOrderItem();
        $component = $this->mountCreateForm('DO/TEST/LEWAT-STOK');

        $component
            ->set($this->itemPath($component, 'sales_order_item_id'), $item->id)
            ->set($this->itemPath($component, 'quantity'), 150)
            ->callMountedAction()
            ->assertHasActionErrors(['items']);

        $this->assertDatabaseMissing('delivery_orders', ['number' => 'DO/TEST/LEWAT-STOK']);
    }

    public function test_surat_jalan_ditolak_ketika_kategori_tanpa_produksi(): void
    {
        // PALLET belum pernah diproduksi sama sekali — kirim apa pun ditolak.
        $item = $this->makeSalesOrderItem('PALLET');
        $component = $this->mountCreateForm('DO/TEST/TANPA-PRODUKSI');

        $component
            ->set($this->itemPath($component, 'sales_order_item_id'), $item->id)
            ->callMountedAction()
            ->assertHasActionErrors(['items']);

        $this->assertDatabaseMissing('delivery_orders', ['number' => 'DO/TEST/TANPA-PRODUKSI']);
    }

    private function mountCreateForm(string $number)
    {
        return Livewire::test(ManageDeliveryOrders::class)
            ->mountAction('create')
            ->set('mountedActionsData.0.number', $number)
            ->set('mountedActionsData.0.customer_id', Customer::firstOrFail()->id)
            ->set('mountedActionsData.0.delivery_date', now()->toDateString());
    }

    /** Path state satu field di item repeater pertama (key repeater berupa UUID). */
    private function itemPath($component, string $field, bool $withPrefix = true): string
    {
        $items = $component->get('mountedActionsData.0.items');
        $key = array_key_first($items);
        $path = "items.{$key}.{$field}";

        return $withPrefix ? "mountedActionsData.0.{$path}" : $path;
    }

    /** Laporan produksi POSTED sebagai sumber stok FG untuk validasi DO. */
    private function seedProduction(float $qty, float $weightKg): void
    {
        $workOrder = WorkOrder::create([
            'number' => 'WO/TEST/FG-STOCK',
            'description' => 'Produksi uji stok barang jadi',
            'target_qty' => $qty,
            'scheduled_date' => now()->toDateString(),
        ]);

        ProductionLog::create([
            'work_order_id' => $workOrder->id,
            'log_date' => now()->toDateString(),
            'leader_name' => 'Tester',
            // Nama mesin mengarah ke proses LAMINATING → kategori BOARD.
            'machine_name' => 'Laminating',
            'good_qty' => $qty,
            'good_weight_kg' => $weightKg,
            'status' => 'POSTED',
        ]);
    }

    private function makeSalesOrderItem(string $category = 'BOARD'): SalesOrderItem
    {
        $customer = Customer::firstOrFail();

        $order = SalesOrder::create([
            'number' => 'SO/TEST/DO-FORM',
            'customer_id' => $customer->id,
            'order_date' => now(),
            'status' => 'CONFIRMED',
            'total' => 0,
        ]);

        return $order->items()->create([
            'description' => 'Honeycomb Board 2000x1000x20',
            'product_category' => $category,
            'length_mm' => 2000,
            'width_mm' => 1000,
            'thickness_mm' => 20,
            'quantity' => 10,
            'unit' => 'PCS',
            'waste_percentage' => 10,
            'unit_weight_kg' => 2.5,
        ]);
    }
}
