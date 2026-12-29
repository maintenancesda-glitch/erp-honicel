# Setup Satu Klik di Komputer Server Baru

> Script ini memasang **Apache + PHP + service Windows + tunnel Cloudflare**
> secara otomatis di komputer server **baru** (Windows Server yang sudah punya IIS),
> sehingga tidak perlu mengetik perintah satu per satu.
>
> Lokasi script: `scripts/setup-server-baru.cmd` (wrapper) dan
> `scripts/setup-server-baru.ps1` (isi logikanya).
>
> Script pendamping: `scripts/kosongkan-transaksi.cmd` / `.ps1` untuk
> mengosongkan dokumen Pembelian & Penjualan (bagian 8).
>
> Untuk urutan pemindahan lengkap (persiapan → setup → cut-over → rollback),
> baca `docs/TAHAPAN_PINDAH_SERVER_APACHE.md`.
>
> Terakhir diperbarui: 23 Desember 2026

---

## 1. Ringkasan

| | |
|---|---|
| Target OS | Windows Server 64-bit (IIS boleh sudah terpasang) |
| Web server | Apache 2.4.72 (Apache Lounge, VS18) — **bukan** IIS |
| PHP | 8.4.29 Thread Safe x64 + `php8apache2_4.dll` |
| Port Apache | `127.0.0.1:8000` (IIS tetap di 80, **tidak bentrok**) |
| Document root | `<folder project>\public` |
| Domain | `https://honicel-erp.my.id` lewat service Windows `Cloudflared` |
| Pemasangan di | `C:\erp-honicel\php` dan `C:\erp-honicel\apache` |

Apache memakai **port 8000** supaya berdampingan dengan IIS yang memakai port 80.
Tunnel Cloudflare hanya menyinggung `127.0.0.1:8000`, jadi port 80/443 tetap
milik IIS dan tidak perlu dibuka di firewall.

---

## 2. Prasyarat

Sebelum menjalankan script, siapkan dulu di komputer baru:

1. **Folder project sudah disalin** (copy folder langsung dari komputer lama),
   default ke `D:\erp-laravel-honicel`. Wajib berisi:

   | File / folder | Fungsi |
   |---|---|
   | `.env` | konfigurasi (`APP_URL=https://honicel-erp.my.id`, `DB_CONNECTION=sqlite`) |
   | `database\database.sqlite` | seluruh data |
   | `public\build` | asset Vite hasil build |
   | `public\.htaccess` | routing Laravel (wajib ada, nanti dipakai `AllowOverride All`) |
   | `vendor\autoload.php` | dependency Composer |
   | `storage\` dan `bootstrap\cache\` | cache & upload (boleh kosong, nanti dibuat) |

   > Node.js dan Composer **tidak diperlukan** di server. Cukup salin hasil
   > build dari komputer lama.

2. **Izin Administrator** — script harus dijalankan sebagai Administrator
   (untuk memasang service & mengubah PATH sistem).

3. **Koneksi internet** — script mengunduh sendiri VC++ Redistributable,
   PHP, Apache, dan cloudflared.

4. *(Opsional)* **Token tunnel Cloudflare** — lihat bagian 5.

---

## 3. Cara Pakai

```
1. Salin folder project ke D:\erp-laravel-honicel
2. Klik kanan  scripts\setup-server-baru.cmd  ->  Run as administrator
3. Tunggu sampai muncul tulisan "SETUP SELESAI"
```

Bila diminta UAC, pilih **Yes**. Jendela akan terus menampilkan progres
(langkah 1/8 s/d 8/8). Bila ada masalah, muncul pesan merah `GAGAL: ...`
dan script berhenti di langkah tersebut.

Script juga bisa dipanggil langsung dari PowerShell (misalnya untuk parameter):

```powershell
# sekali klik tanpa parameter
.\scripts\setup-server-baru.ps1

# project ada di drive lain
.\scripts\setup-server-baru.ps1 -ProjectDir 'E:\erp-laravel-honicel'

# dengan token tunnel
.\scripts\setup-server-baru.ps1 -CloudflareToken "TOKEN-DARI-CLOUDFLARE"
.\scripts\setup-server-baru.ps1 -CloudflareTokenFile 'C:\token.txt'

# tanpa tunnel sama sekali
.\scripts\setup-server-baru.ps1 -SkipTunnel

# sekali jalan: setup + kosongkan dokumen Pembelian & Penjualan
.\scripts\setup-server-baru.ps1 -FreshData
```

### Daftar parameter

| Parameter | Default | Fungsi |
|---|---|---|
| `-ProjectDir` | `D:\erp-laravel-honicel` | Lokasi folder project |
| `-InstallRoot` | `C:\erp-honicel` | Lokasi pemasangan PHP & Apache |
| `-CloudflareToken` | *(kosong)* | Token tunnel Cloudflare |
| `-CloudflareTokenFile` | *(kosong)* | File berisi token (alternatif) |
| `-SkipTunnel` | mati | Lewati pemasangan tunnel |
| `-FreshData` | mati | Kosongkan dokumen Pembelian & Penjualan setelah setup (lihat bagian 8) |

---

## 4. Apa Saja yang Dilakukan

| # | Langkah | Detail |
|---|---|---|
| 1 | Pra-pemeriksaan | Cek Administrator, cek file wajib project, cek port 8000 bebas |
| 2 | Visual C++ Redistributable | Unduh `vc_redist.x64.exe` bila `vcruntime140.dll` belum ada |
| 3 | PHP 8.4.29 TS x64 | Unduh + ekstrak, lalu membuat `php.ini` dari `php.ini-production` dengan ekstensi Laravel (`curl fileinfo gd intl mbstring openssl pdo_sqlite sodium sqlite3 zip`) + OPcache (`interned_strings_buffer=16`, `max_accelerated_files=20000`) + `display_errors = On` |
| 4 | Apache 2.4.72 | Unduh + ekstrak, lalu patch `httpd.conf`: `SRVROOT`, `Listen 127.0.0.1:8000`, `mod_rewrite`, `DocumentRoot <project>\public`, `AllowOverride All`, `DirectoryIndex index.php`, `ServerName localhost`, dan `LoadModule php_module` |
| 5 | PATH + DLL + `httpd -t` | Tambah PHP ke PATH sistem, salin DLL dependensi (`php8ts`, `icu*`, `libsqlite3`, `libsodium`, `libssh2`, dll) ke folder `bin` Apache, lalu uji konfigurasi |
| 6 | Hak akses + cache | `icacls` untuk `storage` & `bootstrap/cache` (SYSTEM + Administrators); bila `-FreshData` diberikan, jalankan `php artisan transaksi:kosongkan --force` (backup database dibuat lebih dulu); lalu `php artisan optimize` |
| 7 | Service + uji HTTP | Daftarkan service `Apache2.4` (start otomatis), lalu uji `http://127.0.0.1:8000/admin/login` harus **200 OK** |
| 8 | Tunnel Cloudflare | Unduh `cloudflared`, daftarkan service `Cloudflared` dengan token (bila diberikan) |

> **Idempotent:** script aman dijalankan ulang. Langkah yang sudah selesai
> (folder sudah ada, `httpd.conf` sudah ditandai `ERP-HONICEL-SETUP`, service
> sudah terdaftar) akan dilewati.

---

## 5. Token Tunnel Cloudflare

**Satu token tunnel hanya boleh berjalan di SATU komputer.**

### Ambil token

Token bisa diambil dari salah satu tempat:

- **Cloudflare Zero Trust** → *Networks* → *Tunnels* → tunnel `honicel` →
  tombol *Configure* → baris perintah yang memuat `--token ...`.
- **Dari komputer lama** (butuh Administrator):

  ```powershell
  Get-Content C:\ProgramData\cloudflared\token
  ```

  File tersebut dilindungi ACL, jadi harus dibuka sebagai Administrator.

### Urutan cut-over yang benar

```
1. Jalankan setup di komputer BARU (Apache + Apache2.4 harus sudah 200 OK)
2. Baru kemudian hentikan tunnel di komputer LAMA:
       net stop Cloudflared
3. Verifikasi https://honicel-erp.my.id menampilkan aplikasi
```

Kalau kedua mesin dijalankan bersamaan, tunnel akan berebut dan salah satu
akan mati-matian nyambung.

### Belum punya token saat setup?

Tidak masalah — langkah 8 akan dilewati dengan pesan petunjuk. Pasang nanti:

```powershell
.\scripts\setup-server-baru.ps1 -CloudflareToken "TOKEN"
```

---

## 6. Verifikasi Setelah Setup Selesai

```powershell
# 1. Service harus Running
Get-Service Apache2.4, Cloudflared

# 2. Lokal harus 200
(Invoke-WebRequest http://127.0.0.1:8000/admin/login -UseBasicParsing).StatusCode

# 3. Domain harus 200
(Invoke-WebRequest https://honicel-erp.my.id/admin/login -UseBasicParsing).StatusCode

# 4. OPcache harus aktif
C:\erp-honicel\php\php.exe -i | Select-String 'opcache.enable =>'

# 5. Ekstensi wajib
C:\erp-honicel\php\php.exe -m

# 6. (Bila memakai -FreshData) dokumen & SPK harus 0, stok tetap ada
C:\erp-honicel\php\php.exe artisan tinker --execute="printf('SO=%d WO=%d Log=%d Roll=%d Mov=%d', DB::table('sales_orders')->count(), DB::table('work_orders')->count(), DB::table('production_logs')->count(), DB::table('material_rolls')->count(), DB::table('stock_movements')->count());"
```

---

## 7. Troubleshooting

| Gejala | Penyebab | Solusi |
|---|---|---|
| `GAGAL: Harus dijalankan sebagai Administrator` | Klik biasa, bukan Run as administrator | Klik kanan → **Run as administrator** |
| `GAGAL: Port 8000 sudah dipakai proses lain` | Ada proses lain di 8000 | `netstat -ano \| findstr :8000`, hentikan prosesnya |
| `GAGAL: File wajib hilang: ...` | Folder project belum lengkap | Salin ulang dari komputer lama (lihat bagian 2) |
| `GAGAL: Gagal mengunduh ...` | Internet / URL berubah | Cek koneksi; bila URL PHP berubah, edit `$PhpUrl` di script |
| `GAGAL: Gagal mengunduh ... (308) Permanent Redirect` | Server (apachelounge.com) menolak User-Agent PowerShell lalu mengarahkan ke `localhost/` | Sudah diperbaiki di script (memakai User-Agent browser). Bila masih kena, unduh manual: `curl.exe -L -o "$env:TEMP\erp-setup\apache.zip" 'https://www.apachelounge.com/download/VS18/binaries/httpd-2.4.72-261209-Win64-VS18.zip'` lalu jalankan ulang script (file yang sudah ada dilewati) |
| `httpd -t` gagal, pesan *module could not be found* | DLL PHP belum tersedia | Jalankan ulang script (langkah 5 akan mengulang salin DLL) |
| Halaman 500 / *Unable to load dynamic library* | DLL dependensi kurang | Lihat `C:\erp-honicel\apache\logs\error_log` |
| `GAGAL: Aplikasi belum merespons 200` | Error aplikasi | Cek `C:\erp-laravel-honicel\storage\logs\laravel.log` |
| Domain tidak muncul, lokal jalan | Tunnel belum pasang / dua mesin berebut | Pasang token (bagian 5), hentikan `Cloudflared` di komputer lama |
| IIS tidak bisa dibuka (port 80 hilang) | Bukan dari script ini | Script hanya memakai port 8000; cek `netstat -ano \| findstr :80` |
| `GAGAL: Backup gagal -- pengosongan DIBATALKAN` | Backup database tidak bisa dibuat | Periksa izin tulis folder `storage/app/backups`; **data tidak dihapus** selama backup gagal |
| `GAGAL: Perintah ini hanya untuk database SQLite` | `DB_CONNECTION` bukan `sqlite` | Script pengosongan hanya untuk SQLite (sesuai setup server ini) |
| `GAGAL: php.exe tidak ditemukan` | Script berjalan di mesin tanpa PHP | Set variabel lingkungan `PHP_EXE` ke lokasi `php.exe`, atau jalankan dari mesin yang sudah terpasang PHP |

**Berkas log:**

```
C:\erp-honicel\apache\logs\error_log          <-- Apache / PHP
D:\erp-laravel-honicel\storage\logs\laravel.log  <-- aplikasi
```

---

## 8. Kosongkan Dokumen Pembelian & Penjualan (opsional)

Komputer baru biasanya ingin mulai dengan **data transaksi nol** — dokumen
lama dari komputer lama tidak usah ikut pindah. Script terpisah tersedia
supaya bisa dijalankan **sendiri** atau **otomatis** lewat setup.

### Yang dihapus vs yang tetap

| | Tabel |
|---|---|
| **DIHAPUS** | Pembelian: `purchase_orders(+items)`, `supplier_delivery_memos(+items)`, `goods_receipts(+items)`, `supplier_invoices` |
| | Penjualan: `quotations(+items)`, `customer_purchase_orders(+items)`, `sales_orders(+items)`, `delivery_orders(+items)`, `invoices` |
| | Keuangan: `payments` (piutang & hutang) |
| | Produksi: `work_orders` (SPK), `work_order_materials`, `production_logs`, `production_downtime_events` |
| **TETAP** | Master: `customers`, `suppliers`, `materials`, `products`, `units`, `production_lines`, `machines` |
| | Akun: `users`, `roles`, `permissions` |
| | Stok: `stock_movements`, `material_rolls` |

> **Kenapa laporan produksi ikut dihapus?** `production_logs.work_order_id`
> bertipe `NOT NULL` tanpa `onDelete` (NO ACTION), jadi SPK tidak bisa
> dihapus selama laporan produksi masih menunjuk ke-nya. Bila dipaksa,
> seluruh transaksi pengosongan dibatalkan (rollback). `production_downtime_events`
> ikut terhapus otomatis lewat `cascadeOnDelete`.

Nomor dokumen berikutnya otomatis mulai dari `0001` karena
`DocumentNumberService` mencatat nomor per bulan.

### Cara pakai

```powershell
# 1. Sendiri (ada konfirmasi, backup dibuat dulu)
.\scripts\kosongkan-transaksi.ps1

# 2. Lewat wrapper satu klik (double-click scripts\kosongkan-transaksi.cmd)

# 3. Otomatis bersama setup server baru
.\scripts\setup-server-baru.ps1 -FreshData
```

Logika penghapusannya ada di artisan command `transaksi:kosongkan`
(`app/Console/Commands/KosongkanTransaksi.php`):

```powershell
php artisan transaksi:kosongkan --force          # tanpa konfirmasi
php artisan transaksi:kosongkan --force --no-backup   # lewati backup
```

> **Keamanan:** backup database dibuat lebih dulu ke `storage/app/backups`
> (perintah `backup:database`). Bila backup gagal, pengosongan **dibatalkan**
> dan tidak ada data yang dihapus. Seluruh penghapusan berjalan dalam satu
> transaksi database, jadi bila ada error di tengah jalan semua kembali seperti
> semula.

---

## 9. Catatan

- **Jangan hapus** binding `blade.compiler` (`NormalizedCompiledPathBladeCompiler`)
  di `app/Providers/AppServiceProvider.php`. Binding itu menangani cache view
  di Windows; tanpanya `php artisan optimize` / permintaan web bisa error
  `Access is denied (code: 5)`.
- IIS tetap memegang port 80. Bila kelak ingin IIS ikut menyajikan aplikasi,
  lihat `docs/MIGRASI_WINDOWS_SERVER.md` bagian **13. Opsi Lanjutan: IIS + FastCGI**.
- Panduan migrasi manual (tanpa script) tetap ada di
  `docs/MIGRASI_APACHE_MYSQL.md` dan `docs/MIGRASI_WINDOWS_SERVER.md`.
