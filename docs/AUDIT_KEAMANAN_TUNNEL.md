# Audit Keamanan Sebelum Akses Lewat Tunnel

Dokumen ini mencatat hasil audit keamanan aplikasi Honicel ERP sebelum dibuka
ke internet lewat tunnel (ngrok/cloudflared/custom domain). Audit dilakukan
dengan membaca konfigurasi yang **benar-benar aktif** di server, bukan asumsi
dari file contoh.

Tanggal audit: 14 Desember 2026
Lingkungan: `APP_ENV=production`, `APP_URL=https://nasikotaksidoarjo.my.id`

---

## Ringkasan

| Aspek | Status | Catatan |
|---|---|---|
| Mode produksi & debug | **Aman** | `APP_DEBUG=false`, `APP_KEY` terisi, stack trace tidak tampil |
| Login & throttle | **Aman** | Filament membatasi 5 percobaan; tidak ada registrasi publik |
| Session & cookie | **Aman, perlu 1 setelan** | `http_only` dan `same_site` benar; `secure` masih kosong |
| Otorisasi dokumen PDF | **Bermasalah** | Bisa diakses semua user yang login (IDOR) |
| Otorisasi halaman | **Aman** | Laporan OEE/rekap/downtime dibatasi role; User Resource khusus `super_admin` |
| Password awal user | **Perlu kedisiplinan** | Seeder memakai `password` untuk user baru |
| Jejak audit | **Sebagian** | Activity log aktif di 5 model, belum di Invoice/PO |
| Backup | **Belum ada** | Tidak ada paket backup otomatis |
| 2FA | **Belum ada** | Opsional, disarankan untuk admin/manager |

---

## 1. Yang sudah aman

- **Mode produksi.** `APP_ENV=production` dan `APP_DEBUG=false` sehingga pesan
  error tidak menampilkan stack trace, query, atau isi `.env`. `APP_KEY` sudah
  terisi (sesi dan data terenkripsi Laravel berfungsi).
- **Login Filament.** `vendor/filament/filament/src/Pages/Auth/Login.php`
  memanggil `rateLimit(5)`, jadi percobaan login dibatasi dan diberi notifikasi
  saat terkunci. Tidak ada route registrasi maupun lupa password publik;
  akun hanya dibuat admin lewat menu User.
- **Middleware route.** Seluruh route PDF, label QR, dan gambar QR di
  `routes/web.php` berada dalam grup `['web', 'auth']`, jadi tidak ada dokumen
  yang bisa diunduh tanpa login.
- **Cookie sesi.** `SESSION_HTTP_ONLY=true` (tidak bisa dibaca JavaScript),
  `SESSION_SAME_SITE=lax`, driver `database` (bukan file), `bcrypt` 12 rounds.
- **Deteksi HTTPS di balik tunnel.** `bootstrap/app.php` sudah memanggil
  `trustProxies(at: '*')`, sehingga skema `https` dan host asli dari tunnel
  terbaca dan URL aset tidak jatuh ke `http://localhost`.
- **Jejak audit.** Paket `spatie/laravel-activitylog` aktif di model `Material`,
  `ProductionLog`, `Quotation`, `StockMovement`, dan `WorkOrder`
  (72 entri tercatat di database lokal).
- **Pembatasan menu.** Halaman OEE Produksi, Rekap Produksi, dan Analisa
  Downtime hanya untuk `super_admin`, `supervisor`, dan `manager`
  (`app/Filament/Concerns/HasReportAccess.php`), termasuk blokir 403 saat URL
  dibuka langsung. `UserResource` hanya untuk `super_admin`.

---

## 2. Temuan utama: dokumen PDF bisa dibuka lintas role (IDOR)

**Tingkat risiko: tinggi** (setelah dibuka lewat tunnel)

`app/Http/Controllers/PdfController.php` hanya dilindungi middleware `auth`.
Tidak ada pemeriksaan izin per dokumen, sehingga setiap user yang berhasil
login — misalnya akun produksi — dapat membuka dokumen apa pun dengan menebak
ID yang berurutan:

```
/quotations/{id}/pdf
/work-orders/{id}/pdf
/production-logs/{id}/pdf
/delivery-orders/{id}/pdf
/invoices/{id}/pdf
/purchase-orders/{id}/pdf
/customer-purchase-orders/{id}/pdf
/supplier-delivery-memos/{id}/pdf
/production-logs/{id}/label
/production-logs/{id}/label.pdf
/production-logs/{id}/qr.svg
```

Dampak: harga jual di PO customer, harga beli di PO supplier, dan nilai invoice
bisa dienumerasi oleh akun berhak rendah. Di jaringan lokal risikonya kecil;
lewat tunnel risikonya nyata.

**Perbaikan yang disarankan:** tambahkan pemeriksaan policy di setiap method
(`$this->authorize('view', $model)` atau `abort_unless(Resource::canView($model), 403)`),
lalu tambahkan tes yang memastikan role tanpa izin mendapat 403.

Status: **belum dikerjakan** (menunggu persetujuan).

---

## 3. Setelan yang harus dirapikan sebelum tunnel dibuka

| Item | Kondisi sekarang | Saran | Alasan |
|---|---|---|---|
| `SESSION_SECURE_COOKIE` | kosong | `true` | Tunnel sudah HTTPS; cookie tidak boleh ikut terkirim lewat HTTP |
| `LOG_LEVEL` | `debug` | `warning` | Level debug berpotensi menulis isi request/data ke `storage/logs` |
| Password user baru | seeder memakai `password` | ganti sebelum akun dipakai; jangan seed ulang di server publik | Akun dengan password default adalah pintu masuk termudah |
| Port yang di-tunnel | aplikasi 8000 | hanya 8000 | **Jangan** tunnel Vite (5173), phpMyAdmin, atau port database |
| Backup database | belum ada | dump harian | Akses publik memperbesar risiko kehilangan/kerusakan data |
| 2FA | belum ada | pertimbangkan untuk admin/manager | Melindungi akun dengan hak paling luas |

Catatan `trustProxies('*')`: diperlukan agar tunnel berjalan, tetapi artinya
header `X-Forwarded-*` dipercaya dari sumber mana pun. Ini aman selama port
aplikasi hanya bisa dijangkau lewat tunnel, bukan langsung dari internet —
pastikan firewall menutup akses langsung ke port tersebut.

---

## 4. Rekomendasi urutan kerja

1. **Tutup IDOR PDF** (`PdfController` + tes 403) — satu-satunya temuan yang
   berdampak langsung pada kerahasiaan data.
2. Set `SESSION_SECURE_COOKIE=true` dan `LOG_LEVEL=warning` di `.env` server.
3. Pastikan semua akun operasional sudah memakai password sendiri (bukan
   `password`).
4. Siapkan dump database harian sebelum aplikasi diumumkan lewat tunnel.
5. Opsional: 2FA untuk admin/manager.

---

## 5. Checklist saat membuka tunnel

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` terisi
- [ ] `SESSION_SECURE_COOKIE=true` bila URL tunnel HTTPS
- [ ] `LOG_LEVEL=warning` atau lebih ketat
- [ ] Tunnel hanya mengarah ke port aplikasi (8000), bukan Vite/database/phpMyAdmin
- [ ] Tidak ada akun dengan password `password`
- [ ] Backup database terbaru tersedia di luar server
- [ ] Cek `https://<domain>/admin` bisa login, dan `https://<domain>/admin/oee-report`
      mengembalikan 403 untuk akun produksi
- [ ] Cek `/invoices/{id}/pdf` dengan akun produksi mengembalikan 403 (setelah IDOR ditutup)
