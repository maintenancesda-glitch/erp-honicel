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

**Belum ada:**

1. **Strip ringkasan 5 departemen** (Marketing: PO aktif; Produksi: batch; Warehouse: ton stok; PPIC: jadwal; Purchasing: ton order). Di prototipe ini kartu pertama yang dilihat pimpinan.
2. **Grafik batang Output FG vs Waste/BS per mesin.** Sekarang semua angka berupa tabel; tidak ada satu pun grafik (`Chart.js` tidak dipakai di aplikasi).
3. **Grafik donat proporsi downtime per kategori.**
4. **Pareto kendala per detail masalah + mesin** — frekuensi kejadian dan total menit, diurutkan. Aplikasi baru sampai kategori (`downtime_category`); nama part ("pisau aus", "belt putus") hanya ada di `issue_notes` bebas sehingga tidak bisa direkap.
5. **Analisis kesulitan per spesifikasi/ukuran** — batch, output kg, BS rate %, downtime per ukuran. Belum ada sama sekali.
6. **Panel Monitoring Waste / BS → Press Ball → Penjualan (Ball vs Curah)** — 5 angka: waste wajib press, sudah dipress, belum dipress (antrean), waste curah (siku + paper core), sudah dijual. Ini fitur yang paling spesifik Honicel dan tidak ada padanannya di aplikasi.
7. **KPI "Overall OEE Pabrik"** dalam satu angka + "downtime terbanyak" dalam satu kartu.

> Catatan: prototipe memakai `performance = 88.5%` **hardcoded**, sedangkan aplikasi
> menghitung performance dari `speed_avg` mesin. Jangan menyalin angka prototipe —
> aplikasi justru lebih benar di bagian ini.

### 2.2 Sub-tab 2 — Rincian Pengerjaan Mesin & Line

Prototipe menyediakan **6 mode pengelompokan**: per shift, rekap harian, mingguan
(ISO week), bulanan, tahunan, dan log detail per batch — lengkap dengan filter
mesin, lini, shift, rentang tanggal, 5 kartu KPI, dan **ekspor Excel 6 sheet**.

Aplikasi sekarang: hanya ringkasan per mesin/lini/shift pada periode terpilih
(`OeeService::summarizeBy()`), **tanpa** mode harian/mingguan/bulanan/tahunan,
**tanpa** tabel log detail, **tanpa** ekspor.

Kolom yang ada di prototipe tapi belum tentu ada di aplikasi:
leader & tim (SDM), nomor pallet, PO yang dikerjakan, spesifikasi, catatan kendala.

**Prioritas: tinggi.** Ini yang paling sering dipakai manager untuk menjawab
"minggu ini mesin mana yang paling jelek".

### 2.3 Sub-tab 3 — Simulasi Speed, SDM & Kapasitas

Prototipe: 5 sheet (ECK, Laminating, Potong Kecil, Assembling, Siku). Parameter
yang bisa diubah: speed mesin, jumlah roll/potong, efisiensi %, jam kerja/hari,
jumlah SDM/shift. Output: kapasitas efektif dan **daftar PO aktif dengan
perkiraan hari selesai** per PO.

Aplikasi: **belum ada**. Yang terdekat adalah bagian "Kapasitas Mesin & Lead Time"
di `HppCalculator`, tetapi berbasis satu perhitungan HPP, bukan simulasi
percepatan penyelesaian PO aktif.

**Prioritas: sedang.** Butuh kepastian apakah angka speed yang dipakai sama dengan
`speed_avg` di master Lini Produksi.

### 2.4 Sub-tab 4 — Traceability & Lacak Komplain

Prototipe: satu kotak pencarian bebas yang mencocokkan 16 field sekaligus
(tanggal, shift, mesin, line, PO, pallet, pallet sumber, spesifikasi, nama/kode
material, supplier, lem, leader, tim, detail kendala), lalu menampilkan rantai
pallet (Output pallet ← Dari pallet sumber) sampai hulu raw roll.

Aplikasi: **belum ada halaman pencarian lintas batch.** Yang ada hanya
`BatchDetail` yang dibuka dari QR satu batch. Untuk melacak komplain, manager
harus membuka laporan produksi satu per satu.

**Prioritas: tinggi**, karena ini yang dipakai saat ada komplain customer.

### 2.5 Sub-tab 5 — Kalkulator

Prototipe punya **6 kalkulator**:

| Kalkulator | Status di aplikasi |
|---|---|
| Harga jual, HPP, OPEX & CAPEX semua produk | **Ada** (`HppCalculator`) |
| Kalkulator dinamis Mesin ECK (hexagonal physics, layer, deteksi palet max 800 mm) | **Ada sebagian** di `HoneycombCalculatorService` (perlu dicek apakah deteksi palet & sisa layer ikut) |
| Packing palet standar 1200×1000, max tinggi 1000 mm | **Belum ada** |
| Kalkulator Mesin Siku & Slitting (ukuran bebas, lapisan tanpa batas) | **Sebagian** (kategori `EDGE_PROTECTOR` ada di HPP, kalkulator khusus belum) |
| Kapasitas mesin & estimasi waktu produksi 8 lini | **Sebagian** (tabel lead time di HPP) |
| Optimizer lebar roll 2D & 4D + nesting | **Belum ada** |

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

- [ ] Grafik batang Output FG vs Waste/BS per mesin
- [ ] Grafik donat downtime per kategori
- [ ] Pareto kendala per `issue_notes` + mesin (frekuensi & total menit)
- [ ] Analisis kesulitan per ukuran/spesifikasi (BS rate per ukuran)
- [ ] Kartu ringkasan 5 departemen
- [ ] KPI "Overall OEE Pabrik" satu angka
- [ ] Mode rekap harian / mingguan / bulanan / tahunan di laporan produksi
- [ ] Tabel log detail per batch (leader, SDM, pallet, PO, spesifikasi)
- [ ] Ekspor Excel & PDF untuk OEE, Rekap Produksi, Analisa Downtime
- [ ] Halaman pencarian traceability lintas batch
- [ ] Kalkulator packing palet 1200×1000×1000
- [ ] Kalkulator kapasitas & estimasi selesai per PO aktif
- [ ] Simulator parameter speed/efisiensi/SDM/jam kerja

### Butuh perubahan skema / data tambahan

- [ ] **Master part mesin** + rincian downtime per kejadian → agar pareto "part mana yang paling sering rusak" bisa akurat (sudah dirancang di `docs/TAHAP_2_LAPORAN_PRODUKSI.md`)
- [ ] **Konversi speed Potong & Siku ke pcs** → angkanya sudah ada di master dan di `Simulasi_PPIC_PO_Monitoring.xlsx` (sheet 5 & 7), yang belum hanya rumus konversinya di `OeeService::rateInfo()`; rincian di `docs/STANDAR_SPEED_MESIN.md`
- [ ] **Waste curah vs press ball** → butuh penanda di laporan produksi / master material (siku & paper core tidak dipress)
- [ ] **Optimizer roll 2D/4D** → butuh stok roll per lebar (sebagian sudah ada di `core_cell_factors` / stok material)
- [ ] **Pallet sumber** → traceability rantai antar batch butuh relasi pallet antar laporan

---

## 4. Usulan Urutan Pengerjaan

| Prioritas | Pekerjaan | Alasan | Ukuran |
|---|---|---|---|
| **P1** | Ekspor Excel & PDF untuk 3 laporan yang sudah ada | Manager butuh dibawa ke rapat; tanpa data baru, cepat selesai | Kecil |
| **P1** | Grafik output vs BS per mesin + donat downtime | Nilai visual tertinggi per usaha | Kecil |
| **P1** | Pareto kendala per `issue_notes` + mesin | Bisa langsung dari data yang ada | Kecil |
| **P2** | Analisis kesulitan per ukuran (BS rate) | Menjawab "ukuran mana yang paling boros" | Kecil |
| **P2** | Rekap harian/mingguan/bulanan/tahunan + log detail | Melengkapi sub-tab 2 | Sedang |
| **P2** | Traceability lintas batch | Dipakai saat komplain | Sedang |
| **P3** | Panel Waste → Press Ball → Penjualan (Ball vs Curah) | Sangat spesifik Honicel, butuh kesepakatan definisi | Sedang |
| **P3** | Simulator speed/SDM/kapasitas | Perlu angka standar mesin | Sedang |
| **P4** | Kalkulator packing palet, siku/slitting, optimizer roll | Pelengkap kalkulator | Sedang–besar |
| **P4** | Konversi speed Potong & Siku (data sudah ada) dan downtime per kejadian | Butuh data maintenance | Sedang–besar |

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
  Angka di master `production_lines` sudah cocok; yang belum hanya konversi
  m/menit ke pcs untuk Potong dan Siku sehingga OEE-nya masih `n/a`.
