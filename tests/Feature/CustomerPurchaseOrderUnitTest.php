<?php

namespace Tests\Feature;

use App\Filament\Resources\CustomerPurchaseOrderResource\Pages\ManageCustomerPurchaseOrders;
use App\Models\Customer;
use App\Models\CustomerPurchaseOrder;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CustomerPurchaseOrderUnitTest extends TestCase
{
    use RefreshDatabase;

    protected Product $core;

    protected Product $board;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'admin@honicel.co.id')->firstOrFail());

        $this->core = Product::where('sku', 'PRD-CORE-BL')->firstOrFail();
        $this->board = Product::where('sku', 'PRD-BOARD-BL')->firstOrFail();
    }

    /** Buka modal "Input PO Customer" dan kembalikan path state item pertama. */
    private function openPoForm(): array
    {
        $component = Livewire::test(ManageCustomerPurchaseOrders::class)->mountAction('create');
        $key = array_key_first($component->get('mountedActionsData.0.items'));

        return [$component, "mountedActionsData.0.items.{$key}"];
    }

    public function test_satuan_item_otomatis_mengikuti_produk_yang_dipilih(): void
    {
        [$component, $path] = $this->openPoForm();

        $component->set("{$path}.product_id", $this->core->id);
        $this->assertSame('M2', $component->get("{$path}.unit"));

        $component->set("{$path}.product_id", $this->board->id);
        $this->assertSame('PCS', $component->get("{$path}.unit"));
    }

    public function test_simpan_po_ditolak_bila_satuan_tidak_sesuai_produk(): void
    {
        [$component, $path] = $this->openPoForm();

        $component
            ->set("{$path}.product_id", $this->board->id)
            ->set("{$path}.description", 'Papan uji')
            ->set("{$path}.unit", 'M2')
            ->set('mountedActionsData.0.number', 'PO/UNIT/1')
            ->set('mountedActionsData.0.customer_id', Customer::firstOrFail()->id)
            ->call('callMountedAction');

        $component->assertHasErrors(["{$path}.unit"]);
        $this->assertSame(0, CustomerPurchaseOrder::count());
    }

    public function test_satuan_dari_produk_tersimpan_apa_adanya(): void
    {
        [$component, $path] = $this->openPoForm();

        $component
            ->set("{$path}.product_id", $this->core->id)
            ->set("{$path}.description", 'Honeycomb Core uji')
            ->set("{$path}.quantity", 4)
            ->set('mountedActionsData.0.number', 'PO/UNIT/2')
            ->set('mountedActionsData.0.customer_id', Customer::firstOrFail()->id)
            ->call('callMountedAction');

        $component->assertHasNoErrors();

        $item = CustomerPurchaseOrder::where('number', 'PO/UNIT/2')->firstOrFail()->items()->firstOrFail();
        $this->assertSame('M2', $item->unit);
    }
}
