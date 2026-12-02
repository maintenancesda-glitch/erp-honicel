# Plan Error Handling — Honicel ERP

## Latar Belakang

Saat ini error handling tersebar tidak konsisten:
- Beberapa aksi Filament sudah membungkus pemanggilan service dalam `try/catch` (ProductionLog posting, Quotation convert, WorkOrder approve, SalesOrder SPK, CustomerPO SO).
- Banyak aksi **belum** dibungkus (GoodsReceipt posting, DeliveryOrder posting, Invoice, PurchaseOrder, Material opname, dll.).
- Service layer melempar `RuntimeException` generik; tidak ada exception domain spesifik, sehingga sulit dibedakan antara kesalahan bisnis vs sistem.
- Tidak ada global exception handler kustom; error 500 muncul tanpa pesan ramah.
- Tidak ada logging terstruktur untuk kegagalan transaksi.
- Validasi form tidak konsisten (beberapa field tidak punya `required`, `numeric`, `min`).

## Tujuan

1. **Konsistensi**: setiap aksi yang memanggil service dibungkus `try/catch` dan menampilkan notifikasi ramah pengguna.
2. **Domain Exception**: buat exception spesifik (stok kurang, validasi satuan, duplikasi, status tidak valid) agar pesan lebih jelas.
3. **Transaksi aman**: semua operasi multi-tabel dijamin rollback bila gagal.
4. **Validasi form**: setiap input kritis punya rule yang jelas.
5. **Global handler**: tangkap exception tak terduga, log, dan tampilkan pesan generik.
6. **Logging**: catat kegagalan operasi kritis (posting, konversi, stok) untuk audit.

## Ruang Lingkup (Modul)

| Modul | Aksi Kritis | File Resource | Service |
|---|---|---|---|
| PO Customer | Buat SO, Sync Status | `CustomerPurchaseOrderResource` | `SalesOrderService`, `CustomerPurchaseOrderStatusService` |
| Sales Order | Buat SPK | `SalesOrderResource` | `WorkOrderService` |
| Work Order | Approve, PDF | `WorkOrderResource` | `WorkOrderService` |
| Laporan Produksi | Posting (potong stok + FG) | `ProductionLogResource` | `WorkOrderService` |
| Quotation | Convert ke SO, Recalculate | `QuotationResource` | `QuotationService`, `SalesOrderService` |
| Goods Receipt | Posting (stok masuk + roll + HPP) | `GoodsReceiptResource` | `InventoryService` |
| Delivery Order | Posting (potong stok + SO sync) | `DeliveryOrderResource` | `InventoryService` |
| Purchase Order | (CRUD + PDF) | `PurchaseOrderResource` | — |
| Invoice | (CRUD modal) | `InvoiceResource` | — |
| Material | Opname / adjust stok | `MaterialResource` | `InventoryService` |
| Produk | (CRUD) | `ProductResource` | — |
| Customer/Supplier | (CRUD) | `CustomerResource`, `SupplierResource` | — |

## Tahapan Implementasi

### Fase 1 — Exception Domain (Service Layer)
Buat `app/Exceptions/` dengan exception spesifik:
- `InsufficientStockException` — stok tidak cukup (DeliveryOrder, ProductionLog)
- `InvalidStatusException` — status tidak valid untuk aksi (approve WO, post GR/DO)
- `DuplicateConversionException` — Quotation/PO sudah dikonversi
- `ValidationException` (domain) — validasi bisnis (satuan, qty, mass balance)

Setiap service melempar exception spesifik, bukan `RuntimeException` generik. Pesan Bahasa Indonesia.

### Fase 2 — Konsistensi Try/Catch di Filament Actions
Setiap `->action()` yang memanggil service dibungkus:
```php
try {
    $result = app(Service::class)->method($record);
    Notification::make()->title('...')->success()->send();
} catch (\Throwable $e) {
    Notification::make()->title('Gagal ...')->body($e->getMessage())->danger()->send();
    \Log::error('...', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
}
```
Target aksi yang belum dibungkus:
- `GoodsReceiptResource` → post GR
- `DeliveryOrderResource` → post DO
- `InvoiceResource` → (jika ada aksi posting)
- `PurchaseOrderResource` → (jika ada aksi)
- `MaterialResource` → opname / adjust
- `WorkOrderResource` → approve (sudah ada, tambah logging)
- `QuotationResource` → convert, recalc (sudah ada, tambah logging)

### Fase 3 — Validasi Form
- Semua `TextInput` numerik: `->numeric()->min(0)` (atau min sesuai konteks)
- Semua `Select` required: `->required()`
- Semua `DatePicker` required: `->required()`
- Field unik: `->unique(ignoreRecord: true)` + pesan error
- Cross-field validation via `->rule()`
- Mass balance: `diff_reason` wajib bila selisih > 5% (sudah)

### Fase 4 — Global Exception Handler
Buat `app/Exceptions/Handler.php` (atau extend) yang:
- Menangkap `InsufficientStockException`, `InvalidStatusException`, dll. dan menampilkan pesan ramah
- Menangkap `QueryException` (constraint violation) dan menampilkan pesan "Data duplikat / referensi tidak valid"
- Menangkap `ModelNotFoundException` → 404 ramah
- Log semua exception dengan context (user, route, input)
- Di Filament, tampilkan notification alih-alih halaman error 500

### Fase 5 — Logging & Audit
- Setiap operasi kritis (posting, konversi, sync) mencatat log dengan level `info` (sukses) / `error` (gagal)
- Gunakan `Log::channel('stack')` atau channel khusus `erp`
- Simpan context: user_id, record_id, action, timestamp

### Fase 6 — Tes
- Unit test untuk setiap exception domain
- Feature test untuk setiap aksi yang gagal (stok kurang, status invalid, duplikasi)
- Pastikan notifikasi tampil (via Filament test helpers)

## Prioritas

1. **Tinggi**: GoodsReceipt posting, DeliveryOrder posting, ProductionLog posting (sudah ada, tambah logging)
2. **Tinggi**: Quotation convert, SalesOrder SPK, WorkOrder approve (sudah ada try/catch, standardisasi)
3. **Sedang**: Material opname, Invoice CRUD, PurchaseOrder CRUD
4. **Rendah**: Master data CRUD (Customer, Supplier, Product, Unit, Machine) — cukup validasi form

## Catatan

- Jangan ubah logika bisnis; hanya tambah lapisan error handling.
- Pesan error harus Bahasa Indonesia dan ramah pengguna.
- Jangan menelan exception secara diam-diam; selalu log.
- Gunakan `DB::transaction()` di semua operasi multi-tabel (sudah ada di sebagian besar).
- Tes existing harus tetap pass setelah perubahan.

## Deliverable

- `app/Exceptions/*.php` — 4 exception domain
- `app/Exceptions/Handler.php` — global handler kustom
- Update semua `*Resource.php` — try/catch konsisten + logging
- Update `config/logging.php` — channel `erp`
- Tes baru: `tests/Feature/ErrorHandlingTest.php`
- Update README.md — bagian error handling
