# 05 — Gudang & Logistik

Grup **Gudang & Logistik** berisi tiga halaman:

| Halaman | Fungsi |
|---|---|
| **Surat Jalan (DO)** | Dokumen pengiriman ke customer; memotong stok barang jadi |
| **Kartu Stok (Ledger)** | Seluruh mutasi stok (masuk/keluar/penyesuaian) — sumber kebenaran saldo |
| **Stok Barang Jadi** | Saldo hasil produksi per spesifikasi + daftar batch & label QR |

> Alur lengkap dari Sales Order sampai Surat Jalan ada di
> `docs/ALUR_SO_KE_SURAT_JALAN.md`.

---

## 5.1 Surat Jalan (DO)

![Surat Jalan](../images/delivery-orders.png)

**Untuk apa:** dokumen pengiriman barang ke customer, sekaligus memotong stok
barang jadi dan menambah jumlah terkirim pada Sales Order/PO Customer.

**Langkah:**

1. Klik **Buat Surat Jalan**.
2. Isi **No. Surat Jalan** (otomatis `DO/HNC/MM/YYYY/0001`).
3. Pilih **PO Customer** dan/atau **Sales Order** (opsional, tapi **disarankan**
   — dengan rujukan ini qty kirim divalidasi terhadap sisa order dan stok).
4. **Customer** terisi otomatis dari PO/SO; **Tanggal Kirim** default hari ini.
5. Isi **No. Kendaraan**, **Jenis Kendaraan**, **Nama Driver**.
6. Isi **Item Dikirim** per baris:
   - Pilih **Item Sales Order** — daftar hanya menampilkan item yang belum
     terkirim penuh.
   - **Qty Kirim** terisi otomatis = `min(sisa order, stok FG tersedia)`.
   - **Berat (kg)** terisi otomatis = berat satuan item × qty.
7. **Total Berat Muatan (kg)** terhitung otomatis dari jumlah berat item.
8. **Create** (status `DRAFT`) → periksa → klik **Kirim & Potong Stok**.

**Kolom tabel:** No. SJ, Customer, PO Customer, Tanggal, Kendaraan, Jenis,
Muatan (kg), Status.

**Aksi baris:**

| Aksi | Syarat | Fungsi |
|---|---|---|
| **Kirim & Potong Stok** | status `DRAFT` | Memposting pengiriman — stok FG berkurang |
| **Cetak SJ** | — | Membuka dokumen surat jalan (kop, tanda tangan, warna copy) |
| View / Delete | `DRAFT` | Lihat / hapus (SJ terposting tidak bisa dihapus) |

**Status Surat Jalan:**

| Status | Arti |
|---|---|
| `DRAFT` | Baru dibuat, stok belum dipotong, masih bisa diedit/dihapus |
| `SHIPPED` | Sudah diposting — stok produk sudah dipotong |
| `DELIVERED` | Diterima customer (pencatatan lanjutan) |
| `CANCELLED` | Dibatalkan |

### Efek "Kirim & Potong Stok"

| Yang berubah | Menjadi |
|---|---|
| Kartu Stok | Mutasi **Keluar (OUT)** sebesar qty, referensi `DO` |
| Item Sales Order | `delivered_quantity` bertambah |
| Status SJ | `DRAFT` → **`SHIPPED`** |
| Sales Order | **`COMPLETED`** bila semua item terkirim, selain itu **`SHIPPED`** |
| PO Customer | Progres kirim bertambah; status `OPEN`/`CLOSED` dihitung ulang |

**Validasi yang bisa menolak posting:**

1. Qty kirim harus > 0.
2. Satuan item PO harus bisa dikonversi ke satuan produk (SET/LAYER/PALLET
   **tidak bisa** — perbaiki satuan PO/produk).
3. Qty tidak boleh melebihi **sisa order**.
4. Qty tidak boleh melebihi **saldo stok barang jadi**.

> **SJ yang sudah diposting tidak bisa dihapus.** Bila sudah punya Invoice,
> hapus invoice-nya lebih dulu.

---

## 5.2 Kartu Stok (Ledger)

![Kartu Stok](../images/stock-movements.png)

**Untuk apa:** jejak seluruh pergerakan stok — siapa masuk/keluar, kapan, dan
dari dokumen mana. **Halaman ini hanya bisa dilihat** (tidak ada tombol tambah
atau hapus), karena setiap barisnya dihasilkan otomatis oleh transaksi lain.

**Kolom tabel:**

| Kolom | Arti |
|---|---|
| Waktu | Tanggal & jam mutasi |
| Jenis | `Material` atau `Produk` (badge) |
| Item | Nama material/produk |
| Tipe | Masuk, Keluar, Penyesuaian, Pemakaian Produksi, Hasil Produksi |
| Ref. | Jenis dokumen rujukan (PO, GR, WO, DO, OPNAME) |
| ID Ref. | Nomor/ID dokumen rujukan |
| Catatan | Keterangan tambahan |

**Filter:** **Dari** dan **Sampai** (periode tanggal), plus filter bawaan
tabel (mis. jenis/tipe) — klik ikon corong.

**Cara membaca saldo:** saldo material saat ini = **Masuk + Penyesuaian +
Hasil Produksi − Keluar − Pemakaian Produksi**. Karena itu:

- Stok **bertambah** hanya lewat **Penerimaan Barang** (Posting Stok) atau
  **Opname Stok**.
- Stok **berkurang** lewat **posting Laporan Produksi** (pemakaian bahan) dan
  **posting Surat Jalan** (pengiriman).

> Untuk melihat saldo akhir per item, gunakan kolom **Stok (kg)** di menu
> **Material & Roll** dan **Stok Barang Jadi**.

---

## 5.3 Stok Barang Jadi

![Stok Barang Jadi](../images/finished-goods-stock.png)

**Untuk apa:** melihat sisa barang jadi **per spesifikasi**, hasil produksi
yang sudah diposting **dikurangi** pengiriman surat jalan.

**Isi halaman:**

| Bagian | Isi |
|---|---|
| **Tabel stok** | SKU, Deskripsi Produk, Kategori, Mesin/Lini, Satuan, **Stok**, **Berat (kg)**, jumlah Laporan, tanggal Terakhir |
| **Daftar batch** | Batch hasil produksi (POSTED) beserta tanggal, mesin, shift, dan rincian isinya |
| **QR & label** | Tombol membuka **QR batch**, **kartu batch detail**, dan **label QR 100×150 mm** untuk dicetak |
| **Excel / PDF** | Unduh/cetak laporan stok (ada baris TOTAL) |

**Yang perlu diketahui:**

- Stok **netto**: pengiriman Surat Jalan sudah dikurangi **per kategori
  produk**.
- **SKU dan deskripsi mengikuti spesifikasi laporan produksi**, bukan master
  produk — jadi satu SKU bisa punya beberapa varian ukuran.
- Kategori pengiriman diambil dari item Sales Order, bukan dari master produk.
- Halaman ini **tanpa filter periode** — selalu menampilkan saldo terkini.

**Bila angkanya nol padahal ada produksi:** pastikan laporan produksinya sudah
berstatus **Diposting** (posting = stok FG bertambah) dan surat jalan terkait
sudah diposting.

---

## Masalah umum di grup Gudang

| Gejala | Penyebab | Solusi |
|---|---|---|
| "Stok FG tidak cukup untuk PO …" | Stok di ledger kurang dari qty kirim | Posting laporan produksi dulu, atau kecilkan qty |
| "Qty kirim melebihi sisa order" | Qty > sisa PO/SO | Kecilkan qty atau periksa SJ lain yang sudah diposting |
| "Satuan item PO tidak dapat dikonversi" | Satuan SET/LAYER/PALLET atau beda dengan produk | Samakan satuan item PO dengan satuan produk |
| Total muatan 0 kg | Item SJ belum punya berat (SO dari PO Customer) | Isi **Berat (kg)** per item — total ikut menyesuaikan |
| Stok barang jadi selalu 0 | Laporan produksi masih `DRAFT` | Posting laporan produksinya |
| Mutasi stok tidak muncul | Periode filter terlalu sempit | Perluas filter **Dari–Sampai** |
| Salah kirim, mau dibatalkan | SJ sudah `SHIPPED` | SJ terposting tidak bisa dihapus — catat koreksi lewat opname/penyesuaian |

---

## Lanjut ke bab berikutnya

- [06 — Perencanaan & Produksi](06-perencanaan-produksi.md)
- [07 — Keuangan](07-keuangan.md)
- [09 — Pertanyaan Umum](09-pertanyaan-umum.md)
