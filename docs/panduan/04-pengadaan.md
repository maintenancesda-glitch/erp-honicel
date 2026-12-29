# 04 — Pengadaan

Grup **Pengadaan** berisi empat halaman yang membentuk satu rantai kerja:

```
Purchase Order ──► Memo Pengiriman (opsional, khusus kertas roll)
       │                     │
       └──────────► Penerimaan Barang ──► Posting Stok (stok bertambah)
                              │
                              └──► Invoice Supplier (utang)
```

> Rincian teknis (validasi, efek stok, harga rata-rata) ada di
> `docs/ALUR_PEMBELIAN.md` dan prosedur kerjanya di `docs/SOP_PO_KE_SUPPLIER.md`.

**Urutan kerja harian purchasing:** PO → cetak PDF → (kirim memo bila kertas
roll) → tunggu barang datang → gudang membuat penerimaan → **Posting Stok**.

---

## 4.1 Purchase Order

![Purchase Order](../images/purchase-orders.png)

**Untuk apa:** memesan material ke supplier, sekaligus menjadi rujukan
penerimaan barang dan harga pokok pembelian.

**Langkah:**

1. Klik **Buat Purchase Order**.
2. Isi **No. PO** (otomatis `PO/HNC/MM/YYYY/0001`), **Supplier** (wajib),
   **Tanggal PO** (default hari ini).
3. Isi **Perkiraan Datang** — tanggal ini menjadi default *Tanggal Diminta
   Datang* pada Memo Pengiriman, dan dasar penanda **PO Terlewat** di dashboard.
4. Pilih **Status** (default `ORDERED`).
5. Isi **Item Pembelian** per baris: **Material** (wajib), **Qty** (wajib),
   **Harga Satuan** → **Subtotal** dan **Total (Rp)** terhitung otomatis.
6. Isi **Catatan** (tercetak di PDF).
7. **Create**, lalu klik **PDF** untuk mencetak/mengirim ke supplier.

**Kolom tabel:** No. PO, Supplier, Tanggal, Item, Total, Status.

**Aksi baris:**

| Aksi | Fungsi |
|---|---|
| **Tutup Sisa PO** | Menandai sisa qty tidak akan dikirim — wajib mengisi **Alasan penutupan** |
| **PDF** | Membuka dokumen PO (kop perusahaan, data supplier, tabel material, tanda tangan) |
| View / Edit / Delete | Lihat, ubah, hapus |

**Status PO:**

| Status | Arti | Pemicu |
|---|---|---|
| `DRAFT` | Belum dikirim ke supplier | Input manual |
| `ORDERED` | Sudah dipesan (default) | Saat dibuat |
| `PARTIALLY_RECEIVED` | Sebagian sudah diterima | Posting penerimaan |
| `RECEIVED` | Seluruh item diterima penuh | Posting penerimaan |
| `CLOSED` | Sisa tidak akan dikirim | Aksi **Tutup Sisa PO** |
| `CANCELLED` | Dibatalkan | Input manual |

> **Batas hapus:** PO tidak bisa dihapus bila sudah punya **Penerimaan
> Barang** atau **Memo Pengiriman** — hapus dokumen itu lebih dulu.

---

## 4.2 Memo Pengiriman

![Memo Pengiriman](../images/supplier-delivery-memos.png)

**Untuk apa:** meminta supplier mengirim kertas roll sesuai jadwal. Memo
**tidak menggerakkan stok** — hanya alur komunikasi dan realisasi.

**Syarat:** hanya PO berstatus `ORDERED`/`PARTIALLY_RECEIVED` yang memiliki
item berkategori **Kertas Roll** yang bisa dimemo.

**Langkah:**

1. Klik **Buat Memo Pengiriman**.
2. Pilih **Purchase Order** (wajib) — daftar hanya menampilkan PO yang
   memenuhi syarat di atas.
3. Isi **Tanggal Memo**, **Tanggal Diminta Datang**, **PIC Supplier**,
   **Telepon PIC**, **Info Armada**, **Alamat Kirim**.
4. Isi **Item Diminta (Paper Roll)** — qty maksimal = sisa PO yang belum
   diminta memo aktif lain.
5. Isi **Instruksi ke Supplier** (tercetak di PDF).
6. **Create**, lalu klik **Kirim** → status menjadi `SENT` dan isi terkunci.
7. Cetak **PDF** untuk dikirim ke supplier.

**Kolom tabel:** No. Memo, Supplier, PO, Tanggal, Diminta Datang, Item, Qty
Diminta, Diterima, **Realisasi** (progres), Status.

**Aksi baris:**

| Aksi | Syarat | Fungsi |
|---|---|---|
| **Kirim** | status `DRAFT` | Mengubah ke `SENT`; setelah itu isian terkunci |
| **Tutup** | status `SENT`/`RECEIVED` | Menandai sisa tidak dikirim (wajib alasan) |
| **Batal** | status `DRAFT`/`SENT` | Membatalkan memo (wajib alasan) |
| **PDF** | — | Dokumen memo ke supplier |

**Status:** `DRAFT` → `SENT` → `RECEIVED` (otomatis saat seluruh qty diterima
baik), atau `CLOSED`/`CANCELLED`.

---

## 4.3 Penerimaan Barang

![Penerimaan Barang](../images/goods-receipts.png)

**Untuk apa:** mencatat kedatangan barang dari supplier dan **menambah stok**
setelah diposting.

**Langkah:**

1. Klik **Input Penerimaan**.
2. Isi **No. Penerimaan** (otomatis), pilih **Purchase Order** — seluruh item
   PO otomatis terisi dengan qty = sisa PO.
3. Bila ada memo, pilih **Memo Pengiriman** (opsional) agar realisasi supplier
   tercatat di memo.
4. Isi **Tanggal Terima** dan **Catatan**.
5. Periksa tiap baris **Item Diterima**:
   - **Qty Diterima (baik)** — hanya qty ini yang masuk stok.
   - **Qty Rusak/Reject** — tidak masuk stok, hanya tercatat sebagai selisih.
   - **Harga Satuan** — default harga PO, dipakai menghitung harga rata-rata.
   - **Berat (kg)**.
   - **Jenis Selisih** + **Alasan** (wajib bila selisih dipilih).
6. **Create**, lalu klik **Posting Stok** dan konfirmasi.

**Kolom tabel:** No. Penerimaan, PO, Memo, Tanggal, Item, Status.

**Aksi baris:** **Posting Stok** (hanya untuk status `DRAFT`), View, Edit,
Delete.

### Efek "Posting Stok" (dalam satu transaksi)

| Yang berubah | Menjadi |
|---|---|
| Kartu Stok | Mutasi **Masuk (IN)** sebesar qty baik, referensi `GR` |
| Material | Harga beli terakhir & **harga rata-rata** diperbarui |
| Item PO | `received_quantity` bertambah |
| Status penerimaan | `DRAFT` → **`POSTED`** |
| Memo | `SENT` → `RECEIVED` bila seluruh qty sudah diterima |
| PO | `RECEIVED` bila penuh, atau `PARTIALLY_RECEIVED` |

> Penerimaan yang sudah **POSTED tidak bisa diedit/dihapus**. Koreksi
> dilakukan dengan penerimaan baru (atau **Opname Stok** untuk koreksi saldo).

**Pemilihan jenis selisih otomatis** oleh sistem: qty melebihi sisa PO →
`OVER` (Lebih kirim); ada qty reject → `DAMAGED` (Rusak); material berbeda
dari PO → `SUBSTITUTE` (Substitusi). Jenis selisih tetap bisa diubah manual,
tapi **Alasan wajib diisi**.

---

## 4.4 Invoice Supplier

![Invoice Supplier](../images/supplier-invoices.png)

**Untuk apa:** mencatat tagihan dari supplier — sumber data **hutang (AP)**
yang tampil di **Laporan Hutang** dan halaman **Pembayaran**.

**Langkah:**

1. Klik **Buat Tagihan Supplier**.
2. Isi **No. Tagihan** (otomatis `SUP/...`), **Supplier** (wajib).
3. Pilih **PO Terkait** (opsional — daftar PO milik supplier terpilih).
4. Isi **Tanggal Tagihan** (default hari ini).
5. **Termin (TOP)** terisi otomatis dari master supplier; **Jatuh Tempo** =
   tanggal tagihan + termin (bisa diubah).
6. Isi **Subtotal**, **PPN (%)** (default 0), **Total**.
7. **Create**. Status awal `UNPAID`.

**Kolom tabel:** No. Tagihan, Supplier, PO, Tgl Tagihan, Jatuh Tempo, Status.

**Status tagihan:** `UNPAID` → `PARTIALLY_PAID` → `PAID`, dan `OVERDUE`
bila lewat jatuh tempo (ditandai otomatis oleh proses harian). Status
**dihitung dari pembayaran** — tidak diketik manual.

> Pembayarannya dicatat lewat aksi **Catat Pembayaran** di halaman tagihan
> ini, lalu tercatat di menu **Keuangan → Pembayaran**. Lihat
> [Bab 07](07-keuangan.md).

---

## Masalah umum di grup Pengadaan

| Pesan / gejala | Penyebab | Solusi |
|---|---|---|
| "Qty diterima melebihi sisa PO" | Qty baik > sisa PO | Kecilkan qty, atau pilih **Lebih kirim** + alasan |
| "Material yang diterima berbeda dari material PO" | Material diganti tanpa selisih | Pilih **Substitusi** + alasan |
| "PO … sudah berstatus CANCELLED/CLOSED" | PO sudah ditutup | Periksa status PO; buat PO baru bila perlu |
| "Hanya memo yang sudah dikirim (SENT)…" | Memo masih draft | **Kirim** memo dulu, atau terima tanpa memo |
| "PO tidak memiliki material paper roll" | Semua item bukan kertas | Memo memang hanya untuk paper roll |
| Stok material tidak bertambah | Penerimaan masih `DRAFT` | Jalankan **Posting Stok** |
| PO tetap PARTIALLY_RECEIVED | Ada qty reject/kurang | **Tutup Sisa PO** bila sisa memang tidak dikirim |
| "Masih ada Penerimaan Barang draft yang memakai memo ini" | Menutup memo dengan GR draft | Posting atau hapus GR draft itu |

---

## Izin role

| Role | Purchase Order | Penerimaan Barang |
|---|---|---|
| `purchasing` | lihat, buat, ubah, hapus | lihat, buat |
| `gudang` | lihat | lihat |
| `finance` | lihat | lihat |
| `manager` | lihat, buat, ubah | lihat, buat, ubah |
| `super_admin` | penuh | penuh |
| `produksi` | tidak ada | tidak ada |

Bila menu tidak muncul untuk akun Anda, minta administrator menambah izin —
lihat [Bab 08](08-pengaturan-dan-hak-akses.md).

---

## Lanjut ke bab berikutnya

- [05 — Gudang & Logistik](05-gudang-logistik.md)
- [06 — Perencanaan & Produksi](06-perencanaan-produksi.md)
- [07 — Keuangan](07-keuangan.md)
