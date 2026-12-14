# Tahap 2 — Laporan Produksi, OEE & Downtime (Rencana)

Dokumen ini mencatat pekerjaan **Tahap 2** dari permintaan manager soal tarikan
OEE, rekap produksi, dan analisa downtime. Tahap 1 sudah dikerjakan dan berjalan
dari data laporan produksi yang ada; rinciannya ada di bagian
[Status Tahap 1](#status-tahap-1-selesai).

Tahap 2 **belum dikerjakan** dan menunggu keputusan manager/PPIC atas
pertanyaan di bagian [Pertanyaan yang harus dijawab](#pertanyaan-yang-harus-dijawab-dulu).

---

## Ringkasan dua pekerjaan Tahap 2

| # | Pekerjaan | Kenapa perlu | Butuh data dari luar sistem? |
|---|---|---|---|
| 1 | Standar kecepatan **Mesin Potong, CNC, Mesin Siku, Slitting** dalam pcs/jam | OEE 4 mesin ini sekarang kosong (performance tidak bisa dihitung) | **Ya** — angka standar dari PPIC/produksi |
| 2 | **Downtime per kejadian + part mesin** | Sekarang 1 shift hanya bisa mencatat 1 penyebab utama; "pisau aus" hanya teks bebas | Tidak, tapi perlu kesepakatan bentuk input |

---

## Status Tahap 1 (selesai)

Sudah tersedia di menu **Perencanaan & Produksi** (hanya untuk role admin
`super_admin`, supervisor, dan manager — lihat
`app/Filament/Concerns/HasReportAccess.php`):

- **OEE Produksi** — filter harian/mingguan/bulanan/tahunan, filter mesin, lini,
  shift; pengelompokan per mesin / per lini / per shift.
- **Rekap Produksi** — kertas core, kertas skin, lem, FG, BS setup, potongan
  pinggir (trim), BS produksi, selisih neraca, dan % utilitas.
  Definisi utilitas: `waktu jalan ÷ (480 menit × jumlah laporan shift)`.
- **Analisa Downtime** — ranking penyebab paling sering (jumlah kejadian) dan
  paling lama (total menit), matriks mesin × penyebab, downtime per mesin dan
  per lini, serta 10 kejadian terlama.

Kode terkait:

- `app/Services/ReportPeriod.php` — rentang periode laporan.
- `app/Filament/Concerns/FiltersProductionLogs.php` — filter bersama tiga halaman.
- `app/Services/OeeService.php` — perhitungan OEE, `rateInfo()`, `summarizeBy()`.
- `app/Filament/Pages/OeeReport.php`, `ProductionReport.php`, `DowntimeReport.php`.

---

## Pekerjaan 1 — Standar kecepatan 4 mesin (OEE)

### Kondisi sekarang

`OeeService::rateInfo()` menghitung performance dari kecepatan standar mesin
(`production_lines.speed_avg`). Untuk empat mesin ini kecepatan masih berupa
kecepatan lintasan **meter/menit**, bukan satuan hasil, sehingga performance
(dan karena itu OEE) sengaja dikosongkan dengan alasan:

| Proses | Alasan yang muncul di halaman OEE |
|---|---|
| `CUTTING` | Kecepatan Potong Papan Kecil (m/menit lintasan) belum terkonversi ke pcs. |
| `CNC` | Kecepatan CNC (m/menit lintasan) belum terkonversi ke pcs. |
| `ANGLEBOARD` | Kecepatan Mesin Siku (m/menit umpan) belum terkonversi ke pcs. |
| `SLITTING` | Kecepatan Slitting (m/menit) belum terkonversi ke roll hasil. |

Mesin yang OEE-nya sudah berjalan penuh: **ECK, Laminating, Assembling, Press**.

### Kenapa tidak bisa ditebak sistem

Meter lintasan tidak bisa jadi pcs tanpa tahu **panjang/ukuran satu pcs** yang
diproduksi, dan ukuran itu berubah tiap SPK. Dua jalur penyelesaian:

**Opsi A — standar per mesin (sederhana).**
PPIC menetapkan satu angka pcs/jam (atau roll/jam) per mesin sebagai `speed_avg`,
lalu `rateInfo()` memakai angka itu untuk semua SPK di mesin tersebut.
Kelebihan: cepat. Kekurangan: OEE jadi bias untuk SPK dengan ukuran berbeda jauh.

**Opsi B — konversi dari ukuran SPK (akurat).**
Kecepatan lintasan (m/menit) dibagi panjang satu pcs (dari `machine_data` atau
item SPK), seperti yang sudah dilakukan Laminating (`speed ÷ panjang papan`).
Untuk Slitting, hasil per jam dihitung dari `slit_width_mm`, `jumbo_width_mm`,
dan jumlah potongan pada `machine_data.slitting_cuts`.

**Rekomendasi:** mulai dari **Opsi A** untuk mengisi angka, lalu pindah ke
**Opsi B** per mesin bila angkanya sudah stabil.

### Rancangan perubahan (bila disetujui)

1. `database/seeders/` atau form **Produksi → Lini Produksi**: pastikan
   `speed_avg`, `speed_min`, `speed_max` diisi dalam satuan hasil per menit
   (pcs/menit, roll/menit) dan diberi keterangan satuan di form.
2. `app/Services/OeeService.php` → `rateInfo()`: tambahkan cabang untuk
   `CUTTING`, `CNC`, `ANGLEBOARD`, `SLITTING` (hilangkan `reason` "belum
   terkonversi"), dengan `basis => 'qty'`.
3. Bila Opsi B dipakai: tambahkan konversi memakai `machine_data`
   (mis. `cut_length_mm`, `cut_width_mm`, `slit_width_mm`) dan beri catatan
   (`note`) berisi rumus yang dipakai supaya bisa diaudit.
4. Tes: tambah kasus di `tests/Unit/OeeServiceTest.php` untuk keempat proses,
   termasuk kasus ukuran belum diisi (harus tetap `n/a` dengan alasan jelas).

### Kriteria selesai

- Halaman **OEE Produksi** menampilkan nilai Performance & OEE (bukan `n/a`)
  untuk Potong, CNC, Mesin Siku, dan Slitting pada laporan yang datanya lengkap.
- Laporan yang datanya belum lengkap tetap menampilkan alasan yang bisa dibaca
  operator, bukan error.

### Pertanyaan untuk PPIC/produksi

1. Berapa **pcs/jam** standar Mesin Potong Papan Kecil, per ukuran atau per mesin?
2. Berapa **pcs/jam** standar Mesin CNC?
3. Berapa **pcs/jam** standar Mesin Siku (per potong panjang tertentu)?
4. Berapa **roll/jam** standar Slitting, dan dihitung dari lebar jumbo atau
   jumlah pisau?
5. Apakah angka ini per mesin (Opsi A) atau harus menyesuaikan ukuran SPK
   (Opsi B)?

---

## Pekerjaan 2 — Downtime per kejadian & part mesin

### Kondisi sekarang

`production_logs` menyimpan **satu** `downtime_minutes` dan **satu**
`downtime_category` per laporan shift (kategori wajib bila menit > 0). Pilihan
kategori ada di `ProductionLog::DOWNTIME_CATEGORIES`:

- Normal / Tidak Ada Kendala
- Mesin & Mekanikal (Pipa/Pisau/Belt)
- Material (Kertas Putus / Lem / HC)
- Setup & Ganti Ukuran / Cell
- SDM & Operator
- Lingkungan & Utilitas (Listrik/Kompresor)

Akibatnya:

- Mesin berhenti 3 kali dengan sebab berbeda dalam satu shift hanya tercatat
  1 penyebab (biasanya yang paling lama).
- "Pisau aus", "belt putus", "pipa bocor" hanya bisa ditulis di `issue_notes`,
  sehingga tidak bisa direkap otomatis menjadi "part X rusak N kali".

Halaman **Analisa Downtime** Tahap 1 sudah memberi ranking per kategori dari
data ini, tetapi granularitasnya masih per shift.

### Rancangan perubahan

**1. Tabel baru `production_downtime_events`**

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigint | |
| `production_log_id` | FK `production_logs` cascade | induk laporan shift |
| `started_at` | time nullable | jam mulai berhenti (opsional) |
| `minutes` | unsigned int | durasi kejadian ini |
| `category` | string | salah satu `DOWNTIME_CATEGORIES` |
| `machine_part_id` | FK `machine_parts` nullable | part yang bermasalah |
| `cause_detail` | text nullable | keterangan bebas |
| `created_at`, `updated_at` | | |

**2. Master `machine_parts`** (opsional, tapi disarankan)

`machine_id`, `name` (mis. "Pisau potong", "Belt conveyor", "Pipa steam"),
`code`, `is_active`. Dipakai agar "part mana yang paling sering rusak" bisa
direkap, bukan sekadar teks.

**3. Form Laporan Produksi**

- Ganti isian tunggal downtime menjadi **Repeater "Kejadian Downtime"**:
  menit, kategori, part mesin, keterangan.
- Total menit downtime dihitung otomatis dari repeater dan tetap disimpan ke
  `production_logs.downtime_minutes` agar OEE, utilitas, dan laporan Tahap 1
  **tidak perlu diubah**.
- Kategori utama (`production_logs.downtime_category`) diisi otomatis dari
  kejadian dengan menit terbesar, supaya data lama dan halaman lama tetap valid.

**4. Kompatibilitas data lama**

Laporan yang sudah ada tidak memiliki baris kejadian. Analisa downtime harus
membaca **dua sumber**: kejadian rinci bila ada, dan kolom lama bila belum ada.
Beri penanda di tampilan, misalnya "dirinci per kejadian" vs "hanya kategori
utama".

**5. Halaman Analisa Downtime**

- Kejadian dihitung **per baris kejadian**, bukan per shift.
- Tambah ranking **part mesin** (paling sering dan paling lama).
- Tambah filter **kategori** dan **part mesin**.
- Matriks mesin × penyebab tetap ada, kini dari data rinci.

### Kriteria selesai

- Satu laporan shift bisa menyimpan lebih dari satu kejadian downtime.
- Total menit downtime di OEE/utilitas tetap sama dengan penjumlahan kejadian.
- Halaman Analisa Downtime menampilkan ranking part mesin.
- Laporan lama tetap tampil tanpa error.
- Tes: `tests/Feature/DowntimeEventTest.php` (input 2–3 kejadian, total menit,
  ranking, dan kompatibilitas data lama).

### Pertanyaan untuk manager

1. Cukup **1 penyebab utama per shift** (seperti sekarang) atau perlu
   **rincian per kejadian**?
2. Apakah jam mulai/berhenti perlu dicatat, atau cukup durasi tiap kejadian?
3. Daftar **part mesin** mau diseragamkan sebagai master (pisau, belt, pipa
   steam, motor listrik, dll.) atau cukup teks bebas?
4. Kalau master part dipakai, siapa yang mengelola daftarnya — Produksi atau
   Maintenance?

---

## Di luar lingkup Tahap 2 (usulan lanjutan)

- **Export Excel/PDF** untuk Rekap Produksi dan Analisa Downtime — berguna saat
  laporan dibawa ke rapat, tetapi belum diminta.
- **Perbandingan antar periode** (mis. bulan ini vs bulan lalu) di halaman OEE.
- **Target OEE per mesin** agar badge "Baik/Cukup/Rendah" mengikuti target
  internal, bukan ambang umum 85%/60%.

---

## Urutan pengerjaan yang disarankan

1. Kumpulkan angka kecepatan 4 mesin dari PPIC → kerjakan **Pekerjaan 1**
   (perubahan kecil, dampak langsung ke OEE).
2. Putuskan bentuk pencatatan downtime → migrasi + master part → form repeater
   → perbarui halaman Analisa Downtime.
3. Sesuaikan tes dan jalankan `php artisan test` sebelum rilis.
