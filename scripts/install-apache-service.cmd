@echo off
REM ============================================================
REM Perbaikan + install service Apache untuk ERP Honicel
REM - Memastikan PHP 8.4.29 ada di PATH sistem
REM - Menyalin DLL dependensi PHP ke folder Apache (pencarian
REM   pertama Windows = folder exe, jadi pasti ditemukan)
REM - Mendaatkan + menjalankan service Apache2.4
REM - Menguji aplikasi
REM
REM CARA PAKAI: klik kanan file ini -> Run as administrator
REM ============================================================
setlocal

set "PHPDIR=C:\laragon\bin\php\php-8.4.29-Win32-vs17-x64"
set "APACHEDIR=C:\laragon\bin\apache\httpd-2.4.71-261112-Win64-VS18"
set "HTTPD=%APACHEDIR%\bin\httpd.exe"

echo [1/5] Memeriksa PATH sistem...
for /f "skip=2 tokens=2,*" %%A in ('reg query "HKLM\SYSTEM\CurrentControlSet\Control\Session Manager\Environment" /v Path 2^>nul') do set "MPATH=%%B"
echo.%MPATH% | find /i "%PHPDIR%" >nul
if not errorlevel 1 (
    echo       Sudah ada di PATH.
) else (
    powershell -NoProfile -Command "[Environment]::SetEnvironmentVariable('Path', ([Environment]::GetEnvironmentVariable('Path','Machine') + ';%PHPDIR%'), 'Machine')"
    echo       Ditambahkan: %PHPDIR%
)

echo [2/5] Menyalin DLL dependensi PHP ke folder Apache...
for %%D in (libsqlite3.dll libsodium.dll libssh2.dll nghttp2.dll libssl-3-x64.dll libcrypto-3-x64.dll brotlicommon.dll brotlidec.dll icudt77.dll icuin77.dll icuio77.dll icuuc77.dll) do (
    if exist "%PHPDIR%\%%D" copy /y "%PHPDIR%\%%D" "%APACHEDIR%\bin\%%D" >nul
)
echo       Selesai.

echo [3/5] Menghentikan Apache (service + instance manual)...
net stop Apache2.4 >nul 2>&1
taskkill /IM httpd.exe /F >nul 2>&1
timeout /t 2 >nul

echo [4/5] Mendaftarkan / menjalankan service Apache2.4...
sc query Apache2.4 >nul 2>&1
if errorlevel 1060 (
    "%HTTPD%" -k install
    if errorlevel 1 (
        echo.
        echo GAGAL mendaftarkan service. Jalankan file ini sebagai Administrator
        echo ^(klik kanan -^> Run as administrator^).
        pause
        exit /b 1
    )
)
net start Apache2.4
if errorlevel 1 (
    echo.
    echo GAGAL menjalankan service. Cek services.msc atau ulangi sebagai Administrator.
    pause
    exit /b 1
)

echo [5/5] Menguji aplikasi...
timeout /t 3 >nul
set "STATUS=000"
for /f %%c in ('curl -s -o NUL -w "%%{http_code}" http://127.0.0.1:8000/admin/login') do set "STATUS=%%c"

echo.
if "%STATUS%"=="200" (
    echo BERHASIL - Apache berjalan sebagai service dan aplikasi merespons 200.
) else (
    echo PERINGATAN - aplikasi merespons "%STATUS%" ^(bukan 200^).
    echo Cek log: %APACHEDIR%\logs\error_log
)
echo.
pause
