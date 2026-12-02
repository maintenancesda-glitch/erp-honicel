<?php

namespace Tests\Feature;

use App\Filament\Resources\QuotationResource\Pages\ListQuotations;
use App\Models\Customer;
use App\Models\Material;
use App\Models\Quotation;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class QuotationModalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'admin@honicel.co.id')->firstOrFail());
    }

    public function test_quotation_dibuat_lewat_modal_dan_dihitung_ulang_server_side(): void
    {
        $paperId = Material::where('category', 'PAPER_ROLL')->value('id');

        $component = Livewire::test(ListQuotations::class)->mountAction('create');
        $key = array_key_first($component->get('mountedActionsData.0.items'));
        $base = "mountedActionsData.0.items.{$key}";

        $component
            ->set('mountedActionsData.0.customer_id', Customer::firstOrFail()->id)
            ->set("{$base}.description", 'Honeycomb Board uji')
            ->set("{$base}.product_category", 'BOARD')
            ->set("{$base}.cell_code", 'BL')
            ->set("{$base}.length_mm", 1000)
            ->set("{$base}.width_mm", 1600)
            ->set("{$base}.thickness_mm", 20)
            ->set("{$base}.core_paper_material_id", $paperId)
            ->set("{$base}.quantity", 10)
            ->set("{$base}.unit", 'PCS')
            ->call('callMountedAction');

        $component->assertHasNoErrors();

        $quotation = Quotation::with('items')->latest('id')->firstOrFail();
        $item = $quotation->items->first();

        $this->assertNotNull($item, 'Item quotation harus tersimpan dari modal');
        $this->assertNotNull($item->calc_snapshot, 'QuotationService::recalculate harus jalan setelah modal create');
        $this->assertGreaterThan(0, (float) $item->selling_price_per_pcs);
        $this->assertGreaterThan(0, (float) $quotation->total);

        // Edit juga lewat modal (halaman edit sudah dihapus).
        Livewire::test(ListQuotations::class)
            ->mountTableAction('edit', $quotation)
            ->assertOk()
            ->assertSee('Item & Spesifikasi Teknis');
    }
}
