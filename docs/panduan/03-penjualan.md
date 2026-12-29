# 03 — Penjualan

Bab ini mencakup lima halaman grup **Penjualan**: Quotation & HPP, PO
Customer, Sales Order, Invoice, dan Kalkulator Simulasi HPP.

```
Kalkulator Simulasi HPP ─┐
                         ├──► Quotation ──┐
PO Customer ─────────────┴──► Sales Order ──► (SPK → Produksi → Surat Jalan) ──► Invoice
```

> Penjelasan teknis tiap tahap alur (validasi, status, efek stok) ada di
> `docs/ALUR_SO_KE_SURAT_JALAN.md`. Bab ini fokus ke **cara memakainya**.

---

## 3.1 Quotation & HPP

![Quotation](../images/quotations.png)

**Untuk apa:** membuat penawaran harga ke customer, lengkap dengan hitungan
berat bahan dan HPP yang dihitung otomatis dari spesifikasi.

**Langkah membuat quotation:**

1. Klik **Buat Quotation**.
2. Isi **No. Quotation** (otomatis), **Customer** (wajib), **Tanggal**,
   **Berlaku Sampai**.
3. Isi bagian **Item & Spesifikasi Teknis** per baris:
   - **Kategori Produk** (BOARD, CORE, PALLET, EDGE_PROTECTOR, …).
   - **Kode Cell** (mis. `BL`), **Panjang × Lebar × Tebal (mm)**.
   - **Kertas Core**, **Kertas Atas/Bawah**, **Lem**.
   - **Qty**, **Satuan**, **Waste (%)** default 10.
4. Setiap kali isian dimensi/material berubah, bagian **Hasil Kalkulasi
   Otomatis** menghitung ulang: berat core, skin, lem, total berat,
   man-hours, lead time, **HPP/Unit**, lalu **Harga Jual/Unit** dari margin
   (default 25%).
5. Periksa **Ringkasan Nilai** (Total Tonase dan Total + PPN).
6. **Create**, lalu kirim ke customer dengan tombol **PDF**.

**Kolom tabel:** No. Quotation, Customer, Tanggal, Item, Tonase (kg), Total,
Status.

**Aksi baris:**

| Aksi | Fungsi |
|---|---|
| **PDF** | Membuka dokumen penawaran di tab baru untuk dicetak/dikirim |
| **Jadikan SO** | Mengubah quotation menjadi Sales Order (hanya bila status belum `CONVERTED`) |
| View / Edit / Delete | Lihat, ubah, hapus |

**Status quotation:**

| Status | Arti |
|---|---|
| `DRAFT` | Masih disusun, bisa diedit |
| `CONVERTED` | Sudah menjadi Sales Order — tidak bisa dikonversi lagi |

> **Yang wajib diperhatikan:** kolom **Deskripsi** pada item terisi otomatis
> dari spesifikasi, tapi **masih bisa diubah manual** — periksa sebelum
> dicetak, karena deskripsi inilah yang terbaca customer.

---

## 3.2 PO Customer

![PO Customer](../images/customer-purchase-orders.png)

**Untuk apa:** mencatat pesanan resmi dari customer (biasanya berupa dokumen
PO mereka), yang selanjutnya diproses menjadi Sales Order. Halaman ini juga
menjadi **panel pantau** progres produksi & pengiriman per PO.

**Langkah:**

1. Klik **Input PO Customer**.
2. Isi **No. PO Customer** dan **Customer** (wajib), **Tanggal Masuk PO**,
   **Tanggal Kirim Diminta**.
3. Isi **Sales**, **PIC Customer**, **No. HP PIC**, **Catatan PO**.
4. Isi **Item PO & Spesifikasi** per baris: Deskripsi (wajib), Jenis Barang
   (wajib; mis. Honeycomb ECK, Papan, Siku, CNC), Kode Cell, dimensi
   (Panjang/Lebar/Tebal), **Qty PO**, **Satuan**, **Harga Satuan**.
5. Periksa **Ringkasan PO**: Total Nilai PO dan Sisa Belum Terkirim.
6. **Create**.

**Kolom tabel:** No. PO Customer, Customer, Masuk, Diminta Kirim, Item,
Qty PO, **Progres Produksi**, **Progres Kirim**, Sisa Kirim, Sisa Produksi,
Nilai PO, Status Progress, Pengiriman, Sales Order.

**Filter atas tabel:** Status Pengiriman, Alokasi Stok, Status Operasional.

**Aksi baris:**

| Aksi | Fungsi |
|---|---|
| **Detail** | Modal ringkasan seluruh isi PO |
| **PDF** | Cetak dokumen PO customer |
| **Buat Sales Order** | Mengubah PO menjadi SO (hanya bila PO belum punya SO) |
| **Sync Status** | Menghitung ulang status stok & pengiriman seluruh PO aktif — dipakai bila angkanya terasa tidak bergerak |

**Status yang perlu dipahami:**

| Kolom | Pilihan | Arti |
|---|---|---|
| Status Progress | `PENDING`, `ON_PROGRESS`, `HOLD`, `CANCELLED` | **Dihitung otomatis** dari produksi & pengiriman. Pilih manual hanya `HOLD`/`CANCELLED` |
| Pengiriman (**Status 2**) | `OPEN` / `CLOSED` | OPEN = masih ada sisa kirim |
| Alokasi Stok (**Status 1**) | `FG` / `PRODUKSI` | FG = stok jadi cukup; PRODUKSI = masih menunggu produksi |

> **Progres Produksi & Sisa Kirim tidak diketik manual** — angkanya datang
> dari Laporan Produksi dan Surat Jalan.

### Status 1 & Status 2

Istilah **"Status 1"** dan **"Status 2"** berasal dari aplikasi lama
(prototipe) dan masih sering dipakai saat berdiskusi. Keduanya **dihitung
otomatis**, tidak pernah diketik manual:

| Istilah | Nama di layar | Nilai | Arti |
|---|---|---|---|
| **Status 1** | Alokasi Stok | `FG` / `PRODUKSI` | Apakah stok barang jadi cukup untuk sisa order. `FG` = cukup, `PRODUKSI` = kurang, masuk antrean produksi |
| **Status 2** | Pengiriman / Eksekusi Kirim | `OPEN` / `CLOSED` | `OPEN` = masih ada sisa kirim; `CLOSED` = seluruh qty sudah diterima (atau PO dilaporkan selesai) |

**Di mana ditampilkan:**

| Layar | Tampilan |
|---|---|
| Tabel PO Customer | Kolom **Pengiriman** = Status 2 (badge `OPEN`/`CLOSED`); **Status 1 muncul sebagai tooltip** pada kolom *Status Progress* dan *Pengiriman* |
| Filter atas tabel | **Status Pengiriman** (Status 2) dan **Alokasi Stok** (Status 1) |
| Modal **Detail PO** | Dua kartu: **Status 1 (Alokasi Stok)** + **Status 2 (Eksekusi Kirim)**, serta kolom **Status 1 per item** pada rincian item |
| Dashboard | Tidak menampilkan nilainya — hanya dipakai untuk menghitung PO aktif |

**Cara memperbarui:** berjalan otomatis saat ada laporan produksi, mutasi stok,
penerimaan barang, dan surat jalan. Bila angka terasa tidak bergerak, klik
**Sync Status** pada baris PO, atau untuk seluruh PO jalankan
`php artisan po:sync-statuses --all` (tambah `--all` agar PO `CLOSED` ikut
dihitung ulang — berguna untuk data lama/import Excel).

---

## 3.3 Sales Order

![Sales Order](../images/sales-orders.png)

**Untuk apa:** dokumen konfirmasi pesanan yang jadi rujukan PPIC menerbitkan
SPK. Biasanya **tidak dibuat manual** — lahir dari **Jadikan SO**
(Quotation) atau **Buat Sales Order** (PO Customer).

**Langkah bila membuat manual:** klik **Tambah Sales Order** → isi **No. SO**
(otomatis), **Customer**, **Tanggal Order**, **Target Kirim**, **Status**
(default `CONFIRMED`) → isi item pesanan → **Create**.

**Kolom tabel:** No. SO, Customer, Tanggal, Target Kirim, Item, **Progres
Produksi** (`hasil / target`), Tonase (kg), Nilai, Status.

**Status Sales Order:**

| Status | Arti |
|---|---|
| `DRAFT` | Masih disusun |
| `CONFIRMED` | Sah, siap diproduksi |
| `IN_PRODUCTION` | Sudah ada hasil produksi |
| `SHIPPED` | Sebagian/semua sudah dikirim |
| `COMPLETED` | Seluruh qty sudah dikirim |
| `CANCELLED` | Dibatalkan |

> **Progres Produksi** pada tabel berubah sendiri saat laporan produksi
> diposting — tidak perlu diedit.

---

## 3.4 Invoice

![Invoice](../images/invoices.png)

**Untuk apa:** tagihan ke customer setelah barang dikirim. Menjadi sumber
**piutang (AR)** dan halaman **Laporan Piutang**.

**Langkah:**

1. Klik **Buat Invoice**.
2. Isi **No. Invoice** (otomatis), **Customer** (wajib).
3. Pilih **Surat Jalan** yang ditagihkan (opsional, tapi disarankan agar
   rujukan jelas).
4. Isi **Tanggal Invoice** (default hari ini) dan **PPN (%)** (default 11).
5. **Jatuh Tempo** terisi otomatis = tanggal invoice + termin customer —
   masih boleh diubah.
6. Isi **Subtotal**; **Total** dihitung otomatis.
7. **Create**. Status awal `UNPAID`.

**Kolom tabel:** No. Invoice, Customer, Tanggal, Jatuh Tempo, Status, **Lewat
Jatuh Tempo**.

**Aksi baris:** **Cetak** (PDF), View, Edit, Delete.

**Status invoice:** `UNPAID` (belum bayar) → `PARTIALLY_PAID` (bayar
sebagian) → `PAID` (lunas). Status ini **dihitung otomatis** dari pembayaran
— lihat [Bab 07 — Keuangan](07-keuangan.md).

> Invoice **tidak dibuat otomatis** oleh posting Surat Jalan. Buat manual
> setelah SJ terkirim.

---

## 3.5 Kalkulator Simulasi HPP

![Kalkulator Simulasi HPP](../images/hpp-calculator.png)

**Untuk apa:** menghitung HPP dan harga jual **sebelum** ada quotation —
untuk menjawab cepat "kalau pesan segini, harganya berapa?". Hasilnya bisa
diunduh sebagai Excel/PDF. **Tidak mengubah data apa pun.**

**Kelompok isian:**

| Kelompok | Isi |
|---|---|
| **Spesifikasi** | Kategori produk, Kode cell, Panjang × Lebar × Tebal (mm), Lebar roll, Quantity, Sisi A × Sisi B (untuk siku), Komponen/Set (untuk pallet), Waste (%) |
| **Material** | Kertas Core, Kertas Atas/Bawah, Lem — harga per kg **terisi otomatis** dari rata-rata harga beli material terpilih |
| **Biaya** | Harga kertas core, liner, lem (Rp/kg), upah tenaga kerja (Rp/jam), OPEX mesin (Rp/jam), CAPEX mesin (Rp/jam), ongkos kirim |
| **Margin & Pajak** | Margin (%) default 25, PPN (%) default 11 |

**Hasil yang muncul:**

- **Harga jual per unit** dan **harga jual + PPN**.
- **HPP per unit** dan **HPP per kg**; total penawaran dan profit.
- **Struktur HPP**: kertas core, kertas skin, lem, tenaga kerja langsung,
  OPEX mesin, packing palet + overhead, CAPEX.
- **Berat**: core, skin, lem, total per unit, berat bruto termasuk waste.
- **Kapasitas & lead time**: total jam, estimasi hari kerja, total SDM,
  man-hours, jumlah layer, status palet.

**Perilaku penting:**

- Seluruh hasil **terhitung ulang otomatis** setiap kali isian berubah —
  tidak ada tombol "hitung".
- **Satuan mengikuti kategori produk**: CORE → `M2`, PALLET → `SET`,
  lainnya → `PCS`.
- Memilih kertas core otomatis menyalin **harga rata-rata** dan **lebar roll**
  material itu ke isian biaya.
- Angka bisa diketik dengan format Indonesia: `20,5` atau `1.250,75`.

---

## Ringkasan aksi antar dokumen penjualan

| Dari | Tombol | Menuju |
|---|---|---|
| Quotation | **Jadikan SO** | Sales Order |
| PO Customer | **Buat Sales Order** | Sales Order |
| Sales Order | (dibuka PPIC) | SPK — [Bab 06](06-perencanaan-produksi.md) |
| Surat Jalan | (dibuka marketing) | Invoice |

---

## Masalah umum di grup Penjualan

| Gejala | Penyebab | Solusi |
|---|---|---|
| Tombol **Jadikan SO** tidak muncul | Quotation sudah `CONVERTED` | Cek Sales Order yang sudah ada |
| Tombol **Buat Sales Order** tidak muncul | PO itu sudah punya SO | Buka Sales Order-nya |
| Angka berat/HPP tidak berubah | Isian dimensi belum selesai diketik | Pindah ke kolom lain (blur) agar perhitungan jalan |
| HPP terlalu mahal/murah | Harga material di master belum benar | Periksa **Harga Rata-rata** di menu Material |
| Invoice tidak muncul di Laporan Piutang | Belum ada pembayaran/status belum terhitung | Pastikan invoice tersimpan dan tanggalnya benar |

---

## Lanjut ke bab berikutnya

- [04 — Pengadaan](04-pengadaan.md)
- [05 — Gudang & Logistik](05-gudang-logistik.md)
- [06 — Perencanaan & Produksi](06-perencanaan-produksi.md)
