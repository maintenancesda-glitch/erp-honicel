# 09 — Pertanyaan Umum & Penyelesaian Masalah

Bab terakhir berisi **pesan error yang sering muncul + cara mengatasinya**
dan **daftar istilah** yang dipakai di seluruh aplikasi dan panduan.

---

## 9.1 Masalah saat masuk

| Gejala | Penyebab | Solusi |
|---|---|---|
| *"These credentials do not match our records"* | Email/password salah | Periksa kembali; password peka huruf besar/kecil. Lupa password → minta admin reset lewat **Pengguna → Edit → Password** |
| Halaman login tidak bisa diketik | Browser cache/JS belum siap | Muat ulang (F5); coba browser lain (Chrome/Edge) |
| Keluar sendiri | Sesi berakhir | Masuk kembali |
| Halaman putih / error 500 | Server sedang bermasalah | Muat ulang; bila tetap, hubungi admin/IT — jangan mengulang berkali-kali |
| Menu tidak lengkap | Role Anda tidak punya izin | Lihat [Bab 08](08-pengaturan-dan-hak-akses.md) |
| Menu **Produk Jadi** tidak ada | Sengaja disembunyikan — jenis produk dikelola otomatis | Buka `/admin/products` langsung (super_admin); daftar SKU & spek ada di **Stok Barang Jadi** |

---

## 9.2 Masalah saat mengisi data

| Pesan / gejala | Penyebab | Solusi |
|---|---|---|
| Kolom bertanda `*` merah saat disimpan | Isian wajib kosong | Lengkapi kolom bertanda bintang |
| *"The number has already been taken"* | Nomor dokumen dobel | Nomor biasanya otomatis — biarkan default, atau ubah |
| *"The email has already been taken"* | Email user sudah dipakai | Gunakan email lain |
| Angka tidak bisa diketik | Input hanya menerima angka | Hanya ketik angka (boleh pakai koma desimal) |
| Hasil hitung tidak berubah | Kursor belum pindah dari kolom | Klik kolom lain (blur) agar perhitungan jalan |
| Tombol simpan tidak muncul | Form belum valid / Anda tidak punya izin | Cek kolom wajib; cek role |

---

## 9.3 Masalah dokumen transaksi

| Pesan / gejala | Penyebab | Solusi |
|---|---|---|
| "Qty diterima melebihi sisa PO" | Qty baik > sisa PO | Kecilkan qty, atau pilih **Lebih kirim** + alasan |
| "Material yang diterima berbeda dari material PO" | Material diganti tanpa selisih | Pilih **Substitusi** + alasan |
| "Stok FG tidak cukup untuk PO …" | Stok barang jadi kurang | Posting Laporan Produksi dulu, atau kecilkan qty kirim |
| "Qty kirim melebihi sisa order" | Melewati sisa PO/SO | Kecilkan qty — sisa sudah terpotong SJ sebelumnya |
| "Satuan item PO tidak dapat dikonversi" | Satuan SET/LAYER/PALLET atau beda dengan produk | Samakan satuan item PO dengan satuan produk |
| "SPK sudah punya laporan produksi" saat hapus | Ada laporan di SPK itu | Hapus laporan produksinya lebih dulu |
| PO tidak bisa dihapus | Sudah punya Penerimaan/Memo | Hapus dokumen turunannya lebih dulu, atau **Tutup Sisa PO** |
| SJ terposting tidak bisa dihapus | Status sudah `SHIPPED` | Koreksi lewat opname/penyesuaian stok |
| Penerimaan `POSTED` tidak bisa diedit | Sudah menggerakkan stok | Buat penerimaan koreksi / **Opname Stok** |
| "Alasan Selisih" muncul & wajib | Selisih neraca massa > 5% | Isi alasan, atau periksa isian bahan/hasil |
| Tombol aksi tidak muncul | Status dokumen tidak memungkinkan | Mis. **Posting** hanya ada pada status `DRAFT` |

---

## 9.4 Masalah stok & angka laporan

| Gejala | Penyebab | Solusi |
|---|---|---|
| Stok material tidak bertambah | Penerimaan masih `DRAFT` | Jalankan **Posting Stok** |
| Stok barang jadi selalu 0 | Laporan produksi belum diposting | **Posting** laporan produksinya |
| Mutasi stok tidak muncul | Filter periode terlalu sempit | Perluas **Dari–Sampai** di Kartu Stok |
| OEE kosong / `n/a` | Tidak ada laporan Diposting / `speed_avg` kosong | Ubah periode, atau isi kecepatan standar di **Lini Produksi** |
| Angka OEE tidak cocok dengan hitungan manual | Laporan draft tidak dihitung | Pastikan laporan berstatus **Diposting** |
| Grafik downtime kosong | Tidak ada downtime > 0 menit | Periksa isian downtime di Laporan Produksi |
| Ranking part mesin kosong | Rincian kejadian tidak diisi | Isi **Kejadian Downtime** + pilih Part Mesin |
| Laporan Press BS menampilkan nol | Belum ada **Form Press BS** pada periode itu / filter mesin bukan "Semua mesin" | Ubah filter; isi Form Press BS tanggal tersebut |
| Laporan piutang/hutang kosong | Belum ada tagihan belum lunas / filter tanggal | Ubah tanggal acuan |
| Status tagihan tidak berubah lunas | Sisa masih > 0 | Cek **Riwayat Bayar** |
| Status 1 / Status 2 PO tidak bergerak | Angka dihitung otomatis dan bisa tertinggal (data lama/import) | Klik **Sync Status** pada baris PO, atau jalankan `php artisan po:sync-statuses --all` |

**Prinsip kebenaran angka:**

- Saldo stok = **hasil mutasi** (Kartu Stok), bukan angka ketikan.
- Stok bahan naik hanya dari **Posting Stok** penerimaan; turun dari
  **Posting Laporan Produksi**.
- Stok barang jadi naik dari **Posting Laporan Produksi**; turun dari
  **Kirim & Potong Stok** surat jalan.
- Angka progres pada PO Customer/Sales Order/SPK **dihitung otomatis**.

---

## 9.5 Bila aplikasi terasa lambat / error

1. **Muat ulang halaman (F5)** — langkah pertama untuk hampir semua masalah.
2. **Tutup tab ganda** — satu sesi, satu tab aktif.
3. **Jangan menekan tombol simpan berulang** — tunggu notifikasi dulu;
   klik ganda bisa membuat dokumen dobel.
4. Error **500** berulang di satu halaman → catat **alamat halaman** dan
   **waktunya**, lalu laporkan ke admin/IT (menyebut langkah yang dilakukan
   sebelum error membantu mempercepat perbaikan).
5. Data penting hilang/perlu dikembalikan → admin punya **backup otomatis**
   di folder `storage/app/backups`.

---

## Daftar Istilah

| Istilah | Arti |
|---|---|
| **SPK** | Surat Perintah Kerja — perintah produksi dari PPIC ke lini/mesin (`Work Order`) |
| **SO** | Sales Order — dokumen konfirmasi pesanan customer |
| **PO** | Purchase Order — pesanan pembelian ke supplier; **PO Customer** = pesanan dari customer |
| **DO / SJ** | Delivery Order / Surat Jalan — dokumen pengiriman ke customer |
| **GR** | Goods Receipt — Penerimaan Barang dari supplier |
| **Quotation** | Penawaran harga ke customer |
| **HPP** | Harga Pokok Produksi — biaya memproduksi satu unit |
| **AR / Piutang** | *Accounts Receivable* — uang yang harus diterima dari customer |
| **AP / Hutang** | *Accounts Payable* — uang yang harus dibayarkan ke supplier |
| **TOP / Termin** | *Terms of Payment* — lama jatuh tempo bayar (hari) |
| **PPN** | Pajak Pertambahan Nilai (default 11%) |
| **OEE** | *Overall Equipment Effectiveness* — keefektifan mesin: Availability × Performance × Quality |
| **FG** | *Finished Goods* — barang jadi |
| **Status 1** | Alokasi stok PO Customer (`stock_status`): `FG` = stok jadi cukup, `PRODUKSI` = kurang → antrean produksi |
| **Status 2** | Eksekusi kirim PO Customer (`fulfillment_status`): `OPEN` = masih ada sisa kirim, `CLOSED` = sudah beres |
| **Produk Jadi** | Jenis produk generik per kategori (tanpa spek ukuran); menunya disembunyikan — SKU + spek ukuran lengkap ada di **Stok Barang Jadi** |
| **BS / Waste** | Sisa/buangan proses (bahan yang tidak jadi produk) |
| **PPIC** | *Production Planning & Inventory Control* — perencanaan produksi & stok |
| **Batch** | Satu kelompok hasil produksi dari satu laporan shift, punya nomor + QR |
| **Opname Stok** | Hitung fisik stok lalu menyesuaikan saldo sistem |
| **Ledger / Kartu Stok** | Daftar seluruh mutasi stok (masuk/keluar/penyesuaian) |
| **Aging** | Umur tagihan (0–30 / 31–60 / 61–90 / >90 hari) |
| **Downtime** | Waktu mesin berhenti (berhenti karena masalah) |
| **ECK** | *Extruded Cellular Core* — jenis honeycomb core |
| **Laminating** | Proses menempelkan kertas skin ke core |
| **Slitting** | Proses memotong roll jumbo menjadi beberapa lebar |
| **Press** | Proses pemadatan (dan pembuatan waste ball) |
| **Form Press BS** | Dokumen isian manual operator berisi bobot tiap bal; sumber angka "sudah dipress" di Laporan Press BS |
| **Press BS** | Mesin press yang memadatkan waste/BS menjadi **ball**; hasilnya dijual |
| **Ball** | Hasil press BS, satuan berat kg; 1 ball ≈ beberapa kg (lihat kg/ball di laporan) |
| **Curah** | Waste yang dijual bulak-balik (loon/bulak), bukan ball: waste Mesin Siku + paper core |
| **CNC** | Mesin potong berkomputer |
| **Cell** | Lubang heksagonal pada honeycomb; ukuran di ukuran mm (mis. `BL` 12 mm) |
| **GSM** | *Gram per Square Meter* — berat kertas per m² |
| **QR / Label QR** | Kode batang dua dimensi untuk melacak batch |
| **OPEX / CAPEX** | Biaya operasional / biaya investasi mesin (per jam) |
| **Man-hours** | Jumlah jam orang kerja (jumlah SDM × jam kerja) |

---

## Dokumen terkait

| Dokumen | Isi |
|---|---|
| `docs/PANDUAN_MODUL_MANAGER.md` | Penjelasan mendalam laporan OEE, Rekap, Downtime, Simulasi Kapasitas, Kalkulator Produksi |
| `docs/ALUR_SO_KE_SURAT_JALAN.md` | Alur penjualan dari SO sampai surat jalan & invoice |
| `docs/ALUR_PEMBELIAN.md` | Alur pengadaan dari PO sampai penerimaan & tagihan supplier |
| `docs/SOP_PO_KE_SUPPLIER.md` | Prosedur penerbitan & pengiriman PO ke supplier |
| `docs/STANDAR_SPEED_MESIN.md` | Angka kecepatan standar mesin (untuk Performance/OEE) |
| `docs/SETUP_SERVER_BARU.md` | Instalasi & setup server (administrator/IT) |

---

[Kembali ke Daftar Isi](README.md)
