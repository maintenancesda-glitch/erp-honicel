<?php

namespace Tests\Feature;

use App\Filament\Pages\PressBsReport;
use App\Filament\Resources\PressBsFormResource\Pages\ListPressBsForms;
use App\Models\PressBsForm;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Form Press BS — dokumen pengisian manual operator: jumlah bal, total berat,
 * halaman daftar, dan cetakan PDF-nya.
 */
class PressBsFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->actingAs(User::where('email', 'admin@honicel.co.id')->firstOrFail());
    }

    public function test_jumlah_bal_dan_total_berat_dihitung_dari_daftar(): void
    {
        // Data contoh sesuai form kertas: 7 bal, total 1.443,15 kg.
        $form = PressBsForm::create([
            'log_date' => '2026-12-24',
            'shift' => 'SHIFT_3',
            'machine_name' => 'Press BS 1',
            'operator_name' => 'Ade & Faisal',
            'ball_weights' => [
                ['kg' => 194.10, 'note' => ''],
                ['kg' => 227.65, 'note' => ''],
                ['kg' => 227.85, 'note' => ''],
                ['kg' => 196.25, 'note' => ''],
                ['kg' => 199.30, 'note' => ''],
                ['kg' => 202.90, 'note' => ''],
                ['kg' => 195.10, 'note' => 'bal terakhir'],
            ],
        ]);

        $this->assertSame(7, $form->totalBalls());
        $this->assertEqualsWithDelta(1443.15, $form->totalKg(), 0.0001);
        $this->assertEqualsWithDelta(1443.15 / 7, $form->kgPerBall(), 0.0001);
        $this->assertSame('7 (tujuh)', $form->totalBallsWords());
    }

    public function test_baris_kosong_dibuang_sebelum_disimpan(): void
    {
        $form = PressBsForm::create([
            'log_date' => '2026-12-24',
            'shift' => 'SHIFT_1',
            'machine_name' => 'Press BS 1',
            'operator_name' => 'Ade',
            'ball_weights' => [
                ['kg' => null, 'note' => ''],
                ['kg' => '', 'note' => ''],
                ['kg' => 'bukan-angka', 'note' => ''],
                ['kg' => 10, 'note' => 'isi'],
            ],
        ]);

        $this->assertSame(1, $form->totalBalls());
        $this->assertEqualsWithDelta(10, $form->totalKg(), 0.0001);
        $this->assertSame('isi', $form->ballWeights()[0]['note']);
    }

    public function test_halaman_daftar_form_press_bs_terbuka(): void
    {
        PressBsForm::create([
            'log_date' => '2026-12-24',
            'shift' => 'SHIFT_3',
            'machine_name' => 'Press BS 1',
            'operator_name' => 'Ade & Faisal',
            'ball_weights' => [['kg' => 100, 'note' => '']],
        ]);

        Livewire::test(ListPressBsForms::class)
            ->assertOk()
            ->assertSee('Form Press BS')
            ->assertSee('Press BS 1')
            ->assertSee('Ade & Faisal');
    }

    public function test_cetak_form_press_bs_menghasilkan_pdf(): void
    {
        $form = PressBsForm::create([
            'log_date' => '2026-12-24',
            'shift' => 'SHIFT_3',
            'machine_name' => 'Press BS 1',
            'operator_name' => 'Ade & Faisal',
            'ball_weights' => [
                ['kg' => 194.10, 'note' => ''],
                ['kg' => 227.65, 'note' => ''],
            ],
        ]);

        $this->get(route('press-bs-forms.pdf', $form))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $pdf = Pdf::loadView('pdf.press-bs-form', ['form' => $form])->output();
        $this->assertStringStartsWith('%PDF', $pdf);
    }

    public function test_laporan_press_bs_membaca_form_manual(): void
    {
        PressBsForm::create([
            'log_date' => now()->toDateString(),
            'shift' => 'SHIFT_1',
            'machine_name' => 'Press BS 1',
            'operator_name' => 'Ade',
            'ball_weights' => [['kg' => 60, 'note' => ''], ['kg' => 40, 'note' => '']],
        ]);

        $summary = Livewire::test(PressBsReport::class)
            ->instance()->summary;

        $this->assertEqualsWithDelta(100, $summary['pressed_kg'], 0.0001);
        $this->assertSame(2, $summary['pressed_balls']);
        $this->assertSame(1, $summary['press_forms']);
    }
}
