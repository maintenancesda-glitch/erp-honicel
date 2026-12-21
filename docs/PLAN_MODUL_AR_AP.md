# PLAN: Implementasi Modul AR (Piutang) & AP (Hutang)

> Status: **SELESAI DIEKSEKUSI** (15 Desember 2026) — 10 test lulus di `tests/Feature/ArApModuleTest.php`, seluruh suite 137 test hijau.
> Terkait: `docs/ALUR_PEMBELIAN.md` (bagian "Yang belum ada"), `PROJECT_CONTEXT.md`

---

## 1. Latar Belakang & Kondisi Saat Ini

Sistem belum memiliki pencatatan piutang (AR) dan hutang (AP):

| Kondisi | Keterangan |
| --- | --- |
| Invoice (piutang) | Sudah ada tabel `invoices` dengan `due_date` dan status `UNPAID/PARTIALLY_PAID/PAID/OVERDUE`, **tetapi** tidak ada tabel pembayaran, `paid_amount` tidak ada, dan status diisi manual lewat edit |
| Hutang (AP) | **Nihil** — tidak ada invoice supplier, tidak ada termin/jatuh tempo di PO, tidak ada pembayaran ke supplier |
| Termin pembayaran | Kolom `customers.payment_term_days` & `suppliers.payment_term_days` (default 30) **sudah ada di master** tapi belum dipakai (default `due_date` invoice hardcode +30 hari) |
| Jurnal / COA | Tidak ada → modul AR/AP murni **sub-ledger** (dokumen tagihan + pelunasan), bukan akuntansi umum |
| Nomor dokumen | `DocumentNumberService` sudah punya prefix QT, SO, WO, PO, GR, DO, INV, MDP |

**Keputusan desain (sudah disepakati):**

1. Sumber hutang = **invoice supplier / bill** (dokumen tagihan dari supplier, direferensikan ke PO) — mendukung selisih harga & 3-way match di fase lanjutan.
2. Pelunasan dicatat lewat **tabel pembayaran terpisah** — satu tagihan bisa dibayar bertahap, ada jejak bukti (tanggal, metode, no ref).
3. Akses modul **mengikuti izin dokumennya** (bukan role laporan khusus).

---

## 2. Arsitektur Ringkas

```
AR:  Sales Order → Surat Jalan → Invoice ──┐
                                            ├── payments (morph payable)
AP:  PO → GR / Memo Pengiriman → SupplierInvoice ──┘

Laporan: ReceivableAgingReport (piutang) · PayableAgingReport (hutang)
```

- Satu tabel `payments` melayani AR & AP lewat `payable_type`/`payable_id` (morph ke `Invoice` dan `SupplierInvoice`).
- `status` dokumen dihitung ulang oleh service (bukan input manual).
- Aging (umur tagihan) dihitung dinamis dari `due_date` vs hari ini.

---

## 3. Database (Migrasi)

### 3.1 Tabel baru `payments`

| Kolom | Tipe | Keterangan |
| --- | --- | --- |
| `id` | bigint PK | |
| `payment_number` | string(40) unique | format `PAY/HNC/{mm}/{YYYY}/{0001}` |
| `payable_type` | string | morph: `App\Models\Invoice` / `App\Models\SupplierInvoice` |
| `payable_id` | bigint | index komposit `(payable_type, payable_id)` |
| `payment_date` | date | tanggal pembayaran |
| `amount` | decimal(15,2) | jumlah bayar (> 0) |
| `method` | enum | `TRANSFER`, `CASH`, `GIRO`, `QRIS` |
| `reference_number` | string nullable | no bukti transfer/giro |
| `notes` | text nullable | |
| `created_by` | FK users nullOnDelete | petugas pencatat |
| `timestamps` | | |

### 3.2 Tabel baru `supplier_invoices` (bill / tagihan supplier)

| Kolom | Tipe | Keterangan |
| --- | --- | --- |
| `id` | bigint PK | |
| `number` | string(40) unique | prefix `SUP` |
| `purchase_order_id` | FK purchase_orders nullable | PO terkait (opsional) |
| `supplier_id` | FK suppliers | wajib |
| `invoice_date` | date | tanggal tagihan supplier |
| `due_date` | date | default `invoice_date + suppliers.payment_term_days` |
| `subtotal` | decimal(15,2) default 0 | |
| `tax_percentage` | decimal(6,2) default 0 | PPN |
| `total` | decimal(15,2) default 0 | subtotal × (1 + ppn/100) |
| `status` | enum | `UNPAID`, `PARTIALLY_PAID`, `PAID`, `OVERDUE` |
| `notes` | text nullable | |
| `created_by` | FK users nullOnDelete | |
| `timestamps` | | |

### 3.3 Perubahan ke tabel existing

- **`invoices`**: tidak perlu kolom baru. `paid_amount` dihitung dari agregasi `payments`; `status` disinkronkan oleh `PaymentService`.
- Tidak ada perubahan lain ke tabel lama (minimalkan dampak).

---

## 4. Service & Logika (`app/Services/`)

### 4.1 `PaymentService` (baru)

Satu-satunya tempat logika pembayaran — semua lewat `DB::transaction()`:

```php
record(Model $payable, array $data): Payment   // validasi, insert, sync status
paidAmount(Model $payable): float              // SUM(payments.amount)
remaining(Model $payable): float               // total - paidAmount
unpaidInvoices(): Collection                   // dasar laporan aging AR
unpaidSupplierInvoices(): Collection           // dasar laporan aging AP
```

Aturan:
- `amount` wajib > 0 dan `<= remaining` — melebihi sisa dibuang `DomainValidationException` (mengikuti pola exception domain yang sudah ada).
- Setelah insert: hitung ulang status induk:
  - `paid == 0` → `UNPAID`
  - `0 < paid < total` → `PARTIALLY_PAID`
  - `paid >= total` → `PAID`
  - status `OVERDUE` tidak dihapus oleh pembayaran (hanya berubah ke `PAID` bila lunas).
- Sinkronisasi juga berjalan saat pembayaran dihapus (bila ada aksi delete, hanya admin).

### 4.2 `DocumentNumberService` (update)

Tambah prefix:
- `SUP` → `supplier_invoices`
- `PAY` → `payments`

### 4.3 Command `documents:mark-overdue` (baru)

- Cari invoice & supplier_invoice: `due_date < today` dan `status IN (UNPAID, PARTIALLY_PAID)` → set `OVERDUE`.
- Dijadwalkan harian di `routes/console.php`:
  `Schedule::command('documents:mark-overdue')->dailyAt('01:15')->timezone('Asia/Jakarta');`
- Aging di laporan **tetap dihitung dinamis** dari `due_date`, jadi laporan akurat walupun command belum jalan.

---

## 5. Filament — Resource & Aksi

### 5.1 `SupplierInvoiceResource` (baru)

- **Lokasi:** `app/Filament/Resources/SupplierInvoiceResource.php` + `Pages/ManageSupplierInvoices.php`
- **Navigation:** group `Pengadaan`, sort 4 (setelah Memo Pengiriman), label **"Invoice Supplier"**
- **Form:**
  - `supplier_id` (live → otomatis isi `due_date` dari `suppliers.payment_term_days`)
  - `purchase_order_id` (opsional, difilter per supplier terpilih)
  - `invoice_date` (default hari ini), `due_date` (auto, bisa diubah)
  - `subtotal`, `tax_percentage` (default 0), `total` (disabled, auto-hitung — pola `InvoiceResource::updateTotal`)
  - `status` (opsional di form; normalnya dihitung service), `notes`
- **Tabel:** nomor, supplier, tgl tagihan, jatuh tempo, total, **Sisa Tagihan**, badge status
- **Aksi:**
  - **Catat Pembayaran** (modal: tanggal, jumlah [default = sisa], metode, no ref, catatan) → `PaymentService::record`
  - Lihat riwayat pembayaran (modal tabel / relation)
  - View/Edit (modal 5xl), guarded delete (hanya `UNPAID` & tanpa pembayaran), PDF (fase lanjutan)
- **Izin:** Shield permission baru resource `supplier_invoice`

### 5.2 `InvoiceResource` (ditingkatkan)

- Kolom tabel baru: **Sisa Tagihan** (`total - paidAmount`), letakkan setelah kolom Total.
- Aksi baru: **Catat Pembayaran** (modal sama seperti SupplierInvoice).
- Aksi **Riwayat Pembayaran** (modal daftar payment dokumen tersebut).
- Form `due_date`: default `now()->addDays((int) $customer->payment_term_days)` — menggantikan hardcode 30 hari.
- Delete guarded: hanya bila `UNPAID` **dan** tidak ada pembayaran.
- Status tidak lagi diedit manual (opsional: sembunyikan dari form, atau biarkan sebagai fallback — keputusan saat implementasi: **biarkan tampil tapi dikelola service**).

### 5.3 `PaymentResource` (baru, read-only — jejak penelusuran)

- **Lokasi:** `app/Filament/Resources/PaymentResource.php` + `Pages/ManagePayments.php`
- **Navigation:** group **Keuangan** (baru), label **"Pembayaran"**
- **Tabel:** no pembayaran, tanggal, dokumen (nomor dari morph), pihak (customer/supplier via relasi), jumlah, metode, no ref, petugas (`created_by`)
- **Filter:** jenis (Piutang/Hutang), periode tanggal, metode, search pihak/dokumen
- **Aksi:** hanya View — **tidak ada create/edit/delete** di halaman ini (pencatatan hanya lewat aksi di dokumen tagihan agar jejak terpusat)
- **Izin:** `view_any_payment` (permission baru)

---

## 6. Laporan (2 halaman, mengikuti pola `DowntimeReport`)

Navigation group baru **"Keuangan"** — didaftarkan di `AdminPanelProvider::navigationGroups()` (setelah `Penjualan`).

### 6.1 `ReceivableAgingReport` — Laporan Piutang

- **Akses:** `Gate` permission `view_any_invoice` (marketing/ppic/manager/super_admin sudah punya)
- **Kartu ringkas:** Total Piutang · Belum Jatuh Tempo · Jatuh Tempo · Lewat Tempo (>30 / >60 / >90 hari)
- **Tabel:** group per customer → baris per invoice: nomor, tgl terbit, jatuh tempo, umur (hari), total, dibayar, **sisa**, status
- **Kolom aging** per customer: `0-30` | `31-60` | `61-90` | `>90` (sisa tagihan didorong ke kolom sesuai umur)
- **Filter:** periode terbit (pakai `app/Services/ReportPeriod.php`), customer
- **Ekspor:** Excel & PDF via trait `ExportsReportTables` (butuh properti `periodLabel` sendiri — tidak memakai `FiltersProductionLogs` yang spesifik produksi)

### 6.2 `PayableAgingReport` — Laporan Hutang

- **Akses:** permission `view_any_supplier_invoice` (purchasing/manager/super_admin)
- Struktur identik, sumber `supplier_invoices`, group per supplier, tampilkan TOP supplier

---

## 7. Seeder & Izin (`RolePermissionSeeder`)

| Resource | marketing | ppic | produksi | gudang | purchasing | manager | super_admin |
| --- | --- | --- | --- | --- | --- | --- | --- |
| `supplier_invoice` (baru) | — | — | — | — | ✔ CRUD | ✔ | ✔ |
| `payment` (baru) | view | view | — | — | view | ✔ | ✔ |
| `invoice` (existing) | ✔ | ✔ | — | — | — | ✔ | ✔ |

Catatan:
- Izin `payment` sengaja **view-only** untuk semua role — pencatatan dilakukan lewat aksi di dokumen yang sudah punya izin sendiri.
- Laporan AR/AP memakai permission dokumen masing-masing (sesuai keputusan desain), bukan trait `HasReportAccess`.

---

## 8. Test (PHPUnit — mengikuti pola `SupplierDeliveryMemoTest`)

| # | Skenario | Modul |
| --- | --- | --- |
| 1 | Bayar penuh → status `PAID`, sisa 0 | AR |
| 2 | Bayar sebagian → `PARTIALLY_PAID`, sisa benar | AR |
| 3 | Bayar melebihi sisa → exception, tidak ada record payment | AR/AP |
| 4 | Beberapa pembayaran bertahap → akumulasi `paidAmount` benar | AR/AP |
| 5 | Bill supplier: `due_date` = `invoice_date + suppliers.payment_term_days` | AP |
| 6 | Aging: invoice umur 61 hari masuk kolom `61-90` | AR |
| 7 | `documents:mark-overdue` → status `OVERDUE` untuk yang lewat tempo | AR/AP |
| 8 | Akses laporan: role tanpa izin ditolak (`canAccess`) | AR/AP |
| 9 | Delete invoice dicegah bila sudah ada pembayaran | AR |

---

## 9. Urutan Eksekusi

| # | Langkah | Output | File utama |
| --- | --- | --- | --- |
| 1 | Migrasi `payments` + `supplier_invoices`, prefix nomor | DB siap | `database/migrations/*`, `DocumentNumberService.php` |
| 2 | `PaymentService` + sync status + command overdue | logika inti | `app/Services/PaymentService.php`, `app/Console/Commands/` |
| 3 | `SupplierInvoiceResource` + upgrade `InvoiceResource` | CRUD tagihan & bayar | `app/Filament/Resources/` |
| 4 | `PaymentResource` (jejak pembayaran) | penelusuran | `app/Filament/Resources/PaymentResource.php` |
| 5 | 2 laporan aging + group Keuangan | dashboard AR/AP | `app/Filament/Pages/`, `AdminPanelProvider.php` |
| 6 | Seeder izin + 9 test | aman & teruji | `RolePermissionSeeder.php`, `tests/Feature/` |
| 7 | Update dokumentasi | dokumentasi | `docs/ALUR_PEMBELIAN.md`, `PROJECT_CONTEXT.md` |

**Prinsip:** semua mutasi lewat service + `DB::transaction()`; label UI Bahasa Indonesia; penamaan kode Bahasa Inggris (mengikuti `PROJECT_CONTEXT.md` bagian 6).

---

## 10. Di Luar Scope (fase lanjutan)

- 3-way match PO – GR – invoice supplier (selisih harga otomatis)
- Jurnal umum / COA / laporan laba-rugi
- Rekonsiliasi mutasi bank
- PDF dokumen bill supplier
- DP / uang muka di Sales Order (belum ada kolomnya sampai sekarang)
