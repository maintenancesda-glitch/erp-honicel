# Analisis Kelengkapan Modul Manager / Pimpinan

> Dokumen ini membandingkan **Modul 8 (Manager / Pimpinan)** pada prototipe
> `docs/legacy-prototype.html` dengan yang sudah ada di aplikasi Laravel + Filament.
> Dipakai untuk menjawab keluhan manager bahwa "banyak yang kurang lengkap",
> dan menjadi dasar penentuan prioritas pekerjaan berikutnya.
>
> Ditulis dalam Bahasa Indonesia, 14 Desember 2026.

---

## 1. Ringkasan

Prototipe punya **6 sub-tab** di modul Manager:

| # | Sub-tab prototipe | Kondisi di aplikasi sekarang |
|---|---|---|
| 1 | Dashboard OEE, Produksi & Dept | **Sebagian** (OEE, rekap, downtime ada; grafik, pareto, analisis ukuran belum) |
| 2 | Rincian Pengerjaan Mesin & Line (shift/hari/minggu/bulan/tahun) | **Belum ada** (baru ringkasan per mesin/lini/shift) |
| 3 | Simulasi Speed, SDM & Kapasitas per Sheet Mesin | **Belum ada** |
| 4 | Lacak Komplain & Traceability Hulu–Hilir | **Belum ada** |
| 5 | Kalkulator Kapasitas, Optimizer & Nesting | **Sebagian** (baru 1 kalkulator HPP; 5 kalkulator lain belum) |
| 6 | Kelola Sandi Semua Bagian | **Tidak relevan** (sudah diganti login user + role Filament) |

Kesimpulan singkat: **yang benar-benar hilang bukan laporan OEE-nya**, melainkan
**lapisan analisis dan ekspor** di sekitarnya — grafik, pareto kendala per part,
analisis kesulitan per ukuran, rincian multi-periode, traceability, simulator,
dan tombol Excel/PDF. Ini yang paling terasa oleh manager saat rapat.

---

## 2. Rincian per Sub-tab

### 2.1 Sub-tab 1 — Dashboard OEE, Produksi & Departemen

**Sudah ada di aplikasi:**

| Fitur | Lokasi |
|---|---|
| OEE per mesin / lini / shift, dengan Availability, Performance, Quality | `OeeReport` |
| Filter periode (harian/mingguan/bulanan/tahunan), mesin, lini, shift | `FiltersProductionLogs` |
| Rekap produksi: kertas core, skin, lem, FG, BS setup, trim, BS produksi, selisih neraca, % utilitas | `ProductionReport` |
| Ranking penyebab downtime (paling sering & paling lama), matriks mesin × kategori, 10 kejadian terlama | `DowntimeReport` |

**Sudah ditambahkan 14 Des 2026:** grafik batang Output FG vs Reject per mesin
(`OeeReport`), grafik donat proporsi downtime per kategori dan pareto kendala per
catatan operator + mesin (`DowntimeReport`), serta tombol ekspor Excel & PDF di
ketiga laporan.

**Sudah ditambahkan 15 Des 2026:** analisis kesulitan per ukuran (rate waste per
spesifikasi), tabel log detail per batch di `ProductionReport`, panel
monitoring waste/BS → press ball → penjualan di `OeeReport`, serta **strip
ringkasan 5 departemen** (Marketing, Produksi, Warehouse, PPIC, Purchasing) dan
**5 kartu KPI eksekutif** (Overall OEE Pabrik, Total Output FG, Total Waste &
BS, Total Downtime, Downtime Terbanyak) di `OeeReport`.

**Belum ada:**

1. ~~Strip ringkasan 5 departemen~~ → **selesai 15 Des 2026** (`OeeReport::getDeptSummaryProperty()`). Angka Purchasing memakai jumlah & nilai PO supplier terbuka, bukan ton, karena item PO tidak menyimpan berat.
2. ~~Analisis kesulitan per spesifikasi/ukuran~~ → **selesai 15 Des 2026** (`ProductionReport::getSpecRowsProperty()`).
3. ~~Panel Monitoring Waste / BS → Press Ball → Penjualan (Ball vs Curah)~~ → **selesai 15 Des 2026** (`OeeReport::getWastePanelProperty()`).
4. ~~KPI "Overall OEE Pabrik" dalam satu angka + "downtime terbanyak"~~ → **selesai 15 Des 2026** (`OeeReport::getOverallKpiProperty()`).

> Catatan: prototipe memakai `performance = 88.5%` **hardcoded**, sedangkan aplikasi
> menghitung performance dari `speed_avg` mesin. Jangan menyalin angka prototipe —
> aplikasi justru lebih benar di bagian ini.

### 2.2 Sub-tab 2 — Rincian Pengerjaan Mesin & Line

Prototipe menyediakan **6 mode pengelompokan**: per shift, rekap harian, mingguan
(ISO week), bulanan, tahunan, dan log detail per batch — lengkap dengan filter
mesin, lini, shift, rentang tanggal, 5 kartu KPI, dan **ekspor Excel 6 sheet**.

Aplikasi 15 Des 2026: `ProductionReport` sudah punya mode **per mesin, lini,
shift, rekap harian/mingguan/bulanan/tahunan, dan total periode**, ditambah dua
section tetap: **Analisis Kesulitan per Ukuran** dan **Log Detail per Batch**
(leader, SDM, SPK, pesanan, customer, PO customer, spesifikasi, hasil, kendala).
Ekspor Excel/PDF mengikuti mode tabel yang sedang dipilih (masih satu sheet).

Kolom yang ada di prototipe tapi belum tentu ada di aplikasi:
leader & tim (SDM), nomor pallet, PO yang dikerjakan, spesifikasi, catatan kendala.

**Prioritas: tinggi.** Ini yang paling sering dipakai manager untuk menjawab
"minggu ini mesin mana yang paling jelek".

### 2.3 Sub-tab 3 — Simulasi Speed, SDM & Kapasitas

Prototipe: 5 sheet (ECK, Laminating, Potong Kecil, Assembling, Siku). Parameter
yang bisa diubah: speed mesin, jumlah roll/potong, efisiensi %, jam kerja/hari,
jumlah SDM/shift. Output: kapasitas efektif dan **daftar PO aktif dengan
perkiraan hari selesai** per PO.

Aplikasi 15 Des 2026: halaman **Simulasi Kapasitas** (`CapacitySimulator`) mengubah
speed, efisiensi, jam/hari, dan SDM per lini, lalu menampilkan kapasitas harian
serta estimasi hari dan tanggal selesai setiap SPK aktif. Angka dasar dari master
lini + estimasi SPK, tidak mengubah master.

**Prioritas: sedang.** Butuh kepastian apakah angka speed yang dipakai sama dengan
`speed_avg` di master Lini Produksi.

### 2.4 Sub-tab 4 — Traceability & Lacak Komplain

Prototipe: satu kotak pencarian bebas yang mencocokkan 16 field sekaligus
(tanggal, shift, mesin, line, PO, pallet, pallet sumber, spesifikasi, nama/kode
material, supplier, lem, leader, tim, detail kendala), lalu menampilkan rantai
pallet (Output pallet ← Dari pallet sumber) sampai hulu raw roll.

Aplikasi 15 Des 2026: halaman **Lacak Batch** (`Traceability`) mencari satu kata
kunci pada nomor batch, mesin, lini, SPK, pesanan, customer, PO customer, produk,
leader, kategori downtime, catatan kendala, alasan selisih, dan tanggal. Hasilnya
menampilkan batch → SPK → pesanan → customer → material, dengan tautan ke QR batch.

**Prioritas: tinggi**, karena ini yang dipakai saat ada komplain customer.

### 2.5 Sub-tab 5 — Kalkulator

Prototipe punya **6 kalkulator**:

| Kalkulator | Status di aplikasi |
|---|---|
| Harga jual, HPP, OPEX & CAPEX semua produk | **Ada** (`HppCalculator`) |
| Kalkulator dinamis Mesin ECK (hexagonal physics, layer, deteksi palet max 800 mm) | **Ada sebagian** di `HoneycombCalculatorService` (perlu dicek apakah deteksi palet & sisa layer ikut) |
| Packing palet standar 1200×1000, max tinggi 1000 mm | **Ada** (`ProductionCalculator`, 15 Des 2026) |
| Kalkulator Mesin Siku & Slitting (ukuran bebas, lapisan tanpa batas) | **Ada** (`ProductionCalculator`, 15 Des 2026) |
| Kapasitas mesin & estimasi waktu produksi 8 lini | **Ada** (`CapacitySimulator`) |
| Optimizer lebar roll 2D & 4D + nesting | **Ada** (`ProductionCalculator`, 15 Des 2026; tanpa cek stok roll) |

**Prioritas: rendah–sedang.** Kalkulator HPP sudah menutup kebutuhan utama;
sisanya pelengkap.

### 2.6 Sub-tab 6 — Kelola Sandi Semua Bagian

Prototipe: manager bisa melihat/mengubah/menghapus sandi departemen karena
protipe hanya memakai "sandi per modul".

Aplikasi: sudah memakai **user + role Filament** (`super_admin`, `manager`,
`supervisor`, dll). Fitur ini **tidak perlu dibuat ulang**; padanannya adalah
`UserResource` yang memang hanya bisa diakses `super_admin`. Jangan menambahkan
"lihat sandi user" — itu justru menurunkan keamanan.

---

## 3. Daftar Kekurangan (Checklist)

### Tanpa perubahan skema database

- [x] Grafik batang Output FG vs Waste/BS per mesin → `oee-report.blade.php` (14 Des 2026)
- [x] Grafik donat downtime per kategori → `downtime-report.blade.php` (14 Des 2026)
- [x] Pareto kendala per `issue_notes` + mesin (frekuensi & total menit, kumulatif) → `DowntimeReport::getParetoProperty()` (14 Des 2026)
- [x] Analisis kesulitan per ukuran/spesifikasi (BS rate per ukuran) → `ProductionReport::getSpecRowsProperty()` (15 Des 2026)
- [x] Kartu ringkasan 5 departemen → `OeeReport::getDeptSummaryProperty()` (15 Des 2026)
- [x] KPI "Overall OEE Pabrik" satu angka → `OeeReport::getOverallKpiProperty()` (15 Des 2026)
- [x] Mode rekap harian / mingguan / bulanan / tahunan di laporan produksi → `ProductionReport` (15 Des 2026)
- [x] Tabel log detail per batch (leader, SDM, SPK, PO, spesifikasi, kendala) → `ProductionReport::getDetailRowsProperty()` (15 Des 2026)
- [x] Ekspor Excel & PDF untuk OEE, Rekap Produksi, Analisa Downtime → `ExportsReportTables` + `App\Exports\TableExport` (14 Des 2026)
- [x] Halaman pencarian traceability lintas batch → `Traceability` (15 Des 2026)
- [x] Kalkulator packing palet 1200×1000×1000 → `ProductionCalculator` (15 Des 2026)
- [x] Kalkulator kapasitas & estimasi selesai per PO aktif → `CapacitySimulator` (15 Des 2026)
- [x] Kalkulator siku & slitting serta optimizer lebar roll → `ProductionCalculator` (15 Des 2026)
- [x] Simulator parameter speed/efisiensi/SDM/jam kerja → `CapacitySimulator` (15 Des 2026)

### Butuh perubahan skema / data tambahan

- [x] **Master part mesin** (`machine_parts`) + **rincian downtime per kejadian** (`production_downtime_events`) → migrasi, model, resource `MachinePartResource`, repeater di Laporan Produksi, ranking part di `DowntimeReport` (15 Des 2026)
- [x] **Konversi speed Potong, Siku, CNC & Slitting ke satuan hasil** → sudah diterapkan di `OeeService::rateInfo()` (14 Des 2026); rincian rumus di `docs/STANDAR_SPEED_MESIN.md`
- [x] **Waste curah vs press ball** → `OeeReport::getWastePanelProperty()` (15 Des 2026), dihitung dari jenis proses mesin; belum perlu kolom baru
- [ ] **Penjualan waste (ball vs curah)** → panel sudah punya kartunya, tetapi angkanya baru terbaca dari stok keluar barang bernama waste/BS/scrap. Belum ada modul penjualan waste, jadi angka ini 0 sampai transaksi dicatat
- [ ] **Optimizer roll 2D/4D** → kalkulator sudah ada; membandingkan stok roll per lebar belum dipakai (stok dijaga di modul gudang)
- [ ] **Pallet sumber** → traceability rantai antar batch butuh relasi pallet antar laporan

---

## 4. Usulan Urutan Pengerjaan

| Prioritas | Pekerjaan | Alasan | Ukuran |
|---|---|---|---|
| **Selesai** | Ekspor Excel & PDF untuk 3 laporan yang sudah ada | Manager butuh dibawa ke rapat; tanpa data baru, cepat selesai | Kecil |
| **Selesai** | Grafik output vs BS per mesin + donat downtime | Nilai visual tertinggi per usaha | Kecil |
| **Selesai** | Pareto kendala per `issue_notes` + mesin | Bisa langsung dari data yang ada | Kecil |
| **Selesai** | Analisis kesulitan per ukuran (BS rate) | Menjawab "ukuran mana yang paling boros" | Kecil |
| **Selesai** | Rekap harian/mingguan/bulanan/tahunan + log detail | Melengkapi sub-tab 2 | Sedang |
| **Selesai** | Traceability lintas batch | Dipakai saat komplain | Sedang |
| **Selesai** | Panel Waste → Press Ball → Penjualan (Ball vs Curah) | Sangat spesifik Honicel; angka penjualan menunggu modul penjualan waste | Sedang |
| **Selesai** | Simulator speed/SDM/kapasitas | Perlu angka standar mesin | Sedang |
| **Selesai** | Kartu 5 departemen + KPI Overall OEE Pabrik | Kartu pertama yang dibaca pimpinan | Kecil |
| **Selesai** | Kalkulator packing palet, siku/slitting, optimizer roll (`ProductionCalculator`) | Pelengkap kalkulator | Sedang |
| **Selesai** | Downtime per kejadian + master part mesin (`machine_parts`, `production_downtime_events`) | Ranking part mesin yang sering rusak | Sedang |

---

## 5. Pertanyaan yang Harus Dijawab Manager Dulu

1. Dari 6 sub-tab prototipe, **mana yang benar-benar dipakai** dan mana yang
   hanya ide? (Prioritas jangan ditentukan dari prototipe saja.)
2. Ekspor Excel/PDF: perlu **semua laporan** atau cukup rekap produksi?
3. Panel waste: definisi "waste wajib press" vs "curah" — apakah paper core
   memang dihitung 1,2% dari berat roll seperti di prototipe?
4. Pareto kendala: cukup dari teks `issue_notes` (tanpa master part) dulu?
5. Traceability: cukup cari berdasarkan nomor pallet/PO/customer, atau harus
   menampilkan rantai pallet hulu–hilir?
6. Apakah "Rincian Pengerjaan Mesin" harus bisa diekspor 6 sheet sekaligus
   (shift, hari, minggu, bulan, tahun, detail) seperti prototipe?

---

## 6. Yang Sudah Lebih Baik di Aplikasi (jangan diturunkan ke prototipe)

- **Performance OEE dihitung dari speed mesin asli**, bukan angka 88,5% tetap.
- **Akses berbasis role** (`super_admin`/`supervisor`/`manager`) dengan 403 nyata,
  bukan sandi per modul yang bisa dibagikan.
- **Activity log** untuk Material, ProductionLog, Quotation, StockMovement, WorkOrder.
- **Relasi database** (PO → SPK → laporan produksi → batch) sehingga angka bisa
  ditelusuri, tidak sekadar array di browser.
- **Data tersimpan di server**, bukan `localStorage` yang hilang saat cache dibersihkan.

---

## 7. Catatan Lain

- Di prototipe, modul **6. Quality Control** dan **7. Tarik Data (All-in-One)**
  juga belum ada di aplikasi. Keduanya bukan bagian modul Manager, tetapi
  manager sering memakainya untuk mengambil data mentah. Perlu diputuskan
  apakah akan dibuat juga.
- `docs/TAHAP_2_LAPORAN_PRODUKSI.md` sudah merinci dua pekerjaan yang tumpang
  tindih dengan daftar di atas (standar kecepatan 4 mesin dan downtime per
  kejadian). Dokumen ini melengkapinya dari sisi tampilan/analisis.
- Temuan IDOR endpoint PDF di `docs/AUDIT_KEAMANAN_TUNNEL.md` masih terbuka dan
  relevan: menambah ekspor PDF berarti menambah permukaan yang harus ikut dijaga.
- Parameter speed mesin dari PPIC sudah dicatat beserta rumus konversinya di
  `docs/STANDAR_SPEED_MESIN.md` (sumber: `Simulasi_PPIC_PO_Monitoring.xlsx`).
  Angka di master `production_lines` sudah cocok, dan konversi m/menit ke
  satuan hasil sudah diterapkan untuk Potong, Siku, CNC, dan Slitting.
- Warna kartu dan grafik laporan (emerald/merah/kuning/biru/ungu) tidak ada di
  CSS bawaan Filament 3, karena Filament 3 memakai Tailwind CSS v3 dan hanya
  memuat kelas yang dipakainya sendiri. Solusinya: `resources/css/report-theme.css`
  (Tailwind CSS v4, hanya variabel tema + utility, tanpa preflight) yang dimuat
  setelah CSS Filament lewat hook `PanelsRenderHook::STYLES_AFTER`.
  **Setiap kali kelas warna baru dipakai di blade laporan, jalankan
  `npm run build`**, karena file itu masuk ke `public/build` (tidak di-commit).
  Untuk menambah warna lain, cukup tambah pemakaian kelasnya di blade; tidak
  perlu mengubah konfigurasi.
