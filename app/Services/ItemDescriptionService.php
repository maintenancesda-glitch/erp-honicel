<?php

namespace App\Services;

/**
 * Menyusun deskripsi item quotation otomatis dari spesifikasi teknis.
 * Format (tanda baca & spasi mengikuti standar penawaran):
 *   Honeycomb Board        -> HCB - {panjang} x {lebar} - T.{tebal} {kode cell} - {jenis kertas}
 *   Honeycomb Core         -> HCC - {kode cell} - {jenis kertas} - {lebar roll} - {tebal}
 *   Siku / Edge Protector  -> SIK - {sisi A} x {sisi B} x {tebal} x {panjang}
 *   Pallet Honeycomb       -> HCP - {panjang} x {lebar} x {tebal}
 *   Papan Potong CNC       -> CNC - {panjang} x {lebar} x {tebal}
 *   Papan Potong Kecil     -> PPK - {panjang} x {lebar} x {tebal}
 */
class ItemDescriptionService
{
    /**
     * @param  array<string, mixed>  $spec
     *   length_mm, width_mm, thickness_mm, cell_code, roll_width_mm, side_a_mm, side_b_mm,
     *   core_paper, top_paper, bottom_paper (nama material kertas)
     */
    public function make(string $category, array $spec): ?string
    {
        return match ($category) {
            'BOARD' => $this->board($spec),
            'CORE' => $this->core($spec),
            'EDGE_PROTECTOR' => $this->siku($spec),
            'PALLET' => $this->pallet($spec),
            'DIE_CUT' => $this->cut('CNC', $spec),
            'PAPAN_KECIL' => $this->cut('PPK', $spec),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $spec
     */
    private function board(array $spec): ?string
    {
        $paper = $spec['top_paper'] ?: ($spec['bottom_paper'] ?: null);

        if (! $paper || ! $this->filled($spec, ['length_mm', 'width_mm', 'thickness_mm'])) {
            return null;
        }

        return 'HCB - '.$this->num($spec['length_mm'])
            .' x '.$this->num($spec['width_mm'])
            .' - T.'.$this->num($spec['thickness_mm'])
            .' '.($spec['cell_code'] ?: '-')
            .' - '.$paper;
    }

    /**
     * @param  array<string, mixed>  $spec
     */
    private function core(array $spec): ?string
    {
        $paper = $spec['core_paper'] ?: null;

        if (! $paper || ! $this->filled($spec, ['roll_width_mm', 'thickness_mm'])) {
            return null;
        }

        return 'HCC - '.($spec['cell_code'] ?: '-')
            .' - '.$paper
            .' - '.$this->num($spec['roll_width_mm'])
            .' - '.$this->num($spec['thickness_mm']);
    }

    /**
     * @param  array<string, mixed>  $spec
     */
    private function siku(array $spec): ?string
    {
        if (! $this->filled($spec, ['side_a_mm', 'side_b_mm', 'thickness_mm', 'length_mm'])) {
            return null;
        }

        return 'SIK - '.$this->num($spec['side_a_mm'])
            .' x '.$this->num($spec['side_b_mm'])
            .' x '.$this->num($spec['thickness_mm'])
            .' x '.$this->num($spec['length_mm']);
    }

    /**
     * @param  array<string, mixed>  $spec
     */
    private function pallet(array $spec): ?string
    {
        if (! $this->filled($spec, ['length_mm', 'width_mm', 'thickness_mm'])) {
            return null;
        }

        return 'HCP - '.$this->num($spec['length_mm'])
            .' x '.$this->num($spec['width_mm'])
            .' x '.$this->num($spec['thickness_mm']);
    }

    /**
     * @param  array<string, mixed>  $spec
     */
    private function cut(string $prefix, array $spec): ?string
    {
        if (! $this->filled($spec, ['length_mm', 'width_mm', 'thickness_mm'])) {
            return null;
        }

        return $prefix.' - '.$this->num($spec['length_mm'])
            .' x '.$this->num($spec['width_mm'])
            .' x '.$this->num($spec['thickness_mm']);
    }

    /**
     * @param  array<string, mixed>  $spec
     * @param  list<string>  $keys
     */
    private function filled(array $spec, array $keys): bool
    {
        foreach ($keys as $key) {
            if ((float) ($spec[$key] ?? 0) <= 0) {
                return false;
            }
        }

        return true;
    }

    /** Angka tanpa nol di belakang koma, desimal memakai koma (gaya Indonesia). */
    private function num(mixed $value): string
    {
        $number = (float) $value;

        if (floor($number) === $number) {
            return number_format($number, 0, ',', '');
        }

        return rtrim(rtrim(number_format($number, 2, ',', ''), '0'), ',');
    }
}
