<?php

namespace Tests\Feature;

use App\Filament\Resources\InvoiceResource\Pages\ManageInvoices;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InvoiceModalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'admin@honicel.co.id')->firstOrFail());
    }

    public function test_invoice_dibuat_lewat_modal_dan_total_dihitung(): void
    {
        Livewire::test(ManageInvoices::class)
            ->mountAction('create')
            ->set('mountedActionsData.0.customer_id', Customer::firstOrFail()->id)
            ->set('mountedActionsData.0.subtotal', 1000000)
            ->set('mountedActionsData.0.tax_percentage', 11)
            ->call('callMountedAction')
            ->assertHasNoErrors();

        $invoice = Invoice::latest('id')->firstOrFail();

        $this->assertSame(1110000.0, (float) $invoice->total);
    }
}
