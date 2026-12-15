<?php

/*
|--------------------------------------------------------------------------
| Parameter Teknis Manufaktur Honeycomb Paper
|--------------------------------------------------------------------------
| Nilai default diambil dari prototipe (docs/legacy-prototype.html) dan
| dapat ditimpa melalui tabel master (`core_cell_factors`,
| `production_lines`) maupun input form.
*/

return [
    'waste_percentage' => 10,

    // Aplikasi lem inti (Mesin ECK). Konsumsi lem dihitung per m² core dari
    // geometri cell (pitch/glue line), bukan persentase tetap dari berat kertas.
    // Cell kecil -> pitch kecil -> garis lem per m² bertambah -> lem makin banyak.
    'glue_application' => [
        // Gramatur lem basah pada area pengeleman (g/m²).
        'core_spread_gsm' => 150,
        // Lebar garis lem relatif terhadap pitch/cell (EMPHA: 0,19 - 0,32).
        'glue_line_width_ratio' => 0.20,
        // Faktor geometri heksagonal: garis lem per cell per satuan luas.
        'glue_line_factor' => 2.31,
    ],

    // Matriks cell (Kalkulator Mesin ECK) — fallback bila tabel belum terisi.
    'cells' => [
        'AAA' => ['code' => 'AAA', 'cell_size_mm' => 6,  'b' => 2.66,  'f' => 4.13,  'alpha' => 53.5, 'pipe' => 'PIPA-1 (Small Cell)'],
        'AA' => ['code' => 'AA', 'cell_size_mm' => 8,  'b' => 3.55,  'f' => 5.50,  'alpha' => 56.2, 'pipe' => 'PIPA-1 (Small Cell)'],
        'AL' => ['code' => 'AL', 'cell_size_mm' => 10, 'b' => 4.44,  'f' => 6.88,  'alpha' => 57.5, 'pipe' => 'PIPA-2 (Medium Cell)'],
        'AB' => ['code' => 'AB', 'cell_size_mm' => 12, 'b' => 5.33,  'f' => 8.25,  'alpha' => 58.5, 'pipe' => 'PIPA-2 (Medium Cell)'],
        'BL' => ['code' => 'BL', 'cell_size_mm' => 15, 'b' => 6.66,  'f' => 10.31, 'alpha' => 59.5, 'pipe' => 'PIPA-2 (Medium Cell)'],
        'CL' => ['code' => 'CL', 'cell_size_mm' => 21, 'b' => 9.32,  'f' => 14.44, 'alpha' => 60.5, 'pipe' => 'PIPA-3 (Large Cell)'],
        'DL' => ['code' => 'DL', 'cell_size_mm' => 25, 'b' => 11.09, 'f' => 17.19, 'alpha' => 61.5, 'pipe' => 'PIPA-3 (Large Cell)'],
        'EL' => ['code' => 'EL', 'cell_size_mm' => 30, 'b' => 13.31, 'f' => 20.63, 'alpha' => 62.2, 'pipe' => 'PIPA-4 (XL Cell)'],
        'FL' => ['code' => 'FL', 'cell_size_mm' => 40, 'b' => 17.75, 'f' => 27.50, 'alpha' => 63.0, 'pipe' => 'PIPA-4 (XL Cell)'],
    ],

    // Tabel acuan lapangan: lebar kertas chip & linear per ukuran siku (mm).
    'siku_widths' => [
        ['a' => 30, 'b' => 30, 'chip' => 52, 'linear' => 120],
        ['a' => 35, 'b' => 35, 'chip' => 60, 'linear' => 140],
        ['a' => 40, 'b' => 40, 'chip' => 72, 'linear' => 160],
        ['a' => 45, 'b' => 45, 'chip' => 80, 'linear' => 180],
        ['a' => 50, 'b' => 50, 'chip' => 92, 'linear' => 200],
        ['a' => 55, 'b' => 55, 'chip' => 100, 'linear' => 220],
        ['a' => 60, 'b' => 60, 'chip' => 112, 'linear' => 240],
        ['a' => 70, 'b' => 70, 'chip' => 132, 'linear' => 280],
        ['a' => 75, 'b' => 75, 'chip' => 140, 'linear' => 300],
        ['a' => 80, 'b' => 80, 'chip' => 152, 'linear' => 320],
        ['a' => 80, 'b' => 50, 'chip' => 120, 'linear' => 260],
    ],

    // Parameter mesin / lini (default prototipe).
    'sim_params' => [
        'eck_speed_min' => 300, 'eck_speed_avg' => 400, 'eck_speed_max' => 500, 'eck_rolls' => 6,
        'eck_eff' => 80, 'eck_hours_day' => 16, 'eck_sdm' => 3,
        'lam_speed_min' => 7, 'lam_speed_avg' => 11, 'lam_speed_max' => 15, 'lam_lines' => 2,
        'lam_eff' => 80, 'lam_hours_day' => 16, 'lam_sdm' => 4,
        'pot_speed_base' => 15, 'pot_handling' => 1.25, 'pot_machines' => 4,
        'pot_eff' => 80, 'pot_hours_day' => 8, 'pot_sdm' => 2,
        // Geometri papan induk & pisau (sheet 5 workbook PPIC).
        'pot_max_knives' => 9,
        'pot_min_board_length_mm' => 1200, 'pot_max_board_length_mm' => 3600,
        'pot_target_board_length_mm' => 2440,
        'cnc_speed_base' => 6, 'cnc_lines' => 2, 'cnc_eff' => 80, 'cnc_hours_day' => 8, 'cnc_sdm' => 2,
        // Faktor keliling lintasan CNC (potong + naik/turun pisau & perpindahan).
        'cnc_path_factor' => 1.15,
        'asm_time_per_set' => 4.5, 'asm_lines' => 2, 'asm_eff' => 80, 'asm_hours_day' => 8, 'asm_sdm' => 3,
        'siku_speed_min' => 5, 'siku_speed_max' => 17, 'siku_lines' => 1,
        'siku_eff' => 80, 'siku_hours_day' => 8, 'siku_sdm' => 3,
        // Referensi rumus speed siku (sheet 7): panjang 500-2000 mm, tebal 4,5 mm.
        'siku_length_min_mm' => 500, 'siku_length_max_mm' => 2000, 'siku_thickness_ref_mm' => 4.5,
        'slit_speed_base' => 25, 'slit_lines' => 1, 'slit_eff' => 85, 'slit_hours_day' => 8, 'slit_sdm' => 2,
        // Berat standar satu roll hasil slit, dipakai bila operator tidak menimbang roll.
        'slit_roll_weight_kg' => 25,
        'press_kg_per_hr' => 350, 'press_lines' => 2, 'press_eff' => 85, 'press_hours_day' => 8, 'press_sdm' => 2,
        // Paper core (selongsong inti roll) tidak bisa dipress ball; diperkirakan
        // dari berat kertas yang dipakai Mesin ECK, Laminating, dan Slitting.
        'paper_core_pct' => 1.2,
    ],

    // Asumsi biaya default (dapat diubah di form / master).
    'cost_params' => [
        'core_paper_price' => 7750,
        'liner_paper_price' => 8500,
        'glue_price' => 20000,
        'labor_rate_per_hour' => 35000,
        'opex_machine_per_hour' => 285000,
        'capex_machine_per_hour' => 425000,
        'indirect_opex_percentage' => 25,
        'pallet_cost' => 75000,
        'prep_hours' => 0.25,
        'margin_percentage' => 25,
        'tax_percentage' => 11,
        'eur_rate' => 20000,
    ],

    'pallet' => [
        'length_mm' => 1200,
        'width_mm' => 1000,
        'max_height_mm' => 1000,
        'eck_max_height_mm' => 800,
    ],
];
