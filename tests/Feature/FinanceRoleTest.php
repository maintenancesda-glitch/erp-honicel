<?php

namespace Tests\Feature;

use App\Filament\Pages\OeeReport;
use App\Filament\Pages\PayableAgingReport;
use App\Filament\Pages\ReceivableAgingReport;
use App\Filament\Resources\InvoiceResource;
use App\Filament\Resources\InvoiceResource\Pages\ManageInvoices;
use App\Filament\Resources\PaymentResource\Pages\ManagePayments;
use App\Filament\Resources\ProductionLogResource;
use App\Filament\Resources\SalesOrderResource;
use App\Filament\Resources\SupplierInvoiceResource;
use App\Filament\Resources\SupplierInvoiceResource\Pages\ManageSupplierInvoices;
use App\Filament\Resources\WorkOrderResource;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Role finance: tagihan AR/AP + pembayaran, baca dokumen sumber, tanpa produksi. */
class FinanceRoleTest extends TestCase
{
    use RefreshDatabase;

    protected User $finance;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);

        $this->finance = User::where('email', 'finance1@honicel.co.id')->firstOrFail();
        $this->actingAs($this->finance);
    }

    public function test_role_finance_terdaftar_dengan_izin_keuangan(): void
    {
        $role = Role::findByName('finance');

        foreach ([
            'create_invoice', 'update_invoice',
            'create_supplier_invoice', 'update_supplier_invoice',
            'view_any_payment', 'view_payment',
            'view_any_sales_order', 'view_any_delivery_order', 'view_any_purchase_order',
        ] as $permission) {
            $this->assertTrue($role->hasPermissionTo($permission), "finance harus punya {$permission}");
        }

        // Bukan pengurus produksi/master dan tidak bisa menghapus tagihan.
        foreach ([
            'create_work_order', 'create_production_log', 'delete_invoice',
            'delete_supplier_invoice', 'manage-users',
        ] as $permission) {
            $this->assertFalse($role->hasPermissionTo($permission), "finance tidak boleh punya {$permission}");
        }
    }

    public function test_menu_keuangan_dapat_dibuka_finance(): void
    {
        $this->assertTrue(InvoiceResource::canViewAny());
        $this->assertTrue(InvoiceResource::canCreate());
        $this->assertTrue(SupplierInvoiceResource::canViewAny());
        $this->assertTrue(SupplierInvoiceResource::canCreate());
        $this->assertTrue(SalesOrderResource::canViewAny());

        Livewire::test(ManageInvoices::class)->assertOk();
        Livewire::test(ManageSupplierInvoices::class)->assertOk();
        Livewire::test(ManagePayments::class)->assertOk();
        Livewire::test(ReceivableAgingReport::class)->assertOk();
        Livewire::test(PayableAgingReport::class)->assertOk();
    }

    public function test_finance_tidak_bisa_membuka_laporan_dan_input_produksi(): void
    {
        $this->assertFalse(OeeReport::canAccess());
        $this->assertFalse(WorkOrderResource::canCreate());
        $this->assertFalse(ProductionLogResource::canCreate());
        $this->assertFalse(InvoiceResource::canDeleteAny());
    }
}
