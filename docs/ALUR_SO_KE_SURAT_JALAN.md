# Alur Sales Order (SO) sampai Surat Jalan (SJ)

Dokumen ini menjelaskan alur operasional dari Sales Order sampai Surat Jalan
(Delivery Order/SJ) di Honicel ERP, termasuk siapa yang mengerjakan, status yang
berubah, validasi yang dijalankan, dan file kode yang menanganinya.

## Ringkasan alur

```
PO Customer (Marketing) ──┐
                          ├──> Sales Order (SO) ──> SPK/Work Order ──> Laporan Produksi
Quotation (Penjualan)  ───┘                                │                    │
                                                           │              stok FG bertambah
                                                           ▼                    │
                                                     Surat Jalan (SJ) <──────────┘
                                                           │
                                              "Kirim & Potong Stok"
                                                           │
                                        stok FG berkurang + qty terkirim
                                                           │
                                                           ▼
                                                        Invoice
```

Secara ringkas:

1. **PO Customer** diterima Marketing (opsional bila order datang lewat Quotation).
2. PO Customer dikonversi menjadi **Sales Order**.
3. PPIC menerbitkan **SPK** dari baris SO.
4. Produksi mengisi **Laporan Produksi**; saat diposting, stok bahan berkurang dan
   **stok FG bertambah**.
5. Gudang membuat **Surat Jalan** dari SO/PO Customer, lalu mempostingnya
   ("Kirim & Potong Stok"): stok FG berkurang dan qty terkirim terakumulasi.
6. Marketing membuat **Invoice** dari Surat Jalan.

## Prasyarat data master

Sebelum alur berjalan, pastikan data berikut sudah benar:

| Data | Dipakai untuk |
| --- | --- |
| Customer + alamat kirim | Tujuan Surat Jalan dan Invoice |
| Produk + satuan | Stok FG, konversi satuan item PO, default berat SJ |
| Lini produksi & mesin | SPK dan laporan produksi |
| Material + roll kertas | Kebutuhan material SPK dan pemakaian bahan |
| Faktor cell (`core_cell_factors`) | Kalkulasi honeycomb (berat, layer, palet) |

Satuan item PO **wajib sama** dengan satuan produk yang cocok dengan spesifikasinya
(PCS/M2). Satuan SET/LAYER/PALLET tidak bisa dikonversi otomatis dan akan ditolak
saat posting Surat Jalan.

---

## Langkah 1 — Sales Order dibuat

SO bisa lahir dari dua sumber:

### A. Dari PO Customer (Menu **Penjualan → PO Customer**)

- Aksi tabel **"Buat Sales Order"** pada PO Customer.
- Hanya tersedia bila PO belum punya SO (`sales_order` visible jika
  `salesOrders()->exists()` bernilai false).
- Service: `SalesOrderService::createFromCustomerPurchaseOrder()`.

Yang terjadi:

| Objek | Perubahan |
| --- | --- |
| SO | Dibuat dengan nomor `SO/HNC/MM/YYYY/0001`, status **CONFIRMED**, `customer_purchase_order_id` terisi, total mengikuti PO, target kirim = `requested_delivery_date` PO (fallback +14 hari) |
| Item SO | Disalin dari item PO: deskripsi, spesifikasi, qty, satuan, harga, subtotal; `delivered_quantity = 0`; kategori dipetakan dari `item_type` (HONEYCOMB→CORE, CNC→DIE_CUT, PAPAN_KECIL, SIKU→EDGE_PROTECTOR, lainnya BOARD) |
| PO Customer | Status operasional berubah menjadi **ON_PROGRESS** |

> Catatan: jalur ini **tidak** menghitung berat item. `unit_weight_kg` dan
> `total_weight_kg` item SO tetap 0, sehingga default berat item Surat Jalan juga 0
> dan harus diisi manual (lihat bagian "Perhitungan berat").

### B. Dari Quotation (Menu **Penjualan → Quotation**)

- Aksi konversi Quotation → SO.
- Service: `SalesOrderService::createFromQuotation()`.
- SO berstatus **CONFIRMED**, target kirim +14 hari, dan item membawa snapshot
  teknis lengkap (dimensi, material, waste, `calc_snapshot`).
- Berat dihitung dari snapshot kalkulator:
  - `total_weight_kg` = berat seluruh qty item (`est_total_weight_kg` quotation).
  - `unit_weight_kg` = `total_weight_kg / quantity`.
- Quotation berubah status menjadi **CONVERTED**; konversi ganda ditolak.

### Status Sales Order

| Status | Arti | Dipicu oleh |
| --- | --- | --- |
| `DRAFT` | Draft manual | Input manual |
| `CONFIRMED` | SO sah, siap produksi | Konversi Quotation/PO Customer |
| `IN_PRODUCTION` | Ada hasil produksi | Posting laporan produksi (`WorkOrderService::syncSalesOrder`) |
| `SHIPPED` | Sebagian/semua sudah dikirim | Posting Surat Jalan (`InventoryService::syncSalesOrderStatus`) |
| `COMPLETED` | Seluruh qty item sudah terkirim | Posting Surat Jalan terakhir |
| `CANCELLED` | Dibatalkan | Manual |

---

## Langkah 2 — SPK (Work Order) diterbitkan

Menu **Perencanaan & Produksi → SPK/Work Order** (tombol **Terbitkan SPK**). Ini
satu-satunya jalur penerbitan SPK.

- Service: `WorkOrderService::createFromSalesOrderItem()`.
- Satu SPK dibuat **per baris item SO**. Target qty default =
  `remainingToProduceQty()` = `quantity − produced_quantity`, sehingga SPK susulan
  otomatis memakai sisa produksi, bukan qty order penuh.
- SPK baru **langsung di-approve** oleh service (`approve()`):
  - kalkulasi ulang kebutuhan material dari spesifikasi item SO dan target qty;
  - baris kebutuhan material (`work_order_materials`) ditulis ulang (core, top,
    bottom, glue sesuai porsi);
  - `est_material_kg`, `est_lead_time_hours`, `est_man_hours`, dan `calc_snapshot`
    disimpan; status menjadi **APPROVED**.

Jika stok FG kurang, PPIC juga bisa memakai widget **antrean kekurangan stok PO**
(`ProductionShortageQueue`): satu klik akan membuat SO (bila belum ada) lalu
menerbitkan SPK sebesar `shortage_qty`.

Nomor SPK: `WO/HNC/MM/YYYY/0001`.

---

## Langkah 3 — Produksi & posting laporan produksi

Menu **Perencanaan & Produksi → Laporan Produksi**.

- Operator mengisi hasil produksi (`good_qty`, `good_weight_kg`), pemakaian bahan
  aktual (core/skin/lem), waste (setup/trim/BS), downtime, dan mesin.
- Aksi **"Posting"** memanggil `WorkOrderService::postProductionLog()`.

Validasi sebelum posting:

1. Pemakaian bahan aktual harus > 0 (kecuali mesin Press BS yang dikecualikan).
2. Neraca massa (input bahan vs output FG + setup + trim + BS) harus dalam
   toleransi ±5%; jika lebih, kolom **Alasan Selisih** (`diff_reason`) wajib diisi.

Efek posting (satu transaksi database):

| Efek | Keterangan |
| --- | --- |
| Stok bahan | Berkurang via roll FIFO + `stock_movements` tipe `PRODUCTION_USE` (referensi `WO`) |
| Stok FG | Bertambah via `stock_movements` tipe `PRODUCTION_OUT` sebesar `good_qty` (referensi `WO`) |
| `work_order_materials.actual_qty` | Bertambah sesuai pemakaian |
| SPK | `produced_qty` diakumulasi; status **PARTIAL** bila belum mencapai target, **COMPLETED** bila tercapai |
| Item SO | `produced_quantity` disinkronkan dari seluruh SPK non-cancelled |
| Sales Order | Berubah ke **IN_PRODUCTION** saat ada hasil produksi |

Setiap pergerakan stok produk memicu `StockMovementObserver`, yang menghitung ulang
seluruh PO Customer aktif — sehingga badge **FG/PRODUKSI** dan angka kekurangan
(`shortage_qty`) ikut berubah tanpa aksi manual.

---

## Langkah 4 — Surat Jalan dibuat

Menu **Gudang & Logistik → Surat Jalan (DO)**.

### Header

| Field | Catatan |
| --- | --- |
| No. Surat Jalan | Default otomatis `DO/HNC/MM/YYYY/0001`, wajib unik |
| PO Customer | Opsional; hanya PO berstatus `fulfillment_status = OPEN` yang muncul |
| Sales Order | Opsional; bila PO dipilih, pilihan SO dibatasi SO milik PO tersebut |
| Customer | Terisi otomatis dari PO/SO, tetap bisa dipilih |
| Tanggal Kirim | Default hari ini |
| No. Kendaraan / Nama Driver | Untuk dicetak di SJ |
| Total Berat Muatan | **Dihitung otomatis** dari jumlah berat item, bukan input bebas |
| Catatan | Tercetak pada dokumen bila diisi |

### Item

Pilihan **Item Sales Order** hanya menampilkan item yang belum terkirim penuh
(`delivered_quantity < quantity`), dan dibatasi ke PO terpilih bila ada.

Saat item dipilih, form otomatis mengisi:

- `description` dan `product_id` dari item SO;
- **Qty Kirim** = `min(sisa qty PO, stok FG tersedia)` — stok dikonversi ke satuan
  item PO (PCS ↔ M2 memakai luas per lembar);
- **Berat (kg)** = `unit_weight_kg item SO × qty kirim`.

Validasi saat simpan (level form): qty maksimum = `min(sisa order, stok FG)`.

### Total muatan

`DeliveryOrder::syncTotalWeight()` dipanggil setiap kali item SJ disimpan atau
dihapus. Total muatan = jumlah `weight_kg` seluruh item, dibulatkan 4 desimal.
Karena itu mengubah berat item akan langsung memperbarui total, dan total tidak
bisa "nyangkut" di nilai lama.

### Status Surat Jalan

| Status | Arti |
| --- | --- |
| `DRAFT` | Baru dibuat, stok belum dipotong, masih bisa diedit/dihapus |
| `SHIPPED` | Sudah diposting; stok produk sudah dipotong |
| `DELIVERED` | Diterima customer (pencatatan lanjutan) |
| `CANCELLED` | Dibatalkan |

SJ berstatus `DRAFT` bisa diedit dan dihapus. SJ yang sudah diposting tidak bisa
dihapus, dan SJ yang sudah punya Invoice harus menghapus invoice-nya lebih dulu.

---

## Langkah 5 — Posting Surat Jalan ("Kirim & Potong Stok")

Aksi tabel **"Kirim & Potong Stok"** (hanya untuk status `DRAFT`) memanggil
`InventoryService::postDeliveryOrder()` di dalam satu transaksi.

Urutan validasi per item:

1. **Qty > 0** — "Qty kirim pada Surat Jalan harus lebih dari 0."
2. **Konversi satuan** dari satuan item PO ke satuan produk. Bila tidak bisa
   dikonversi (mis. SET/LAYER/PALLET), posting ditolak dengan pesan perbaiki
   satuan PO/produk.
3. **Sisa order** — qty kirim tidak boleh melebihi `remainingQty()` item PO.
4. **Stok FG** — qty (dalam satuan produk) tidak boleh melebihi saldo stok produk
   dari ledger `stock_movements`.

Efek posting:

| Efek | Keterangan |
| --- | --- |
| Stok produk | `stock_movements` tipe `OUT` sebesar qty (satuan produk), membawa berat item, referensi `DO` |
| Item SO | `delivered_quantity` bertambah sebesar qty kirim (satuan item PO) |
| Surat Jalan | Status menjadi **SHIPPED** |
| Sales Order | **COMPLETED** bila seluruh item SO sudah terkirim, selain itu **SHIPPED** |
| PO Customer | Item dihitung ulang: `delivered_quantity`, `fulfillment_status` (OPEN/CLOSED), `stock_status` (FG/PRODUKSI), `shortage_qty` |

**Status 1 — alokasi stok** (`stock_status`):

- `FG` → stok FG cukup untuk sisa order.
- `PRODUKSI` → stok kurang; kekurangan masuk antrean PPIC.

**Status 2 — eksekusi kirim** (`fulfillment_status`):

- `OPEN` → qty terkirim < qty order.
- `CLOSED` → qty terkirim ≥ qty order.

Rumus status ini terpusat di `CustomerPurchaseOrderStatusService` dan dipakai juga
oleh aksi **"Sync Status"** di tabel PO Customer bila perlu hitung ulang manual.

---

## Langkah 6 — Cetak Surat Jalan & Invoice

### Surat Jalan

Aksi **"Cetak SJ"** membuka `GET /delivery-orders/{deliveryOrder}/pdf`
(`PdfController::deliveryOrder`, butuh login). Isi dokumen:

- Kop PT Honicel Indonesia + logo;
- Kepada: nama customer dan alamat kirim;
- No. SO, kendaraan, driver, total muatan;
- Tabel item: deskripsi, qty, berat;
- Baris TOTAL MUATAN;
- 3 catatan pengiriman;
- Tiga kolom tanda tangan (Customer/Pengemudi, Admin, Hormat Kami PT Honicel
  Indonesia) dengan ruang tanda tangan;
- Keterangan warna copy (Putih/Merah/Kuning/Biru & Hijau).

SJ hanya bisa dicetak setelah ada (minimal `DRAFT`); data yang dicetak mengikuti
isi SJ saat itu.

### Invoice

Menu **Penjualan → Invoice**, pilih **Surat Jalan** terkait, isi subtotal dan PPN.
Total = `subtotal × (1 + PPN%)`. Invoice **tidak dibuat otomatis** oleh posting SJ.

---

## Perhitungan berat: dari SO ke SJ

| Asal SO | `unit_weight_kg` item SO | `total_weight_kg` item SO | Default berat item SJ |
| --- | --- | --- | --- |
| Quotation | `est_total_weight_kg / quantity` | `est_total_weight_kg` | `unit_weight_kg × qty` (otomatis) |
| PO Customer | 0 (belum dihitung) | 0 | 0 → **isi manual** |

Aturan penting:

- `est_total_weight_kg` pada Quotation adalah berat **seluruh qty**, bukan per pcs.
  Karena itu `unit_weight_kg` harus dibagi `quantity` lebih dulu.
- Total muatan SJ **selalu** diturunkan dari berat item yang tersimpan
  (`syncTotalWeight()`), jadi konsisten dengan baris item dan PDF.
- Berat item SJ dicatat ke ledger stok produk sebagai informasi berat pergerakan,
  tetapi saldo stok tetap dihitung dari **qty**.

---

## Ringkasan status antar dokumen

| Dokumen | Status awal | Status akhir | Pemicu |
| --- | --- | --- | --- |
| PO Customer | sesuai input (PENDING/READY/…) | `ON_PROGRESS` | SO dibuat |
| PO Customer (kirim) | `OPEN` / `FG` | `CLOSED` / (status stok historis) | Posting SJ menutup seluruh qty |
| Sales Order | `CONFIRMED` | `IN_PRODUCTION` | Laporan produksi diposting |
| Sales Order | `IN_PRODUCTION` | `SHIPPED` / `COMPLETED` | Posting SJ |
| SPK | `APPROVED` | `PARTIAL` / `COMPLETED` | Hasil produksi terposting |
| Surat Jalan | `DRAFT` | `SHIPPED` | "Kirim & Potong Stok" |
| Invoice | `UNPAID` | `PAID` / `PARTIAL` | Pembayaran (manual) |

---

## Error umum dan penyebabnya

| Pesan / gejala | Penyebab | Solusi |
| --- | --- | --- |
| "Qty kirim … melebihi sisa order PO …" | Qty SJ lebih besar dari sisa PO | Kecilkan qty atau periksa SJ lain yang sudah diposting |
| "Stok FG tidak cukup untuk PO …" | Stok produk di ledger kurang dari qty kirim | Selesaikan produksi / posting laporan produksi, atau koreksi qty |
| "Satuan item PO … tidak dapat dikonversi …" | Satuan PO SET/LAYER/PALLET atau beda dengan produk | Samakan satuan item PO dengan satuan produk |
| "Surat jalan ini sudah diposting." | Posting ganda | Buat SJ baru untuk pengiriman berikutnya |
| Total muatan 0 kg | Berat item SJ 0 (SO dari PO Customer belum punya berat) | Isi berat per item; total ikut menyesuaikan |
| "Pemakaian bahan aktual belum diisi…" | Posting laporan produksi tanpa pemakaian | Isi core/skin/lem aktual |
| "selisih massa … melebihi toleransi ±5%" | Mass balance tidak seimbang | Isi Alasan Selisih atau koreksi input |

---

## Referensi kode

| Bagian | File |
| --- | --- |
| Konversi PO Customer/Quotation → SO | `app/Services/SalesOrderService.php` |
| Penerbitan & approve SPK | `app/Services/WorkOrderService.php` |
| Posting produksi, stok FG, status SO | `app/Services/WorkOrderService.php` |
| Posting SJ, potong stok, sinkron status | `app/Services/InventoryService.php` |
| Rumus Status 1 & 2 PO Customer | `app/Services/CustomerPurchaseOrderStatusService.php` |
| Form & aksi SJ | `app/Filament/Resources/DeliveryOrderResource.php` |
| Form & aksi SPK | `app/Filament/Resources/WorkOrderResource.php` |
| Aksi "Buat Sales Order" & "Sync Status" | `app/Filament/Resources/CustomerPurchaseOrderResource.php` |
| Total muatan SJ | `app/Models/DeliveryOrder.php`, `app/Models/DeliveryOrderItem.php` |
| Sisa qty produksi/kirim | `app/Models/SalesOrderItem.php` |
| Penomoran dokumen | `app/Services/DocumentNumberService.php` |
| Cetak PDF | `app/Http/Controllers/PdfController.php` |
| Template Surat Jalan | `resources/views/pdf/delivery-order.blade.php` |

## Pengujian alur

| Tes | Cakupan |
| --- | --- |
| `tests/Feature/ManufacturingFlowTest.php` | Quotation → SO → SPK → produksi → SJ → PDF |
| `tests/Feature/CustomerPurchaseOrderFlowTest.php` | PO Customer → SO |
| `tests/Feature/CustomerPurchaseOrderStatusSyncTest.php` | Status 1/2, kirim parsial/penuh, tolak qty > stok, konversi satuan |
| `tests/Feature/ProductionMassBalanceTest.php` | Validasi posting laporan produksi |
