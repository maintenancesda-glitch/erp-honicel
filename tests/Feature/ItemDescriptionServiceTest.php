<?php

namespace Tests\Feature;

use App\Services\ItemDescriptionService;
use Tests\TestCase;

class ItemDescriptionServiceTest extends TestCase
{
    private function make(): ItemDescriptionService
    {
        return new ItemDescriptionService;
    }

    public function test_deskripsi_board(): void
    {
        $this->assertSame(
            'HCB - 2000 x 1200 - T.20 BL - Kraft 150 GSM',
            $this->make()->make('BOARD', [
                'length_mm' => 2000,
                'width_mm' => 1200,
                'thickness_mm' => 20,
                'cell_code' => 'BL',
                'top_paper' => 'Kraft 150 GSM',
            ])
        );
    }

    public function test_deskripsi_core(): void
    {
        $this->assertSame(
            'HCC - BL - Medium 120 GSM - 1300 - 20',
            $this->make()->make('CORE', [
                'cell_code' => 'BL',
                'core_paper' => 'Medium 120 GSM',
                'roll_width_mm' => 1300,
                'thickness_mm' => 20,
            ])
        );
    }

    public function test_deskripsi_siku(): void
    {
        $this->assertSame(
            'SIK - 50 x 70 x 5 x 2000',
            $this->make()->make('EDGE_PROTECTOR', [
                'side_a_mm' => 50,
                'side_b_mm' => 70,
                'thickness_mm' => 5,
                'length_mm' => 2000,
            ])
        );
    }

    public function test_deskripsi_pallet_dan_papan_potong(): void
    {
        $spec = ['length_mm' => 1200, 'width_mm' => 1000, 'thickness_mm' => 150];

        $this->assertSame('HCP - 1200 x 1000 x 150', $this->make()->make('PALLET', $spec));
        $this->assertSame('CNC - 1200 x 1000 x 150', $this->make()->make('DIE_CUT', $spec));
        $this->assertSame('PPK - 1200 x 1000 x 150', $this->make()->make('PAPAN_KECIL', $spec));
    }

    public function test_tebal_desimal_memakai_koma(): void
    {
        $this->assertSame(
            'HCB - 2000 x 1200 - T.20,5 BL - Kraft 150 GSM',
            $this->make()->make('BOARD', [
                'length_mm' => 2000,
                'width_mm' => 1200,
                'thickness_mm' => 20.5,
                'cell_code' => 'BL',
                'top_paper' => 'Kraft 150 GSM',
            ])
        );
    }

    public function test_spesifikasi_belum_lengkap_tidak_menghasilkan_deskripsi(): void
    {
        $this->assertNull($this->make()->make('BOARD', [
            'length_mm' => 2000,
            'width_mm' => 0,
            'thickness_mm' => 20,
            'top_paper' => 'Kraft 150 GSM',
        ]));
    }
}
