# Alur Pembelian: Purchase Order sampai Penerimaan Barang

Dokumen ini menjelaskan alur pengadaan material di Honicel ERP, mulai dari
kebutuhan stok, penerbitan Purchase Order (PO), memo pengiriman ke supplier,
sampai penerimaan barang yang menambah stok material dan roll kertas.

Untuk prosedur kerja (siapa melakukan apa dan dalam urutan apa) saat PO
diterbitkan dan dikirim ke supplier, lihat
[`SOP_PO_KE_SUPPLIER.md`](SOP_PO_KE_SUPPLIER.md).

## Ringkasan alur

```
Stok minimum / kebutuhan produksi
              │
              ▼
        Purchase Order (PO)  ──────────────► cetak PDF PO ke supplier
              │
              ├──► Memo Pengiriman (MDP, khusus paper roll, opsional)
              │           │
              │           ▼
              └──► Penerimaan Barang (GR) ──► "Posting Stok"
                          │
                          ├─ stok material bertambah (stock_movements IN)
                          ├─ roll kertas baru (bila kode roll diisi)
                          ├─ harga rata-rata & harga terakhir diperbarui
                          ├─ received_quantity item PO bertambah
                          └─ status PO: PARTIALLY_RECEIVED / RECEIVED
                                      │
                                      ▼
                          Stok dipakai SPK & laporan produksi
```

Secara ringkas:

1. **Kebutuhan** diketahui dari stok minimum material atau kebutuhan produksi.
   Belum ada modul "Permintaan Pembelian" (lihat bagian *Yang belum ada*).
2. Purchasing membuat **PO** ke supplier, lalu mencetak PDF-nya.
3. Untuk material **paper roll**, Purchasing bisa mengirim **Memo Pengiriman**
   agar supplier mengirim sesuai jadwal. Memo tidak menggerakkan stok.
4. Gudang mencatat **Penerimaan Barang** (boleh mengacu memo) dan mempostingnya.
5. Posting penerimaan menambah stok material, membuat roll baru, memperbarui
   harga, dan menaikkan qty diterima pada PO.
6. Sisa PO yang tidak akan dikirim ditutup manual agar tidak terus dianggap
   menunggu penerimaan.

## Menu terkait

Semua berada di grup navigasi **Pengadaan**:

| Menu | Model | Nomor dokumen |
| --- | --- | --- |
| Purchase Order | `PurchaseOrder` | `PO/HNC/MM/YYYY/0001` |
| Memo Pengiriman | `SupplierDeliveryMemo` | `MDP/HNC/MM/YYYY/0001` |
| Penerimaan Barang | `GoodsReceipt` | `GR/HNC/MM/YYYY/0001` |

Penomoran dibuat `DocumentNumberService::generate()` dengan format
`XXX/HNC/MM/YYYY/0001` dan urutan per bulan.

## Prasyarat data master

| Data | Dipakai untuk |
| --- | --- |
| Supplier (+ alamat, telepon, termin) | Header PO dan PDF PO |
| Material (+ kategori, satuan, `min_stock`, lebar roll) | Item PO, penerimaan, roll, dan alert stok |
| Satuan material | Konversi qty/berat stok material |
| User dengan role purchasing/gudang | Pembuatan PO, memo, dan penerimaan |

Material berkategori **`PAPER_ROLL`** (Kertas Roll) mendapat perlakuan khusus:
hanya kategori ini yang boleh masuk Memo Pengiriman dan yang otomatis membuat
data roll saat diterima dengan kode roll.

---

## Langkah 1 — Kebutuhan pembelian diketahui

Belum ada dokumen permintaan pembelian. Pemicu pembelian saat ini:

- Dashboard menampilkan tiga kotak ringkas: **Stok Kertas**, **Stok Lem**, dan
  **PO Terlewat** (`DashboardStockSummaryWidget`). Saldo stok material dihitung
  dari `stockWeightKg()`.
- Kebutuhan material dari SPK (`work_order_materials`) dan pemakaian produksi.
- Permintaan manual dari PPIC/Produksi/Gudang.

Saldo stok material **tidak** disimpan sebagai kolom, melainkan dihitung dari
ledger `stock_movements` (tipe `IN`/`ADJUSTMENT`/`PRODUCTION_OUTPUT` dikurangi
`OUT`/`PRODUCTION_USE`), baik qty maupun berat. Karena itu posting penerimaan
adalah satu-satunya cara resmi menambah stok masuk selain penyesuaian stok
opname di menu Material.

---

## Langkah 2 — Purchase Order dibuat

Menu **Pengadaan → Purchase Order → New**.

### Header

| Field | Catatan |
| --- | --- |
| No. PO | Default otomatis `PO/HNC/MM/YYYY/0001`, wajib unik |
| Supplier | Wajib, searchable |
| Tanggal PO | Default hari ini |
| Perkiraan Datang | Dipakai sebagai default "Tanggal Diminta Datang" pada memo |
| Status | Default **ORDERED**; pilihan: DRAFT, ORDERED, PARTIALLY_RECEIVED, RECEIVED, CANCELLED, CLOSED |
| Total (Rp) | Terisi otomatis dari jumlah subtotal item, tidak bisa diketik |
| Catatan | Tercetak di PDF PO |

### Item

| Field | Catatan |
| --- | --- |
| Material | Wajib, dari master material |
| Qty | Wajib |
| Harga Satuan | Wajib untuk nilai PO |
| Subtotal | `qty × harga satuan`, dihitung otomatis saat qty/harga berubah |

`total` PO = jumlah seluruh subtotal. Status PO **bisa diubah manual** di form
(termasuk langsung ke RECEIVED/CLOSED), jadi status tidak sepenuhnya dikunci
oleh proses penerimaan — pakai perubahan manual hanya untuk koreksi.

### Cetak

Aksi **PDF** membuka `GET /purchase-orders/{purchaseOrder}/pdf`
(`PdfController::purchaseOrder`, butuh login). Isi: kop perusahaan + logo,
data supplier, perkiraan datang, termin, status, tabel material/qty/harga/
subtotal, total PO, catatan, dan tiga kolom tanda tangan
(Purchasing, Manager, Supplier).

### Batasan hapus

PO tidak boleh dihapus bila sudah punya **Penerimaan Barang** atau
**Memo Pengiriman**; keduanya harus dihapus lebih dulu.

---

## Langkah 3 — Memo Pengiriman (opsional, khusus paper roll)

Menu **Pengadaan → Memo Pengiriman**. Dipakai untuk meminta supplier mengirim
kertas roll sesuai jadwal; memo **tidak menggerakkan stok**.

### Syarat PO yang bisa dimemo

- Status PO `ORDERED` atau `PARTIALLY_RECEIVED`.
- PO memiliki minimal satu item berkategori `PAPER_ROLL`.

### Isi memo

| Field | Catatan |
| --- | --- |
| No. Memo | Default `MDP/HNC/MM/YYYY/0001` |
| Purchase Order | Wajib; tidak bisa diganti setelah memo tersimpan |
| Tanggal Memo | Default hari ini |
| Tanggal Diminta Datang | Default dari `expected_date` PO |
| PIC / Telepon / Info Armada | Informasi kontak dan kendaraan supplier |
| Alamat Kirim | Default alamat pabrik |
| Instruksi ke Supplier | Tercetak di PDF memo |
| Item Diminta | Hanya item paper roll; qty dibatasi sisa yang boleh diminta |

**Qty yang boleh diminta** = sisa PO item (`quantity − received_quantity`)
dikurangi outstanding memo aktif lain (`DRAFT`/`SENT`) yang belum diterima.
Jadi dua memo aktif tidak bisa meminta qty yang sama.

### Status memo

| Status | Arti | Perubahan |
| --- | --- | --- |
| `DRAFT` | Baru dibuat, masih bisa diedit/dihapus | Aksi **Kirim** |
| `SENT` | Sudah dikirim ke supplier; isi terkunci; bisa dipakai penerimaan | Otomatis saat seluruh qty memo diterima baik |
| `RECEIVED` | Realisasi memo penuh | — |
| `CLOSED` | Sisa memo tidak akan dikirim | Aksi **Tutup** (wajib alasan) |
| `CANCELLED` | Memo dibatalkan | Aksi **Batal** (wajib alasan) |

Aturan:

- Hanya memo `DRAFT` yang bisa diedit dan dihapus.
- **Tutup** hanya dari `SENT`/`RECEIVED`, dan ditolak bila masih ada Penerimaan
  Barang `DRAFT` yang memakai memo tersebut.
- **Batal** hanya dari `DRAFT`/`SENT`, dan ditolak bila memo sudah dipakai pada
  penerimaan yang `POSTED`.
- `SENT → RECEIVED` terjadi otomatis saat `remainingQuantity()` seluruh item
  memo ≤ 0 (hanya qty baik; qty reject tidak dihitung).
- PDF memo: `GET /supplier-delivery-memos/{memo}/pdf`.

---

## Langkah 4 — Penerimaan Barang (draft)

Menu **Pengadaan → Penerimaan Barang → New**. Role `purchasing` punya izin
membuat; role `gudang` saat ini hanya diberi izin melihat (lihat juga catatan
izin di bawah).

### Header

| Field | Catatan |
| --- | --- |
| No. Penerimaan | Default `GR/HNC/MM/YYYY/0001` |
| Purchase Order | Opsional secara teknis, tetapi alur normal selalu dari PO |
| Memo Pengiriman | Opsional; hanya memo `SENT` milik PO terpilih yang muncul |
| Tanggal Terima | Default hari ini |
| Catatan | — |

Saat PO dipilih, seluruh item PO otomatis diisi dengan qty = sisa PO. Saat memo
dipilih, baris diisi dari item memo yang masih punya sisa, dan baris
penerimaan tertaut ke item memo tersebut (`supplier_delivery_memo_item_id`).

### Item

| Field | Catatan |
| --- | --- |
| Material | Boleh diganti bila barang datang berbeda; wajib isi jenis selisih **Substitusi** |
| Qty Diterima (baik) | Wajib > 0; hanya qty ini yang masuk stok |
| Qty Rusak/Reject | Tidak masuk stok, tetap tercatat di dokumen |
| Harga Satuan | Default harga PO; dipakai untuk harga rata-rata |
| Kode Roll | Khusus paper roll; bila diisi, dibuat data roll baru saat posting |
| Berat (kg) | Bila 0/kosong, ledger memakai qty sebagai berat (`weight_kg ?: quantity`) |
| Jenis Selisih | SHORT (kurang), OVER (lebih), SUBSTITUTE, DAMAGED (rusak) |
| Alasan Selisih | Wajib diisi bila jenis selisih dipilih |

Form otomatis menandai selisih: qty melebihi sisa PO → `OVER`, qty reject > 0 →
`DAMAGED`, material berbeda dari PO → `SUBSTITUTE`. Jenis selisih tetap bisa
diubah manual.

Penerimaan berstatus `DRAFT` masih bisa diedit dan dihapus. Setelah diposting,
tidak bisa diedit/dihapus.

---

## Langkah 5 — Posting penerimaan ("Posting Stok")

Aksi tabel **Posting Stok** memanggil `InventoryService::postGoodsReceipt()`
dalam satu transaksi database.

Urutan validasi:

1. Penerimaan belum pernah diposting.
2. PO tidak berstatus `CANCELLED`/`CLOSED`.
3. Bila memakai memo: memo harus milik PO yang sama dan berstatus `SENT`.
4. Per baris: qty baik > 0 dan qty reject ≥ 0.
5. Qty melebihi sisa PO hanya boleh bila jenis selisih `OVER` **dan** alasan diisi.
6. Material berbeda dari item PO hanya boleh bila jenis selisih `SUBSTITUTE`
   **dan** alasan diisi.
7. Bila baris tertaut memo: item memo harus milik memo terpilih, dan qty tidak
   boleh melebihi sisa memo kecuali jenis selisih `OVER` + alasan.

Efek posting (satu transaksi):

| Objek | Perubahan |
| --- | --- |
| `stock_movements` | Baris `MATERIAL`/`IN` sebesar qty baik, membawa berat, referensi `GR` |
| Roll kertas | Form penerimaan tidak lagi meminta kode roll. Roll kertas dicatat di master **Material & Roll** (tab Tracking Roll Kertas) atau lewat impor opname `paper:import-rolls`; field `roll_code` di item penerimaan hanya tersisa untuk kompatibilitas data lama |
| Material | `last_purchase_price` = harga baris; `avg_price` = harga rata-rata tertimbang baru |
| Item PO | `received_quantity` bertambah sebesar qty baik (reject tidak dihitung) |
| Penerimaan | Status menjadi **POSTED** |
| Memo | `SENT → RECEIVED` bila seluruh qty memo sudah diterima baik |
| PO | **RECEIVED** bila semua item `received_quantity ≥ quantity`, selain itu **PARTIALLY_RECEIVED** |

### Harga rata-rata

```
avg_price baru = (stok lama × avg_price lama + qty terima × harga terima)
                 / (stok lama + qty terima)
```

Stok lama diambil dari `Material::stockWeightKg()`, sehingga perhitungan ini
mengasumsikan satuan material adalah kg (umumnya benar untuk kertas roll dan
lem). Qty reject tidak menambah stok dan tidak mengubah harga.

### Qty reject

Qty reject tetap tersimpan pada baris penerimaan sebagai bukti selisih, tetapi:

- tidak masuk `stock_movements`;
- tidak menambah `received_quantity` item PO;
- tidak menambah realisasi memo.

Akibatnya PO/memo bisa tetap `PARTIALLY_RECEIVED`/`SENT` walau barang sudah
datang; gunakan **Tutup Sisa PO** / **Tutup** memo bila sisanya memang tidak
akan dikirim.

---

## Langkah 6 — Menutup sisa PO

Aksi **Tutup Sisa PO** (status DRAFT/ORDERED/PARTIALLY_RECEIVED) memanggil
`InventoryService::closePurchaseOrder()`:

- status PO menjadi **CLOSED**;
- alasan penutupan ditambahkan ke catatan PO;
- PO `RECEIVED`/`CANCELLED` tidak bisa ditutup; PO yang sudah `CLOSED`
  dikembalikan apa adanya (idempotent).

Setelah CLOSED, penerimaan barang baru untuk PO tersebut ditolak, dan sisa qty
tidak lagi dianggap menunggu penerimaan.

---

## Ringkasan status

| Dokumen | Status | Arti / pemicu |
| --- | --- | --- |
| PO | `DRAFT` | Belum dikirim ke supplier |
| PO | `ORDERED` | Dipesan (default saat dibuat) |
| PO | `PARTIALLY_RECEIVED` | Ada penerimaan, qty belum penuh |
| PO | `RECEIVED` | Seluruh item diterima penuh (otomatis saat posting) |
| PO | `CLOSED` | Sisa tidak akan dikirim (aksi Tutup Sisa PO) |
| PO | `CANCELLED` | Dibatalkan |
| Memo | `DRAFT` → `SENT` → `RECEIVED` | Dibuat → dikirim → realisasi penuh (otomatis) |
| Memo | `CLOSED` / `CANCELLED` | Ditutup / dibatalkan dengan alasan |
| Penerimaan | `DRAFT` → `POSTED` | Draft → posting stok |

| Dokumen | Status awal | Status akhir | Pemicu |
| --- | --- | --- | --- |
| PO | `ORDERED` | `PARTIALLY_RECEIVED` / `RECEIVED` | Posting penerimaan |
| PO | `ORDERED`/`PARTIALLY_RECEIVED` | `CLOSED` | Tutup Sisa PO |
| Memo | `DRAFT` | `SENT` | Aksi Kirim |
| Memo | `SENT` | `RECEIVED` | Penerimaan penuh |
| Penerimaan | `DRAFT` | `POSTED` | Posting Stok |

---

## Error umum dan penyebabnya

| Pesan / gejala | Penyebab | Solusi |
| --- | --- | --- |
| "Penerimaan barang ini sudah diposting." | Posting ganda | Buat penerimaan baru untuk kedatangan berikutnya |
| "PO … sudah berstatus CANCELLED/CLOSED dan tidak dapat menerima barang lagi." | PO ditutup/dibatalkan | Periksa status PO; buka PO baru bila masih dibutuhkan |
| "Qty diterima … melebihi sisa PO item ini …" | Qty baik > sisa PO | Kecilkan qty, atau pilih selisih **Lebih kirim** + alasan |
| "Material yang diterima berbeda dari material PO." | Material diganti tanpa jenis selisih | Pilih **Material substitusi** + alasan |
| "Memo … berstatus … Hanya memo yang sudah dikirim (SENT)…" | Memo masih draft / sudah ditutup | Kirim memo dulu, atau terima tanpa memo |
| "Qty diterima … melebihi sisa memo …" | Qty > sisa memo | Pilih **Lebih kirim** + alasan, atau sesuaikan qty |
| "Baris item penerimaan tidak sesuai dengan Memo Pengiriman…" | Baris tertaut memo lain | Pilih ulang memo/PO agar baris konsisten |
| "PO … berstatus … Memo hanya untuk PO yang sudah dipesan…" | PO masih DRAFT/CANCELLED/CLOSED | Ubah status PO ke ORDERED lebih dulu |
| "PO … tidak memiliki material paper roll." | Semua item bukan paper roll | Memo memang hanya untuk paper roll |
| "Masih ada Penerimaan Barang draft yang memakai memo ini." | Menutup memo dengan GR draft | Posting atau hapus GR draft tersebut |
| PO tetap PARTIALLY_RECEIVED walau barang sudah datang | Ada qty reject atau qty kurang | Tutup sisa PO bila supplier tidak mengirim sisanya |
| Stok material tidak bertambah | Penerimaan masih DRAFT | Jalankan **Posting Stok** |

---

## Izin role pengadaan

`PurchaseOrderPolicy` dan `GoodsReceiptPolicy` semula memeriksa izin bergaya
Shield (`view_any_purchase::order`, `view_any_goods::receipt`) yang tidak pernah
di-seed, sehingga hanya `super_admin` (lewat `Gate::before`) yang bisa membuka
menu Purchase Order dan Penerimaan Barang. Policy sekarang memakai nama izin
yang sama dengan `DatabaseSeeder` (`view_any_purchase_order`,
`view_any_goods_receipt`, dst.).

Akses saat ini:

| Role | Purchase Order | Penerimaan Barang |
| --- | --- | --- |
| `purchasing` | lihat, buat, ubah, hapus | lihat, buat |
| `gudang` | lihat | lihat |
| `manager` | lihat, buat, ubah | lihat, buat, ubah |
| `super_admin` | penuh | penuh |
| `produksi` | tidak ada akses | tidak ada akses |

Role yang sama sekali tidak punya izin tetap tidak melihat menunya. Bila role
`gudang` nanti perlu membuat/mengoreksi penerimaan, tambahkan
`create_goods_receipt` dan `update_goods_receipt` pada daftar role di
`DatabaseSeeder` lalu sinkronkan role-nya.

## Yang belum ada di sistem

- Permintaan pembelian (purchase requisition) dan alur approval PO.
- Perbandingan harga antar supplier / riwayat harga per supplier.
- Pencocokan 3-way (PO–GR–invoice supplier) dan rekonsiliasi harga saat
  invoice supplier berbeda dari PO. Pembayaran utang sendiri sudah ada:
  lihat bagian **Piutang & Hutang (AR/AP)** di `docs/PLAN_MODUL_AR_AP.md`.
- Retur pembelian ke supplier (qty reject hanya tercatat di dokumen).

## Referensi kode

| Bagian | File |
| --- | --- |
| Form & aksi PO, tutup sisa PO | `app/Filament/Resources/PurchaseOrderResource.php` |
| Form & aksi penerimaan, posting stok | `app/Filament/Resources/GoodsReceiptResource.php` |
| Form & aksi memo pengiriman | `app/Filament/Resources/SupplierDeliveryMemoResource.php` |
| Aturan memo pengiriman | `app/Services/SupplierDeliveryMemoService.php` |
| Posting penerimaan, harga rata-rata, status PO | `app/Services/InventoryService.php` |
| Model PO / item PO | `app/Models/PurchaseOrder.php`, `app/Models/PurchaseOrderItem.php` |
| Model penerimaan / memo | `app/Models/GoodsReceipt.php`, `app/Models/SupplierDeliveryMemo.php` |
| Saldo stok material | `app/Models/Material.php` (`stockQty()`, `stockWeightKg()`) |
| Izin PO & penerimaan | `app/Policies/PurchaseOrderPolicy.php`, `app/Policies/GoodsReceiptPolicy.php` |
| Seeder izin & role | `database/seeders/DatabaseSeeder.php` |
| Penomoran dokumen | `app/Services/DocumentNumberService.php` |
| Cetak PDF PO/memo | `app/Http/Controllers/PdfController.php` |
| Template PDF PO | `resources/views/pdf/purchase-order.blade.php` |

## Pengujian alur

| Tes | Cakupan |
| --- | --- |
| `tests/Feature/SupplierDeliveryMemoTest.php` | Memo paper roll, batas qty, penerimaan penuh/sebagian, reject, lebih kirim, penerimaan tanpa memo, PDF memo, izin role |

Belum ada tes khusus untuk pembuatan PO dan posting penerimaan tanpa memo
(`GoodsReceiptResource`, `InventoryService::postGoodsReceipt`) di luar skenario
memo di atas.
