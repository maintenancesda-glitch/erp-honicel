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

Jadi yang **belum** ada bukan angkanya, melainkan **konversi ke pcs** di
`OeeService::rateInfo()`:

```
CUTTING     : 'Kecepatan Potong Papan Kecil (m/menit lintasan) belum terkonversi ke pcs.'
ANGLEBOARD  : 'Kecepatan Mesin Siku (m/menit umpan) belum terkonversi ke pcs.'
```

Akibatnya performance (dan OEE) kedua mesin itu selalu `n/a`.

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

## 3. Konversi ke Satuan OEE (pcs)

### 3.1 Mesin Siku — bisa langsung

Parameter yang dibutuhkan sudah tersimpan di laporan produksi
(`machine_data`): `length_mm` (Panjang Siku) dan `actual_thickness_mm`
(Tebal Aktual).

```
speed_efektif   = speed(panjang, tebal) × 0,80        [m/menit]
lintasan_per_pcs = (panjang / 1000) × 1,10            [m/pcs, termasuk waste 10%]
rate            = speed_efektif / lintasan_per_pcs     [pcs/menit]
```

Contoh: panjang 1000 mm, tebal 5 mm
→ speed = 8,75 → dibulatkan 9 m/menit
→ efektif 7,2 m/menit
→ 7,2 / 1,1 = **6,55 pcs/menit**.

### 3.2 Potong Papan Kecil — butuh lebar papan induk

`rate` (pcs/menit) tidak bisa diturunkan dari ukuran potong saja, karena satu
papan induk menghasilkan beberapa pcs:

```
yield_per_papan = kolom × baris (dari optimasi papan induk)
waktu_per_papan = jarak_total / speed_efektif + 1,25 menit handling
rate            = yield_per_papan / waktu_per_papan      [pcs/menit]
```

Logika optimasi ini **sudah ada** di
`HoneycombCalculatorService::nestedCutting()` (yield, jumlah pisau, pass,
jarak, handling). Yang belum ada hanya jembatan dari log produksi ke fungsi
itu: lebar papan induk (W_out) tidak disimpan di laporan mesin Potong.

Pilihan penyelesaian:

1. **Ambil W_out dari laporan Laminating** pada batch/SPK yang sama (paling
   akurat, perlu relasi batch hulu–hilir).
2. **Turunkan W_out dari ukuran potong** seperti optimasi HPP (tanpa data
   tambahan, tetapi hanya perkiraan).
3. **Simpan W_out di `machine_data` laporan Potong** saat SPK dipilih (paling
   murah, satu field tambahan, operator bisa mengoreksi).

---

## 4. Rencana Perubahan Kode (belum dikerjakan)

| Berkas | Perubahan |
|---|---|
| `app/Services/OeeService.php` | Isi `case 'ANGLEBOARD'` dan `case 'CUTTING'` di `rateInfo()`; tambah helper rumus speed siku/potong |
| `config/honeycomb.php` | Tambah `siku_ref_min/max`, `siku_thickness_ref`, `pot_max_knives` agar angka tidak ditulis di kode |
| `app/Filament/Resources/ProductionLogResource.php` | Tambah field `parent_width_mm` (lebar papan induk) untuk proses CUTTING bila memilih opsi 3 |
| `tests/Feature/OeeServiceTest.php` | Tes rate siku (1000 mm → 6,55 pcs/menit) dan potong (pisau 9, tebal 25 → 11,1 m/menit) |

Catatan: `LN-ASM-1` speed-nya 0/0/0. Itu bukan bug — Assembling memakai
waktu rakit tetap 4,5 menit/set, bukan speed lini.

---

## 5. Catatan

- Workbook `Simulasi_PPIC_PO_Monitoring.xlsx` (±1,4 MB) ada di root proyek
  dan **belum masuk git**. Bila dijadikan acuan resmi, sebaiknya dipindah ke
  `docs/referensi/` lalu di-commit agar tidak hilang.
- Angka speed di prototipe `docs/legacy-prototype.html` untuk Potong (15
  m/menit) dan Siku (5–17 m/menit) konsisten dengan workbook ini.
