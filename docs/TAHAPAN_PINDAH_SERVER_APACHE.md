# Tahapan Pindah Komputer Server Apache

> Runbook langkah demi langkah untuk memindahkan ERP Honicel dari komputer lama
> ke komputer server **baru** yang memakai Apache + PHP (port `127.0.0.1:8000`,
> domain `https://honicel-erp.my.id` lewat tunnel Cloudflare).
>
> Dokumen terkait:
> - `docs/SETUP_SERVER_BARU.md` — script setup satu kali klik + script pengosongan dokumen
> - `docs/MIGRASI_WINDOWS_SERVER.md` — panduan migrasi manual lengkap (15 bagian)
>
> Terakhir diperbarui: 23 Desember 2026

---

## 0. Ringkasan Target

| | |
|---|---|
| Web server | Apache 2.4.72 (Apache Lounge, VS18) — **bukan** IIS |
| PHP | 8.4.29 Thread Safe x64, terpasang di `C:\erp-honicel\php` |
| Port | `127.0.0.1:8000` (IIS tetap di 80, tidak bentrok) |
| Document root | `<folder project>\public` |
| Database | SQLite di `<folder project>\database\database.sqlite` |
| Domain | `https://honicel-erp.my.id` lewat service Windows `Cloudflared` |
| Service Windows | `Apache2.4` (start otomatis), `Cloudflared` (opsional) |
| Folder project | default `D:\erp-laravel-honicel` |

**Prinsip utama:** semua tahapan dijalankan **berurutan**. Jangan melompat ke
Tahap 7 (cut-over domain) sebelum Tahap 6 (verifikasi lokal) lulus.

---

## 1. Daftar File yang Harus Ikut Pindah

### Wajib

| Dari komputer lama | Keterangan |
|---|---|
| `.env` | Konfigurasi; **`APP_KEY` harus sama persis** |
| `database\database.sqlite` | Seluruh data ERP |
| `public\build\` | Asset Vite (CSS/JS) |
| `public\.htaccess` | Rewrite rule Laravel |
| `public\images\` | Logo & gambar statis |
| `storage\app\` | Upload bukti transfer, lampiran, `backups\` |
| `vendor\` | Dependency Composer (atau jalankan `composer install`) |
| `bootstrap\cache\` | Kosongkan dulu, boleh dibuat ulang |
| `scripts\` | Script setup, pengosongan, autostart |
| `docs\` | Dokumentasi |

### Tidak usah dipindah

| Folder | Alasan |
|---|---|
| `node_modules\` | Hanya untuk build asset |
| `storage\framework\` | Cache view sesi — dibuat ulang otomatis |
| `storage\logs\` | Log lama hanya membingungkan |
| `tests\`, `.git\` | Opsional; `.git` berguna bila mau `git pull` di server |
| File Excel kerja | Bukan bagian aplikasi |

---

## 2. Tahap 0 — Perencanaan (di komputer lama)

- [ ] Tentukan jadwal **di luar jam kerja** (input user ditutup sementara).
- [ ] Pastikan komputer baru punya **akses Administrator** dan koneksi internet
      (script mengunduh PHP, Apache, VC++ Redistributable, cloudflared).
- [ ] Catat port yang dipakai: `netstat -ano | findstr :8000` — port 8000 harus
      bebas di komputer baru.
- [ ] Ambil token tunnel Cloudflare (lihat `SETUP_SERVER_BARU.md` bagian 5).
- [ ] **Backup database komputer lama:**

  ```powershell
  cd D:\erp-laravel-honicel
  C:\erp-honicel\php\php.exe artisan backup:database
  ```

  Hasil: `storage\app\backups\erp-YYYYmmdd-HHMMSS.sqlite`.

- [ ] Salin juga folder `storage\app\backups\` ke media lain sebagai backup
      off-site (opsional, disarankan).

---

## 3. Tahap 1 — Siapkan Komputer Baru

- [ ] OS: Windows Server 64-bit (IIS boleh sudah terpasang — tidak masalah).
- [ ] Nama folder project ditentukan, misalnya `D:\erp-laravel-honicel`.
- [ ] Port 8000 bebas.
- [ ] Tidak ada proses Apache/IIS yang memakai 8000:
      `netstat -ano | findstr :8000`.

---

## 4. Tahap 2 — Salin Folder Project

Salin **seluruh folder project** dari komputer lama ke komputer baru, misalnya
dengan external disk, `robocopy`, atau share jaringan:

```powershell
# Contoh dengan robocopy (dari komputer LAMA, jalankan sebagai Administrator)
robocopy D:\erp-laravel-honicel D:\erp-laravel-honicel /E /XD node_modules .git storage\framework storage\logs
```

Pastikan file wajib ada (lihat bagian 1). Cek cepat:

```powershell
cd D:\erp-laravel-honicel
Test-Path .env                          # harus True
Test-Path database\database.sqlite      # harus True
Test-Path public\build\manifest.json    # harus True
Test-Path vendor\autoload.php           # harus True
Test-Path public\.htaccess              # harus True
```

> **Penting — `.env`:** salin apa adanya dari komputer lama, terutama `APP_KEY`.
> Jangan generate ulang key (data terenkripsi lama jadi tidak terbaca).

---

## 5. Tahap 3 — Jalankan Script Setup Satu Klik

Di komputer baru:

```
1. Klik kanan  scripts\setup-server-baru.cmd  ->  Run as administrator
2. Tunggu sampai muncul tulisan "SETUP SELESAI"
```

Atau dari PowerShell bila perlu parameter:

```powershell
# dasar
.\scripts\setup-server-baru.ps1

# sekali jalan: setup + kosongkan dokumen Pembelian & Penjualan
.\scripts\setup-server-baru.ps1 -FreshData

# dengan token tunnel
.\scripts\setup-server-baru.ps1 -CloudflareTokenFile 'C:\token.txt'

# tanpa tunnel (dipasang belakangan)
.\scripts\setup-server-baru.ps1 -SkipTunnel
```

Yang dikerjakan script (langkah 1/8 – 8/8):

| # | Langkah |
|---|---|
| 1 | Pra-pemeriksaan: Administrator, file wajib, port 8000 bebas |
| 2 | Visual C++ Redistributable (bila `vcruntime140.dll` belum ada) |
| 3 | Unduh + ekstrak PHP 8.4.29 TS x64, buat `php.ini` (ekstensi Laravel + OPcache) |
| 4 | Unduh + ekstrak Apache 2.4.72, patch `httpd.conf` (port 8000, document root, rewrite, PHP module) |
| 5 | Tambah PHP ke PATH, salin DLL dependensi ke folder `bin` Apache, uji `httpd -t` |
| 6 | `icacls` storage & bootstrap/cache, (opsional) kosongkan dokumen, `php artisan optimize` |
| 7 | Daftarkan service `Apache2.4` (start otomatis), uji HTTP lokal → harus **200 OK** |
| 8 | Unduh `cloudflared`, daftarkan service `Cloudflared` (bila token diberikan) |

Script **aman dijalankan ulang** (idempotent): langkah yang sudah selesai akan dilewati.

- [ ] Muncul `SETUP SELESAI`.
- [ ] `Get-Service Apache2.4` → `Running`.

---

## 6. Tahap 4 — Sinkronkan Data Terakhir (Cut-over Data)

Script setup memakai `database.sqlite` yang sudah Anda salin di Tahap 2.
Bila ada jeda antara menyalin dan setup, ulangi sinkronisasi data:

1. **Hentikan dulu** server di komputer lama (tutup `start-erp-server.cmd`,
   atau berhentikan service Apache-nya) supaya tidak ada transaksi setengah jadi.
2. Jalankan backup resmi di komputer lama:

   ```powershell
   C:\erp-honicel\php\php.exe artisan backup:database
   ```

3. Salin file `.sqlite` hasil backup ke komputer baru, lalu **rename** menjadi:

   ```
   <folder project>\database\database.sqlite
   ```

4. Salin ulang `storage\app\` (lampiran, upload, backups).
5. Bersihkan & bangun ulang cache di komputer baru:

   ```powershell
   cd <folder project>
   C:\erp-honicel\php\php.exe artisan optimize:clear
   C:\erp-honicel\php\php.exe artisan optimize
   C:\erp-honicel\php\php.exe artisan filament:optimize
   C:\erp-honicel\php\php.exe artisan permission:cache-reset
   ```

> ⚠ **Jangan pernah** menjalankan `migrate:fresh` atau `db:seed` di komputer
> baru — keduanya menghapus/menimpa data produksi.

> ⚠ **Cache config mengabaikan `.env`.** Bila `bootstrap\cache\config.php`
> ada, perubahan `.env` **tidak dibaca** sampai Anda menjalankan
> `artisan config:clear` (atau `optimize:clear`). Selalu bersihkan cache setiap
> kali `.env` diubah.

---

## 7. Tahap 5 — (Opsional) Kosongkan Dokumen Transaksi

Bila komputer baru harus mulai dengan **data transaksi nol** (stok dan roll
tetap; SPK serta laporan produksi ikut dikosongkan):

```powershell
# satu klik (ada konfirmasi + backup dulu)
scripts\kosongkan-transaksi.cmd

# atau otomatis bersama setup
.\scripts\setup-server-baru.ps1 -FreshData
```

Detail tabel yang dihapus/dipertahankan: `SETUP_SERVER_BARU.md` bagian 8.

- [ ] Backup otomatis terbentuk sebelum pengosongan.
- [ ] Nomor dokumen berikutnya mulai `0001`.

---

## 8. Tahap 6 — Verifikasi Lokal (sebelum cut-over domain)

```powershell
# 1. Service harus Running
Get-Service Apache2.4, Cloudflared

# 2. Lokal harus 200
(Invoke-WebRequest http://127.0.0.1:8000/admin/login -UseBasicParsing).StatusCode

# 3. OPcache aktif
C:\erp-honicel\php\php.exe -i | Select-String 'opcache.enable =>'

# 4. Ekstensi wajib
C:\erp-honicel\php\php.exe -m
```

Checklist fungsi:

- [ ] Login `admin@honicel.co.id` berhasil.
- [ ] Dashboard tampil, logo & tema benar.
- [ ] Data Master (Material / Product / Supplier / Customer) muncul.
- [ ] Buat 1 Quotation → cetak PDF.
- [ ] Laporan produksi / OEE / Downtime terbuka.
- [ ] Upload lampiran (bukti transfer) berhasil dan bisa dibuka.
- [ ] `storage\logs\laravel.log` tidak berisi error baru.

---

## 9. Tahap 7 — Pindahkan Tunnel & Cut-over Domain

> Token tunnel hanya boleh hidup di **satu komputer**. Dua mesin berebut token
> → tunnel flapping / domain tidak stabil.

1. [ ] **Hentikan `Cloudflared` di komputer LAMA:**

   ```powershell
   net stop Cloudflared
   ```

2. [ ] Pastikan service `Cloudflared` di komputer **baru** sudah Running
   (dibuat oleh script setup saat Tahap 3, bila token diberikan).

   Bila belum:

   ```powershell
   C:\erp-honicel\cloudflared.exe service install <TOKEN>
   Start-Service Cloudflared
   ```

3. [ ] Tunggu ±30 detik, lalu tes dari luar:

   ```powershell
   (Invoke-WebRequest https://honicel-erp.my.id/admin/login -UseBasicParsing).StatusCode
   ```

4. [ ] Login via domain, buka beberapa modul.

---

## 10. Tahap 8 — Setelah Berjalan (harian & update)

### Backup harian

Backup database dijadwalkan (lihat `MIGRASI_WINDOWS_SERVER.md` bagian 8.2),
atau jalankan manual kapan saja:

```powershell
C:\erp-honicel\php\php.exe artisan backup:database
```

### Update aplikasi

```powershell
cd <folder project>
C:\erp-honicel\php\php.exe artisan down
git pull origin main
composer install --no-dev --optimize-autoloader
C:\erp-honicel\php\php.exe artisan migrate --force
C:\erp-honicel\php\php.exe artisan optimize:clear
C:\erp-honicel\php\php.exe artisan optimize
C:\erp-honicel\php\php.exe artisan filament:optimize
C:\erp-honicel\php\php.exe artisan up
```

> Bila ada perubahan tampilan (CSS/JS), build asset di komputer yang punya
> Node.js lalu salin ulang `public\build`.

---

## 11. Tahap 9 — Rollback (bila gagal)

1. Hentikan service di komputer baru: `Stop-Service Apache2.4, Cloudflared`.
2. Nyalakan kembali komputer lama (`scripts\start-erp-all.cmd`).
3. Data yang **dibuat di komputer baru** setelah cut-over harus disalin balik
   manual (database + `storage\app\`) — karena itu lakukan cut-over di luar
   jam kerja dan umumkan ke user bahwa input ditutup sementara.

---

## 12. Jangan Lakukan

| Larangan | Alasan |
|---|---|
| `migrate:fresh` / `db:seed` di server baru | Menghapus/menimpa data produksi |
| Meng-generate ulang `APP_KEY` | Session & data terenkripsi lama tidak terbaca |
| Menjalankan tunnel di **dua** komputer bersamaan | Token hanya untuk satu mesin |
| Menghapus binding `blade.compiler` (`NormalizedCompiledPathBladeCompiler`) | Menyebabkan error 500 `livewire/update` di Windows |
| Menyalin `storage\framework` & `storage\logs` | Cache/log lama membingungkan & bisa bentrok |
| Mengubah `.env` tanpa `config:clear` | `bootstrap\cache\config.php` membuat `.env` diabaikan |
| Menjalankan pengosongan dokumen tanpa backup | Data hilang permanen; script sudah memaksa backup lebih dulu |

---

## 13. Troubleshooting Ringkas

| Gejala | Solusi |
|---|---|
| `GAGAL: Harus dijalankan sebagai Administrator` | Klik kanan → **Run as administrator** |
| `GAGAL: Port 8000 sudah dipakai proses lain` | `netstat -ano \| findstr :8000`, hentikan prosesnya |
| `GAGAL: File wajib hilang: ...` | Salin ulang folder project (bagian 1) |
| Halaman 500 / *Unable to load dynamic library* | Cek `C:\erp-honicel\apache\logs\error_log` |
| `httpd -t` gagal (*module could not be found*) | Jalankan ulang setup (langkah 5 mengulang salin DLL) |
| Domain tidak muncul, lokal jalan | Tunnel belum pasang / dua mesin berebut token |
| Data `.env` tidak berlaku | `C:\erp-honicel\php\php.exe artisan config:clear` lalu `optimize` |
| IIS kehilangan port 80 | Script hanya memakai 8000; cek `netstat -ano \| findstr :80` |

Daftar troubleshooting lengkap: `SETUP_SERVER_BARU.md` bagian 7.
