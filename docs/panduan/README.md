# Panduan Pengguna Honicel ERP

Panduan lengkap cara memakai software **Honicel ERP** — dari cara masuk,
membaca tampilan, sampai seluruh 37 halaman menu yang tersedia.

> **Untuk siapa:** seluruh pengguna — marketing, purchasing, PPIC, operator
> produksi, gudang, keuangan, supervisor, manager, dan administrator.
>
> **Bahasa:** Indonesia. Istilah asing (SPK, SO, PO, DO, OEE) dijelaskan di
> [Daftar Istilah](09-pertanyaan-umum.md#daftar-istilah).

---

## Daftar Isi

| Bab | Isi | Untuk siapa |
|---|---|---|
| [01 — Masuk & Tampilan](01-masuk-dan-tampilan.md) | Login, dashboard, dan cara membaca seluruh elemen layar (tabel, filter, tombol, modal) | Semua pengguna |
| [02 — Master Data](02-master-data.md) | Customer, supplier, material, roll kertas, satuan, mesin, lini, part mesin, faktor cell | Admin & pembuat data |
| [03 — Penjualan](03-penjualan.md) | Quotation & HPP, PO Customer, Sales Order, Invoice, Kalkulator Simulasi HPP | Marketing & penjualan |
| [04 — Pengadaan](04-pengadaan.md) | Purchase Order, Memo Pengiriman, Penerimaan Barang, Invoice Supplier | Purchasing & gudang |
| [05 — Gudang & Logistik](05-gudang-logistik.md) | Surat Jalan, Kartu Stok, Stok Barang Jadi | Gudang |
| [06 — Perencanaan & Produksi](06-perencanaan-produksi.md) | SPK, Laporan Produksi, OEE, Rekap, Downtime, Form Press BS, Laporan Press BS, Lacak Batch, Simulasi Kapasitas, Kalkulator Produksi | PPIC, operator, supervisor, manager |
| [07 — Keuangan](07-keuangan.md) | Laporan Piutang, Laporan Hutang, Pembayaran | Keuangan & pimpinan |
| [08 — Pengaturan & Hak Akses](08-pengaturan-dan-hak-akses.md) | Pengguna dan role (hak akses) | Administrator |
| [09 — Pertanyaan Umum](09-pertanyaan-umum.md) | Penyelesaian masalah, pesan error, dan daftar istilah | Semua pengguna |

**Alur kerja utama** (dokumen saling terkait):

```
Quotation / PO Customer  ──►  Sales Order  ──►  SPK  ──►  Laporan Produksi
                                                              │
                              Purchase Order ──► Penerimaan ───┤ (stok bahan)
                                                              ▼
                                                   Surat Jalan ──► Invoice
```

Pembelian & penjelasan tiap alur panjang ada di dokumen terpisah:

- `docs/ALUR_PEMBELIAN.md` — Purchase Order sampai penerimaan barang
- `docs/ALUR_SO_KE_SURAT_JALAN.md` — Sales Order sampai surat jalan & invoice
- `docs/SOP_PO_KE_SUPPLIER.md` — prosedur penerbitan & pengiriman PO
- `docs/PANDUAN_MODUL_MANAGER.md` — panduan mendalam menu laporan manager

---

## Cara memakai panduan ini

1. **Cari menu dari Peta Menu** di bawah, atau langsung ke bab sesuai
   pekerjaan Anda.
2. Setiap halaman menu dijelaskan dengan pola yang sama:
   **Untuk apa** → **Langkah** → **Kolom & tombol** → **Catatan**.
3. Gambar layar diambil langsung dari aplikasi, jadi tampilannya sama persis
   dengan yang Anda lihat.

---

## Peta Menu

![Peta Menu](../images/peta-menu.png)

| Grup menu | Isi |
|---|---|
| **Master Data** | Faktor Cell Core, Customer, Part Mesin, Daftar Mesin, Material & Roll, Lini Produksi & Mesin, Supplier, Satuan, Data Roll Kertas |
| **Penjualan** | Kalkulator Simulasi HPP, Invoice, Quotation & HPP, Sales Order, PO Customer |
| **Perencanaan & Produksi** | Laporan Produksi, SPK / Work Order, OEE Produksi, Rekap Produksi, Analisa Downtime, Lacak Batch, Simulasi Kapasitas, Kalkulator Produksi, Form Press BS, Laporan Press BS |
| **Gudang & Logistik** | Surat Jalan (DO), Kartu Stok (Ledger), Stok Barang Jadi |
| **Pengadaan** | Penerimaan Barang, Purchase Order, Memo Pengiriman, Invoice Supplier |
| **Keuangan** | Laporan Piutang, Laporan Hutang, Pembayaran |
| **Pengaturan** | Pengguna |
| **Filament Shield** | Roles (hak akses) |

Menu yang muncul di sidebar **mengikuti role Anda**. Bila sebuah menu tidak
terlihat, artinya akun Anda belum diberi izin — lihat
[Bab 08](08-pengaturan-dan-hak-akses.md).

---

## Memperbarui panduan ini

Gambar layar dibuat ulang otomatis oleh script:

```powershell
$env:ERP_PASSWORD = "..."        # password akun admin
node scripts/panduan/screenshot.mjs      # 37 halaman -> docs/images/
node scripts/panduan/screenshot-peta.mjs  # peta menu sidebar
node scripts/panduan/buat-docx.mjs        # susun versi Word
```

Peta menu tersimpan di `scripts/panduan/menu.json`.
