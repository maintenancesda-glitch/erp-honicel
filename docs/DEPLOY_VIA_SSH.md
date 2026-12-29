# Deploy dari Jarak Jauh (SSH) — Tanpa ke Komputer Server

> Alur ini membuat Anda **tidak perlu berada di komputer server** untuk memperbarui
> project. Cukup dari komputer kerja: `push` ke GitHub → server diperbarui otomatis.

## Ringkasan alur

```
KOMPUTER KERJA                      GITHUB                   KOMPUTER SERVER
──────────────                      ──────                   ───────────────
edit kode
git commit
.\scripts\push-and-deploy.ps1  ──►  push main  ──────────►   scripts\deploy.ps1
  (1 perintah)                                              ├ git pull --ff-only
                                                            ├ composer install*
                                                            ├ artisan migrate --force
                                                            ├ cache (config/route/view)
                                                            └ verifikasi HTTP :8000
```

`*` hanya bila `composer.lock` berubah.

---

## A. Sekali setel di KOMPUTER SERVER (sekali seumur hidup)

Buka PowerShell **as administrator** di server, masuk ke folder project, jalankan:

```powershell
Set-ExecutionPolicy -Scope Process Bypass -Force
.\scripts\enable-ssh.ps1
```

Script akan: memasang OpenSSH Server → service `sshd` start otomatis → membuka
firewall port 22 → mengatur shell default PowerShell. Catat alamat IP yang tampil.

### Kredensial git di server

`deploy.ps1` menjalankan `git fetch`. Bila repo **private**, server pernah diminta
login sekali — simpan kredensialnya (pilih salah satu):

- Saat pertama `git fetch` di server, masukkan username + **Personal Access Token**
  (bukan password GitHub), centang *store credentials*; atau
- Jalankan sekali di server:
  ```powershell
  git config --global credential.helper manager
  ```
  lalu `git fetch` sekali dan login saat diminta.

Repo **public** tidak perlu langkah ini.

## B. Sekali setel di KOMPUTER KERJA

### 1. Kunci SSH (disarankan, lebih aman dari password)

```powershell
# Bila belum pernah punya kunci:
ssh-keygen -t ed25519          # Enter terus (atau isi passphrase)

# Salin public key ke server (ganti user@ip):
type $env:USERPROFILE\.ssh\id_ed25519.pub | ssh admin@IP-SERVER "Add-Content -Path `$env:ProgramData\ssh\administrators_authorized_keys -Value (Get-Content `$env:USERPROFILE\.ssh\id_ed25519.pub -Raw); icacls `$env:ProgramData\ssh\administrators_authorized_keys /inheritance:r /grant 'Administrators:F' /grant 'SYSTEM:F'"
```

> Catatan: langkah copy key di atas paling mudah dilakukan **sekali lewat RDP**
> (buka notepad → paste isi `.pub` → simpan ke
> `C:\ProgramData\ssh\administrators_authorized_keys`). Setelah itu RDP tidak
> diperlukan lagi.

### 2. (Opsional) alias SSH supaya tidak mengetik IP

Buat/edit `C:\Users\<user>\.ssh\config`:

```
Host erp-server
    HostName 192.168.x.x
    User admin
    ServerAliveInterval 30
```

### 3. Uji koneksi

```powershell
ssh erp-server
# harus langsung masuk ke PowerShell server
exit
```

---

## C. Alur harian (yang Anda pakai tiap hari)

Dari folder project di komputer kerja:

```powershell
.\scripts\push-and-deploy.ps1 -SshHost erp-server
```

Atau manual langkah per langkah:

```powershell
git push origin main
ssh erp-server "powershell -NoProfile -ExecutionPolicy Bypass -File C:\erp-laravel-honicel\scripts\deploy.ps1"
```

Opsi berguna:

| Perintah | Fungsi |
|---|---|
| `.\push-and-deploy.ps1 -SshHost erp-server -SkipMigrate` | Deploy tanpa migrate (perubahan view/JS saja) |
| `.\push-and-deploy.ps1 -SshHost erp-server -NoPush` | Hanya menjalankan deploy di server (commit sudah di-push duluan) |

Hasil deploy tercatat di **`storage/logs/deploy.log`** di server.

## D. Kalau ada yang gagal

| Gejala | Penyebab / solusi |
|---|---|
| `git fetch gagal` | Kredensial git di server belum diset (lihat A) atau server offline |
| `Ada file project yang diedit langsung di server` | Seseorang mengedit langsung di server. Selesaikan dari komputer kerja; jangan di-merge manual di server |
| `git pull gagal (ff-only)` | Riwayat server berbeda — jangan diapa-apakan di server; selesaikan dari komputer kerja, lalu deploy ulang |
| `Server TIDAK merespons di :8000` | Jalankan di server: `powershell -File .\scripts\ensure-erp-running.ps1` (watchdog) |
| Migrate gagal | Baca pesan error-nya; biasanya migration rusak — perbaiki di komputer kerja, push ulang. Data tidak hilang karena Laravel mencatat migration yang sudah jalan |
| `ssh` tidak dikenal di komputer kerja | Install OpenSSH Client: Settings → Apps → Optional features → OpenSSH Client |

## E. Aturan yang jangan dilanggar

1. **Jangan edit file project langsung di server** — semua lewat push + deploy.
   (`.env`, `storage/`, `public/uploads` memang milik server, itu di luar git.)
2. **Jangan `git commit` / `git add` di server.**
3. **Jangan `git merge` / `git pull` manual di server** — selalu lewat `deploy.ps1`.
4. Backup database sebelum migrate besar-biasa (mis. `mysqldump`), terutama
   saat release dengan banyak perubahan schema.
