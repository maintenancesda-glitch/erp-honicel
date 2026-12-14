<?php

namespace Tests\Feature;

use App\Filament\Pages\BatchDetail;
use App\Filament\Pages\FinishedGoodsStock;
use App\Models\ProductionLine;
use App\Models\ProductionLog;
use App\Models\User;
use App\Models\WorkOrder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BatchNumberTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'admin@honicel.co.id')->firstOrFail());
    }

    private function log(string $machineName, string $date = '2026-12-11'): ProductionLog
    {
        $line = ProductionLine::where('process_type', 'LAMINATING')->firstOrFail();

        $workOrder = WorkOrder::create([
            'number' => 'WO/BATCH/TEST-'.(WorkOrder::count() + 1),
            'description' => 'Test nomor batch',
            'target_qty' => 1000,
            'scheduled_date' => $date,
            'production_line_id' => $line->id,
            'unit' => 'PCS',
            'shift' => 'SHIFT_2',
            'status' => 'APPROVED',
        ]);

        return ProductionLog::create([
            'work_order_id' => $workOrder->id,
            'log_date' => $date,
            'shift' => 'SHIFT_2',
            'leader_name' => 'Wayan',
            'machine_name' => $machineName,
            'good_qty' => 600,
            'good_weight_kg' => 1510,
            'machine_data' => [
                'cell_mm' => 15,
                'length_mm' => 2000,
                'width_mm' => 1000,
                'thickness_mm' => 20,
            ],
            'status' => 'POSTED',
            'posted_at' => now(),
        ]);
    }

    public function test_nomor_batch_memakai_tanggal_kode_mesin_dan_urutan(): void
    {
        $first = $this->log('Mesin Laminating 1');
        $second = $this->log('Mesin Laminating 1');
        $other = $this->log('Mesin ECK 2');
        $otherDay = $this->log('Mesin Laminating 1', '2026-12-12');

        $this->assertSame('LB-20261211-LAM1-01', $first->batch_number);
        $this->assertSame('LB-20261211-LAM1-02', $second->batch_number);
        $this->assertSame('LB-20261211-ECK2-01', $other->batch_number);
        $this->assertSame('LB-20261212-LAM1-01', $otherDay->batch_number);
    }

    public function test_laporan_draft_yang_tanggalnya_dikoreksi_mendapat_nomor_baru(): void
    {
        $log = $this->log('Mesin Laminating 1');
        $log->update(['status' => 'DRAFT']);

        $log->update(['log_date' => '2026-12-13']);

        $this->assertSame('LB-20261213-LAM1-01', $log->fresh()->batch_number);
    }

    public function test_halaman_detail_batch_menampilkan_data_produksi_dan_qr(): void
    {
        $log = $this->log('Mesin Laminating 1');

        Livewire::test(BatchDetail::class, ['batchNumber' => $log->batch_number])
            ->assertOk()
            ->assertSee($log->batch_number)
            ->assertSee('BOARD-2000X1000X20-C15')
            ->assertSee('Honeycomb Board 2000 × 1000 × 20 mm (Cell 15 mm)', escape: false)
            ->assertSee('Wayan')
            ->assertSee('<svg', escape: false);
    }

    public function test_qr_batch_tampil_di_halaman_stok_dan_bisa_diambil_sebagai_gambar(): void
    {
        $log = $this->log('Mesin Laminating 1');

        $this->get(FinishedGoodsStock::getUrl())
            ->assertOk()
            ->assertSee($log->batch_number)
            ->assertSee(route('production-logs.qr', $log), escape: false);

        $this->get(route('production-logs.qr', $log))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml')
            ->assertSee('<svg', escape: false);
    }

    public function test_label_qr_100x150_mm_bisa_dibuka_dan_dicetak_pdf(): void
    {
        $log = $this->log('Mesin Laminating 1');

        $this->get(route('production-logs.label', $log))
            ->assertOk()
            ->assertSee($log->batch_number)
            ->assertSee('size: 100mm 150mm', escape: false)
            ->assertSee('BOARD-2000X1000X20-C15')
            ->assertSee('data:image/png;base64,', escape: false);

        $this->get(route('production-logs.label.pdf', $log))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_alamat_detail_batch_dibuka_dari_nomor_batch_dan_404_untuk_nomor_asing(): void
    {
        $log = $this->log('Mesin Laminating 1');

        $this->get(BatchDetail::getUrl(['batchNumber' => $log->batch_number]))->assertOk();
        $this->get(BatchDetail::getUrl(['batchNumber' => 'LB-20991231-LAM1-99']))->assertNotFound();
    }
}
