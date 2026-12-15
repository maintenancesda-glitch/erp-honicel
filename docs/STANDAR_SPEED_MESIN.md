# Standar Speed Mesin & Konversi ke Hasil Produksi

> Sumber: `Simulasi_PPIC_PO_Monitoring.xlsx` (worksheet `5. Potong Papan Kecil`
> dan `7. Produksi Siku`, plus sheet 3, 4, 6 untuk kelengkapan).
> Dokumen ini mencatat parameter yang dipakai PPIC dan cara mengubahnya
> menjadi satuan hasil (pcs) supaya performance OEE bisa dihitung.

---

## 1. Status: parameter sudah ada di aplikasi

Nilai speed di master **sudah sesuai** workbook:

| Lini (`production_lines`) | Proses | Min / Avg / Max | Sheet sumber |
|---|---|---|---|
| Mesin ECK 1 & 2 | ECK | 300 / 400 / 500 potong/menit | 3 |
| Mesin Laminating 1 & 2 | LAMINATING | 7 / 11 / 15 m/menit | 4 |
| Mesin Potong Papan Kecil 1–3 | CUTTING | 6 / 15 / 25 m/menit | 5 |
| CNC Router | CNC | 4 / 6 / 10 m/menit | — (asumsi) |
| Stasiun Assembling | ASSEMBLING | 0 / 0 / 0 (pakai waktu rakit) | 6 |
| Mesin Siku 1 & 2 | ANGLEBOARD | 5 / 11 / 17 m/menit | 7 |
| Mesin Slitter | SLITTING | 15 / 25 / 35 m/menit | — (asumsi) |
| Mesin Press Pallet | PRESS | 250 / 350 / 450 kg/jam | — (asumsi) |

Nilai default di `config/honeycomb.php` (`sim_params`) juga sama.

Konversi ke satuan hasil sudah diterapkan di `OeeService::rateInfo()` untuk
kedelapan jenis mesin (14 Des 2026), sehingga performance dan OEE setiap
mesin bisa dihitung tanpa rate manual.

---

## 2. Parameter Operasional (sesuai workbook)

### 2.1 Mesin ECK — sheet 3

| Parameter | Nilai |
|---|---|
| Speed min / avg / max | 300 / 400 / 500 potong per menit |
| Jumlah roll per potong | 6 |
| Efisiensi | 80% |
| Jam kerja/hari | 16 |
| Waste | 10% |
| Palet | 1200 × 1000 mm, tinggi max 800 mm |

### 2.2 Mesin Laminating — sheet 4

| Parameter | Nilai |
|---|---|
| Speed min / rata-rata / max | 7 / 11 / 15 m/menit |
| Efisiensi | 80% |
| Lem | 25% dari core |
| Waste stasiun | 10% |
| Jam kerja/hari | 16 |

### 2.3 Potong Papan Kecil — sheet 5

| Parameter | Nilai |
|---|---|
| Speed dasar | 15 m/menit |
| Mode speed | AUTO (atau MANUAL, pakai speed manual) |
| Speed manual | 15 m/menit |
| Maks pisau per mesin | 9 |
| Handling per papan | 1,25 menit |
| Efisiensi potong | 80% |
| Waste potong | 10% |
| Jumlah mesin aktif | 4 (bisa 1–6) |
| Jam kerja/mesin/hari | 8 |

**Rumus speed potong (kolom O sheet 5):**

```
speed = ROUND(MAX(6, MIN(25, 15 − (pisau − 1) × 0,4 − MAX(0, tebal − 20) × 0,15)), 1)
```

Semakin banyak pisau dan semakin tebal papan, speed turun. Batas bawah 6
m/menit, batas atas 25 m/menit.

**Rumus beban kerja (kolom N, P, T):**

```
speed_efektif = speed × efisiensi (80%)
jarak_total   = papan_induk × (pass_longitudinal × panjang_papan/1000
                             + pass_transversal × lebar_keluar/1000)
jam_mesin     = (jarak_total / speed_efektif + papan_induk × 1,25) / 60
```

`lebar_keluar` (W_out) dan `pass` dihitung di sheet 4 dari ukuran potong dan
optimasi papan induk; yield per papan ada di kolom J.

### 2.4 Assembling — sheet 6

| Parameter | Nilai |
|---|---|
| Waktu rakit per set | 4,5 menit |
| Jumlah line/meja | 2 |
| Efisiensi | 80% |
| Waste | 10% |
| Jam kerja/hari | 8 |

Sudah dipakai OEE (`rate = 60 / 4,5 = 13,3 set/menit`).

### 2.5 Mesin Siku — sheet 7

| Parameter | Nilai |
|---|---|
| Speed min / max | 5 / 17 m/menit |
| Panjang referensi max / min | 2000 / 500 mm |
| Efisiensi | 80% |
| Lem | 15% dari FG |
| Waste | 10% |
| Jam kerja/hari | 8 |

**Rumus speed siku (kolom R sheet 7):**

```
speed = ROUND(MAX(5, MIN(17,
            5 + ((panjang − 500) / (2000 − 500)) × (17 − 5)
              − MAX(0, tebal − 4,5) × 0,5)), 1)
```

Semakin pendek siku → speed semakin pelan (agar packing tidak kewalahan).
Semakin tebal (> 4,5 mm) → speed juga turun.

**Rumus lead time (kolom N, S, T):**

```
panjang_lari = (panjang_siku/1000) × qty × (1 + waste 10%)
speed_efektif = speed × 80%
lead_time_menit = panjang_lari / speed_efektif
```

---

## 3. Konversi ke Satuan OEE

Rate OEE memakai **kecepatan teoretis tanpa faktor efisiensi 80% dan tanpa
waste 10%**. Kedua faktor itu adalah target kinerja, bukan batas mesin; kalau
ikut dimasukkan, performance otomatis 1,1× lipat dan OEE selalu mentok.

### 3.1 Mesin Siku

Parameter yang dibutuhkan sudah tersimpan di laporan produksi
(`machine_data`): `length_mm` (Panjang Siku) dan `actual_thickness_mm`
(Tebal Aktual).

```
speed = ROUND(MAX(5, MIN(17, 5 + ((panjang − 500)/1500) × 12
                                − MAX(0, tebal − 4,5) × 0,5)), 1)   [m/menit]
rate  = speed / (panjang / 1000)                                  [pcs/menit]
```

Contoh: panjang 1000 mm, tebal 5 mm → speed 8,8 m/menit → **8,8 pcs/menit**.
(6,55 pcs/menit adalah kapasitas rencana setelah efisiensi 80% dan waste 10%.)

### 3.2 Potong Papan Kecil

Satu papan induk menghasilkan beberapa pcs, jadi rate dihitung dari rencana
potong:

```
yield_per_papan = kolom × baris
waktu_per_papan = jarak_lintasan / speed + 1,25 menit handling
rate            = yield_per_papan / waktu_per_papan            [pcs/menit]
```

Lebar papan induk (W_out) diambil berurutan dari:

1. `machine_data.parent_width_mm` bila operator mengisinya;
2. `workOrder.calc_snapshot.geometry.width_out_mm` dari SPK terpilih.

Bila keduanya kosong, performance tetap `n/a` dengan catatan (tidak menebak).
Logika rencana potong dipakai bersama oleh kalkulator HPP dan OEE lewat
`HoneycombCalculatorService::cuttingPlan()`.

Contoh: papan induk 2440 mm, potong 1000 × 200 mm, tebal 20 mm
→ 24 pcs/papan, speed 11,8 m/menit, 6,44 m lintasan, 1,25 menit handling
→ **13,36 pcs/menit**.

### 3.3 CNC Router

```
lintasan_per_pcs = keliling (2 × (panjang + lebar) / 1000) × faktor 1,15
rate             = speed / lintasan_per_pcs                     [pcs/menit]
```

Faktor 1,15 (`cnc_path_factor`) memberi ruang untuk naik/turun pisau dan
perpindahan antar potongan. Contoh 1200 × 800 mm pada 6 m/menit
→ 4,6 m/pcs → **1,30 pcs/menit**.

### 3.4 Slitting

Hasil Slitting dihitung dalam roll, jadi butuh panjang satu roll:

```
panjang_roll = berat_roll / (lebar_slit (m) × gramatur (g/m²) / 1000)   [m]
rate         = speed / panjang_roll                                    [roll/menit]
```

Berat roll diambil dari repeater `slitting_cuts` (`weight_kg ÷ qty_roll`).
Bila operator tidak menimbang roll, dipakai `slit_roll_weight_kg` (25 kg)
sebagai perkiraan. Contoh: lebar 120 mm, gramatur 400 gsm, roll 24 kg
→ 500 m/roll pada 25 m/menit → **0,05 roll/menit**.

---

## 4. Perubahan Kode yang Sudah Diterapkan

| Berkas | Perubahan |
|---|---|
| `app/Services/OeeService.php` | Rate ANGLEBOARD, CUTTING, CNC, SLITTING; helper `sikuSpeed()`, `parentWidthMm()`, `rollLengthM()`; pencocokan lini berdasarkan angka nama mesin |
| `app/Services/HoneycombCalculatorService.php` | `cuttingPlan()` statis dipakai bersama `nestedCutting()` dan OEE |
| `config/honeycomb.php` | `pot_max_knives`, panjang papan induk, `siku_length_min/max_mm`, `siku_thickness_ref_mm`, `cnc_path_factor`, `slit_roll_weight_kg` |
| `tests/Unit/OeeServiceTest.php` | Tes Siku, Potong, CNC, Slitting (termasuk kasus data belum lengkap) |

`ProductionLogResource` tidak diubah: W_out sudah tersedia dari snapshot SPK.

Catatan: `LN-ASM-1` speed-nya 0/0/0. Itu bukan bug — Assembling memakai
waktu rakit tetap 4,5 menit/set, bukan speed lini.

Catatan ECK: rate masih memakai asumsi **1 potong = 1 layer** karena satuan
hasil ECK yang diisi operator belum dipastikan (potong atau lembar). Bila
operator mencatat lembar, rate perlu dikalikan jumlah roll per potong
(`roll_count`).

---

## 5. Catatan

- Workbook `Simulasi_PPIC_PO_Monitoring.xlsx` (±1,4 MB) ada di root proyek
  dan **belum masuk git**. Bila dijadikan acuan resmi, sebaiknya dipindah ke
  `docs/referensi/` lalu di-commit agar tidak hilang.
- Angka speed di prototipe `docs/legacy-prototype.html` untuk Potong (15
  m/menit) dan Siku (5–17 m/menit) konsisten dengan workbook ini.
