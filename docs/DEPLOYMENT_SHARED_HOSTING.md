# Panduan Deploy Honicel ERP ke Shared Hosting

> Dokumen ini berisi rencana deploy lengkap, detail, dan mudah dimengerti untuk aplikasi
> **Honicel ERP** (Laravel 12 + FilamentPHP v3) ke shared hosting (cPanel / DirectAdmin / dsb).
> Ditulis dalam Bahasa Indonesia.

---

## 1. Ringkasan Prasyarat

| Komponen | Minimum | Rekomendasi |
|---|---|---|
| PHP | 8.2 | 8.3+ |
| MySQL | 8.0 | 8.0+ (utf8mb4_unicode_ci) |
| Composer | 2.x | latest |
| Node.js | 18 LTS | 20 LTS |
| NPM | 9+ | 10+ |
| Disk space | 500 MB | 1 GB+ (untuk asset & log) |
| Memory limit PHP | 128 MB | 256 MB+ |
| Max execution time | 60s | 120s+ |

### Ekstensi PHP yang harus aktif (cek di cPanel → Select PHP Version)

- `pdo_mysql`
- `mysqli`
- `mbstring`
- `openssl`
- `tokenizer`
- `xml`
- `ctype`
- `json`
- `bcmath`
- `fileinfo`
- `gd` (untuk dompdf / image)
- `curl`
- `zip` (untuk composer)
- `intl` (opsional, untuk format tanggal)

> **Catatan:** Mayoritas shared hosting sudah mengaktifkan ekstensi ini secara default. Jika ada yang belum,
> aktifkan manual di menu **Select PHP Version** (cPanel) atau **PHP Configuration** (DirectAdmin).

---

## 2. Persiapan Lokal (sebelum upload)

### 2.1 Build Asset Frontend (Vite)

Karena shared hosting biasanya tidak memiliki Node.js, asset harus di-build di komputer lokal:

```bash
# di folder proyek lokal
npm install
npm run build
```

Hasil build akan muncul di folder `public/build/` (berisi `manifest.json` + file JS/CSS).

### 2.2 Optimasi Composer (tanpa dev-dependencies)

```bash
composer install --no-dev --optimize-autoloader
```

### 2.3 Cache Konfigurasi & Route (opsional, untuk performa)

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

> **Penting:** Jangan lupa `php artisan config:clear` sebelum edit `.env` di hosting,
> atau hapus cache `bootstrap/cache/*.php` manual.

### 2.4 Bersihkan File yang Tidak Perlu Diupload

Hapus / jangan upload:
- `node_modules/`
- `tests/`
- `storage/logs/*` (kecuali `.gitignore`)
- `database/database.sqlite` (jika ada)
- `.env` (buat baru di hosting)
- `vendor/` (upload via FTP atau install di hosting — lihat bagian 4)

> **Rekomendasi:** Jika hosting mendukung SSH/terminal, install `vendor/` langsung di hosting
> (lebih aman & lebih cepat). Jika tidak, upload folder `vendor/` via FTP (besar, ~100MB).

---

## 3. Struktur Folder di Shared Hosting

Shared hosting umumnya menggunakan `public_html/` sebagai document root.
Laravel membutuhkan `public/` sebagai document root. Ada 2 pendekatan:

### Opsi A — Subdomain / Addon Domain (REKOMENDASI)

Buat subdomain `erp.namadomain.com` atau addon domain yang document root-nya langsung ke
folder `public/` proyek Laravel. Ini cara paling bersih & aman.

```
/home/username/
└── honicel-erp/          ← folder proyek Laravel (di luar public_html)
    ├── app/
    ├── bootstrap/
    ├── config/
    ├── database/
    ├── public/           ← document root subdomain
    ├── resources/
    ├── routes/
    ├── storage/
    ├── vendor/
    ├── .env
    └── artisan
```

Di cPanel: **Domains → Addon Domains** → set Document Root ke `/home/username/honicel-erp/public`.

### Opsi B — Subfolder di public_html (jika tidak bisa buat subdomain)

Jika hanya bisa upload ke `public_html/`, buat struktur berikut:

```
/home/username/public_html/
├── honicel-erp/          ← seluruh proyek Laravel (kecuali public/)
│   ├── app/
│   ├── bootstrap/
│   ├── config/
│   ├── ...
│   └── vendor/
└── public/               ← isi dari folder public/ Laravel
    ├── index.php         ← edit path-nya
    ├── build/
    └── images/
```

Edit `public/index.php` (yang di `public_html/public/`):

```php
<?php
// ...
require __DIR__.'/../honicel-erp/vendor/autoload.php';
$app = require_once __DIR__.'/../honicel-erp/bootstrap/app.php';
// ...
```

Dan edit `public_html/public/.htaccess` (jika perlu) untuk rewrite ke folder public.

> **Catatan:** Opsi B kurang aman karena file sensitif (`.env`, `vendor/`) bisa terakses publik
> jika konfigurasi `.htaccess` salah. Gunakan Opsi A jika memungkinkan.

---

## 4. Upload File ke Hosting

### 4.1 Via cPanel File Manager (untuk hosting kecil)

1. Compress proyek lokal menjadi `.zip` (tanpa `node_modules/`, `tests/`, `.env`)
2. Upload via **File Manager → Upload**
3. Extract di folder tujuan (`/home/username/honicel-erp/`)
4. Pindahkan isi folder `public/` ke document root jika pakai Opsi B

### 4.2 Via FTP / SFTP (FileZilla, WinSCP)

- Host: `ftp.namadomain.com` atau IP server
- Username & Password dari cPanel
- Upload seluruh folder proyek ke `/home/username/honicel-erp/`
- Upload asset `public/build/` ke document root

### 4.3 Via SSH (jika tersedia — REKOMENDASI)

```bash
# di terminal hosting (SSH)
cd /home/username
git clone https://github.com/username/honicel-erp.git honicel-erp
cd honicel-erp
composer install --no-dev --optimize-autoloader
```

> **Catatan:** Pastikan `git` tersedia di hosting. Tidak semua shared hosting menyediakan SSH.

---

## 5. Konfigurasi `.env` di Hosting

Buat file `.env` di root proyek (copy dari `.env.example`), lalu sesuaikan:

```env
APP_NAME="Honicel ERP"
APP_ENV=production
APP_KEY=                      # generate via php artisan key:generate
APP_DEBUG=false
APP_URL=https://erp.namadomain.com

APP_LOCALE=id
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=id_ID

LOG_CHANNEL=stack
LOG_STACK=single
LOG_DEPRECATIONS_CHANNEL=null
LOG_LEVEL=error

DB_CONNECTION=mysql
DB_HOST=localhost             # atau 127.0.0.1 / db host dari hosting
DB_PORT=3306
DB_DATABASE=nama_database     # buat di cPanel → MySQL Databases
DB_USERNAME=user_database    # buat di cPanel
DB_PASSWORD=password_database

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=false
SESSION_PATH=/
SESSION_DOMAIN=null

BROADCAST_CONNECTION=log
FILESYSTEM_DISK=local
QUEUE_CONNECTION=database

CACHE_STORE=database
CACHE_PREFIX=

MAIL_MAILER=smtp
MAIL_HOST=smtp.namadomain.com   # atau smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=email@namadomain.com
MAIL_PASSWORD=password_email
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS="noreply@namadomain.com"
MAIL_FROM_NAME="Honicel ERP"

VITE_APP_NAME="Honicel ERP"
```

### Langkah generate APP_KEY via SSH/terminal hosting:

```bash
cd /home/username/honicel-erp
php artisan key:generate
```

Jika tidak ada SSH, generate key di lokal lalu copy ke `.env`:

```bash
# di lokal
php artisan key:generate --show
# output: base64:xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
# copy ke .env hosting: APP_KEY=base64:xxxxxxxx...
```

---

## 6. Setup Database MySQL di cPanel

### 6.1 Buat Database & User

1. Login cPanel → **MySQL® Databases**
2. Buat database baru: `honicel_erp` (cPanel akan prefix dengan username, misal `username_honicel_erp`)
3. Buat user database: `honicel_user` dengan password kuat
4. **Add User to Database** → pilih user & database → centang **ALL PRIVILEGES** → Make Changes

### 6.2 Import / Migrate Skema

**Opsi A — Via SSH (jika tersedia):**

```bash
cd /home/username/honicel-erp
php artisan migrate --force
php artisan db:seed --force
```

**Opsi B — Via phpMyAdmin (jika tidak ada SSH):**

1. Export database lokal (SQLite/MySQL) ke `.sql`
2. Login cPanel → **phpMyAdmin**
3. Pilih database → **Import** → upload file `.sql`

> **Catatan:** Jika pakai SQLite lokal, konversi ke MySQL dulu atau jalankan migration di hosting.
> Untuk migration di hosting tanpa SSH, bisa gunakan **Terminal** di cPanel (jika tersedia).

### 6.3 Permission Folder Storage

Shared hosting sering gagal karena permission folder `storage/` dan `bootstrap/cache/`:

```bash
# via SSH
chmod -R 775 storage
chmod -R 775 bootstrap/cache
```

Jika tidak ada SSH, set permission via **File Manager → Change Permissions**:
- `storage/` → 775 (recursive)
- `bootstrap/cache/` → 775 (recursive)

---

## 7. Konfigurasi Web Server

### 7.1 Apache (.htaccess di folder public/)

Pastikan file `public/.htaccess` sudah ada (bawaan Laravel). Isinya:

```apache
<IfModule mod_rewrite.c>
    <IfModule mod_negotiation.c>
        Options -MultiViews -Indexes
    </IfModule>

    RewriteEngine On

    # Handle Authorization Header
    RewriteCond %{HTTP:Authorization} .
    RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]

    # Redirect Trailing Slashes If Not A Folder...
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_URI} (.+)/$
    RewriteRule ^ %1 [L,R=301]

    # Send Requests To Front Controller...
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^ index.php [L]
</IfModule>
```

### 7.2 Nginx (jika hosting pakai Nginx)

Pastikan konfigurasi server block:

```nginx
server {
    listen 80;
    server_name erp.namadomain.com;
    root /home/username/honicel-erp/public;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.2-fpm.sock;
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

### 7.3 Force HTTPS (opsional tapi disarankan)

Tambahkan di `.htaccess` (folder public/):

```apache
# Force HTTPS
RewriteCond %{HTTPS} off
RewriteRule ^(.*)$ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]
```

---

## 8. Optimasi Performa di Production

### 8.1 Cache Laravel

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
```

### 8.2 Optimasi Autoloader

```bash
composer dump-autoload --optimize --no-dev
```

### 8.3 Queue Worker (jika ada background job)

Shared hosting biasanya tidak mendukung queue worker persisten. Gunakan:

```env
QUEUE_CONNECTION=sync
```

Atau gunakan cron job untuk menjalankan queue:

```bash
# crontab di cPanel
* * * * * cd /home/username/honicel-erp && php artisan queue:work --stop-when-empty >> /dev/null 2>&1
```

### 8.4 Scheduled Tasks (Cron)

Jika ada scheduled command, tambahkan di cPanel → **Cron Jobs**:

```bash
* * * * * cd /home/username/honicel-erp && php artisan schedule:run >> /dev/null 2>&1
```

---

## 9. Filament Shield — Role & Permission di Production

Karena `filament-shield` terinstall, pastikan:

1. **Publish asset Filament:**

```bash
php artisan filament:assets
```

2. **Clear cache permission:**

```bash
php artisan permission:cache-reset
```

3. **Jika role/permission tidak muncul**, jalankan ulang seeder:

```bash
php artisan db:seed --class=DatabaseSeeder --force
```

> **Catatan:** Seeder sekarang idempoten (menggunakan `firstOrCreate`), aman dijalankan ulang.

---

## 10. Troubleshooting Umum

### Error 500 (Internal Server Error)

- Cek `storage/logs/laravel.log`
- Pastikan permission `storage/` dan `bootstrap/cache/` = 775
- Pastikan `APP_KEY` sudah diisi di `.env`
- Pastikan `.htaccess` ada di folder `public/`

### "No application encryption key has been specified"

```bash
php artisan key:generate
```

### "Access denied for user" (Database)

- Cek `DB_USERNAME`, `DB_PASSWORD`, `DB_DATABASE` di `.env`
- Pastikan user database punya akses ke database (cPanel → MySQL Databases → Add User to Database)

### "Class 'PDO' not found" / "could not find driver"

- Aktifkan ekstensi `pdo_mysql` di cPanel → Select PHP Version

### "Vite manifest not found"

- Pastikan folder `public/build/` sudah diupload
- Jalankan `npm run build` di lokal, lalu upload hasilnya

### "419 Page Expired" (CSRF)

- Pastikan `APP_URL` di `.env` sesuai dengan domain aktual
- Clear cache: `php artisan config:clear`

### "Permission denied" saat upload file

- Set permission folder `storage/` ke 775 (recursive)
- Cek owner file (harus sama dengan user hosting)

### Logo / gambar tidak muncul

- Pastikan `public/images/logo-honicel-transparent.png` sudah diupload
- Cek path di `AdminPanelProvider.php`: `->brandLogo(asset('images/logo-honicel-transparent.png'))`

---

## 11. Checklist Deploy (Step-by-Step)

### Sebelum Upload
- [ ] `npm install && npm run build` (build asset Vite)
- [ ] `composer install --no-dev --optimize-autoloader`
- [ ] `php artisan config:cache && php artisan route:cache && php artisan view:cache`
- [ ] Hapus `node_modules/`, `tests/`, `.env`, `database/database.sqlite`
- [ ] Compress proyek menjadi `.zip`

### Di Hosting
- [ ] Buat database MySQL + user di cPanel
- [ ] Upload & extract proyek ke `/home/username/honicel-erp/`
- [ ] Set document root ke folder `public/` (subdomain/addon domain)
- [ ] Buat file `.env` dari template, isi semua konfigurasi
- [ ] Generate `APP_KEY` (via SSH atau manual)
- [ ] Set permission `storage/` dan `bootstrap/cache/` ke 775
- [ ] Jalankan migration: `php artisan migrate --force`
- [ ] Jalankan seeder: `php artisan db:seed --force`
- [ ] Publish asset Filament: `php artisan filament:assets`
- [ ] Reset permission cache: `php artisan permission:cache-reset`
- [ ] Clear & rebuild cache: `php artisan config:cache && php artisan route:cache && php artisan view:cache`
- [ ] Test login dengan akun `admin@honicel.co.id` / `password`
- [ ] Verifikasi logo & warna tema muncul
- [ ] Verifikasi semua modul bisa diakses

### Pasca-Deploy
- [ ] Ubah password default semua akun (terutama admin)
- [ ] Set `APP_DEBUG=false` (sudah di `.env`)
- [ ] Aktifkan HTTPS (SSL certificate)
- [ ] Backup database pertama kali
- [ ] Dokumentasikan kredensial hosting

---

## 12. Backup & Maintenance

### Backup Database (via cPanel)

1. cPanel → **phpMyAdmin** → pilih database → **Export** → **Go**
2. Simpan file `.sql` di komputer / cloud storage

### Backup File (via cPanel)

1. cPanel → **File Manager** → select folder proyek → **Compress** → download `.zip`

### Update Aplikasi (setelah perubahan kode)

```bash
# via SSH di hosting
cd /home/username/honicel-erp
git pull origin main          # jika pakai git
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan filament:assets
```

Jika tidak ada SSH, upload file yang berubah via FTP, lalu jalankan migration via Terminal cPanel.

---

## 13. Catatan Khusus Honicel ERP

### Fitur yang membutuhkan ekstensi PHP tambahan

| Fitur | Ekstensi | Keterangan |
|---|---|---|
| PDF (Quotation, SPK, Invoice, PO) | `gd`, `mbstring` | Barryvdh DomPDF |
| Excel (export/import) | `zip`, `xml` | Maatwebsite Excel |
| Activity Log | `pdo_mysql` | Spatie Activitylog |
| Filament Shield | `pdo_mysql` | Role & Permission |

### File yang harus diupload (selain vendor/)

| Folder/File | Keterangan |
|---|---|
| `public/build/` | Asset Vite (JS/CSS) — **wajib** |
| `public/images/` | Logo Honicel — **wajib** |
| `storage/` | Upload, cache, log — **wajib** (set permission 775) |
| `bootstrap/cache/` | Cache Laravel — **wajib** (set permission 775) |
| `.env` | Konfigurasi — **buat baru di hosting** |

### Port & URL

- URL lokal: `http://127.0.0.1:8123/admin`
- URL production: `https://erp.namadomain.com/admin`
- Login default: `admin@honicel.co.id` / `password` (ganti setelah deploy!)

---

## 14. Kontak & Referensi

- **Dokumentasi Laravel:** https://laravel.com/docs/12.x
- **Dokumentasi Filament:** https://filamentphp.com/docs/3.x
- **Dokumentasi Filament Shield:** https://github.com/bezhanSalleh/filament-shield
- **Dokumentasi cPanel:** https://docs.cpanel.net/

---

> **Dibuat:** 2 Desember 2026
> **Proyek:** Honicel ERP — Manufaktur Honeycomb Paper
> **Stack:** Laravel 12 + FilamentPHP v3 + MySQL 8.0
