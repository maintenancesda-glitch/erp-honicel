<?php

namespace Tests\Feature;

use App\Filament\Pages\HppCalculator;
use App\Filament\Resources\DeliveryOrderResource\Pages\ManageDeliveryOrders;
use App\Filament\Resources\InvoiceResource\Pages\ManageInvoices;
use App\Filament\Resources\ProductionLogResource\Pages\ManageProductionLogs;
use App\Filament\Resources\QuotationResource\Pages\ListQuotations;
use App\Filament\Resources\WorkOrderResource\Pages\ManageWorkOrders;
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
