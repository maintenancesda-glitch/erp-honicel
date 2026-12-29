#Requires -Version 5.1
<#
.SYNOPSIS
    Setup otomatis ERP Honicel di Windows Server baru (Apache + PHP + tunnel).

.DESCRIPTION
    Menjalankan langkah berikut dalam satu kali klik (via setup-server-baru.cmd):
      1. Pra-pemeriksaan (izin admin, file project, port 8000)
      2. Visual C++ Redistributable (x64)
      3. PHP 8.4.29 Thread Safe + php.ini (ekstensi Laravel + OPcache)
      4. Apache 2.4.72 (Apache Lounge) + httpd.conf (port 127.0.0.1:8000,
         document root <project>\public, mod_rewrite, mod_php)
      5. PATH sistem + DLL dependensi PHP + uji konfigurasi `httpd -t`
      6. Hak akses storage/bootstrap-cache + php artisan optimize
      7. Service Apache2.4 + pengujian HTTP lokal
      8. (Opsional) Service Cloudflared untuk honicel-erp.my.id

    Script ini idempotent: aman dijalankan ulang (langkah yang sudah selesai
    akan dilewati).

.PARAMETER ProjectDir
    Lokasi folder project yang sudah disalin ke komputer baru.
    Default: C:\erp-laravel-honicel

.PARAMETER InstallRoot
    Lokasi pemasangan PHP & Apache. Default: C:\erp-honicel

.PARAMETER CloudflareToken
    Token tunnel Cloudflare (opsional). Alternatif: -CloudflareTokenFile.

.PARAMETER CloudflareTokenFile
    Path file berisi token tunnel Cloudflare.

.PARAMETER SkipTunnel
    Lewati pemasangan tunnel Cloudflare.

.PARAMETER FreshData
    Kosongkan dokumen Pembelian & Penjualan setelah setup (stok, roll,
    produksi, master, dan user tetap). Backup dibuat dulu.

.EXAMPLE
    .\setup-server-baru.ps1
    .\setup-server-baru.ps1 -ProjectDir 'E:\erp-laravel-honicel'
    .\setup-server-baru.ps1 -CloudflareTokenFile 'C:\token.txt'
    .\setup-server-baru.ps1 -FreshData
#>
[CmdletBinding()]
param(
    [string]$ProjectDir = 'C:\erp-laravel-honicel',
    [string]$InstallRoot = 'C:\erp-honicel',
    [string]$CloudflareToken = '',
    [string]$CloudflareTokenFile = '',
    [switch]$SkipTunnel,
    [switch]$FreshData
)

$ErrorActionPreference = 'Stop'

# --- URL unduhan (diverifikasi 24 Des 2026) --------------------------------
$PhpUrl      = 'https://windows.php.net/downloads/releases/php-8.4.29-Win32-vs17-x64.zip'
$PhpUrlAlt   = 'https://downloads.php.net/~windows/releases/archives/php-8.4.29-Win32-vs17-x64.zip'
$ApacheUrl   = 'https://www.apachelounge.com/download/VS18/binaries/httpd-2.4.72-261209-Win64-VS18.zip'
$VcRedistUrl = 'https://aka.ms/vc14/vc_redist.x64.exe'
$CloudflaredUrl = 'https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-windows-amd64.exe'

# User-Agent browser: beberapa server (apachelounge.com) memblokir User-Agent
# PowerShell dengan jawaban 308 -> http://localhost/. PS 5.1 (.NET Framework)
# tidak mengikuti 308, sehingga unduhan gagal walau URL-nya benar.
$UserAgent = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'

$PhpDir    = Join-Path $InstallRoot 'php'
$ApacheDir = Join-Path $InstallRoot 'apache'
$WorkDir   = Join-Path $env:TEMP 'erp-setup'

# --- Utilitas --------------------------------------------------------------
function Step([string]$Judul) {
    Write-Host ''
    Write-Host "=== $Judul ===" -ForegroundColor Cyan
}
function Ok([string]$Pesan)   { Write-Host "  [OK] $Pesan" -ForegroundColor Green }
function Info([string]$Pesan) { Write-Host "  $Pesan" }
function Gagal([string]$Pesan) {
    Write-Host ''
    Write-Host "  GAGAL: $Pesan" -ForegroundColor Red
    exit 1
}

function Cek-Admin {
    $id = [Security.Principal.WindowsIdentity]::GetCurrent()
    $pr = New-Object Security.Principal.WindowsPrincipal($id)
    if (-not $pr.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
        Gagal 'Harus dijalankan sebagai Administrator (klik kanan -> Run as administrator).'
    }
}

# Melempar exception bila gagal (pemanggil boleh mencoba URL cadangan).
# $Coba dipakai untuk mengikuti redirect 308 secara manual (PS 5.1 tidak bisa).
function Ambil-Berkas([string]$Url, [string]$Tujuan, [int]$Coba = 0) {
    if ((Test-Path $Tujuan) -and ((Get-Item $Tujuan).Length -gt 1MB)) {
        Info "Sudah ada: $Tujuan"
        return
    }
    Info "Mengunduh: $Url"
    $tmp = "$Tujuan.part"
    try {
        [Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
        Invoke-WebRequest -Uri $Url -OutFile $tmp -UseBasicParsing -TimeoutSec 600 -UserAgent $UserAgent
    } catch {
        if (Test-Path $tmp) { Remove-Item $tmp -Force -ErrorAction SilentlyContinue }

        # PS 5.1 tidak mengikuti 308. Bila tujuan redirect masuk akal, ulangi ke sana.
        $lokasi = $null
        if ($_.Exception.Response) {
            $kode = [int]$_.Exception.Response.StatusCode
            if ($kode -ge 300 -and $kode -lt 400) {
                $lokasi = $_.Exception.Response.Headers['Location']
            }
        }
        if ($lokasi -and $lokasi -notmatch 'localhost|127\.0\.0\.1' -and $lokasi -match '^https?://' -and $Coba -lt 3) {
            Info "  Redirect $kode -> $lokasi"
            return Ambil-Berkas $lokasi $Tujuan ($Coba + 1)
        }
        if ($lokasi -match 'localhost|127\.0\.0\.1') {
            throw "Gagal mengunduh $Url -- server menolak permintaan (redirect ke $lokasi).`n" +
                  "  Buka URL di browser, simpan filenya sebagai '$Tujuan', lalu jalankan ulang script.`n" +
                  "  File yang sudah ada akan dilewati otomatis."
        }
        throw "Gagal mengunduh $Url -- $($_.Exception.Message)"
    }
    Move-Item $tmp $Tujuan -Force
}

# Unduhan wajib: gagal = berhenti dengan pesan jelas.
function Unduh([string]$Url, [string]$Tujuan) {
    try {
        Ambil-Berkas $Url $Tujuan
    } catch {
        Gagal "$_"
    }
}

# Ekstrak zip; gagal = berhenti (biasanya korup / unduhan terputus).
function Ekstrak([string]$Zip, [string]$Tujuan) {
    if (Test-Path $Tujuan) { Remove-Item $Tujuan -Recurse -Force -ErrorAction SilentlyContinue }
    try {
        Expand-Archive -Path $Zip -DestinationPath $Tujuan -Force
    } catch {
        Gagal "Gagal mengekstrak $Zip -- $($_.Exception.Message). Hapus folder '$WorkDir' lalu jalankan ulang."
    }
}

# =====================================================================
# 1. PRA-PEMERIKSAAN
# =====================================================================
Step 'Langkah 1/8: Pra-pemeriksaan'
Cek-Admin
Ok 'Berjalan sebagai Administrator.'

if (-not (Test-Path (Join-Path $ProjectDir 'artisan'))) {
    Gagal "Folder project tidak ditemukan di '$ProjectDir'. Salin dulu folder project (termasuk .env, database\database.sqlite, public\build, vendor) ke komputer ini."
}
Ok "Folder project: $ProjectDir"

foreach ($wajib in @('.env', 'database\database.sqlite', 'public\build', 'vendor\autoload.php', 'public\.htaccess')) {
    if (-not (Test-Path (Join-Path $ProjectDir $wajib))) {
        Gagal "File wajib hilang: $wajib - salin ulang folder project dari komputer lama."
    }
}
Ok 'File wajib lengkap (.env, database.sqlite, public\build, vendor, .htaccess).'

if ($FreshData) {
    Write-Host '  [!] -FreshData aktif: dokumen Pembelian, Penjualan, dan SPK akan DIHAPUS.' -ForegroundColor Yellow
    Info '        Yang tetap: master, user/role, stok (stock_movements, material_rolls).'
    Info '        Laporan produksi ikut terhapus (FK-nya ke SPK NOT NULL). Backup dibuat dulu.'
}

# Port 8000 harus bebas (IIS memakai 80, tidak bentrok).
# Bila sudah dipakai Apache kita sendiri (setup ulang), lanjutkan.
$dipakai = $null
if (Get-Command Get-NetTCPConnection -ErrorAction SilentlyContinue) {
    $dipakai = Get-NetTCPConnection -LocalPort 8000 -State Listen -ErrorAction SilentlyContinue
}
if ($dipakai) {
    $pemilik = Get-Process -Id $dipakai[0].OwningProcess -ErrorAction SilentlyContinue
    $apachePunyaKita = $pemilik -and $pemilik.Path -and
        $pemilik.Path.StartsWith($ApacheDir, [StringComparison]::OrdinalIgnoreCase)
    if (-not $apachePunyaKita) {
        Gagal 'Port 8000 sudah dipakai proses lain. Lihat: netstat -ano | findstr :8000'
    }
    Ok 'Port 8000 dipakai Apache kita (setup sebelumnya) - lanjut.'
} else {
    Ok 'Port 8000 bebas.'
}

# =====================================================================
# 2. VISUAL C++ REDISTRIBUTABLE
# =====================================================================
Step 'Langkah 2/8: Visual C++ Redistributable (x64)'
$vcOk = (Test-Path "$env:SystemRoot\System32\vcruntime140.dll") -and
        (Test-Path "$env:SystemRoot\System32\vcruntime140_1.dll") -and
        (Test-Path "$env:SystemRoot\System32\msvcp140.dll")
if ($vcOk) {
    Ok 'VC++ Redistributable sudah terpasang.'
} else {
    New-Item -ItemType Directory -Path $WorkDir -Force | Out-Null
    $vcExe = Join-Path $WorkDir 'vc_redist.x64.exe'
    Unduh $VcRedistUrl $vcExe
    Info 'Memasang VC++ Redistributable (diam-diam)...'
    $p = Start-Process -FilePath $vcExe -ArgumentList '/install', '/quiet', '/norestart' -Wait -PassThru
    if ($p.ExitCode -notin 0, 1638, 3010) {
        Gagal "Pemasangan VC++ Redistributable gagal (kode $($p.ExitCode))."
    }
    Ok 'VC++ Redistributable terpasang.'
}

# =====================================================================
# 3. PHP 8.4.29 THREAD SAFE
# =====================================================================
Step 'Langkah 3/8: PHP 8.4.29 (Thread Safe x64)'
$phpExe = Join-Path $PhpDir 'php.exe'
if (Test-Path $phpExe) {
    Ok "PHP sudah ada di $PhpDir."
} else {
    New-Item -ItemType Directory -Path $WorkDir -Force | Out-Null
    $phpZip = Join-Path $WorkDir 'php.zip'
    try {
        Ambil-Berkas $PhpUrl $phpZip
    } catch {
        Info 'URL utama gagal, mencoba cadangan...'
        Unduh $PhpUrlAlt $phpZip
    }
    Info 'Mengekstrak PHP...'
    $phpExtract = Join-Path $WorkDir 'php-extract'
    Ekstrak $phpZip $phpExtract
    New-Item -ItemType Directory -Path $InstallRoot -Force | Out-Null
    if (Test-Path $PhpDir) { Remove-Item $PhpDir -Recurse -Force }
    Move-Item $phpExtract $PhpDir
    Ok "PHP terpasang di $PhpDir"
}

# php.ini: salin dari php.ini-production lalu aktifkan yang dibutuhkan.
# CATATAN: file bawaan PHP memakai baris CRLF, jadi setiap pola yang
# di-anchored dengan "$" harus menangkap "\r" (pola ...(\r?)$).
$iniPath = Join-Path $PhpDir 'php.ini'
if (-not (Test-Path $iniPath)) {
    Copy-Item (Join-Path $PhpDir 'php.ini-production') $iniPath
    $ini = Get-Content $iniPath -Raw

    # Direktori ekstensi (path absolut, agar tidak tergantung CWD).
    $extDir = ($PhpDir -replace '\\', '/') + '/ext'
    $ini = $ini -replace '(?m)^;?extension_dir = ".*"(\r?)$', ('extension_dir = "' + $extDir + '"$1')

    # Ekstensi yang dibutuhkan Laravel + ekspor Excel.
    foreach ($ext in @('curl', 'fileinfo', 'gd', 'intl', 'mbstring', 'openssl',
                       'pdo_sqlite', 'sodium', 'sqlite3', 'zip')) {
        $ini = $ini -replace "(?m)^;?extension=$ext(\r?)$", ('extension=' + $ext + '$1')
    }
    # OPcache (nilai sama dengan komputer lama).
    $ini = $ini -replace '(?m)^;?zend_extension=opcache(\r?)$', 'zend_extension=opcache$1'
    $ini = $ini -replace '(?m)^;?opcache\.enable=\d+(\r?)$', 'opcache.enable=1$1'
    $ini = $ini -replace '(?m)^;?opcache\.interned_strings_buffer=\d+(\r?)$', 'opcache.interned_strings_buffer=16$1'
    $ini = $ini -replace '(?m)^;?opcache\.max_accelerated_files=\d+(\r?)$', 'opcache.max_accelerated_files=20000$1'
    # Setara pengaturan komputer lama.
    $ini = $ini -replace '(?m)^error_reporting = .*(\r?)$', 'error_reporting = E_ALL$1'
    $ini = $ini -replace '(?m)^display_errors = Off(\r?)$', 'display_errors = On$1'

    Set-Content -Path $iniPath -Value $ini -Encoding ASCII
    Ok 'php.ini dibuat (ekstensi Laravel + OPcache aktif).'
} else {
    Ok 'php.ini sudah ada.'
}

if (-not (Test-Path $phpExe)) { Gagal "php.exe tidak ditemukan di $PhpDir - jalankan ulang script." }
$phpOut = & $phpExe -v
if ($LASTEXITCODE -ne 0) { Gagal 'php.exe tidak bisa dijalankan.' }
Ok ($phpOut | Select-Object -First 1)

# =====================================================================
# 4. APACHE 2.4.72 + KONFIGURASI httpd.conf
# =====================================================================
Step 'Langkah 4/8: Apache 2.4.72 (Apache Lounge)'
$httpd = Join-Path $ApacheDir 'bin\httpd.exe'
if (Test-Path $httpd) {
    Ok "Apache sudah ada di $ApacheDir."
} else {
    New-Item -ItemType Directory -Path $WorkDir -Force | Out-Null
    $apZip = Join-Path $WorkDir 'apache.zip'
    Unduh $ApacheUrl $apZip
    Info 'Mengekstrak Apache...'
    $apExtract = Join-Path $WorkDir 'apache-extract'
    Ekstrak $apZip $apExtract
    # Zip Apache Lounge berisi folder "Apache24".
    $src = Join-Path $apExtract 'Apache24'
    if (-not (Test-Path (Join-Path $src 'bin\httpd.exe'))) { $src = $apExtract }
    New-Item -ItemType Directory -Path $InstallRoot -Force | Out-Null
    if (Test-Path $ApacheDir) { Remove-Item $ApacheDir -Recurse -Force }
    Move-Item $src $ApacheDir
    Ok "Apache terpasang di $ApacheDir"
}

# --- Patch httpd.conf (idempotent: dilewati bila sudah dipatch) -----------
$confPath = Join-Path $ApacheDir 'conf\httpd.conf'
if (-not (Test-Path $confPath)) { Gagal "httpd.conf tidak ditemukan: $confPath" }
$conf = Get-Content $confPath -Raw

if ($conf -match 'ERP-HONICEL-SETUP') {
    Ok 'httpd.conf sudah terkonfigurasi (dilewati).'
} else {
    $apacheFwd = $ApacheDir -replace '\\', '/'
    $publicFwd = (Join-Path $ProjectDir 'public') -replace '\\', '/'
    $phpFwd    = $PhpDir -replace '\\', '/'

    # CATATAN: httpd.conf bawaan memakai baris CRLF, jadi setiap pola yang
    # di-anchored "$" wajib menangkap "\r" lewat grup (\r?) -- kalau tidak,
    # replace-nya diam-diam tidak match dan konfigurasi tidak berubah.

    # SRVROOT + port (127.0.0.1:8000 agar tidak bentrok dengan IIS di port 80).
    $conf = $conf -replace '(?m)^Define SRVROOT ".*"(\r?)$',
                           ('Define SRVROOT "' + $apacheFwd + '"$1')
    $conf = $conf -replace '(?m)^Listen 80[ \t]*(\r?)$', 'Listen 127.0.0.1:8000$1'
    # mod_rewrite (dipakai .htaccess Laravel).
    $conf = $conf -replace '(?m)^# ?LoadModule rewrite_module modules/mod_rewrite\.so(\r?)$',
                           'LoadModule rewrite_module modules/mod_rewrite.so$1'
    # Document root ke public/ -- hanya blok htdocs, BUKAN blok cgi-bin.
    $conf = $conf -replace '(?m)^DocumentRoot "\$\{SRVROOT\}/htdocs"(\r?)$',
                           ('DocumentRoot "' + $publicFwd + '"$1')
    $conf = $conf -replace '(?m)^<Directory "\$\{SRVROOT\}/htdocs">(\r?)$',
                           ('<Directory "' + $publicFwd + '">$1')
    # ServerName lokal (hilangkan warning).
    $conf = $conf -replace '(?m)^#ServerName www\.example\.com:80(\r?)$',
                           'ServerName localhost$1'
    # DirectoryIndex index.php dulu.
    $conf = $conf -replace '(?m)^( +)DirectoryIndex index\.html[ \t]*(\r?)$',
                           '$1DirectoryIndex index.php index.html$2'

    # Options + AllowOverride HANYA di blok document root
    # (blok <Directory /> root harus tetap AllowOverride None).
    $dirOpen = '<Directory "' + $publicFwd + '">'
    $idx = $conf.IndexOf($dirOpen, [StringComparison]::Ordinal)
    if ($idx -lt 0) { Gagal 'Gagal menemukan blok <Directory> document root di httpd.conf.' }
    $end = $conf.IndexOf('</Directory>', $idx, [StringComparison]::Ordinal)
    if ($end -lt 0) { Gagal 'Blok <Directory> document root tidak tertutup di httpd.conf.' }
    $blok = $conf.Substring($idx, $end - $idx)
    $blok = $blok -replace '(?m)^( +)Options Indexes FollowSymLinks[ \t]*(\r?)$',
                           '$1Options FollowSymLinks$2'
    $blok = $blok -replace '(?m)^( +)AllowOverride None[ \t]*(\r?)$',
                           '$1AllowOverride All$2'
    if ($blok -notmatch '(?m)AllowOverride All') {
        Gagal 'AllowOverride tidak berhasil diubah di httpd.conf.'
    }
    $conf = $conf.Substring(0, $idx) + $blok + $conf.Substring($end)

    # Modul PHP di akhir konfigurasi.
    $phpBlock = @"

# --- ERP-HONICEL-SETUP: modul PHP (jangan hapus blok ini) ---
LoadModule php_module "$phpFwd/php8apache2_4.dll"
PHPIniDir "$phpFwd"
<IfModule mime_module>
    AddType application/x-httpd-php .php
</IfModule>
"@
    $conf = $conf.TrimEnd() + "`r`n" + $phpBlock + "`r`n"

    # Cadangkan dulu, lalu tulis.
    Copy-Item $confPath "$confPath.backup" -Force
    Set-Content -Path $confPath -Value $conf -Encoding ASCII
    Ok 'httpd.conf dikonfigurasi (port 8000, document root public, rewrite, PHP).'
}

# =====================================================================
# 5. PATH SISTEM + DLL DEPENDENSI PHP
# =====================================================================
Step 'Langkah 5/8: PATH sistem + DLL dependensi PHP'
$machinePath = [Environment]::GetEnvironmentVariable('Path', 'Machine')
if ($machinePath -notlike "*$PhpDir*") {
    [Environment]::SetEnvironmentVariable('Path', "$machinePath;$PhpDir", 'Machine')
    Ok "PHP ditambahkan ke PATH sistem: $PhpDir"
} else {
    Ok 'PHP sudah ada di PATH sistem.'
}

# PHP membutuhkan DLL ini saat dimuat oleh Apache (urutan pencarian Windows:
# folder exe httpd dulu, baru PATH -- jadi salin yang belum ada ke folder bin).
# libssl/libcrypto/nghttp2/brotli sudah dibundel Apache Lounge, jadi tidak
# ditimpa (copy hanya bila belum ada), persis seperti komputer lama.
$apacheBin = Join-Path $ApacheDir 'bin'
$dllList = @('php8ts.dll', 'php8apache2_4.dll',
             'libsqlite3.dll', 'libsodium.dll', 'libssh2.dll', 'nghttp2.dll',
             'libssl-3-x64.dll', 'libcrypto-3-x64.dll', 'brotlicommon.dll',
             'brotlidec.dll')
# ICU nama filenya ikut versi rilis (icudt77, icudt78, ...) -> pakai pola.
$dllList += (Get-ChildItem $PhpDir -Filter 'icu*.dll' -File -ErrorAction SilentlyContinue |
             ForEach-Object { $_.Name })
$copied = 0
foreach ($dll in ($dllList | Select-Object -Unique)) {
    $srcDll = Join-Path $PhpDir $dll
    if ((Test-Path $srcDll) -and -not (Test-Path (Join-Path $apacheBin $dll))) {
        Copy-Item $srcDll $apacheBin -Force
        $copied++
    }
}
Ok "$copied DLL disal ke folder Apache (yang belum ada)."

# Uji konfigurasi -- dipasang DI SINI (bukan di langkah 4) karena LoadModule
# php butuh DLL di atas sudah berada di folder bin Apache / PATH.
& $httpd -t
if ($LASTEXITCODE -ne 0) { Gagal 'Konfigurasi httpd tidak valid (lihat pesan error di atas).' }
Ok 'Konfigurasi httpd valid (httpd -t).'

# =====================================================================
# 6. HAK AKSES + CACHE APLIKASI
# =====================================================================
Step 'Langkah 6/8: Hak akses folder + cache aplikasi'
foreach ($folder in @('storage', 'bootstrap\cache')) {
    $path = Join-Path $ProjectDir $folder
    if (-not (Test-Path $path)) { New-Item -ItemType Directory -Path $path -Force | Out-Null }
    & icacls.exe $path /grant '*S-1-5-18:(OI)(CI)F' /grant '*S-1-5-32-544:(OI)(CI)F' /T /Q | Out-Null
}
Ok 'storage + bootstrap/cache: SYSTEM & Administrators (full control).'

# (Opsional) Kosongkan dokumen Pembelian & Penjualan. Logikanya di artisan
# command `transaksi:kosongkan`; backup database dibuat lebih dulu.
if ($FreshData) {
    Info 'Mengosongkan dokumen Pembelian & Penjualan (-FreshData)...'
    Push-Location $ProjectDir
    try {
        & $phpExe artisan transaksi:kosongkan --force
        $kodeKosong = $LASTEXITCODE
    } finally {
        Pop-Location
    }
    if ($kodeKosong -ne 0) { Gagal 'Pengosongan dokumen gagal (lihat pesan di atas).' }
    Ok 'Dokumen Pembelian & Penjualan kosong (stok, roll, produksi, master tetap).'
}

# Cache view memakai NormalizedCompiledPathBladeCompiler (aman di Windows).
Push-Location $ProjectDir
try {
    & $phpExe artisan optimize
    if ($LASTEXITCODE -ne 0) { Gagal 'php artisan optimize gagal.' }
} finally {
    Pop-Location
}
Ok 'Cache aplikasi dibuat (config + route + view + event).'

# =====================================================================
# 7. SERVICE APACHE + PENGUJIAN
# =====================================================================
Step 'Langkah 7/8: Service Apache2.4 + pengujian'
$svc = Get-Service -Name 'Apache2.4' -ErrorAction SilentlyContinue
if (-not $svc) {
    Info 'Mendaftarkan service Apache2.4...'
    & $httpd -k install
    if ($LASTEXITCODE -ne 0) { Gagal 'Gagal mendaftarkan service Apache. Jalankan sebagai Administrator.' }
}
& sc.exe config 'Apache2.4' start= auto | Out-Null
Stop-Service -Name 'Apache2.4' -Force -ErrorAction SilentlyContinue
Start-Sleep -Seconds 1
Start-Service 'Apache2.4'
Start-Sleep -Seconds 2
if ((Get-Service 'Apache2.4').Status -ne 'Running') { Gagal 'Service Apache2.4 tidak mau jalan. Cek logs\error_log.' }
Ok 'Service Apache2.4 berjalan (start otomatis).'

# Uji lokal.
$statusCode = 0
try {
    $resp = Invoke-WebRequest -Uri 'http://127.0.0.1:8000/admin/login' -UseBasicParsing -TimeoutSec 30
    $statusCode = $resp.StatusCode
} catch {
    $statusCode = 0
}
if ($statusCode -ne 200) {
    Info "Respons lokal: $statusCode (bukan 200). Cek log:"
    Info "  $ApacheDir\logs\error_log"
    Info "  $ProjectDir\storage\logs\laravel.log"
    Gagal 'Aplikasi belum merespons 200 di http://127.0.0.1:8000/admin/login'
}
Ok 'Lokal: http://127.0.0.1:8000/admin/login -> 200 OK'

# =====================================================================
# 8. TUNNEL CLOUDFLARE (opsional)
# =====================================================================
if (-not $SkipTunnel) {
    Step 'Langkah 8/8: Tunnel Cloudflare (opsional)'
    $token = $CloudflareToken
    if (-not $token -and $CloudflareTokenFile) {
        if (-not (Test-Path $CloudflareTokenFile)) { Gagal "File token tidak ditemukan: $CloudflareTokenFile" }
        $token = (Get-Content $CloudflareTokenFile -Raw).Trim()
    }
    if (-not $token) {
        Info 'Token tidak diberikan -- tunnel dilewati.'
        Info 'Cara memasang nanti (jalankan PowerShell sebagai Administrator):'
        Info '  .\setup-server-baru.ps1 -CloudflareToken "TOKEN-DARI-CLOUDFLARE"'
        Info 'Token ada di: Cloudflare Zero Trust -> Networks -> Tunnels -> tunnel honicel'
    } else {
        $cfExe = Join-Path $InstallRoot 'cloudflared.exe'
        if (-not (Test-Path $cfExe)) {
            Info 'Mengunduh cloudflared...'
            Unduh $CloudflaredUrl $cfExe
        }
        $cfSvc = Get-Service -Name 'Cloudflared' -ErrorAction SilentlyContinue
        if (-not $cfSvc) {
            Info 'Mendaftarkan service Cloudflared...'
            & $cfExe service install $token
            if ($LASTEXITCODE -ne 0) { Gagal 'Gagal memasang service Cloudflared.' }
        }
        Start-Sleep -Seconds 2
        $cfSvc = Get-Service -Name 'Cloudflared' -ErrorAction SilentlyContinue
        if ($cfSvc -and $cfSvc.Status -ne 'Running') { Start-Service 'Cloudflared' }
        Start-Sleep -Seconds 3
        if ((Get-Service 'Cloudflared' -ErrorAction SilentlyContinue).Status -eq 'Running') {
            Ok 'Service Cloudflared berjalan.'
        } else {
            Info 'Service Cloudflared belum jalan -- cek manual: Get-Service Cloudflared'
        }
    }
} else {
    Step 'Langkah 8/8: Tunnel Cloudflare'
    Info 'Dilewati (-SkipTunnel).'
}

# =====================================================================
# RINGKASAN
# =====================================================================
Write-Host ''
Write-Host '======================================================' -ForegroundColor Green
Write-Host '  SETUP SELESAI' -ForegroundColor Green
Write-Host '======================================================' -ForegroundColor Green
Write-Host "  Project : $ProjectDir"
Write-Host "  PHP     : $PhpDir"
Write-Host "  Apache  : $ApacheDir (service Apache2.4, port 8000)"
Write-Host "  Lokal   : http://127.0.0.1:8000/admin/login"
Write-Host "  Domain  : https://honicel-erp.my.id (bila tunnel aktif)"
Write-Host ''
Write-Host '  PENTING -- pemadaman tunnel di komputer LAMA:' -ForegroundColor Yellow
Write-Host '  Satu token tunnel hanya boleh jalan di SATU komputer.' -ForegroundColor Yellow
Write-Host '  Setelah yakin komputer baru normal, hentikan service' -ForegroundColor Yellow
Write-Host '  Cloudflared di komputer LAMA:  net stop Cloudflared' -ForegroundColor Yellow
Write-Host ''
Write-Host '  Berkas log Apache:' -ForegroundColor Yellow
Write-Host "    $ApacheDir\logs\error_log"
Write-Host "    $ProjectDir\storage\logs\laravel.log"
Write-Host ''
