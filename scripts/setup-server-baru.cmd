@echo off
REM ============================================================
REM Setup otomatis ERP Honicel di komputer BARU (Windows Server)
REM - VC++ Redistributable + PHP 8.4.29 + Apache 2.4.72
REM - Port 127.0.0.1:8000 (IIS tetap di port 80, tidak bentrok)
REM - Service Apache2.4 + (opsional) tunnel Cloudflare
REM
REM CARA PAKAI:
REM   1. Salin folder project ke D:\erp-laravel-honicel
REM      (harus berisi: .env, database\database.sqlite,
REM       public\build, public\.htaccess, vendor\autoload.php)
REM   2. Klik kanan file ini -> Run as administrator
REM   3. Tunggu sampai muncul "SETUP SELESAI"
REM
REM Token tunnel Cloudflare (opsional, bisa juga nanti):
REM   .\setup-server-baru.ps1 -CloudflareToken "TOKEN"
REM   .\setup-server-baru.ps1 -CloudflareTokenFile "C:\token.txt"
REM   .\setup-server-baru.ps1 -SkipTunnel
REM Lokasi lain / parameter lain:
REM   .\setup-server-baru.ps1 -ProjectDir "E:\erp-laravel-honicel"
REM ============================================================
setlocal
cd /d "%~dp0"

REM Minta izin Administrator (dilakukan sekali saja; penanda env var
REM mencegah loop bila pengecekan `net session` gagal di mesin ini).
if defined ERP_SETUP_ELEVATED goto :run
net session >nul 2>&1
if errorlevel 1 (
    echo.
    echo   Meminta izin Administrator...
    echo.
    set ERP_SETUP_ELEVATED=1
    powershell -NoProfile -Command "Start-Process -FilePath '%~f0' -Verb RunAs"
    if errorlevel 1 (
        echo.
        echo   Gagal membuka jendela Administrator - UAC dibatalkan?
        echo   Jalankan manual: klik kanan file ini lalu pilih
        echo   "Run as administrator".
        echo.
        pause
    )
    exit /b
)

:run
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0setup-server-baru.ps1" %*
set ERP_RESULT=%ERRORLEVEL%

echo.
if not "%ERP_RESULT%"=="0" (
    echo   Setup BERHASIL DENGAN GANGGUAN - kode %ERP_RESULT%
    echo   Lihat pesan GAGAL di atas.
) else (
    echo   Setup selesai.
)
echo.
pause
exit /b %ERP_RESULT%
