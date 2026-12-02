# Honicel ERP — Manufaktur Honeycomb Paper

Aplikasi ERP kustom berbasis **Laravel 12 + FilamentPHP v3** untuk pabrik honeycomb paper
(Honeycomb Core, Honeycomb Board/Panel, Paper Pallet, Edge Protector/Siku, dan Die-Cut Packaging).

Implementasi mengikuti `PROJECT_CONTEXT.md` dan rumus pada prototipe `docs/legacy-prototype.html`.

## Stack

- PHP 8.2+ (diuji pada PHP 8.4), Laravel 12, FilamentPHP v3 (TALL stack)
- MySQL 8.0+ (`utf8mb4_unicode_ci`) — migration ditulis MySQL-compatible
- `spatie/laravel-permission` + `bezhansalleh/filament-shield` (role & permission)
- `spatie/laravel-activitylog` (audit stok, harga, SPK, produksi)
- `barryvdh/laravel-dompdf` (Quotation, SPK, Surat Jalan, Invoice, PO)
- `maatwebsite/excel` (siap dipakai untuk export/import laporan)

## Instalasi

```bash
composer install
cp .env.example .env          # arahkan DB_* ke MySQL 8
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Buka `http://127.0.0.1:8000/admin`.

Akun hasil seeder (2 akun per role, password default: `password`):

| Email | Password | Role | Keterangan |
| --- | --- | --- | --- |
| `admin@honicel.co.id` | `password` | super_admin | Administrator utama (bisa tambah akun & atur role) |
| `supervisor@honicel.co.id` | `password` | super_admin | Super Admin cadangan (bisa tambah akun & atur role) |
| `marketing1@honicel.co.id` | `password` | marketing | Marketing Staff 1 |
| `marketing2@honicel.co.id` | `password` | marketing | Marketing Staff 2 |
| `ppic1@honicel.co.id` | `password` | ppic | PPIC Staff 1 |
| `ppic2@honicel.co.id` | `password` | ppic | PPIC Staff 2 |
| `produksi1@honicel.co.id` | `password` | produksi | Operator Produksi 1 |
| `produksi2@honicel.co.id` | `password` | produksi | Operator Produksi 2 |
| `gudang1@honicel.co.id` | `password` | gudang | Kepala Gudang 1 |
| `gudang2@honicel.co.id` | `password` | gudang | Kepala Gudang 2 |
| `purchasing1@honicel.co.id` | `password` | purchasing | Purchasing 1 |
| `purchasing2@honicel.co.id` | `password` | purchasing | Purchasing 2 |
| `manager1@honicel.co.id` | `password` | manager | Manager 1 (tidak bisa tambah akun & atur role) |
| `manager2@honicel.co.id` | `password` | manager | Manager 2 (tidak bisa tambah akun & atur role) |

> Catatan: Super Admin (`admin@honicel.co.id` / `supervisor@honicel.co.id`) memiliki akses penuh
> termasuk menambah akun dan mengatur role. Role `manager` hanya bisa melihat dan mengoperasikan
> modul namun tidak bisa mengelola akun maupun role.

> Catatan lingkungan pengembangan ini: ekstensi `pdo_mysql` tidak aktif dan server MySQL tidak
> berjalan, sehingga verifikasi lokal dilakukan dengan SQLite (`.env` lokal memakai
> `DB_CONNECTION=sqlite`). Skema tetap ditargetkan untuk MySQL; cukup salin `.env.example`
> dan jalankan `php artisan migrate:fresh --seed` pada server MySQL.

## Modul

| Grup | Modul |
| --- | --- |
| Master Data | Satuan, Material & tracking Roll Kertas (+opname), Faktor Cell Core, Lini Produksi, Mesin, Produk, Customer, Supplier |
| Penjualan | PO Customer / Marketing (status FG/PRODUKSI + OPEN/CLOSED otomatis, badge + modal detail + riwayat Surat Jalan, PDF, konversi ke Sales Order), Kalkulator Simulasi HPP, Quotation (form reaktif + PDF), Sales Order (konversi dari Quotation/PO Customer, terbit SPK), Invoice |
| Perencanaan & Produksi | SPK/Work Order (approve + kebutuhan material + antrean kekurangan stok PO + PDF), Laporan Produksi (posting otomatis potong stok & tambah FG) |
| Gudang & Logistik | Kartu Stok (ledger), Surat Jalan (pilih PO, validasi sisa order & stok FG, potong stok produk), Penerimaan Barang |
| Pengadaan | Purchase Order (PDF), Penerimaan Barang (stok masuk + roll baru + harga rata-rata) |
| Pengaturan | Role & Permission (Filament Shield) |

## Logika kalkulasi (service, bukan di Resource)

Seluruh perhitungan berada di `app/Services/`:

- **`HoneycombCalculatorService`** — menerjemahkan fisika prototipe:
  - ekspansi hexagonal: `W_out = W_in × (b + f·cos(α+Δα)) / (b+f) × kFactor`
  - `t_eff`, jumlah strip, `L_cut_exp`, luas per layer, deteksi layer & palet ECK (max 800 mm)
  - kebutuhan kertas core/medium, skin (top/bottom), lem ECK + lem laminasi + lem assembling
  - waste per stasiun + compound waste laminating + offcut nested cutting
  - lead time per stasiun, SDM, man-hours, kebutuhan roll, packing palet 1200×1000 (max 1000 mm)
  - siku/angleboard memakai tabel lebar chip & linear lapangan, jumlah ply, kecepatan mesin
- **`ProductionCostService`** — HPP full cost: OPEX (bahan, lem, SDM × jam, listrik/maintenance,
  packing, overhead) + CAPEX (depresiasi mesin), HPP/unit, /kg, /m², harga jual margin & PPN.
- **`WorkOrderService`** — approve SPK (snapshot kebutuhan material) dan posting laporan produksi
  (FIFO roll, `stock_movements`, output FG) dalam `DB::transaction()`. Sebelum posting, neraca massa
  (mass balance) diverifikasi: input bahan (core + skin + lem) vs output (FG + setup + trim + BS);
  toleransi ±5%; jika melebihi, wajib isi `diff_reason` (mesin Press BS dikecualikan).
- **`InventoryService`** — goods receipt, delivery order, opname; semua mutasi lewat satu ledger.
  Posting Surat Jalan memvalidasi qty terhadap sisa order & stok FG lalu menyinkronkan PO Customer.
- **`CustomerPurchaseOrderStatusService`** — rumus terpusat Status 1 (`FG`/`PRODUKSI` dari stok FG
  vs sisa order) dan Status 2 (`OPEN`/`CLOSED` dari akumulasi Surat Jalan), dipanggil otomatis oleh
  model event item PO dan observer `StockMovement`. Satuan item PO wajib sama dengan satuan produk
  (otomatis mengikuti produk yang dipilih, ditolak saat simpan bila beda); stok PCS ↔ M2 dikonversi
  dari dimensi item, sedangkan SET/LAYER/PALLET tidak bisa dikonversi dan ditolak saat posting Surat
  Jalan. Backfill data lama: `php artisan po:sync-statuses [--all]`.
- **`SalesOrderService` / `QuotationService` / `DocumentNumberService`** — konversi Quotation → SO,
  rekalkulasi snapshot item, penomoran dokumen.

Tabel referensi teknis: `core_cell_factors` (kode cell, b, f, alpha, pipa) dan `production_lines`
(kecepatan min/avg/max, efisiensi, jam/hari, SDM standar, OPEX/CAPEX per jam).

## Pengujian

```bash
php artisan test
```

- `tests/Unit/HoneycombCalculatorServiceTest.php` — geometri, berat core/skin/lem, packing,
  siku, man-hours, HPP & harga jual.
- `tests/Feature/ManufacturingFlowTest.php` — Quotation → SO → SPK → produksi → surat jalan,
  termasuk posting stok dan cetak PDF.
- `tests/Feature/FilamentSmokeTest.php` — render halaman Kalkulator HPP, Quotation, SPK, produksi,
  dan surat jalan.
- `tests/Feature/CustomerPurchaseOrderStatusSyncTest.php` — Status 1/2 saat stok kurang, stok
  bertambah dari produksi, pengiriman parsial/penuh, penolakan qty melebihi stok, dan konversi
  stok M2 ke satuan PCS item.
- `tests/Feature/CustomerPurchaseOrderUnitTest.php` — satuan item otomatis mengikuti produk dan
  penolakan simpan PO bila satuan item berbeda dengan satuan produk.
- `tests/Feature/ProductionMassBalanceTest.php` — seimbang (±5%), selisih >5% tanpa alasan ditolak,
  selisih >5% dengan alasan lolos, dan mesin Press BS dikecualikan.

## Struktur penting

```
app/Services/                 mesin kalkulasi & transaksi stok
app/Filament/Resources/       modul UI Filament
app/Filament/Pages/           Kalkulator Simulasi HPP
app/Models/                   model + relasi + audit trail
database/migrations/          skema MySQL
database/seeders/             master data awal (kertas, cell, lini, partner, user)
resources/views/pdf/          template dokumen PDF
config/honeycomb.php          parameter teknis & biaya default
docs/legacy-prototype.html    prototipe referensi
PROJECT_CONTEXT.md            konteks bisnis & aturan pengembangan
```
