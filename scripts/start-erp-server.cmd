@echo off
REM Web server ERP: Apache (Laragon) di 127.0.0.1:8000.
REM Alternatif bila Apache belum jalan: jalankan httpd.exe langsung.
net start Apache2.4 >nul 2>&1
if errorlevel 1 (
    "C:\laragon\bin\apache\httpd-2.4.71-261112-Win64-VS18\bin\httpd.exe"
)
