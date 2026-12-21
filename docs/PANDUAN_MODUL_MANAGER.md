# Panduan Modul Manager / Pimpinan

> Panduan ini menjelaskan cara memakai seluruh menu yang dipakai manager dan
> pimpinan di Honicel ERP: dari melihat OEE pabrik, menelusuri batch saat ada
> komplain, sampai memakai kalkulator produksi.
>
> Ditulis dalam Bahasa Indonesia, 15 Desember 2026.
> Dasar keputusan dan perbandingan dengan prototipe ada di
> `docs/ANALISIS_MODUL_MANAGER.md`.

---

## 1. Siapa yang Boleh Masuk

Halaman analisis dan kalkulator hanya terbuka untuk role:

| Role | Boleh |
|---|---|
| `super_admin` | Semua menu, termasuk master data dan user |
| `manager` | Semua halaman laporan, kalkulator, dan master data operasional |
| `supervisor` | Semua halaman laporan dan kalkulator |

Role lain (marketing, produksi, ppic, gudang, purchasing) tetap bisa membuka
data mentah di menu masing-masing, tetapi menu laporan manager tidak muncul.
Bila menu tidak terlihat, akun belum punya role di atas. Minta admin menambah
role lewat **Pengaturan → Users**.

---

## 2. Peta Menu Manager

Semua menu manager ada di grup **Perencanaan & Produksi**, kecuali Stok Barang
Jadi (grup **Gudang & Logistik**).

| Menu | Kegunaan | Sumber data |
|---|---|---|
| **OEE Produksi** | OEE pabrik, kartu 5 departemen, panel waste, grafik output vs reject | Laporan produksi berstatus **Diposting** |
| **Rekap Produksi** | Pemakaian kertas/lem, hasil FG, tiga jenis BS, analisis per ukuran, log per batch | Laporan produksi |
| **Analisa Downtime** | Ranking penyebab, matriks mesin × penyebab, pareto catatan, ranking part mesin | Laporan produksi + kejadian downtime |
| **Simulasi Kapasitas** | Ubah speed, efisiensi, jam kerja, SDM lalu lihat perkiraan selesai SPK | Master lini + estimasi SPK |
| **Kalkulator Produksi** | Packing palet, siku & slitting, optimizer lebar roll | Master kertas + rumus kalkulator HPP |
| **Lacak Batch** | Cari batch/PO/customer/kendala lalu lihat rantai produksi | Laporan produksi + relasi SPK |
| **Stok Barang Jadi** | Stok hasil produksi per spesifikasi + label QR batch | Laporan produksi |

---

## 3. OEE Produksi

### Langkah pakai

1. Buka **Perencanaan & Produksi → OEE Produksi**.
2. Pilih **Rentang** (harian, mingguan, bulanan, tahunan), **Tanggal acuan**,
   lalu filter **Mesin**, **Lini**, dan **Shift** bila perlu.
3. Pilih **Kelompokkan**: per mesin, per lini, atau per shift.
4. Baca dari atas ke bawah: kartu 5 departemen → kartu KPI → gauge OEE →
   panel waste → grafik output vs reject → tabel rincian per laporan shift.
5. Butuh dibawa rapat? Klik **Excel** atau **PDF** di kanan atas.

### Arti angka

| Angka | Rumus / sumber |
|---|---|
| Availability | waktu jalan mesin ÷ 480 menit |
| Performance | hasil aktual ÷ (kecepatan standar × waktu jalan) |
| Quality | FG ÷ (FG + reject) |
| **OEE** | Availability × Performance × Quality |
| Overall OEE Pabrik | OEE gabungan seluruh laporan pada periode & filter aktif |
| Kartu Marketing | PO customer yang belum ditutup |
| Kartu Produksi | jumlah laporan shift (batch) pada periode aktif |
| Kartu Warehouse | saldo bahan baku + barang jadi (ton) |
| Kartu PPIC | SPK berstatus disetujui / berjalan / sebagian |
| Kartu Purchasing | PO supplier yang belum ditutup + nilai rupiahnya |

Catatan penting:

- **Performance hanya terisi** bila kecepatan standar mesin ada dan satuan
  hasilnya jelas. Mesin tanpa standar menampilkan `n/a` beserta alasannya.
- **Waktu jalan** memakai isian *Waktu Jalan Mesin*. Bila kosong, sistem
  memakai 480 menit − downtime dan memberi tanda bintang.
- Hanya laporan **Diposting** yang dihitung. Laporan draft tidak masuk OEE.

### Panel waste / BS

Lima angka: waste wajib press, sudah dipress, belum dipress (antrean), waste
curah, dan sudah dijual.

- Waste **Mesin Siku** dan **paper core** (1,2% dari kertas terpakai ECK,
  Laminating, Slitting) dihitung **curah**.
- Waste proses lain dihitung **wajib press ball**.
- "Sudah dipress" dari hasil FG laporan mesin Press.
- "Sudah dijual" dari stok keluar barang bernama waste/BS/scrap. Angka ini
  tetap nol sampai ada transaksi keluar gudang, karena modul penjualan waste
  belum ada.

---

## 4. Rekap Produksi

1. Buka **Rekap Produksi**, atur filter periode, mesin, lini, dan shift.
2. Pilih **Mode tabel**: per mesin, lini, shift, rekap harian/mingguan/
   bulanan/tahunan, atau total periode.
3. Bagian **Analisis Kesulitan per Ukuran** menunjukkan batch, output kg,
   rate waste %, dan downtime per spesifikasi. Dipakai untuk menjawab
   "ukuran mana yang paling boros".
4. Bagian **Log Detail per Batch** memuat SPK, pesanan, customer, leader,
   jumlah SDM, spesifikasi, hasil, dan kendala. Klik nomor batch untuk membuka
   detail dan label QR.
5. Ekspor mengikuti mode tabel yang sedang dipilih (Excel/PDF).

Definisi:

- **Waste / BS** = waste setup + waste trim + BS produksi.
- **Rate waste** = waste ÷ (FG + waste).
- **Neraca massa** membandingkan bahan masuk (kertas + lem) dengan hasil
  keluar. Selisih di luar ±5% wajib diberi alasan. Mesin Press BS dilewati
  karena inputnya limbah baled.

---

## 5. Analisa Downtime

1. Buka **Analisa Downtime** dan atur filter periode, mesin, lini, shift.
2. Baca kartu statistik: jumlah kejadian, total menit, rata-rata, porsi
   terhadap waktu tersedia, dan jumlah mesin terdampak.
3. **Proporsi Downtime per Kategori** (grafik donat) menunjukkan pembagian
   menit per penyebab.
4. **Paling Sering Terjadi** dan **Paling Banyak Makan Waktu** memberi dua
   sudut pandang yang berbeda.
5. **Part Mesin Paling Sering Bermasalah** hanya terisi bila laporan memakai
   rincian kejadian downtime (lihat bagian 8).
6. **Pareto Kendala** memakai catatan operator, dengan porsi kumulatif.
   Catatan kosong dihitung terpisah di bawah tabel.
7. **10 Kejadian Downtime Terlama** menampilkan jam, kategori, part, dan
   catatan operator.

Kejadian dihitung **per baris**. Satu laporan shift yang punya 3 rincian
kejadian dihitung 3 kejadian. Laporan lama tanpa rincian tetap dihitung satu
kejadian dari isian tunggal, jadi angka lama tidak hilang.

---

## 6. Simulasi Kapasitas

Dipakai saat menjawab "kalau speed dinaikkan atau SDM ditambah, PO selesai
kapan?".

1. Buka **Simulasi Kapasitas**.
2. Ubah **speed simulasi**, **efisiensi (%)**, **jam/hari**, dan **SDM** per
   lini. Angka awal otomatis dari master lini.
3. Lihat tabel **Kapasitas per Lini**: kapasitas harian, jumlah SPK aktif,
   sisa qty, estimasi hari, pembatas (mesin atau SDM), dan perkiraan tanggal
   selesai.
4. Tabel **SPK Aktif & Perkiraan Selesai** diurutkan dari yang paling lama.
5. Klik **Kembalikan ke angka master** untuk mereset simulasi.

Batasan:

- Simulasi **tidak mengubah** master lini produksi.
- Estimasi hari memakai `est_lead_time_hours` (jam mesin) dan `est_man_hours`
  (jam orang) dari SPK. SPK tanpa estimasi akan tampil `n/a`.
- Tanggal selesai melewati Sabtu–Minggu.

---

## 7. Kalkulator Produksi

Satu halaman berisi tiga kalkulator. Semua hasil berubah otomatis saat input
diubah.

### 7.1 Packing palet (1200 × 1000 × 1000 mm)

1. Pilih **Jenis Produk**: papan besar, papan kecil, siku, assembling, atau
   Honeycomb Core.
2. Isi qty order, panjang, lebar, tebal. Untuk siku, isi sisi A dan sisi B.
3. Hasil: status palet & sisa, isi maksimal per palet (kolom × tumpuk),
   tinggi tumpukan aktual, dan standar palet yang dipakai.
4. Honeycomb ECK memakai batas tinggi **800 mm**. Papan yang lebih besar dari
   lantai palet masuk mode **oversize** (hanya dibatasi tinggi).

### 7.2 Mesin Siku & Slitting

1. Isi sisi A, sisi B, panjang siku, target pcs, dan jumlah lapisan chip.
2. Pilih kertas chip dan kertas linear, lebar roll jumbo, jumlah line, serta
   efisiensi dan jam kerja.
3. Hasil: lebar slit chip dan linear (tabel acuan lapangan), estimasi tebal,
   kebutuhan kertas chip/linear/lem, lari total, jam & hari produksi, serta
   jumlah potong per roll jumbo beserta trim.
4. Ukuran di luar tabel dihitung dengan rumus: chip = (A+B) − 8/10 mm,
   linear = 2 × (A+B).

### 7.3 Optimizer lebar roll (2D & 4D)

1. Isi panjang/lebar/tebal papan, qty order, kode cell, dan kertas core.
2. Tabel membandingkan seluruh lebar roll standar 1000–2000 mm: lebar hasil
   ekspansi, susut, jumlah jalur, posisi (normal / putar 90°), lebar terpakai,
   trim, efisiensi, dan estimasi jam.
3. Baris **TERBAIK** adalah lebar roll dengan efisiensi tertinggi. Kartu
   rekomendasi merangkumnya.
4. Kotak **4D** menampilkan volume blok (P × L × T × qty).
5. Optimizer belum mengecek stok roll di gudang; cek stok di modul gudang
   sebelum memutuskan pembelian.

---

## 7A. Master Stok Kertas & Roll

Master **Material & Roll** menyimpan jenis kertas per tipe, lebar, dan GSM,
misalnya *Medium 1250 GSM 140*. Kode roll hanya ada di master ini, di tab
**Tracking Roll Kertas** pada baris material.

- Di laporan, produksi, mutasi stok, dan widget stok, kertas hanya tampil
  sebagai jenis kertas (nama material), tanpa kode roll.
- Stok kertas dihitung dari total sisa berat roll. Roll baru dicatat di
  master; penerimaan barang tidak lagi meminta kode roll.
- Material lama tanpa lebar sudah dinonaktifkan dan saldonya dinolkan.

### Impor stok opname dari Excel

File opname bulanan (satu baris = satu roll: nama barang, kode roll, berat,
sisa kg) bisa diimpor ulang kapan saja:

```bash
php artisan paper:import-rolls "KERTAS TEMPLATE TNG 2024-2026.xlsx" --sheet=DESEMBER --dry-run
php artisan paper:import-rolls "KERTAS TEMPLATE TNG 2024-2026.xlsx" --sheet=DESEMBER
```

Aturan impor:

- Nama dirapikan ke format `Tipe Lebar GSM Gsm` (mis. `Medium 1250 GSM 140`).
- Kode roll dobel diambil baris terakhir yang berisi sisa.
- Baris tanpa sisa dianggap sisa = berat penuh.
- Saldo stok disesuaikan lewat mutasi **Penyesuaian (OPNAME)** sehingga
  sama dengan total sisa roll. Aman dijalankan ulang.

## 8. Master Part Mesin & Downtime per Kejadian

Fitur ini membuat "part mana yang paling sering rusak" bisa direkap, bukan
hanya teks bebas.

### Menambah part mesin

1. Buka **Master Data → Part Mesin** (hanya `super_admin`).
2. Klik **Tambah Part Mesin**.
3. Isi nama part (wajib), kode part, lini produksi, dan status aktif. Contoh
   nama: *Pisau Potong*, *Belt Conveyor*, *Pipa Steam*.

### Mencatat kejadian downtime

1. Buka **Perencanaan & Produksi → Laporan Produksi**, buat atau ubah laporan.
2. Buka bagian **Rincian Kejadian Downtime (opsional)**.
3. Klik **Tambah Kejadian Downtime**, lalu isi jam mulai, menit, kategori,
   part mesin, dan keterangan. Ulangi untuk setiap kejadian dalam shift itu.
4. Simpan. Total menit dan kategori utama pada bagian atas dihitung otomatis
   dari kejadian dengan menit terbesar.

Aturan kompatibilitas:

- Bila rincian kejadian diisi, isian tunggal **Downtime (menit)** dan
  **Kategori Kendala** tidak perlu diisi.
- Bila rincian dikosongkan, isian tunggal tetap dipakai seperti sebelumnya.
- OEE, utilitas, dan laporan lama membaca kolom yang sama, jadi angkanya tetap
  konsisten.

---

## 9. Lacak Batch (Traceability)

1. Buka **Lacak Batch**.
2. Ketik satu kata kunci: nomor batch, SPK, pesanan, customer, PO customer,
   produk, leader, mesin, kategori kendala, catatan kendala, atau tanggal
   (format `dd/mm/yyyy`).
3. Filter tanggal bila perlu, lalu tekan Enter.
4. Hasil menampilkan rantai **batch → SPK → pesanan → customer → material**
   beserta tautan label QR.
5. Hasil dibatasi 150 baris. Persempit kata kunci bila hasil terlalu banyak.

Dipakai saat ada komplain customer: cari nama customer atau nomor batch pada
kemasan, lalu telusuri material dan kendalanya.

---

## 10. Rutinitas yang Disarankan

| Waktu | Kegiatan |
|---|---|
| Pagi | Cek **OEE Produksi** periode harian: overall OEE, output FG, dan downtime terbanyak |
| Harian | Pastikan operator mengisi **Waktu Jalan Mesin** dan rincian downtime |
| Mingguan | Buka **Rekap Produksi** mode mingguan dan **Analisa Downtime**, cari mesin/ukuran terburuk |
| Bulanan | Bandingkan OEE bulan ini vs bulan lalu, cek ranking part mesin untuk rencana maintenance |
| Saat komplain | Buka **Lacak Batch**, cari customer/batch, catat temuan |
| Sebelum SPK baru | Pakai **Simulasi Kapasitas** dan **Kalkulator Produksi** untuk cek waktu dan pemakaian bahan |

---

## 11. Bila Angka Terlihat Aneh

| Gejala | Penyebab umum | Tindakan |
|---|---|---|
| Performance `n/a` | Kecepatan standar mesin belum diisi atau satuannya belum dikonversi | Isi `speed_avg` di **Lini Produksi**; lihat `docs/STANDAR_SPEED_MESIN.md` |
| OEE kosong | Tidak ada laporan **Diposting** pada periode itu | Ubah filter periode atau posting laporan |
| Grafik donat downtime kosong | Tidak ada downtime lebih dari 0 menit di periode itu | Cek isian downtime di Laporan Produksi |
| Kolom "sudah dijual" nol | Belum ada transaksi keluar barang waste | Catat lewat stok keluar gudang |
| Ranking part mesin kosong | Belum ada rincian kejadian downtime | Isi rincian kejadian dan pilih part dari master |
| Angka Warehouse tidak sama dengan gudang | Saldo dihitung dari ledger + stok barang jadi | Cocokkan dengan mutasi stok, laporkan bila berbeda |
| Optimizer bilang "tidak muat" | Lebar papan lebih besar dari lebar ekspansi roll | Pilih roll lebih lebar atau kecilkan ukuran papan |

---

## 12. Dokumen Terkait

- `docs/ANALISIS_MODUL_MANAGER.md` — perbandingan dengan prototipe dan status pekerjaan.
- `docs/STANDAR_SPEED_MESIN.md` — angka kecepatan mesin dan rumus konversinya.
- `docs/TAHAP_2_LAPORAN_PRODUKSI.md` — rancangan downtime per kejadian dan part mesin.
- `docs/DEPLOYMENT_SHARED_HOSTING.md` — cara memasang dan memperbarui aplikasi di server.
- `docs/AUDIT_KEAMANAN_TUNNEL.md` — catatan keamanan, termasuk temuan endpoint PDF yang masih terbuka.

> Catatan rilis: setiap kali kelas warna baru dipakai di halaman laporan,
> jalankan `npm run build` sebelum upload. File tema berada di
> `resources/css/report-theme.css`.
