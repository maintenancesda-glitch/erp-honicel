# Migrasi Server: Apache (Laragon) & Persiapan MySQL

> Panduan langkah demi langkah untuk memindahkan penyajian web dari
> `php artisan serve` ke **Apache (Laragon)**, serta konfigurasi saat
> sewaktu-waktu pindah dari **SQLite → MySQL**.
>
> Terakhir diperbarui: 18 Desember 2026

---

## Status Pelaksanaan — 18 Desember 2026

**Bagian A (Apache) SUDAH DILAKUKAN.** Ringkasan kondisi aktual:

| Langkah | Status | Catatan |
|---|---|---|
| A2 Backup database | ✅ | `storage/app/backups/erp-20261218-103352.sqlite` |
| A3 Install Laragon + PHP | ✅ | **PHP 8.4.29 TS (vs17)** — PHP 8.3 bawaan Laragon ditolak Composer (butuh ≥8.4.1); `C:\php84` tidak bisa dipakai untuk Apache karena versi NTS (tanpa modul `php8apache2_4.dll`) |
| A4 OPcache | ✅ | Terverifikasi `OPcache=AKTIF SAPI=apache2handler` |
| A5 DocumentRoot → `public` | ✅ | + `AllowOverride All` |
| A6 Apache listen `127.0.0.1:8000` | ✅ | Perbaikan tambahan: `SRVROOT`, `mod_rewrite`, `DirectoryIndex index.php` |
| A7 Ganti artisan serve → Apache | ✅ | **754 ms → ~55 ms per request** |
| A8 Script autostart/watchdog | ✅ | `start-erp-server.cmd` + `ensure-erp-running.ps1` kini mengelola Apache, service tunnel `Cloudflared` (honicel-erp), dan tunnel lama `erp-baru` |
| A8.1 Apache sebagai Windows Service | ⏳ **Belum** | Jalankan `scripts\install-apache-service.cmd` **klik kanan → Run as administrator** (sekali saja). Tanpa ini Apache hidup lewat watchdog saat login |
| Domain | ✅ | `APP_URL` → `https://honicel-erp.my.id` |
| Test suite | ✅ | `tests/bootstrap.php` (baru) menonaktifkan config cache **hanya saat test berjalan** lalu memulihkannya otomatis — tanpa ini config cache membuat test memakai database produksi. **148 test lulus** dengan production cache aktif |

**Bagian B (MySQL) belum dikerjakan** — menunggu kriteria B1.

---

## 0. Arsitektur Sekarang

| Komponen | Kondisi saat ini |
|---|---|
| Domain publik (utama) | `https://honicel-erp.my.id` |
| Domain lama | `https://nasikotaksidoarjo.my.id` (tunnel `erp-baru` — masih aktif) |
| TLS/HTTPS | Ditangani **Cloudflare Tunnel** (outbound, tidak buka port 80/443) |
| Tunnel utama | Service Windows **`Cloudflared`** (token tunnel, auto-start) → `http://127.0.0.1:8000` |
| Tunnel lama | `cloudflared` → config `C:\Users\<user>\.cloudflared\erp-baru.yml` → `http://127.0.0.1:8000` |
| Web server | **Apache 2.4.71 (Laragon)** listen `127.0.0.1:8000` — menggantikan `artisan serve` |
| PHP | Laragon **PHP 8.4.29 TS** — **OPcache AKTIF** di `apache2handler` (CLI `php artisan` tetap `C:\php84` 8.4.28) |
| Database | **SQLite** — `database/database.sqlite` |
| Cache framework | `php artisan optimize` (jalankan ulang tiap update kode) |
| Autostart | `scripts\ensure-erp-running.ps1` (watchdog: cek 8000 + 2 tunnel, hidupkan ulang bila mati) |
| Scheduler | `scripts\run-erp-scheduler.cmd` (Scheduled Task "Honicel ERP Scheduler") |

**Prinsip migrasi:** tunnel Cloudflare, domain, HTTPS, watchdog, dan
semua URL publik **tidak berubah** — Apache mengambil alih **port 8000**
sehingga konfigurasi tunnel tetap utuh.

---

# BAGIAN A — Pindah ke Apache (Laragon)

## A1. Tujuan

- ✅ Melayani **banyak request bersamaan** (artisan serve = 1 pada satu waktu)
- ✅ Gzip compression, keep-alive, konfigurasi produksi sungguhan
- ✅ Fondasi siap bila kelak pindah ke MySQL/Linux

## A2. Backup dulu (wajib)

```powershell
cd D:\erp-laravel-honicel
C:\php84\php.exe artisan backup:database
```

- File backup masuk `storage/app/backups/erp-<tanggal>.sqlite`
- Salin juga manual `database\database.sqlite` ke lokasi aman
- (Backup ini juga jadi **jalur rollback** — lihat A10)

## A3. Install Laragon + PHP 8.4

1. Unduh **Laragon Full** dari <https://laragon.org/download>, install
   (mis. ke `C:\laragon`)
2. Buka Laragon → menu **PHP → Version** → pilih **8.4.x**
   - Laragon mengunduh PHP-nya otomatis
   - Kalau tidak tersedia: unduh manual dari
     <https://windows.php.net/download/> versi
     **`php-8.4.x-Win32-vs16-x64-ts.zip`** — **WAJIB yang `ts`
     (Thread Safe)** karena dipakai Apache mod_php — lalu extract ke
     `C:\laragon\bin\php\` (Laragon mendeteksi otomatis)
3. Pastikan **bukan** memakai PHP `C:\php84` untuk Apache — Laragon
   memakai PHP miliknya sendiri; keduanya boleh hidup berdampingan
   (CLI `artisan` tetap bisa memakai `C:\php84`)

> **Syarat PHP:** ≥ 8.2 (Laravel 12). Cek di Laragon:
> **Web → phpinfo()** → cari `pdo_sqlite`, `fileinfo`, `mbstring`,
> `openssl`, `dom` — biasanya sudah aktif bawaan.

## A4. Aktifkan OPcache di PHP Laragon ⚠️

PHP Laragon **terpisah** dari `C:\php84` — OPcache yang tadi diaktifkan
**tidak ikut**. Ulangi di `php.ini` milik PHP Laragon:

1. Cari lokasi `php.ini` PHP Laragon (lihat `phpinfo()` →
   *Loaded Configuration File*). Bila belum ada, salin
   `php.ini-development` → `php.ini` (di folder PHP tersebut)
2. Buka `php.ini`, lalu ubah/buat baris berikut (hapus tanda `;`):

   ```ini
   zend_extension=opcache

   [opcache]
   opcache.enable=1
   opcache.enable_cli=1
   opcache.interned_strings_buffer=16
   opcache.max_accelerated_files=20000
   ```

3. **Jangan** set `opcache.validate_timestamps=0` — biarkan default
   (1) supaya perubahan kode tetap terbaca otomatis (±2 detik)

## A5. Document Root → folder `public` aplikasi

1. Laragon → menu **Web → Document Root** → pilih:
   ```
   D:\erp-laravel-honicel\public
   ```
2. Pastikan **mod_rewrite** aktif dan `AllowOverride All`
   (bawaan Laragon biasanya sudah — dibuktikan `.htaccess` Laravel
   berfungsi)
3. Uji rewrite: `http://127.0.0.1:8000/admin` harus tampil halaman
   login (bukan 404)

## A6. Apache mendengarkan port 8000

Karena tunnel Cloudflare menunjuk `127.0.0.1:8000`, Apache harus
memakai port itu:

1. Buka `C:\laragon\bin\apache\apache-2.4.xx\conf\httpd.conf`
2. Cari `Listen 80` → ganti menjadi:
   ```apache
   Listen 127.0.0.1:8000
   ```
   (hanya localhost — akses publik tetap lewat tunnel)
3. Simpan

> **Alternatif (opsi B):** biarkan Apache di port 80, lalu ubah
> `C:\Users\<user>\.cloudflared\erp-baru.yml` →
> `service: http://127.0.0.1:80` dan restart service cloudflared.
> Lebih "standar" tapi menyentuh config tunnel — opsi utama di atas
> lebih minim risiko.

## A7. Stop artisan serve lama → start Apache → uji

1. **Matikan** proses `artisan serve` yang lama (jendela terminalnya,
   atau dari Task Manager akhiri proses `php.exe` yang menjalankan
   `artisan serve` / `php -S ...:8000`)
   > ⚠️ Jangan jalankan `artisan serve` dan Apache **bersamaan** —
   > bentrok port 8000.
2. Laragon → **Start all** (Apache menyala)
3. Uji bertahap:
   ```powershell
   # Lokal (harus 200)
   Invoke-WebRequest http://127.0.0.1:8000/admin/login -UseBasicParsing

   # Publik (lewat tunnel — harus 200)
   Invoke-WebRequest https://honicel-erp.my.id/admin/login -UseBasicParsing
   ```
4. Verifikasi OPcache benar-benar dipakai Apache — buat sementara
   `D:\erp-laravel-honicel\public\_cek.php`:
   ```php
   <?php
   $s = function_exists('opcache_get_status') ? opcache_get_status(false) : false;
   echo 'OPcache='.($s ? 'AKTIF' : 'MATI').' SAPI='.php_sapi_name();
   ```
   Buka `http://127.0.0.1:8000/_cek.php` → harus `OPcache=AKTIF
   SAPI=apache2handler` → **hapus filenya** setelah selesai.

## A8. Sesuaikan script autostart & watchdog

### A8.1 — Jadikan Apache Windows Service (disarankan)

Supaya Apache hidup otomatis saat server reboot (tanpa menunggu login),
daftarkan sebagai service — **sekali saja**:

👉 Jalankan `scripts\install-apache-service.cmd` dengan
**klik kanan → Run as administrator**

(Atau manual via Command Prompt as Administrator:)

```bat
C:\laragon\bin\apache\httpd-2.4.71-261112-Win64-VS18\bin\httpd.exe -k install
net start Apache2.4
```

> Tanpa service pun aplikasi tetap jalan — watchdog akan memulai
> Apache saat login. Service hanya mempercepat hidupnya setelah reboot.

> Nama service bisa dicek di `services.msc` (cari "Apache").

### A8.2 — `scripts\start-erp-server.cmd`

Ganti isi file menjadi (karena server sudah berupa service):

```bat
@echo off
net start Apache2.4 >nul 2>&1
if errorlevel 1 (
    C:\laragon\bin\apache\apache-2.4.xx\bin\httpd.exe
)
```

### A8.3 — `scripts\ensure-erp-running.ps1` (watchdog)

Cek `http://127.0.0.1:8000/admin/login` **tetap berlaku** (tidak
diubah). Yang diganti hanya **blok restart** — bukan lagi menjalankan
`artisan serve`, melakukan salah satu:

```powershell
# Bila Apache sudah service:
Start-Service -Name 'Apache2.4'
```

### A8.4 — Scheduler

`scripts\run-erp-scheduler.cmd` **tidak perlu diubah** — scheduler
memakai PHP CLI (`C:\php84`), tidak tergantung Apache.

## A9. Checklist verifikasi akhir

- [ ] `http://127.0.0.1:8000/admin/login` → HTTP 200
- [ ] `https://honicel-erp.my.id/admin/login` → HTTP 200
- [ ] OPcache = AKTIF di `phpinfo()` Apache (A4)
- [ ] Login berhasil, buka menu Stok Barang Jadi, Surat Jalan, laporan
- [ ] Cetak PDF Surat Jalan jalan
- [ ] Scheduler jalan (`run-erp-scheduler.cmd`)
- [ ] Watchdog jalan (`ensure-erp-running.ps1`) — uji dengan matiin
      Apache sejenak, lihat apakah hidup lagi
- [ ] `C:\php84\php.exe artisan backup:database` tetap jalan

## A10. Rollback (bila ada masalah)

1. Stop Apache: `net stop Apache2.4` (atau tombol Stop di Laragon)
2. Kembalikan `scripts\start-erp-server.cmd` ke isi semula:
   ```bat
   @echo off
   cd /d "%~dp0.."
   set "PHP=php"
   if exist "C:\php84\php.exe" set "PHP=C:\php84\php.exe"
   "%PHP%" artisan serve --host=127.0.0.1 --port=8000
   ```
3. Jalankan `start-erp-server.cmd` → server lama hidup lagi
4. Data tidak tersentuh sama sekali oleh migrasi ini (SQLite tetap)

---

# BAGIAN B — Persiapan Pindah ke MySQL (kapan pun)

> Bagian ini **belum dikerjakan** — cukup disiapkan saat waktunya tiba.

## B1. Kapan waktunya pindah?

Pindah kalau sudah kena **salah satu**:

1. 👥 **> 10–15 user aktif menulis bersamaan** (SQLite hanya mengizinkan
   satu penulis pada satu waktu → mulai antre)
2. 🗄️ File database **> 1 GB** (jarang tercapai untuk ERP ini)
3. 🌐 Butuh akses database dari aplikasi/server lain

> Volume data sendiri bukan alasan — SQLite tahan jutaan baris.

## B2. Install MySQL

- **Cara termudah:** Laragon → menu **Database → MySQL → Install**,
  lalu **Start**
- Cek ekstensi `pdo_mysql` aktif di PHP Laragon (`phpinfo()` →
  cari `pdo_mysql`). Bila belum: hapus `;` pada `extension=pdo_mysql`
  di `php.ini`, restart Apache

Buat database & pastikan collation sama dengan Laravel:

```sql
CREATE DATABASE erp_honicel CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

## B3. Ubah `.env`

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=erp_honicel
DB_USERNAME=root
DB_PASSWORD=<password-MySQL-anda>
```

Lalu **wajib bersihkan cache config**:

```powershell
C:\php84\php.exe artisan optimize:clear
```

## B4. Buat schema baru di MySQL

```powershell
C:\php84\php.exe artisan migrate --force
```

> `--force` karena `APP_ENV=production`. Ini membuat **28 tabel kosong**
> di MySQL (schema standar Laravel — aman).

## B5. Pindah data SQLite → MySQL

**Backup dulu (jalur rollback):**

```powershell
C:\php84\php.exe artisan backup:database
Copy-Item database\database.sqlite D:\backup\database-sqlite-sebelum-mysql.sqlite
```

**Cara pindah:** jalankan per tabel **sesuai urutan foreign key**
(parent dulu), mempertahankan nilai `id` apa adanya:

```
units, roles, permissions, role_has_permissions, model_has_roles,
users, customers, suppliers, production_lines, machines,
core_cell_factors, materials, products,
quotations → quotation_items → sales_orders → sales_order_items
→ customer_purchase_orders (…) → purchase_orders → purchase_order_items
→ work_orders → work_order_materials → production_logs
→ delivery_orders → delivery_order_items → invoices
→ stock_movements, material_rolls, activity_log, sessions, cache, migrations
```

- Alat: script PHP kecil (PDO SQLite baca semua baris → PDO MySQL
  tulis, `INSERT` dengan `id` eksplisit) — **bisa saya kerjakan saat
  waktunya**, atau tool eksternal bila diinginkan
- Setelah insert id eksplisit, counter `AUTO_INCREMENT` MySQL otomatis
  menyesuaikan ke `max(id)+1`
- Hitung baris tiap tabel **sebelum (SQLite) dan sesudah (MySQL)**
  harus sama persis

## B6. Ganti mekanisme backup

Command `backup:database` sekarang menyalin **file** SQLite — tidak
berlaku untuk MySQL. Ganti dengan salah satu:

- **Opsi 1:** `mysqldump` (tersedia di Laragon: `bin\mysql\...`) —
  modifikasi `app/Console/Commands/BackupDatabase.php` untuk
  memanggil `mysqldump` bila `DB_CONNECTION=mysql`
- **Opsi 2:** pakai paket siap pakai `spatie/laravel-backup`

## B7. Verifikasi setelah pindah

- [ ] `SELECT COUNT(*)` per tabel = identik dengan SQLite
- [ ] Login, buat Quotation → SO → Surat Jalan → kirim, cek stok FG
- [ ] Laporan (aging AR/AP, downtime, export Excel) jalan
- [ ] `artisan backup:database` (versi MySQL) jalan
- [ ] Scheduler & watchdog tetap jalan

**Rollback:** kembalikan `.env` ke SQLite (koneksi lama tidak
diubah/dihapus), `php artisan optimize:clear`, aplikasi langsung
kembali seperti sediakala.

## B8. Catatan teknis

| Topik | Keterangan |
|---|---|
| Collation | `utf8mb4_unicode_ci` = case-insensitive — nomor dokumen (`DO/…`, `SUP/…`) ditulis konsisten huruf besar, aman |
| Enum | Kolom `enum` Laravel didukung penuh di MySQL |
| JSON | Kolom `json` (mis. `calc_snapshot`, `machine_data`) aman — SQLite text → MySQL JSON |
| Tanggal | Format ISO standar, aman |
| Kode aplikasi | **Tidak ada kode yang terikat SQLite** — hanya `BackupDatabase` yang perlu disesuaikan (B6) |
| Downtime | Migrasi penuh (B2–B7) realistis **±30 menit di jam sepi** |

---

## Pertanyaan Umum

**Q: Apakah sekarang wajib pindah MySQL?**
Tidak. SQLite sudah cukup dan justru lebih sederhana selama user belum
ramai (kriteria B1).

**Q: Apakah install Laragon berarti harus pakai MySQL?**
Tidak — cukup **Apache + PHP-nya** saja; modul MySQL tidak usah
dijalankan selama masih memakai SQLite.

**Q: Apakah `artisan serve` masih dipakai setelah Apache aktif?**
Tidak untuk penyajian web. `php artisan` (CLI: migrate, backup, test)
tetap dipakai dari terminal seperti biasa.
