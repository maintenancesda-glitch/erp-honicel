# Rencana: Status Bertahap Pengiriman & Sisa Produksi PO Customer

> Dokumen rencana (plan) yang disusun dari analisis gap `docs/legacy-prototype.html`
> (Modul Manager + Modul Marketing) terhadap aplikasi Laravel + Filament.
>
> Menjawab keluhan manager soal **status bertahap pengiriman** dan **sisa produksi
> dari PO customer** yang sudah masuk.
>
> Ditulis dalam Bahasa Indonesia, 18 Desember 2026.

**Status: SELESAI — 19 Desember 2026.** Seluruh Fase 1–5 dieksekusi penuh:

- Fase 1–3: progres produksi/kirim di tabel PO + widget dashboard, status otomatis per tahap.
- Fase 5: `CustomerPurchaseOrderProgressTest` (5 test) + 5 test ekspor baru.
- Fase 4: ekspor Excel/PDF di 5 halaman (Simulasi Kapasitas, Lacak Batch, Kalkulator HPP,
  Kalkulator Produksi, Stok Barang Jadi).
- Full suite **158 test lulus (822 assertions)**; `php artisan optimize` sudah dijalankan.

Catatan pelaksanaan Fase 4:

- Halaman tanpa filter periode memakai trait baru `HasNoPeriodFilter` (periode = waktu ekspor)
  sehingga `ExportsReportTables` tetap bisa dipakai tanpa mengubah halaman laporan lama.
- **Deviasi dari rencana**: `HppCalculator` dan `FinishedGoodsStock` **tidak** dibatasi
  `HasReportAccess`. Kalkulator HPP dipakai marketing (proses penawaran) dan Stok Barang Jadi
  dipakai gudang; membatasi ke admin/supervisor/manager akan menghilangkan menu bagi role
  tersebut. Ekspor kedua halaman mengikuti akses halaman masing-masing.
- `phpunit.xml` diberi `memory_limit=512M` karena satu proses test menjalankan belasan
  ekspor Excel/PDF berurutan (PhpSpreadsheet + DomPDF); ekspor per proses normal tetap aman.

---

## 0. Konteks & Temuan

### Data yang sudah ada (tanpa migration baru)

Semua angka yang dibutuhkan **sudah tersimpan di database**, tinggal disusun jadi tampilan:

| Sumber data | Isi | Kondisi |
|---|---|---|
| `sales_order_items.produced_quantity` | Hasil produksi per item | Sudah diisi otomatis tiap SPK diposting (`WorkOrderService::syncSalesOrder()`) |
| `customer_purchase_order_items.delivered_quantity` | Qty terkirim per item PO | Sudah disinkronkan dari Surat Jalan SHIPPED/DELIVERED |
| `CustomerPurchaseOrder::deliveryProgress()` | Progres kirim % | Method sudah ditulis, **belum dipakai di mana pun** (dead code) |
| `CustomerPurchaseOrderItem` → `SalesOrderItem` | Jembatan item PO → item SO | Relasi **belum ada** (`customer_purchase_order_item_id` sudah terisi) |

### Gap utama vs prototipe

1. **Tidak ada tampilan "tiga tahap"**: Produksi → Kirim → Selesai di PO Customer.
2. Prototipe punya daftar pengiriman bertahap **"Kirim ke-1/2/3"** (qty + SJ + sisa berjalan); aplikasi baru punya "Riwayat Surat Jalan" tanpa sisa per tahap.
3. Tidak ada kolom **sisa produksi** / progres produksi di PO customer.
4. Status PO masih **diisi manual**; prototipe punya `evaluatePoAutoStatus()` (Ready / On Progress / Tidak Ada Material / Sudah Kirim + alasan).
5. Widget ringkasan PO dashboard **sudah ditulis tapi tidak terpasang** (`$isDiscovered = false`), dan `OpenPoSummaryWidget` query-nya tidak konsisten dengan kolomnya.
6. Ekspor Excel/PDF baru ada di 3 laporan utama (OEE, Rekap Produksi, Downtime).

### Keputusan (sudah dikonfirmasi)

- **Cakupan penuh**: status bertahap + ekspor laporan + status otomatis.
- **Penempatan tampilan**: Tabel PO Customer + Widget dashboard (modal detail tidak dipilih; rincian Kirim ke-N taruh di tooltip kolom + widget).
- **Basis sisa produksi**: dari akumulasi SPK diposting (`produced_quantity`), bukan dari stok FG.
- `HOLD` dan `CANCELLED` tetap keputusan manual — tidak pernah ditimpa status otomatis.

---

## Fase 1 — Lapisan data (Model + Service)

### `app/Models/CustomerPurchaseOrderItem.php`

- Relasi baru `salesOrderItems()` — `hasMany(SalesOrderItem::class, 'customer_purchase_order_item_id')`.
- `producedQty(): float` → jumlah `produced_quantity` dari SO item terkait.
- `remainingToProduceQty(): float` → `max(0, quantity − produced)`.

### `app/Models/CustomerPurchaseOrder.php`

- `producedQuantity(): float` → jumlah produksi seluruh item.
- `remainingToProduceQty(): float` → sisa produksi seluruh item.
- `productionProgress(): float` → persen produksi (mirip `deliveryProgress()` yang sudah ada).
- `shipments(): array` → daftar Surat Jalan SHIPPED/DELIVERED urut tanggal, masing-masing berisi:
  - nomor SJ, tanggal, status,
  - qty tahap,
  - **sisa berjalan** (total − akumulasi kirim setelah tahap ini).
  - Menjadi dasar tampilan "Kirim ke-1, ke-2, …".
- `progressSentence(): string` → kalimat status bertahap, contoh:
  `"Sudah kirim 100, kurang 620 — On Progress (produksi 300/720 Pcs)"`.

### `app/Services/CustomerPurchaseOrderStatusService.php`

Tetap **satu tempat** untuk semua rumus status (sesuai konvensi project).

- `evaluateAutoStatus(CustomerPurchaseOrder): array{status: string, reason: string}` — semantik mengikuti `evaluatePoAutoStatus()` prototipe:

  | Kondisi | Status otomatis | Contoh alasan |
  |---|---|---|
  | Terkirim penuh | `SHIPPED` | "Terkirim penuh 720 Pcs" |
  | Produksi selesai, kirim belum penuh | `READY` | "Produksi selesai (720/720) — siap kirim" |
  | Produksi sebagian | `ON_PROGRESS` | "Produksi 300/720 — kurang kirim 620" |
  | Belum produksi, stok/kebutuhan siap (tanpa shortage) | `READY` | "Belum diproduksi — material siap" |
  | Belum produksi, ada kekurangan | `NO_MATERIAL` | "Belum diproduksi — kurang 100 (antrean produksi)" |

- `syncAutoStatus(CustomerPurchaseOrder)` — menulis `status` hasil evaluasi **kecuali** status sekarang `HOLD` atau `CANCELLED`.
- Dipanggil dari titik kejadian:
  - `SalesOrderService::createFromCustomerPurchaseOrder()` (konversi PO → SO),
  - `WorkOrderService::syncSalesOrder()` (SPK diposting),
  - `InventoryService::syncSalesOrderStatus()` (Surat Jalan SHIPPED/DELIVERED),
  - `CustomerPurchaseOrderStatusService::sync()` yang sudah ada.

---

## Fase 2 — Tabel PO Customer

### `app/Filament/Resources/CustomerPurchaseOrderResource.php`

- Kolom baru:
  - **Progres Produksi** — `x/y` + progress bar,
  - **Progres Kirim** — `x/y` + progress bar,
  - **Sisa Produksi** — angka sisa.
- Kolom **Status** menampilkan badge **status otomatis** + tooltip berisi alasan dan `progressSentence()`.
- Tooltip **Progres Kirim** memuat rincian **Kirim ke-1/2/3** (nomor SJ + qty + sisa berjalan).
- Agregat pakai nested `withSum('items.salesOrderItems', 'produced_quantity')` supaya **tidak N+1** (query sudah ada: `withSum('items', ...)` tinggal ditambah).

---

## Fase 3 — Widget dashboard

### `app/Providers/Filament/AdminPanelProvider.php`

Daftarkan widget PO di `->widgets([...])` (baris ~75):

1. **`PocustomerStatusSummary`** (sudah ada) — ringkasan jumlah PO per status otomatis; tinggal pasang.
2. **`OpenPoSummaryWidget`** (sudah ada, **perlu diperbaiki**) — query-nya tidak memilih agregat yang ditampilkan kolomnya (`total_po`, `total_nilai`, `total_qty_po`, `total_qty_terkirim`), pasti kosong/error saat dipasang. Perbaiki jadi ringkasan nilai + qty PO terbuka.
3. **`PoProgressWidget`** (baru) — daftar PO aktif dengan:
   - Progres Produksi | Progres Kirim | Sisa Produksi,
   - rincian riwayat **Kirim ke-N** (SJ + qty + sisa berjalan),
   - supaya manager cukup membuka dashboard.

---

## Fase 4 — Ekspor Excel/PDF (5 halaman)

Pakai trait `App\Filament\Concerns\ExportsReportTables` + pola action seperti `OeeReport`/`ProductionReport` (method `exportExcel(): BinaryFileResponse` / `exportPdf()` + action header):

| Halaman | Catatan |
|---|---|
| `CapacitySimulator` | sudah pakai `HasReportAccess` |
| `Traceability` | sudah pakai `HasReportAccess` |
| `HppCalculator` | akses tetap semua role yang melihat menu (dipakai marketing untuk penawaran) |
| `ProductionCalculator` | sudah pakai `HasReportAccess` |
| `FinishedGoodsStock` | akses tetap semua role yang melihat menu (dipakai gudang) |

Tiap halaman menyusun heading + baris dari data yang sudah dirender (ikut filter aktif), lalu `downloadExcel()` / `downloadPdf()` dengan `exportFilename()`.

---

## Fase 5 — Test

Test feature baru (RefreshDatabase, label Indonesia, mengikuti pola `CustomerPurchaseOrderStatusSyncTest`):

- Perhitungan `producedQty` / `remainingToProduceQty` per item dan agregat per PO.
- Transisi status otomatis: `PENDING → ON_PROGRESS → READY → SHIPPED`.
- `HOLD` dan `CANCELLED` tidak ditimpa sync status otomatis.
- Rincian `shipments()`: urutan Kirim ke-N + sisa berjalan benar.
- Render tabel PO Customer (kolom progres baru) dan widget dashboard.
- Ekspor tiap halaman menghasilkan berkas Excel/PDF.

---

## Urutan Pengerjaan

```
Fase 1 (model + service) → Fase 2 (tabel PO) → Fase 3 (widget)
    → Fase 5 (test inti) → Fase 4 (ekspor)
```

Bagian yang menjawab keluhan manager (Fase 1–3 + test) selesai lebih dulu, ekspor menyusul.

## Konvensi yang Dijaga

- Logika di **Service** + `DB::transaction()`.
- Label UI **Bahasa Indonesia**.
- **Tanpa perubahan schema/migration** — semua turunan data yang ada.
- Tidak menjalankan `pint` massal ke file lama (hanya format file yang disentuh).
- Setelah update kode: `php artisan optimize` (test suite otomatis menonaktifkan/memulihkan config cache).
