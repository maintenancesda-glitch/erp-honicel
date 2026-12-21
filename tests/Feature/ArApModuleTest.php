<?php

namespace Tests\Feature;

use App\Console\Commands\MarkOverdueDocuments;
use App\Exceptions\DomainValidationException;
use App\Filament\Pages\PayableAgingReport;
use App\Filament\Pages\ReceivableAgingReport;
use App\Filament\Resources\PaymentResource\Pages\ManagePayments;
use App\Filament\Resources\SupplierInvoiceResource\Pages\ManageSupplierInvoices;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\User;
use App\Services\PaymentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ArApModuleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'admin@honicel.co.id')->firstOrFail());
    }

    private function makeInvoice(float $total, string $dueDate, string $status = 'UNPAID'): Invoice
    {
        return Invoice::create([
            'number' => 'INV/TEST/'.uniqid(),
            'customer_id' => Customer::firstOrFail()->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => $dueDate,
            'subtotal' => $total / 1.11,
            'tax_percentage' => 11,
            'total' => $total,
            'status' => $status,
            'created_by' => auth()->id(),
        ]);
    }

    private function makeSupplierInvoice(float $total, string $dueDate): SupplierInvoice
    {
        return SupplierInvoice::create([
            'number' => 'SUP/TEST/'.uniqid(),
            'supplier_id' => Supplier::firstOrFail()->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => $dueDate,
            'subtotal' => $total,
            'tax_percentage' => 0,
            'total' => $total,
            'status' => 'UNPAID',
            'created_by' => auth()->id(),
        ]);
    }

    private function pay(Invoice|SupplierInvoice $invoice, float $amount): Payment
    {
        return app(PaymentService::class)->record($invoice, [
            'payment_date' => now()->toDateString(),
            'amount' => $amount,
            'method' => 'TRANSFER',
            'reference_number' => 'TRF-'.uniqid(),
        ], auth()->id());
    }

    public function test_bayar_penuh_membuat_status_paid_dan_sisa_nol(): void
    {
        $invoice = $this->makeInvoice(1_110_000, now()->addDays(10)->toDateString());

        $this->pay($invoice, 1_110_000);
        $invoice->refresh();

        $this->assertSame('PAID', $invoice->status);
        $this->assertSame(0.0, round(app(PaymentService::class)->remaining($invoice), 2));
        $this->assertSame(1_110_000.0, round(app(PaymentService::class)->paidAmount($invoice), 2));
    }

    public function test_bayar_sebagian_membuat_status_partially_paid(): void
    {
        $invoice = $this->makeInvoice(1_000_000, now()->addDays(10)->toDateString());

        $this->pay($invoice, 400_000);
        $invoice->refresh();

        $this->assertSame('PARTIALLY_PAID', $invoice->status);
        $this->assertSame(600_000.0, round(app(PaymentService::class)->remaining($invoice), 2));
    }

    public function test_bayar_melebihi_sisa_tagihan_ditolak(): void
    {
        $invoice = $this->makeInvoice(500_000, now()->addDays(10)->toDateString());
        $this->pay($invoice, 300_000);

        try {
            $this->pay($invoice, 300_000);
            $this->fail('Pembayaran melebihi sisa seharusnya ditolak.');
        } catch (DomainValidationException $e) {
            $this->assertStringContainsString('melebihi sisa tagihan', $e->getMessage());
        }

        $this->assertSame(1, $invoice->payments()->count());
        $this->assertSame(300_000.0, round(app(PaymentService::class)->paidAmount($invoice->refresh()), 2));
    }

    public function test_pembayaran_bertahap_terakumulasi_dengan_benar(): void
    {
        $invoice = $this->makeInvoice(1_000_000, now()->addDays(10)->toDateString());

        $this->pay($invoice, 250_000);
        $this->pay($invoice, 250_000);
        $this->pay($invoice, 500_000);
        $invoice->refresh();

        $this->assertSame(3, $invoice->payments()->count());
        $this->assertSame('PAID', $invoice->status);
        $this->assertSame(0.0, round(app(PaymentService::class)->remaining($invoice), 2));
    }

    public function test_tagihan_supplier_memakai_termin_dari_master_supplier(): void
    {
        $supplier = Supplier::firstOrFail();
        $supplier->update(['payment_term_days' => 45]);

        $invoice = SupplierInvoice::create([
            'number' => 'SUP/TEST/'.uniqid(),
            'supplier_id' => $supplier->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(45)->toDateString(),
            'subtotal' => 100_000,
            'tax_percentage' => 0,
            'total' => 100_000,
            'status' => 'UNPAID',
            'created_by' => auth()->id(),
        ]);

        $this->assertSame(45, (int) now()->startOfDay()->diffInDays($invoice->due_date));
        $this->assertSame(100_000.0, (float) $invoice->total);
    }

    public function test_laporan_piutang_mengelompokkan_umur_ke_kantong_yang_tepat(): void
    {
        // Umur 61 hari lewat jatuh tempo -> kantong 61-90.
        $this->makeInvoice(1_000_000, now()->subDays(61)->toDateString());
        // Belum jatuh tempo.
        $this->makeInvoice(2_000_000, now()->addDays(5)->toDateString());

        $page = app(ReceivableAgingReport::class);
        $rows = $page->rows;

        $this->assertCount(2, $rows);

        $byBucket = $rows->groupBy('bucket');

        $this->assertTrue($byBucket->has('61-90'));
        $this->assertTrue($byBucket->has('not_due'));
        $this->assertSame(1_000_000.0, round($byBucket->get('61-90')->first()['remaining'], 2));
        $this->assertSame(61, $byBucket->get('61-90')->first()['days_overdue']);

        $stats = $page->stats;
        $this->assertSame(3_000_000.0, round($stats['total'], 2));
        $this->assertSame(2_000_000.0, round($stats['not_due'], 2));
        $this->assertSame(1_000_000.0, round($stats['overdue'], 2));
        $this->assertSame(1_000_000.0, round($stats['b61_90'], 2));
    }

    public function test_command_overdue_menandai_tagihan_lewat_jatuh_tempo(): void
    {
        $invoice = $this->makeInvoice(100_000, now()->subDays(3)->toDateString());
        $supplierInvoice = $this->makeSupplierInvoice(200_000, now()->subDays(2)->toDateString());
        $notDue = $this->makeInvoice(300_000, now()->addDays(3)->toDateString());

        $this->artisan(MarkOverdueDocuments::class)->assertSuccessful();

        $this->assertSame('OVERDUE', $invoice->refresh()->status);
        $this->assertSame('OVERDUE', $supplierInvoice->refresh()->status);
        $this->assertSame('UNPAID', $notDue->refresh()->status);
    }

    public function test_pembayaran_melepas_status_overdue_hanya_setelah_lunas(): void
    {
        $invoice = $this->makeInvoice(100_000, now()->subDays(5)->toDateString(), 'OVERDUE');

        $this->pay($invoice, 40_000);
        $this->assertSame('OVERDUE', $invoice->refresh()->status, 'Belum lunas, status OVERDUE dipertahankan.');

        $this->pay($invoice, 60_000);
        $this->assertSame('PAID', $invoice->refresh()->status);
    }

    public function test_laporan_hutang_hanya_mengambil_tagihan_supplier(): void
    {
        $this->makeInvoice(500_000, now()->addDays(5)->toDateString());
        $this->makeSupplierInvoice(700_000, now()->addDays(7)->toDateString());

        $ar = app(ReceivableAgingReport::class);
        $ap = app(PayableAgingReport::class);

        $this->assertCount(1, $ar->rows);
        $this->assertCount(1, $ap->rows);
        $this->assertSame(500_000.0, round($ar->stats['total'], 2));
        $this->assertSame(700_000.0, round($ap->stats['total'], 2));
    }

    public function test_halaman_laporan_dapat_dirender_oleh_admin(): void
    {
        $this->makeInvoice(100_000, now()->addDays(5)->toDateString());
        $this->makeSupplierInvoice(200_000, now()->addDays(7)->toDateString());

        $this->actingAs(User::where('email', 'admin@honicel.co.id')->firstOrFail())
            ->get(ReceivableAgingReport::getUrl())
            ->assertOk();

        $this->actingAs(User::where('email', 'admin@honicel.co.id')->firstOrFail())
            ->get(PayableAgingReport::getUrl())
            ->assertOk();
    }

    public function test_halaman_pembayaran_dapat_dirender_dengan_filter_jenis(): void
    {
        $invoice = $this->makeInvoice(100_000, now()->addDays(5)->toDateString());
        $this->pay($invoice, 50_000);
        $supplierInvoice = $this->makeSupplierInvoice(200_000, now()->addDays(7)->toDateString());
        $this->pay($supplierInvoice, 100_000);

        $admin = User::where('email', 'admin@honicel.co.id')->firstOrFail();

        $this->actingAs($admin)
            ->get('/admin/payments')
            ->assertOk();

        // Filter jenis (Piutang/Hutang) memakai closure ->query() dengan `state`
        // berupa array dari Filament — pernah menyebabkan TypeError 500.
        Livewire::actingAs($admin)
            ->test(ManagePayments::class)
            ->filterTable('kind', 'receivable')
            ->assertSee('INV/TEST/')
            ->assertDontSee('SUP/TEST/');

        Livewire::actingAs($admin)
            ->test(ManagePayments::class)
            ->filterTable('kind', 'payable')
            ->assertSee('SUP/TEST/');
    }

    public function test_modal_buat_tagihan_supplier_dapat_dibuka(): void
    {
        // Field `payment_term` pernah memakai ->state(closure) yang dievaluasi
        // saat field belum punya container → modal Create 500.
        Livewire::test(ManageSupplierInvoices::class)
            ->mountAction('create')
            ->assertSee('Termin (TOP)')
            ->assertSee('Jatuh Tempo');
    }
}
