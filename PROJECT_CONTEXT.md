# PROJECT CONTEXT: ERP MANUFAKTUR HONEYCOMB PAPER

## 1. Gambaran Umum & Domain Bisnis
Sistem ini adalah aplikasi ERP kustom berbasis web untuk operasional pabrik **Manufaktur Honeycomb Paper** (produk meliputi: *Honeycomb Paper Core*, *Honeycomb Board/Panel*, *Paper Pallet*, *Edge Protector/Angle Board*, dan *Die-Cut Packaging*).

Sistem ini merupakan pengembangan ulang (*re-engineering*) dari versi prototipe HTML/aplikasi sebelumnya dengan tujuan agar memiliki:
1. Kalkulasi otomatis kebutuhan bahan baku (Kertas Core/Medium, Kertas Liner/Skin, Lem) berdasarkan dimensi kustom & parameter teknis.
2. Estimasi berat produk jadi (per komponen: *core*, *skin*, *lem*, dan total berat) serta HPP (COGM) secara presisi sebelum masuk produksi.
3. Perhitungan kapasitas mesin, kebutuhan SDM (*direct labor* termasuk Kepala Regu/Leader), *man-hours*, dan OPEX sesuai prototipe referensi.
4. Pelacakan stok berlapis (*Raw Material Roll/Drum* $\rightarrow$ *WIP/Core Block* $\rightarrow$ *Finished Goods*) menggunakan sistem *Stock Ledger*.
5. Alur kerja terintegrasi: *Simulasi / Kalkulator HPP* $\rightarrow$ *Quotation* $\rightarrow$ *Sales Order* $\rightarrow$ *PPIC / Work Order (SPK)* $\rightarrow$ *Produksi & Pemotongan Stok* $\rightarrow$ *Surat Jalan (DO)* $\rightarrow$ *Invoice*.

---

## 2. Referensi Prototipe UI & Logika Bisnis (`legacy-prototype.html`)
> **INSTRUKSI UNTUK CODE ASSISTANT:**
> Pengguna juga menyertakan file referensi prototipe HTML (simpan di folder proyek, misalnya di `docs/legacy-prototype.html`). **Wajib baca dan pelajari file HTML tersebut** sebelum membangun modul UI dan *Service* kalkulasi agar seluruh istilah pabrik, struktur input/output, variabel OPEX/SDM, alur simulasi PPIC, serta rumus perhitungan yang sudah berjalan di prototipe HTML tetap dipertahankan dan disempurnakan ke dalam arsitektur Laravel + FilamentPHP.

---

## 3. Tech Stack & Standar Lingkungan
- **Framework:** Laravel 11.x / 12.x (PHP 8.2+)
- **Admin & UI Framework:** FilamentPHP v3 (TALL Stack: Tailwind CSS, Alpine.js, Laravel, Livewire)
- **Database:** MySQL 8.0+ (`InnoDB`, `utf8mb4_unicode_ci`)
- **Core Packages:**
  - `spatie/laravel-permission` + `bezhansalleh/filament-shield` (Manajemen Role & Permission)
  - `spatie/laravel-activitylog` (Audit trail wajib untuk stok, harga, dan perubahan SPK)
  - `barryvdh/laravel-dompdf` (Cetak PDF: Quotation, SPK, Surat Jalan, Purchase Order, Invoice)
  - `maatwebsite/excel` (Export/Import laporan stok & produksi)

---

## 4. Domain Logic & Rumus Kalkulasi Teknis (CRITICAL)
Setiap perhitungan teknis **DILARANG** diletakkan di dalam Filament Resource/Controller. Wajib dibuatkan Service Class terpisah di `app/Services/` (contoh: `HoneycombCalculatorService.php`, `ProductionCostService.php`, `StockMovementService.php`).

### A. Parameter Teknis Produk Honeycomb
1. **Honeycomb Core (Inti):**
   - Tipe Kertas: *Fluting / Medium Paper* (misal: 112 GSM, 125 GSM, 150 GSM).
   - Ukuran Cell (*Cell Size* / Diameter Lubang): misal 8mm, 10mm, 12mm, 15mm, 20mm, 25mm.
   - Tinggi Core (*Core Thickness / H*): dalam mm (misal: 10mm - 100mm).
   - Lem Core: PVAc / Starch (gramatur lem basah/kering per m² area pengeleman).
2. **Honeycomb Board (Papan):**
   - Dimensi Papan: Panjang ($L$) $\times$ Lebar ($W$) $\times$ Tebal Total ($T$) dalam mm.
   - Struktur: 1 lapis *Expanded Core* + 2 lapis *Facing/Skin Paper* (Atas & Bawah, misal: *Kraft Liner* 150/200/275 GSM atau *Test Liner*).
   - Lem Laminasi (LAM): Pemakaian lem untuk merekatkan *core* ke kertas *skin* atas dan bawah (gram/m² per sisi).

### B. Prinsip Kalkulasi Berat, Kebutuhan Bahan & OPEX
- **Luas Area Papan ($m^2$):** $(L_{mm} / 1000) \times (W_{mm} / 1000)$.
- **Berat Kertas Skin ($kg$):** $\text{Luas Area} \times (\text{GSM Atas} + \text{GSM Bawah}) / 1000$.
- **Berat Core ($kg$):** Dihitung berdasarkan ekspansi kertas *medium* sesuai *cell size*, tinggi *core* ($H$), GSM kertas *medium*, dan rasio *pitch/glue line* (sinkronkan parameter faktor densitas atau rumus geometri dari `docs/legacy-prototype.html` ke dalam tabel `core_cell_factors`).
- **Berat Lem ($kg$):** $\text{Luas Area} \times (\text{Coating Weight Laminasi} \times 2 \text{ sisi}) / 1000$ + porsi lem di dalam *core*.
- **Total Berat Papan ($kg/pcs$):** $\text{Berat Core} + \text{Berat Skin} + \text{Berat Lem}$.
- **Waste / Allowance (%):** Setiap perhitungan kebutuhan produksi wajib menyertakan variabel `waste_percentage` untuk *trimming* pisau *slitter* & *waste* mesin ECK/LAM.
- **SDM & OPEX Lini Produksi:**
  - Kolom **Jumlah SDM** pada lini mesin merepresentasikan total *direct labor* (1 Kepala Regu/Leader + seluruh operator lini tersebut).
  - Biaya *Direct Labor* dihitung dari `Jumlah SDM × Jam Kerja Stasiun × Tarif Upah/Orang/Jam`.
  - Format waktu operasional dan shift menggunakan standar **24 Jam (WIB)** agar mudah dipahami seluruh operator.

---

## 5. Arsitektur Database MySQL (Skema Utama)

### A. Master Data & Spesifikasi
1. `units`: Satuan dasar & konversi (`id`, `code` [KG, ROLL, M2, PCS, DRUM], `name`).
2. `materials`: Bahan baku & pendukung (`id`, `sku`, `name`, `category` [PAPER_ROLL, GLUE, PACKAGING, SPAREPART], `paper_type` [KRAFT, MEDIUM, TESTLINER, null], `gsm`, `roll_width_mm`, `unit_id`, `min_stock`, `last_purchase_price`, `avg_price`).
3. `material_rolls`: Pelacakan spesifik per gulungan kertas (*roll tracking*) (`id`, `material_id`, `roll_code`, `initial_weight_kg`, `current_weight_kg`, `width_mm`, `status` [AVAILABLE, IN_USE, EMPTY]).
4. `core_cell_factors`: Tabel referensi teknis konversi berdasarkan *Cell Size* (mm) & GSM kertas untuk menghitung konsumsi kertas *medium* & lem per $m^3$ atau per $m^2$ ketebalan tertentu.
5. `machines` & `production_lines`: Master stasiun kerja (Mesin ECK, Mesin LAM, Slitter, dll.), kapasitas standar per jam, dan jumlah SDM standar per shift.
6. `products`: Katalog produk standar atau template produk kustom (`id`, `sku`, `name`, `category` [CORE, BOARD, PALLET, EDGE_PROTECTOR]).
7. `customers` & `suppliers`: Data relasi bisnis, NPWP, termin pembayaran (*TOP*), alamat pengiriman.

### B. Transaksi, Simulasi & Kalkulasi
8. `quotations` & `quotation_items`:
   - Menyimpan spesifikasi kustom per baris item: `length_mm`, `width_mm`, `thickness_mm`, `cell_size_mm`, `top_paper_material_id`, `bottom_paper_material_id`, `core_paper_material_id`, `glue_material_id`.
   - Menyimpan hasil kalkulasi snapshot: `est_core_weight_kg`, `est_skin_weight_kg`, `est_glue_weight_kg`, `est_total_weight_kg`, `est_hpp_per_pcs`, `selling_price_per_pcs`.
9. `sales_orders` & `sales_order_items`: Konfirmasi pesanan dari pelanggan (mengunci spesifikasi teknis dari Quotation).
10. `work_orders` (SPK):
    - Diterbitkan PPIC berdasarkan `sales_order_items`.
    - Mencatat jadwal mesin (format 24 jam), jumlah SDM aktual, target produksi, dan estimasi kebutuhan bahan baku (`work_order_materials`).
11. `production_logs`:
    - Laporan hasil produksi per shift/batch: `good_qty`, `reject_qty`, aktual pemakaian roll kertas & lem, serta otomatis memicu mutasi stok.

### C. Inventory & Logistik
12. `stock_movements` (**Single Source of Truth untuk Stok**):
    - `id`, `item_type` (Material / Product), `item_id`, `roll_id` (nullable), `type` (IN, OUT, ADJUSTMENT, PRODUCTION_USE, PRODUCTION_OUTPUT), `qty`, `unit_id`, `reference_type` (PO, WO, DO, OPNAME), `reference_id`, `notes`, `created_by`, `created_at`.
    - Saldo stok saat ini dihitung dari agregasi atau di-update secara atomik dalam `DB::transaction()`.
    - Menu **Stok Barang Jadi** (`FinishedGoodsStockService::netRows()`) menampilkan hasil produksi POSTED **dikurangi pengiriman Surat Jalan** — kategori pengiriman diambil dari `sales_order_items.product_category` (warisan dari Quotation, **bukan** master produk `products` yang sudah tidak terpakai), dialokasikan per kategori secara proporsional terhadap berat produksi (`rows()` tetap bruto untuk laporan OEE & label batch).
    - Mutasi stok produk (`PRODUCTION_OUTPUT` saat produksi, `OUT` saat kirim) tetap tercatat walaupun item SO/WO/DO `product_id`-nya kosong: service menempelkan **produk wakil** hasil resolve spesifikasi/kategori item SO (`CustomerPurchaseOrderStatusService::resolveProductFor()`).
13. `purchase_orders` & `goods_receipts`: Pengadaan roll kertas, lem, dll.
14. `delivery_orders` (Surat Jalan) & `invoices`: Pengiriman barang (menampilkan total berat muatan dalam kg untuk truk) dan penagihan.

### D. Piutang & Hutang (AR/AP)
15. `supplier_invoices`: Tagihan dari supplier — sumber hutang (`number` prefix SUP, `purchase_order_id` nullable, `due_date` dari `suppliers.payment_term_days`, status `UNPAID/PARTIALLY_PAID/PAID/OVERDUE`).
16. `payments`: Satu tabel pembayaran untuk AR & AP lewat morph `payable_type`/`payable_id` (ke `invoices` maupun `supplier_invoices`) — `payment_number` prefix PAY, `amount`, `method` (TRANSFER/CASH/GIRO/QRIS), `reference_number`. Satu tagihan bisa banyak pembayaran (bayar bertahap).
17. Status tagihan dihitung oleh `App\Services\PaymentService` (bukan input manual); command harian `documents:mark-overdue` menandai tagihan lewat jatuh tempo. Laporan aging: `ReceivableAgingReport` & `PayableAgingReport` (group menu **Keuangan**), umur dihitung dari `due_date` vs hari ini (kantong 0-30/31-60/61-90/>90).

---

## 6. Aturan Pengembangan FilamentPHP & Coding Conventions
1. **Presisi Angka:**
   - Kolom berat, dimensi, dan kuantitas material gunakan `decimal(15, 4)`.
   - Kolom harga & nilai uang gunakan `decimal(15, 2)`.
2. **Reactive Forms di Filament:**
   - Pada form `Quotation`, `Kalkulator Simulasi`, dan `WorkOrder`, gunakan `->live(onBlur: true)` pada input dimensi (`length_mm`, `width_mm`, `thickness_mm`, `cell_size_mm`) dan pilihan material agar rincian berat (`core`, `skin`, `lem`, `total`), total tonase order, dan estimasi HPP terhitung otomatis secara *real-time* di layar sebelum disimpan.
3. **Database Transaction:**
   - Setiap proses *Approve Work Order*, *Submit Production Log*, *Goods Receipt*, dan *Delivery Order* wajib dibungkus `DB::transaction()` melalui Action/Service class.
4. **Penamaan & Bahasa:**
   - Nama tabel, kolom database, variabel, dan nama Class wajib menggunakan **Bahasa Inggris** standar Laravel (contoh: `WorkOrderResource`, `HoneycombCalculatorService`).
   - Label antarmuka (UI Filament), format jam (24 jam), pesan validasi, dan dokumen cetak PDF menggunakan **Bahasa Indonesia** yang sesuai istilah pabrik (contoh: "Surat Perintah Kerja (SPK)", "Berat Core (Kg)", "Berat Skin (Kg)", "Berat Lem (Kg)", "Ukuran Cell (mm)").

---

## 7. Panduan Eksekusi & Urutan Prompt untuk Code Assistant

### Langkah 1: Inisialisasi Proyek & Penempatan Dokumen Konteks
1. Buat proyek Laravel baru dan instal FilamentPHP v3 (`composer require filament/filament:"^3.2" -W`).
2. Simpan file ini sebagai `PROJECT_CONTEXT.md` di root folder proyek.
   - Jika menggunakan **Cursor**, salin juga isinya ke `.cursorrules`.
   - Jika menggunakan **Claude Code / OpenCode**, arahkan/salin ke `AGENTS.md` atau `CLAUDE.md`.
3. Simpan file prototipe HTML yang sudah dibuat ke dalam folder `docs/legacy-prototype.html` di dalam proyek yang sama agar bisa langsung dibaca oleh *code assistant*.

### Langkah 2: Penyesuaian Rumus dari Aplikasi/Prototipe HTML
Sebelum masuk ke pembuatan tabel transaksi, minta *code assistant* menganalisis `docs/legacy-prototype.html` dan membuat file `HoneycombCalculatorService.php` terlebih dahulu. Uji dengan beberapa sampel ukuran papan untuk memastikan hasil perhitungan berat (*core*, *skin*, *lem*), *man-hours*, dan HPP 100% sesuai atau lebih presisi dari sistem sebelumnya.

### Langkah 3: Urutan Prompt Eksekusi Bertahap (Jalankan Berurutan)
Gunakan *prompt* berikut satu per satu di setiap sesi kerja dengan *code assistant*:

- **Prompt 1 (Audit Prototipe & Database):**
  > *"Baca `PROJECT_CONTEXT.md` dan pelajari seluruh struktur, fitur, serta rumus perhitungan yang ada di `docs/legacy-prototype.html`. Setelah itu, buatkan seluruh file Laravel Migration dan Model beserta relasinya sesuai Bagian 5 di `PROJECT_CONTEXT.md` dan kebutuhan data dari prototipe HTML tersebut. Pastikan tipe data decimal dan foreign key sudah tepat."*

- **Prompt 2 (Service Kalkulasi & Unit Test):**
  > *"Berdasarkan rumus di `docs/legacy-prototype.html` dan aturan di `PROJECT_CONTEXT.md`, buatkan `HoneycombCalculatorService.php` dan `ProductionCostService.php` lengkap dengan Unit Test-nya untuk menghitung rincian berat (core, kertas skin, lem, total berat), kebutuhan roll kertas, man-hours SDM, dan HPP berdasarkan parameter dimensi dan cell size."*

- **Prompt 3 (Master Data UI Filament):**
  > *"Buatkan Filament Resource untuk Master Units, Materials (termasuk tracking Roll Kertas), Core Cell Factors, Machines/Production Lines (format jadwal 24 jam), Customers, dan Suppliers sesuai bahasa dan standar di `PROJECT_CONTEXT.md`."*

- **Prompt 4 (Kalkulator Simulasi, Quotation & SO):**
  > *"Buatkan halaman Kalkulator Simulasi HPP dan `QuotationResource` dengan form reaktif (`live`) yang terhubung ke `HoneycombCalculatorService` sehingga saat input panjang, lebar, tebal, cell size, dan jenis kertas, otomatis muncul rincian berat (core, skin, lem), total tonase, dan HPP. Sertakan fitur konversi dari Quotation ke Sales Order."*

- **Prompt 5 (PPIC, Produksi, Gudang & Pengiriman):**
  > *"Buatkan modul `WorkOrderResource` (SPK), `ProductionLogResource`, `StockMovement`, `GoodsReceipt`, dan `DeliveryOrder` (Surat Jalan) dengan `DB::transaction()` agar pencatatan hasil produksi otomatis memotong stok bahan baku dan menambah stok barang jadi."*
```

File `PROJECT_CONTEXT.md` sudah siap. Anda tinggal menyimpannya di folder utama proyek Laravel Anda dan meletakkan file HTML prototipe di `docs/legacy-prototype.html` agar *code assistant* bisa membaca keduanya secara bersamaan. Jika file HTML tersebut ingin saya bantu tinjau atau sesuaikan lagi sebelum dimasukkan ke proyek, silakan unggah saja ke sini.