# 02 — Master Data

Master Data adalah **data dasar yang dirujuk oleh seluruh dokumen**. Data di
sini dipakai saat membuat quotation, SPK, surat jalan, sampai laporan — jadi
kesalahan di master akan menyebar ke mana-mana.

> **Urutan pengerjaan yang disarankan:** Satuan → Customer & Supplier →
> Material & Roll → Mesin & Lini → Part Mesin → Faktor Cell Core. **Produk
> tidak perlu diisi** — lihat bagian 2.4.

**Umum untuk seluruh halaman di bab ini:**

- Tombol **Tambah …** di kanan atas untuk membuat data baru.
- Aksi baris: **View** (lihat), **Edit** (ubah), **Delete** (hapus).
- Kolom **Aktif** berupa sakelar — data nonaktif tidak muncul di pilihan
  dokumen, tapi riwayat lama tetap terbaca.
- Sebagian halaman punya **filter** (ikon corong) untuk menyaring per
  kategori/status.

---

## 2.1 Customer

![Customer](../images/customers.png)

**Untuk apa:** daftar pelanggan, dipakai di quotation, PO Customer, Sales
Order, Surat Jalan, dan Invoice.

**Langkah menambah customer:**

1. Klik **Tambah Customer**.
2. Isi **Kode Customer** (unik, mis. `CUS-011`) dan **Nama Customer** —
   keduanya wajib.
3. Isi **Termin Pembayaran (hari)** (default 30) — termin ini otomatis menjadi
   **jatuh tempo Invoice** nantinya.
4. Isi **NPWP, Telepon, Email, Alamat, Alamat Pengiriman** seperlunya.
5. Pastikan **Aktif** menyala, lalu **Create**.

**Kolom tabel:** Kode, Nama, TOP (hari), Telepon, Aktif.

| Field | Keterangan |
|---|---|
| Kode Customer * | Unik di seluruh sistem |
| Nama Customer * | Nama resmi, dipakai di dokumen cetak |
| Termin Pembayaran (hari) | Default 30; menentukan jatuh tempo invoice |
| Alamat Pengiriman | Alamat tujuan yang dicetak di Surat Jalan |
| Aktif | Nonaktifkan bila customer sudah tidak bertransaksi |

> **Catatan:** ada customer dengan nama mirip (mis. "PT FAJAR DINAMIKA
> SEJAHTERA" dan "Fajar Dinamiika Sejahtera"). Periksa **Kode** sebelum
> menambah data baru agar tidak dobel.

---

## 2.2 Supplier

![Supplier](../images/suppliers.png)

**Untuk apa:** data pemasok, dipakai di Purchase Order, Memo Pengiriman, dan
Invoice Supplier.

**Langkah:** klik **Tambah Supplier** → isi **Kode Supplier** dan **Nama
Supplier** (wajib) → isi **Termin (hari)** (default 30, menjadi dasar jatuh
tempo tagihan supplier), NPWP, Telepon, Email, Alamat → **Create**.

**Kolom tabel:** Kode, Nama, TOP (hari), Telepon.

> Termin supplier yang diisi di sini dipakai otomatis oleh
> **Invoice Supplier** saat menghitung *Jatuh Tempo*.

---

## 2.3 Satuan

![Satuan](../images/units.png)

**Untuk apa:** daftar satuan (KG, ROLL, M2, PCS, DRUM, …) yang dipakai di
material, produk, item PO, dan SPK.

**Langkah:** klik **Tambah Satuan** → isi **Kode Satuan** (unik, maks. 12
huruf) dan **Nama Satuan** → **Create**.

**Kolom tabel:** Kode, Nama, **Jumlah Material** (berapa material yang memakai
satuan ini).

> **Penting:** jangan mengubah kode satuan yang sudah terpakai — dokumen lama
> bisa kehilangan rujukannya. Bila satuan salah, buat satuan baru dan pindahkan
> materialnya satu per satu.

---

## 2.4 Produk Jadi (sudah tidak ada di menu)

![Produk Jadi](../images/products.png)

> **Catatan:** menu **Produk Jadi sudah disembunyikan dari sidebar**. Master
> produk kini hanya menyimpan *jenis* produk generik per kategori — mis.
> "Honeycomb Board" tanpa ukuran — karena spesifikasi ukuran sebenarnya
> diketik per item di **Quotation** dan **PO Customer**.

**Yang menggantikan menu ini:**

- **Stok Barang Jadi** (Gudang & Logistik) = daftar **SKU + spesifikasi
  ukuran lengkap** beserta stoknya. SKU-nya dibuat otomatis dari spesifikasi
  laporan produksi, jadi selalu akurat.
- **Produk wakil otomatis** — saat laporan produksi atau surat jalan
  diposting, sistem membuat baris produk per kategori bila belum ada
  (SKU = kode kategori, mis. `BOARD`), sehingga mutasi stok barang jadi
  selalu tercatat tanpa perlu input produk.

**Masih bisa dibuka** langsung lewat alamat `/admin/products` oleh
`super_admin` sebagai jaring pengaman — mis. untuk mengubah **Satuan** satu
jenis produk atau menonaktifkannya.

**Isi satu baris (jenis produk):** SKU, Nama, Kategori (CORE / BOARD /
PALLET / EDGE_PROTECTOR / DIE_CUT / PAPAN_KECIL), Satuan, Aktif, Harga
Jual Standar. Spesifikasi standar (P/L/T, Ukuran Cell, Berat Standar)
bersifat opsional.

> Satuan jenis produk menjadi acuan **validasi satuan item** di PO Customer
> (Honeycomb per m², sisanya per pcs).

---

## 2.5 Material & Roll

![Material & Roll](../images/materials.png)

**Untuk apa:** daftar bahan baku & bahan penunjang — kertas roll, lem,
packaging, sparepart.

**Langkah menambah material:**

1. Klik **Tambah Material**.
2. Isi **SKU** dan **Nama Material** (wajib).
3. Pilih **Kategori**:
   - `PAPER_ROLL` (Kertas Roll) — kategori khusus: hanya ini yang bisa masuk
     **Memo Pengiriman** dan membuat data roll saat diterima.
   - `GLUE` (Lem), `PACKAGING`, `SPAREPART`.
4. Untuk kertas, isi **Tipe Kertas** (KRAFT/MEDIUM/TESTLINER), **GSM**,
   **Caliper**, **Lebar Roll (mm)**.
5. Pilih **Satuan** (wajib) dan isi **Stok Minimum**.
6. **Create**.

**Kolom tabel:** SKU, Nama, Kategori, Tipe, GSM, Satuan, Jumlah Roll,
**Stok (kg)**, Harga/kg, Status Aktif.

### Aksi khusus: Opname Stok

Pada tiap baris material ada tombol **Opname Stok** (ikon kuning) untuk
mengoreksi saldo setelah hitung fisik:

| Field | Isi |
|---|---|
| Qty Koreksi (boleh minus) * | Selisih terhadap sistem; boleh negatif |
| Berat Koreksi (kg) | Selisih berat untuk kertas roll |
| Catatan | Alasan penyesuaian (mis. "opname bulanan Desember") |

Setelah dikonfirmasi, mutasi **Penyesuaian (OPNAME)** tercatat di **Kartu
Stok** sehingga jejak koreksinya kelihatan.

> **Stok material tidak diketik langsung.** Saldo selalu dihitung dari mutasi
> di Kartu Stok: bertambah lewat **Penerimaan Barang**, berkurang lewat
> **posting Laporan Produksi**. Satu-satunya koreksi manual adalah **Opname
> Stok** di atas.

---

## 2.6 Data Roll Kertas

![Data Roll Kertas](../images/material-rolls.png)

**Untuk apa:** pelacakan per gulungan kertas (satu roll = satu kode), untuk
mengetahui sisa berat tiap roll.

**Langkah:** klik **Tambah Roll Kertas** → pilih **Jenis Kertas** (hanya
material berkategori Kertas Roll) → isi **Kode Roll** (unik, contoh
`R-2412-001`) → isi **Berat Awal (kg)** dan **Sisa Berat (kg)** → isi
**Lebar (mm)** → pilih **Status** (`AVAILABLE`/`IN_USE`/`EMPTY`) → **Create**.

**Kolom tabel:** Jenis Kertas, Tipe, GSM, Kode Roll, Sisa (kg), Status.

> Roll baru sebenarnya **otomatis terbuat** saat Penerimaan Barang diposting
> dengan kode roll diisi. Halaman ini dipakai untuk melihat, mengoreksi, atau
> menambah roll di luar proses penerimaan.

---

## 2.7 Daftar Mesin

![Daftar Mesin](../images/machines.png)

**Untuk apa:** master mesin beserta jenis proses, kapasitas, dan SDM standar.

**Langkah:** klik **Tambah Mesin** → isi **Kode Mesin** dan **Nama Mesin**
(wajib) → pilih **Lini Produksi** → pilih **Jenis Proses** (wajib; mis.
ECK, LAM, SLITTING, PRESS, CNC) → isi **Kapasitas/Jam** dan **SDM Standar**
(default 1) → **Create**.

**Kolom tabel:** Kode, Mesin, Lini, Proses (badge), SDM.

> **Jenis Proses menentukan isian form Laporan Produksi** — mis. mesin
> SLITTING akan menampilkan bagian *Rincian Hasil Potongan Slitting*. Pastikan
> jenis proses diisi benar.

---

## 2.8 Lini Produksi & Mesin

![Lini Produksi](../images/production-lines.png)

**Untuk apa:** stasiun/lini kerja beserta kecepatan, efisiensi, jam
operasional, dan biaya — sumber angka untuk OEE, Simulasi Kapasitas, dan
kalkulator HPP.

**Langkah:**

1. Klik **Tambah Lini**.
2. Isi **Kode Lini** dan **Nama Lini** (wajib), pilih **Jenis Proses** (wajib).
3. Isi **Jumlah SDM Standar** — **termasuk 1 Kepala Regu/Leader** (mis. 3 =
   1 leader + 2 operator).
4. Isi bagian **Kapasitas & Shift (24 Jam)**: Kecepatan Min/Rata-rata/Max,
   Efisiensi (%) default 80, Jam Operasional/Hari default 8.
5. Isi **Biaya Mesin**: OPEX dan CAPEX per jam (untuk kalkulasi HPP).
6. **Create**.

**Kolom tabel:** Kode, Proses, SDM, Kecepatan, Efisiensi %, Jam/Hari.

> **Kecepatan Rata-rata (`speed_avg`) sangat menentukan angka OEE.** Bila
> kosong, kolom *Performance* pada laporan OEE menampilkan `n/a`. Panduan angka
> kecepatan ada di `docs/STANDAR_SPEED_MESIN.md`.

---

## 2.9 Part Mesin

![Part Mesin](../images/machine-parts.png)

**Untuk apa:** daftar komponen mesin (Pisau Potong, Belt Conveyor, Pipa Steam,
…) yang dipilih saat mencatat **kejadian downtime** — agar "part mana yang
paling sering rusak" bisa direkap.

**Langkah:** klik **Tambah Part Mesin** → isi **Nama Part** (wajib), **Kode
Part**, pilih **Lini Produksi** → **Create**.

**Kolom tabel:** Nama Part, Kode, Lini, Aktif.

> Halaman ini terlihat kosong bila belum ada part yang didaftarkan. Daftarkan
> part dulu sebelum operator mengisi rincian downtime di Laporan Produksi.

---

## 2.10 Faktor Cell Core

![Faktor Cell Core](../images/core-cell-factors.png)

**Untuk apa:** tabel referensi teknis konversi ukuran cell → faktor
penghitungan berat core. Dipakai otomatis oleh kalkulator HPP, Quotation, dan
SPK. **Hanya untuk super_admin / teknis.**

**Isian (bagian Geometri Cell):**

| Field | Keterangan |
|---|---|
| Kode Cell * | Unik; contoh `AAA`, `BL`, `CL` |
| Ukuran Cell (mm) * | Diameter lubang cell |
| Alpha (derajat) * | Sudut lipatan |
| Faktor b *, Faktor f * | Koefisien rumus geometri core |
| Faktor Densitas Core | Default 1 |
| GSM Kertas (opsional) | Bila faktor bergantung GSM |
| Pipa Mesin | Label pipa terkait |

**Kolom tabel:** Kode, Cell (mm), b, f, Alpha, Pipa.

> Mengubah faktor ini **mengubah hasil hitungan berat & HPP dokumen baru**.
> Jangan mengubahnya tanpa instruksi dari bagian teknis. Dokumen lama tetap
> memakai hasil hitungan saat dokumen itu dibuat.

---

## Ringkasan tombol tambah per halaman

| Halaman | Tombol tambah |
|---|---|
| Customer | Tambah Customer |
| Supplier | Tambah Supplier |
| Satuan | Tambah Satuan |
| Material & Roll | Tambah Material |
| Data Roll Kertas | Tambah Roll Kertas |
| Daftar Mesin | Tambah Mesin |
| Lini Produksi & Mesin | Tambah Lini |
| Part Mesin | Tambah Part Mesin |
| Faktor Cell Core | Tambah Faktor Cell |

---

## Lanjut ke bab berikutnya

- [03 — Penjualan](03-penjualan.md) — quotation, sales order, invoice
- [04 — Pengadaan](04-pengadaan.md) — purchase order sampai penerimaan
- [09 — Pertanyaan Umum](09-pertanyaan-umum.md)
