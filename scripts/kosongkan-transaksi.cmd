@echo off
REM ============================================================
REM Kosongkan dokumen Pembelian & Penjualan di database SQLite
REM - DIHAPUS : PO, Memo Pengiriman, Penerimaan Barang, Tagihan
REM             Supplier, Quotation, PO Customer, Sales Order,
REM             Surat Jalan, Invoice, Pembayaran, SPK (work order),
REM             bahan SPK, laporan produksi, event downtime
REM - TETAP   : master (customer/supplier/material/produk), user,
REM             stok (stock_movements, material_rolls)
REM
REM Backup database dibuat dulu ke storage/app/backups.
REM
REM CARA PAKAI:
REM   Klik kanan file ini lalu pilih Open, ketik YA saat diminta
REM
REM Tanpa konfirmasi (untuk otomasi):
REM   powershell -File kosongkan-transaksi.ps1 -Force
REM ============================================================
setlocal
cd /d "%~dp0"

powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0kosongkan-transaksi.ps1" %*
set ERP_RESULT=%ERRORLEVEL%

echo.
if not "%ERP_RESULT%"=="0" (
    echo   Pengosongan GAGAL - kode %ERP_RESULT%. Lihat pesan di atas.
) else (
    echo   Selesai - dokumen pembelian dan penjualan sudah kosong.
)
echo.
pause
exit /b %ERP_RESULT%
