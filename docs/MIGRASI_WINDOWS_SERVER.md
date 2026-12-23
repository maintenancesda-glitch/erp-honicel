# Panduan Migrasi Honicel ERP ke Komputer Server (Windows Server)

> Dokumen ini menjelaskan cara memindahkan **Honicel ERP** (Laravel 12 + FilamentPHP v3)
> dari komputer kerja saat ini ke sebuah komputer server ber-OS **Windows Server**,
> termasuk pemindahan database SQLite, upload storage, autostart, tunnel Cloudflare,
> dan checklist uji cutover.
>
> Ditulis dalam Bahasa Indonesia. Semua perintah memakai **PowerShell** atau **CMD**,
> bukan bash.
>
> **Mulai dari sini:** `docs/TAHAPAN_PINDAH_SERVER_APACHE.md` berisi urutan
> tahapan ringkas (checklist) untuk pindah ke komputer server Apache — dokumen
> ini adalah referensi manual lengkapnya.

---

## 1. Ringkasan Arsitektur yang Dipakai

Aplikasi ini **tidak** memakai IIS/Apache. Yang berjalan di server hanya tiga hal:

| Proses | Perintah | Port |
|---|---|---|
| Web server PHP | `php artisan serve --host=127.0.0.1 --port=8000` | 8000 (localhost saja) |
| Tunnel Cloudflare | `cloudflared tunnel --config ...\erp-baru.yml run erp-baru` | keluar (outbound) |
| Scheduler (cron pengganti) | `php artisan schedule:run` tiap 1 menit | — |

Domain publik `https://nasikotaksidoarjo.my.id` diarahkan oleh tunnel Cloudflare ke
`http://127.0.0.1:8000`. Jadi **tidak perlu membuka port 80/443 di firewall** dan
tidak perlu IP publik statis.

Skrip yang sudah tersedia di folder `scripts/`:

| Skrip | Fungsi |
|---|---|
| `setup-server-baru.cmd` | **Setup satu kali klik** di komputer BARU: Apache + PHP + service + tunnel (lihat `docs/SETUP_SERVER_BARU.md`) |
| `start-erp-server.cmd` | Menjalankan `artisan serve` di 127.0.0.1:8000 |
| `start-erp-tunnel.cmd` | Menjalankan tunnel `erp-baru` |
| `start-erp-all.cmd` | Menjalankan keduanya (untuk uji manual) |
| `run-erp-scheduler.cmd` | Menjalankan `schedule:run`, log ke `storage/logs/scheduler.log` |
| `ensure-erp-running.ps1` | Watchdog: cek server + tunnel, hidupkan ulang bila mati |
| `install-autostart.ps1` | Memasang shortcut Startup (tanpa jendela) |
| `run-hidden.vbs` | Menjalankan skrip di atas tanpa memunculkan jendela CMD |

> **Catatan skala:** `artisan serve` adalah PHP built-in server. Untuk ~14 user
> internal ini sudah memadai. Jika suatu saat butuh trafik lebih besar atau ingin
> tanpa proses manual, lihat **Bagian 13 (Opsi IIS + FastCGI)**.

---

## 2. Prasyarat di Server Baru

> **Cara cepat:** semua langkah instalasi di bagian ini (PHP, Apache, ekstensi,
> service, tunnel) bisa dikerjakan **satu kali klik** dengan
> `scripts\setup-server-baru.cmd` (klik kanan → Run as administrator).
> Petunjuk lengkapnya di **`docs/SETUP_SERVER_BARU.md`**. Tabel di bawah tetap
> berguna sebagai acuan manual / troubleshooting.

| Komponen | Versi | Catatan |
|---|---|---|
| Windows Server | 2016 / 2019 / 2022 | 64-bit |
| PHP | 8.4.x (Thread Safe / NTS) | Dipasang di `C:\php84` agar sama dengan PC lama |
| Composer | 2.x | `composer.phar` boleh ditaruh di root proyek |
| Git for Windows | terbaru | Untuk `git clone` & update |
| cloudflared | terbaru | `C:\Program Files (x86)\cloudflared\cloudflared.exe` |
| Node.js | **tidak wajib di server** | Asset Vite (`public/build`) di-build di PC lama lalu disalin |
| Ruang disk | ± 2 GB | Proyek + vendor + upload + backup |

### 2.1 Ekstensi PHP yang wajib aktif

Edit `C:\php84\php.ini`, hapus tanda `;` di depan baris berikut:

```ini
extension=curl
extension=fileinfo
extension=gd
extension=intl
extension=mbstring
extension=openssl
extension=pdo_sqlite
extension=sqlite3
extension=zip
extension=bcmath
```

> **Penting:** aplikasi ini memakai **SQLite**, bukan MySQL. `pdo_mysql` **tidak
> dibutuhkan**. Jangan tergoda mengikuti `.env.example` yang masih menulis MySQL.

Sekalian setel:

```ini
date.timezone = Asia/Jakarta
memory_limit = 256M
upload_max_filesize = 20M
post_max_size = 24M
max_execution_time = 120
```

Verifikasi:

```powershell
C:\php84\php.exe -v
C:\php84\php.exe -m | Select-String "pdo_sqlite|sqlite3|gd|intl|zip|bcmath|fileinfo"
```

### 2.2 Tambahkan PHP & Composer ke PATH (opsional tapi memudahkan)

```powershell
[Environment]::SetEnvironmentVariable(
  "Path",
  $env:Path + ";C:\php84",
  "Machine"
)
```

Buka PowerShell baru, lalu cek `php -v` dan `composer -V`.

---

## 3. Menyiapkan Kode Aplikasi di Server

### 3.1 Clone repository

```powershell
cd C:\
mkdir erp
cd C:\erp
git clone https://github.com/maintenancesda-glitch/erp-honicel.git
cd erp-honicel
```

> Jika server tidak boleh akses GitHub, copy seluruh folder proyek dari PC lama
> **tanpa** `vendor`, `node_modules`, `.env`, dan `storage/logs/*`, lalu lewati
> langkah `git clone`.

### 3.2 Install dependency

```powershell
composer install --no-dev --optimize-autoloader
```

### 3.3 Salin asset build dari PC lama

Folder `public/build` **di-ignore oleh git**, jadi tidak ikut ter-clone. Dari PC lama:

```powershell
# di PC lama
npm run build
```

Lalu salin folder `public\build` ke server (via share network, RDP clipboard, atau
USB) ke `C:\erp\erp-honicel\public\build`.

Cek hasilnya: harus ada `public\build\manifest.json`.

### 3.4 Symlink storage

```powershell
C:\php84\php.exe artisan storage:link
```

---

## 4. Memindahkan Data (Database & Upload)

Ini bagian paling kritis. **Jangan** menjalankan `migrate:fresh` atau `db:seed`
di server baru — keduanya akan menghapus/menimpa data produksi.

### 4.1 File yang harus disalin dari PC lama

| Dari PC lama | Ke server | Keterangan |
|---|---|---|
| `database\database.sqlite` | `C:\erp\erp-honicel\database\database.sqlite` | **Seluruh data ERP** |
| `storage\app\` | `C:\erp\erp-honicel\storage\app\` | Upload bukti transfer, lampiran, backup |
| `storage\app\public\` | idem | File publik (jika ada) |
| `.env` | `C:\erp\erp-honicel\.env` | Konfigurasi (lihat Bagian 5) |
| `public\build\` | `C:\erp\erp-honicel\public\build\` | Asset Vite |
| `public\images\` | `C:\erp\erp-honicel\public\images\` | Logo & gambar statis |

Jangan salin `storage\framework\*` dan `storage\logs\*` — akan dibuat ulang otomatis
dan hanya membawa cache/log lama yang bikin bingung.

### 4.2 Cara menyalin database dengan aman

Agar tidak ada transaksi setengah jadi saat penyalinan:

1. Di PC lama, **hentikan sementara** server (`scripts\start-erp-server.cmd` yang
   sedang jalan ditutup), **atau** jalankan backup resmi:
   ```powershell
   C:\php84\php.exe artisan backup:database
   ```
   Hasilnya di `storage\app\backups\erp-YYYYmmdd-HHMMSS.sqlite`.
2. Salin file `.sqlite` tersebut ke server, lalu ubah namanya menjadi
   `database\database.sqlite`.
3. Baru nyalakan kembali server lama (atau matikan permanen setelah cutover berhasil).

### 4.3 Izin folder

```powershell
cd C:\erp\erp-honicel
icacls storage /grant "IIS_IUSRS:(OI)(CI)M" /T
icacls bootstrap\cache /grant "IIS_IUSRS:(OI)(CI)M" /T
```

Jika aplikasi dijalankan sebagai user Windows biasa (bukan IIS), cukup pastikan user
tersebut punya akses tulis ke `storage` dan `bootstrap\cache`.

---

## 5. Konfigurasi `.env` di Server

Salin `.env` dari PC lama (paling aman: semua setelan sudah benar), lalu sesuaikan
beberapa nilai:

```env
APP_NAME="Honicel ERP"
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:....            # HARUS SAMA dengan PC lama, jangan di-generate ulang
APP_URL=https://nasikotaksidoarjo.my.id

APP_LOCALE=id
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=id_ID

LOG_CHANNEL=stack
LOG_LEVEL=warning              # PC lama: debug (terlalu berisik di server)

DB_CONNECTION=sqlite
# DB_DATABASE dibiarkan kosong = memakai database/database.sqlite
# Jika ingin path absolut, gunakan garis miring:
# DB_DATABASE=C:/erp/erp-honicel/database/database.sqlite

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_SECURE_COOKIE=true     # karena diakses via HTTPS
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax

CACHE_STORE=database
QUEUE_CONNECTION=sync
MAIL_MAILER=log
```

> **Kenapa `APP_KEY` wajib sama?** Session, cookie terenkripsi, dan beberapa data
> terenkripsi memakai kunci ini. Kalau diganti, semua user harus login ulang
> (tidak fatal) tetapi data yang terenkripsi lama bisa tidak terbaca.
> Cek dengan `C:\php84\php.exe artisan key:show` di PC lama, bandingkan dengan server.

### 5.1 Optimasi cache

```powershell
C:\php84\php.exe artisan optimize:clear
C:\php84\php.exe artisan optimize
C:\php84\php.exe artisan filament:optimize
C:\php84\php.exe artisan permission:cache-reset
```

Ulangi blok ini **setiap kali** `.env` atau config diubah.

> **Catatan Windows — cache view.** `artisan optimize` ikut menjalankan
> `view:cache`. Di Windows, nama file compiled view yang ditulis `view:cache`
> (memakai `realpath`, semua backslash) berbeda dengan nama yang dicari saat
> runtime (memakai gabungan `FileViewFinder`, separator campuran), sehingga
> hasilnya tidak pernah terbaca dan seluruh view dikompilasi ulang pada
> request berikutnya. Balapan kompilasi itu memunculkan error
> `rename(...): Access is denied` → HTTP 500 pada `livewire/update`.
>
> Perbaikannya sudah tertanam di aplikasi
> (`App\View\NormalizedCompiledPathBladeCompiler` didaftarkan di
> `AppServiceProvider`), jadi `artisan optimize` aman dijalankan seperti
> biasa. Jangan menghapus binding `blade.compiler` tersebut.

---

## 6. Uji Jalan Manual Sebelum Autostart

```powershell
cd C:\erp\erp-honicel
C:\php84\php.exe artisan serve --host=127.0.0.1 --port=8000
```

Buka browser di server: `http://127.0.0.1:8000/admin` → login.
Jika gagal, cek `storage\logs\laravel.log` sebelum lanjut.

Setelah login berhasil, jalankan tunnel di jendela kedua:

```powershell
scripts\start-erp-tunnel.cmd
```

Buka `https://nasikotaksidoarjo.my.id/admin` dari komputer lain (HP juga boleh).
Kalau 200 dan bisa login → lanjut ke autostart.

Hentikan kedua proses manual tersebut (`Ctrl+C`) sebelum memasang autostart,
supaya tidak ada dua proses di port yang sama.

---

## 7. Memindahkan Konfigurasi Tunnel Cloudflare

Konfigurasi tunnel ada di profile user, **bukan** di folder proyek:

```
C:\Users\<user>\.cloudflared\erp-baru.yml
C:\Users\<user>\.cloudflared\<TUNNEL-ID>.json
```

1. Salin folder `.cloudflared` dari PC lama ke `C:\Users\<user-server>\.cloudflared`.
2. Pastikan path di `erp-baru.yml` menunjuk ke port yang benar:
   ```yaml
   tunnel: <TUNNEL-ID>
   credentials-file: C:\Users\<user-server>\.cloudflared\<TUNNEL-ID>.json
   ingress:
     - hostname: nasikotaksidoarjo.my.id
       service: http://127.0.0.1:8000
     - service: http_status:404
   ```
3. Uji: `cloudflared tunnel --config $env:USERPROFILE\.cloudflared\erp-baru.yml run erp-baru`

### Opsi A — Tunnel sebagai Windows Service (disarankan)

```powershell
cloudflared service install
```

Service otomatis jalan saat boot, tanpa perlu login. Namun **tidak ada watchdog**
untuk PHP, jadi tetap butuh Task Scheduler untuk server (Bagian 8).

> Catatan: `cloudflared service install` memakai konfigurasi default
> `C:\Windows\System32\config\systemprofile\.cloudflared\`. Jika tunnel tidak mau
> naik, jalankan `cloudflared --config <path>\erp-baru.yml service install`.

### Opsi B — Tunnel dijalankan watchdog (sama seperti PC lama)

Biarkan `ensure-erp-running.ps1` yang menghidupkan ulang tunnel. Lebih sederhana,
tapi baru jalan setelah user login.

> **Jangan pakai keduanya sekaligus.** Dua konektor untuk tunnel yang sama akan
> membuat Cloudflare membagi trafik dan membingungkan saat troubleshooting.

---

## 8. Autostart di Windows Server

Windows Server biasanya dipakai tanpa user login permanen, jadi **Scheduled Task**
lebih tepat daripada folder Startup. `install-autostart.ps1` memasang shortcut
Startup — itu hanya cocok kalau server memang selalu login otomatis.

### 8.1 Task watchdog (server PHP + tunnel)

Jalankan PowerShell **sebagai Administrator**:

```powershell
$root = "C:\erp\erp-honicel"
$action = New-ScheduledTaskAction `
    -Execute "wscript.exe" `
    -Argument "//B //Nologo `"$root\scripts\run-hidden.vbs`" `"$root\scripts\ensure-erp-running.ps1`"" `
    -WorkingDirectory $root
$trigger = New-ScheduledTaskTrigger -AtStartup
$trigger.Repetition = (New-ScheduledTaskTrigger -Once -At (Get-Date) `
    -RepetitionInterval (New-TimeSpan -Minutes 5)).Repetition
$principal = New-ScheduledTaskPrincipal -UserId "SYSTEM" -LogonType ServiceAccount -RunLevel Highest
$settings = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries `
    -StartWhenAvailable -MultipleInstances IgnoreNew

Register-ScheduledTask -TaskName "Honicel ERP Watchdog" `
    -Action $action -Trigger $trigger -Principal $principal -Settings $settings -Force
```

Uji tanpa menunggu 5 menit:

```powershell
Start-ScheduledTask -TaskName "Honicel ERP Watchdog"
Start-Sleep 30
Get-Content C:\erp\erp-honicel\storage\logs\watchdog.log -Tail 20
```

### 8.2 Task scheduler Laravel (backup harian 01:00)

```powershell
$root = "C:\erp\erp-honicel"
$action = New-ScheduledTaskAction -Execute "$root\scripts\run-erp-scheduler.cmd" -WorkingDirectory $root
$trigger = New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(1) `
    -RepetitionInterval (New-TimeSpan -Minutes 1)
$principal = New-ScheduledTaskPrincipal -UserId "SYSTEM" -LogonType ServiceAccount -RunLevel Highest
$settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -MultipleInstances IgnoreNew

Register-ScheduledTask -TaskName "Honicel ERP Scheduler" `
    -Action $action -Trigger $trigger -Principal $principal -Settings $settings -Force
```

`schedule:run` akan menjalankan `backup:database` setiap hari pukul **01:00
Asia/Jakarta** (lihat `routes/console.php`). Backup tersimpan di
`storage\app\backups\` dan otomatis dipangkas setelah 14 hari.

### 8.3 Jika ingin server hidup sebelum user login

Kedua task di atas memakai `SYSTEM`, jadi sudah jalan tanpa login. Tapi ingat:
`ensure-erp-running.ps1` membaca `$env:USERPROFILE` untuk file `erp-baru.yml`.
Saat dijalankan sebagai `SYSTEM`, `USERPROFILE` = `C:\Windows\system32\config\systemprofile`.

Solusi: **pilih salah satu**

- Pakai `cloudflared service install` untuk tunnel, dan ubah watchdog agar tidak
  mengurus tunnel (hapus bagian `--- 2` dan `--- 3`), **atau**
- Salin folder `.cloudflared` ke `C:\Windows\system32\config\systemprofile\.cloudflared`.

### 8.4 Jangan lupa: PC lama harus berhenti

Setelah server baru terbukti jalan, **matikan autostart di PC lama**:

```powershell
Remove-Item "$env:APPDATA\Microsoft\Windows\Start Menu\Programs\Startup\Honicel ERP.lnk"
Unregister-ScheduledTask -TaskName "Honicel ERP Watchdog" -Confirm:$false
```

Dua mesin yang menjalankan tunnel `erp-baru` bersamaan = trafik terbagi dan data
bisa terasa "hilang" karena user mendarat di database yang berbeda.

---

## 9. Firewall & Keamanan Server

- **Jangan** membuka port 8000 ke internet. Server hanya listen di `127.0.0.1`.
- **Jangan** membuka port 80/443 (tunnel memakai koneksi keluar).
- Izinkan hanya **RDP 3389** dari jaringan kantor / IP admin, atau lebih baik pakai VPN.
- Aktifkan Windows Update otomatis dan Windows Defender.
- Batasi jumlah user yang bisa RDP (Remote Desktop Users).
- Ganti password user ERP yang lemah. Perhatian: seeder masih memakai default
  `password`; walau saat ini 0 user memakainya, jangan pernah jalankan
  `db:seed` di server produksi.
- Temuan audit keamanan (termasuk IDOR pada endpoint PDF) masih terbuka —
  lihat `docs/AUDIT_KEAMANAN_TUNNEL.md` sebelum mengekspos aplikasi lebih luas.

---

## 10. Checklist Cutover

### Sebelum hari-H
- [ ] PHP 8.4 + ekstensi terpasang dan lolos `php -m`
- [ ] Repo ter-clone, `composer install --no-dev -o` sukses
- [ ] `public\build\manifest.json` ada
- [ ] `.env` lengkap, `APP_KEY` **sama** dengan PC lama
- [ ] Uji login lokal `http://127.0.0.1:8000/admin` berhasil
- [ ] `php artisan optimize` + `filament:optimize` bersih
- [ ] Backup PC lama dijalankan (`artisan backup:database`)

### Hari-H (hentikan PC lama dulu)
- [ ] Hentikan server & tunnel di PC lama
- [ ] Salin `database.sqlite` terbaru ke server
- [ ] Salin `storage\app\` terbaru
- [ ] Jalankan `artisan optimize:clear` lalu `artisan optimize`
- [ ] Nyalakan tunnel / watchdog
- [ ] Buka domain dari luar → login → buka beberapa modul

### Verifikasi fungsi
- [ ] Login `admin@honicel.co.id`
- [ ] Dashboard tampil, logo & tema benar
- [ ] Daftar Material / Product / Supplier muncul dengan data lama
- [ ] Buat 1 Quotation → cetak PDF
- [ ] Buka laporan OEE / Rekap Produksi / Analisa Downtime (hanya admin, supervisor, manager)
- [ ] Upload lampiran (bukti transfer) berhasil dan bisa dibuka
- [ ] Cek `storage\logs\watchdog.log` dan `scheduler.log` terisi
- [ ] Tunggu 01:00 (atau jalankan manual `artisan backup:database`) → file backup muncul

### Rollback (jika gagal)
1. Hentikan task di server baru.
2. Nyalakan kembali PC lama (`scripts\start-erp-all.cmd`).
3. Data yang dibuat di server baru setelah cutover harus disalin balik manual
   (database + `storage\app`) — karena itu **lakukan cutover di luar jam kerja**
   dan umumkan ke user bahwa input akan ditutup sementara.

---

## 11. Update Aplikasi Setelah Server Berjalan

```powershell
cd C:\erp\erp-honicel
C:\php84\php.exe artisan down        # mode maintenance (pesan ke user)
git pull origin main
composer install --no-dev --optimize-autoloader
C:\php84\php.exe artisan migrate --force
C:\php84\php.exe artisan optimize:clear
C:\php84\php.exe artisan optimize
C:\php84\php.exe artisan filament:optimize
C:\php84\php.exe artisan up
```

Jika ada perubahan tampilan (CSS/JS), build asset di PC yang punya Node.js lalu
salin ulang `public\build`.

---

## 12. Troubleshooting

| Gejala | Penyebab umum | Solusi |
|---|---|---|
| `could not find driver` (sqlite) | `pdo_sqlite` belum aktif | Edit `php.ini`, restart PHP |
| `No application encryption key` | `APP_KEY` kosong | Salin dari PC lama, bukan generate baru |
| 500 setelah update | config cache basi | `artisan optimize:clear` lalu `optimize` |
| 500 di `livewire/update`, log `rename(...views\*.tmp): Access is denied` | balapan kompilasi view karena hasil `view:cache` tidak terbaca runtime (Windows) | Jalankan `artisan optimize` (binding `blade.compiler` di `AppServiceProvider` sudah menormalkan path), lalu refresh halaman |
| `Vite manifest not found` | `public/build` belum disalin | Build di lokal, salin folder |
| Domain 502/1033 | tunnel hidup, PHP mati | Cek `watchdog.log`, cek port 8000 |
| Domain menampilkan data lama | dua mesin jalan bersamaan | Matikan autostart PC lama |
| Login berhasil lalu logout sendiri | `SESSION_SECURE_COOKIE`/`APP_URL` salah | Pastikan HTTPS + `APP_URL` sesuai domain |
| PDF error / gambar hilang | `gd` belum aktif | Aktifkan `extension=gd` |
| `Permission denied` tulis log | ACL `storage` kurang | `icacls storage /grant ...` |
| Watchdog tidak jalan tanpa login | dijalankan sebagai user, bukan SYSTEM | Daftarkan Scheduled Task dengan `-Principal SYSTEM` |
| Backup tidak muncul | Task Scheduler belum terpasang | Pasang task Bagian 8.2 |

Log yang perlu dicek (urut prioritas):

```
storage\logs\laravel.log
storage\logs\watchdog.log
storage\logs\serve-8000.err.log
storage\logs\cloudflared-erp.log
storage\logs\scheduler.log
```

---

## 13. Opsi Lanjutan: IIS + FastCGI

Dipakai hanya jika nanti butuh:

- trafik lebih besar / banyak user bersamaan,
- tidak ingin ada proses PHP yang di-watchdog,
- ingin HTTPS langsung tanpa Cloudflare.

Garis besar:

1. Install **IIS** + **CGI** feature (`Web-Server`, `Web-CGI`).
2. Install **URL Rewrite** module.
3. Daftarkan PHP sebagai FastCGI handler:
   ```powershell
   C:\Windows\System32\inetsrv\appcmd.exe set config -section:system.webServer/fastCgi `
     /+"[fullPath='C:\php84\php-cgi.exe',arguments='',maxInstances='16',idleTimeout='300',activityTimeout='30',requestTimeout='90',instanceMaxRequests='1000',protocol='NamedPipe',flushNamedPipe='False']" /commit:apphost
   ```
4. Buat site dengan **physical path** ke `C:\erp\erp-honicel\public`.
5. Import `public\.htaccess` ke `web.config` (URL Rewrite).
6. Beri ACL `IIS_IUSRS` ke `storage` dan `bootstrap\cache`.
7. Ubah `erp-baru.yml` → `service: http://127.0.0.1:80` (atau port site IIS).
8. Hapus Task "Honicel ERP Watchdog" untuk bagian server, atau ubah
   `ensure-erp-running.ps1` agar tidak lagi memeriksa port 8000.

Alternatif lebih sederhana daripada IIS: **FrankenPHP** atau **Nginx for Windows**
sebagai reverse proxy ke `artisan serve`. Untuk skala sekarang keduanya belum perlu.

---

## 14. Catatan Khusus Proyek Ini

- **Database: SQLite.** `artisan backup:database` **hanya** bekerja untuk SQLite.
  Jika suatu saat pindah ke MySQL, perintah backup ini akan menolak jalan dan
  harus diganti dengan `mysqldump`.
- **Session & cache memakai database.** Jangan hapus `database.sqlite` saat deploy;
  itu menghapus session, cache, dan seluruh data bisnis sekaligus.
- **`public/build` di-ignore git.** Selalu ingat menyalinnya.
- **`trustProxies(at: '*')`** sudah diset di `bootstrap/app.php`, jadi skema HTTPS
  dari Cloudflare terbaca benar. Tidak perlu diubah untuk server baru.
- **Filament login throttle** 5 percobaan. Jangan panik kalau setelah salah
  password beberapa kali login terkunci sementara.
- **Seeder `DatabaseSeeder` masih memakai password default `password`.** Jangan
  dijalankan di produksi.
- **IDOR endpoint PDF** (`app/Http/Controllers/PdfController.php`) masih terbuka.
  Siapa pun yang tahu URL PDF bisa mengunduh dokumen milik orang lain.

---

## 15. Referensi

- Laravel deployment: https://laravel.com/docs/12.x/deployment
- Filament optimization: https://filamentphp.com/docs/3.x/panel-configuration
- Cloudflare Tunnel (Windows service): https://developers.cloudflare.com/cloudflare-one/connections/connect-networks/
- PHP on Windows: https://www.php.net/manual/en/install.windows.php
- IIS + FastCGI: https://learn.microsoft.com/en-us/iis/configuration/system.webserver/fastcgi/

---

> **Dibuat:** 14 Desember 2026
> **Proyek:** Honicel ERP — Manufaktur Honeycomb Paper
> **Stack:** Laravel 12 + FilamentPHP v3 + SQLite + Cloudflare Tunnel
> **Asal migrasi:** PC kerja (Windows) → Windows Server
