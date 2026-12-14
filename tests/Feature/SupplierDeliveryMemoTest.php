<?php

namespace Tests\Feature;

use App\Filament\Resources\GoodsReceiptResource\Pages\ManageGoodsReceipts;
use App\Filament\Resources\SupplierDeliveryMemoResource;
use App\Filament\Resources\SupplierDeliveryMemoResource\Pages\ManageSupplierDeliveryMemos;
use App\Filament\Resources\SupplierDeliveryMemoResource\Pages\ViewSupplierDeliveryMemo;
use App\Models\GoodsReceipt;
use App\Models\Material;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierDeliveryMemo;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\SupplierDeliveryMemoService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class SupplierDeliveryMemoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'admin@honicel.co.id')->firstOrFail());
    }

    private function makePurchaseOrder(float $quantity = 1000, ?Material $material = null, string $status = 'ORDERED'): PurchaseOrder
    {
        $material ??= Material::where('category', 'PAPER_ROLL')->firstOrFail();

        $po = PurchaseOrder::create([
            'number' => 'PO/TEST/'.uniqid(),
            'supplier_id' => Supplier::firstOrFail()->id,
            'order_date' => now(),
            'expected_date' => now()->addDays(3),
            'status' => $status,
            'total' => $quantity * 7750,
            'created_by' => auth()->id(),
        ]);

        $po->items()->create([
            'material_id' => $material->id,
            'quantity' => $quantity,
            'received_quantity' => 0,
            'unit_price' => 7750,
            'subtotal' => $quantity * 7750,
        ]);

        return $po->refresh();
    }

    private function makeMemo(PurchaseOrder $po, float $quantity): SupplierDeliveryMemo
    {
        return app(SupplierDeliveryMemoService::class)->create([
            'number' => 'MDP/TEST/'.uniqid(),
            'purchase_order_id' => $po->id,
            'memo_date' => now()->toDateString(),
            'items' => [[
                'purchase_order_item_id' => $po->items->first()->id,
                'quantity' => $quantity,
            ]],
        ]);
    }

    private function makeReceipt(
        PurchaseOrder $po,
        float $quantity,
        ?SupplierDeliveryMemo $memo = null,
        ?string $discrepancyType = null,
        ?string $discrepancyReason = null,
    ): GoodsReceipt {
        $memoItem = $memo?->items()->first();

        $receipt = GoodsReceipt::create([
            'number' => 'GR/TEST/'.uniqid(),
            'purchase_order_id' => $po->id,
            'supplier_delivery_memo_id' => $memo?->id,
            'receipt_date' => now()->toDateString(),
            'status' => 'DRAFT',
            'created_by' => auth()->id(),
        ]);

        $receipt->items()->create([
            'purchase_order_item_id' => $po->items->first()->id,
            'supplier_delivery_memo_item_id' => $memoItem?->id,
            'qty_ordered' => $po->items->first()->quantity,
            'material_id' => $po->items->first()->material_id,
            'quantity' => $quantity,
            'qty_reject' => 0,
            'unit_price' => 7750,
            'weight_kg' => $quantity,
            'discrepancy_type' => $discrepancyType,
            'discrepancy_reason' => $discrepancyReason,
        ]);

        return $receipt->refresh();
    }

    public function test_memo_hanya_untuk_material_paper_roll(): void
    {
        $glue = Material::where('category', 'GLUE')->firstOrFail();
        $po = $this->makePurchaseOrder(100, $glue);

        $this->expectException(RuntimeException::class);

        app(SupplierDeliveryMemoService::class)->create([
            'number' => 'MDP/TEST/GLUE',
            'purchase_order_id' => $po->id,
            'memo_date' => now()->toDateString(),
            'items' => [[
                'purchase_order_item_id' => $po->items->first()->id,
                'quantity' => 10,
            ]],
        ]);
    }

    public function test_qty_memo_tidak_boleh_melebihi_sisa_po(): void
    {
        $po = $this->makePurchaseOrder(1000);

        $memo = $this->makeMemo($po, 400);
        $this->assertSame('DRAFT', $memo->status);
        $this->assertStringStartsWith('MDP/TEST/', $memo->number);

        $this->expectException(RuntimeException::class);

        // Sisa yang bisa diminta tinggal 600 (memo aktif 400).
        $this->makeMemo($po, 700);
    }

    public function test_penerimaan_memperbarui_realisasi_dan_status_memo(): void
    {
        $po = $this->makePurchaseOrder(1000);
        $memo = $this->makeMemo($po, 400);
        app(SupplierDeliveryMemoService::class)->markSent($memo);

        $first = $this->makeReceipt($po, 250, $memo);
        app(InventoryService::class)->postGoodsReceipt($first);

        $memo->refresh()->load('items');
        $this->assertEqualsWithDelta(250, $memo->receivedQuantity(), 0.0001);
        $this->assertEqualsWithDelta(62.5, $memo->progressPercent(), 0.01);
        $this->assertSame('SENT', $memo->status);

        $second = $this->makeReceipt($po, 150, $memo);
        app(InventoryService::class)->postGoodsReceipt($second);

        $memo->refresh()->load('items');
        $this->assertEqualsWithDelta(400, $memo->receivedQuantity(), 0.0001);
        $this->assertSame('RECEIVED', $memo->status);
    }

    public function test_qty_di_atas_sisa_memo_wajib_selisih_lebih_kirim(): void
    {
        $po = $this->makePurchaseOrder(1000);
        $memo = $this->makeMemo($po, 100);
        app(SupplierDeliveryMemoService::class)->markSent($memo);

        $over = $this->makeReceipt($po, 150, $memo);

        try {
            app(InventoryService::class)->postGoodsReceipt($over);
            $this->fail('Penerimaan di atas sisa memo seharusnya ditolak tanpa jenis selisih OVER.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('melebihi sisa memo', $e->getMessage());
        }

        $over->items()->update([
            'discrepancy_type' => 'OVER',
            'discrepancy_reason' => 'Supplier mengirim roll sisa produksi',
        ]);
        app(InventoryService::class)->postGoodsReceipt($over->refresh());

        $this->assertSame('RECEIVED', $memo->refresh()->status);
    }

    public function test_reject_tidak_dihitung_sebagai_realisasi(): void
    {
        $po = $this->makePurchaseOrder(1000);
        $memo = $this->makeMemo($po, 100);
        app(SupplierDeliveryMemoService::class)->markSent($memo);

        $receipt = $this->makeReceipt($po, 80, $memo);
        $receipt->items()->update(['qty_reject' => 20, 'discrepancy_type' => 'DAMAGED', 'discrepancy_reason' => 'Roll sobek']);
        app(InventoryService::class)->postGoodsReceipt($receipt->refresh());

        $memo->refresh()->load('items');
        $this->assertEqualsWithDelta(80, $memo->receivedQuantity(), 0.0001);
        $this->assertEqualsWithDelta(20, $memo->rejectedQuantity(), 0.0001);
        $this->assertEqualsWithDelta(20, $memo->remainingQuantity(), 0.0001);
        $this->assertSame('SENT', $memo->status);
    }

    public function test_penerimaan_tanpa_memo_tetap_berjalan(): void
    {
        $po = $this->makePurchaseOrder(1000);

        $receipt = $this->makeReceipt($po, 300);
        app(InventoryService::class)->postGoodsReceipt($receipt);

        $po->refresh()->load('items');
        $this->assertEqualsWithDelta(300, (float) $po->items->first()->received_quantity, 0.0001);
        $this->assertSame('PARTIALLY_RECEIVED', $po->status);
    }

    public function test_memo_tidak_bisa_ditutup_saat_ada_penerimaan_draft(): void
    {
        $po = $this->makePurchaseOrder(1000);
        $memo = $this->makeMemo($po, 100);
        app(SupplierDeliveryMemoService::class)->markSent($memo);
        $this->makeReceipt($po, 40, $memo);

        $this->expectException(RuntimeException::class);
        app(SupplierDeliveryMemoService::class)->close($memo, 'Sisa tidak dikirim');
    }

    public function test_form_penerimaan_mengisi_item_dari_memo(): void
    {
        $po = $this->makePurchaseOrder(1000);
        $memo = $this->makeMemo($po, 400);
        app(SupplierDeliveryMemoService::class)->markSent($memo);

        Livewire::test(ManageGoodsReceipts::class)
            ->mountAction('create')
            ->set('mountedActionsData.0.purchase_order_id', $po->id)
            ->set('mountedActionsData.0.supplier_delivery_memo_id', $memo->id)
            ->assertSet('mountedActionsData.0.items.0.supplier_delivery_memo_item_id', $memo->items->first()->id)
            ->assertSet('mountedActionsData.0.items.0.quantity', 400)
            // Memo dikosongkan: kembali ke item PO dan tautan baris memo dilepas.
            ->set('mountedActionsData.0.supplier_delivery_memo_id', null)
            ->assertSet('mountedActionsData.0.items.0.supplier_delivery_memo_item_id', null)
            ->assertSet('mountedActionsData.0.items.0.quantity', 1000);
    }

    public function test_memo_dapat_dibuat_dan_diedit_lewat_modal(): void
    {
        $po = $this->makePurchaseOrder(1000);

        Livewire::test(ManageSupplierDeliveryMemos::class)
            ->mountAction('create')
            ->set('mountedActionsData.0.number', 'MDP/TEST/MODAL')
            ->set('mountedActionsData.0.purchase_order_id', $po->id)
            ->set('mountedActionsData.0.memo_date', now()->toDateString())
            ->set('mountedActionsData.0.items.0.quantity', 300)
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $memo = SupplierDeliveryMemo::where('number', 'MDP/TEST/MODAL')->firstOrFail();
        $this->assertSame($po->supplier_id, $memo->supplier_id);
        $this->assertEqualsWithDelta(300, (float) $memo->items()->first()->quantity, 0.0001);

        $editComponent = Livewire::test(ManageSupplierDeliveryMemos::class)
            ->mountTableAction('edit', $memo)
            ->assertOk();

        // Repeater menyimpan baris dengan key UUID, bukan index numerik.
        $items = $editComponent->get('mountedTableActionsData.0.items');
        $itemKey = array_key_first($items);
        $this->assertEqualsWithDelta(300, (float) $items[$itemKey]['quantity'], 0.0001);

        $editComponent
            ->set("mountedTableActionsData.0.items.{$itemKey}.quantity", 250)
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $this->assertEqualsWithDelta(250, (float) $memo->refresh()->items()->first()->quantity, 0.0001);
    }

    public function test_po_berstatus_draft_tidak_bisa_dibuatkan_memo(): void
    {
        $po = $this->makePurchaseOrder(1000, status: 'DRAFT');

        $this->assertArrayNotHasKey($po->id, app(SupplierDeliveryMemoService::class)->eligiblePurchaseOrders());

        try {
            $this->makeMemo($po, 100);
            $this->fail('PO draft seharusnya tidak bisa dibuatkan memo pengiriman.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Dipesan', $e->getMessage());
        }

        $this->assertSame(0, SupplierDeliveryMemo::where('purchase_order_id', $po->id)->count());
    }

    public function test_halaman_memo_dan_detail_realisasi_dapat_dirender(): void
    {
        $po = $this->makePurchaseOrder(1000);
        $memo = $this->makeMemo($po, 400);
        app(SupplierDeliveryMemoService::class)->markSent($memo);
        app(InventoryService::class)->postGoodsReceipt($this->makeReceipt($po, 100, $memo));

        Livewire::test(ManageSupplierDeliveryMemos::class)->assertOk();

        Livewire::test(ViewSupplierDeliveryMemo::class, ['record' => $memo->getRouteKey()])
            ->assertOk()
            ->assertSee($memo->number)
            ->assertSee('Realisasi Item');

        $this->get(route('supplier-delivery-memos.pdf', $memo))->assertOk();
    }

    public function test_role_tanpa_izin_tidak_bisa_membuka_memo(): void
    {
        $this->assertTrue(SupplierDeliveryMemoResource::canViewAny());

        // Semua role boleh melihat memo, tetapi hanya role terkait yang boleh membuat.
        $this->actingAs(User::where('email', 'produksi1@honicel.co.id')->firstOrFail());
        $this->assertTrue(SupplierDeliveryMemoResource::canViewAny());
        $this->assertFalse(SupplierDeliveryMemoResource::canCreate());

        $this->actingAs(User::where('email', 'gudang1@honicel.co.id')->firstOrFail());
        $this->assertTrue(SupplierDeliveryMemoResource::canViewAny());
        $this->assertFalse(SupplierDeliveryMemoResource::canCreate());
    }
}
