#Requires -Version 5.1
<#
.SYNOPSIS
    Kosongkan dokumen Pembelian & Penjualan di database SQLite.

.DESCRIPTION
    Menghapus seluruh dokumen transaksi supaya komputer baru mulai dengan
    data nol, TANPA menyentuh data lain:

      DIHAPUS  - Pembelian : PO, Memo Pengiriman, Penerimaan Barang,
                             Tagihan Supplier
                 Penjualan : Quotation, PO Customer, Sales Order,
                             Surat Jalan, Invoice
                 Keuangan  : Pembayaran (piutang & hutang)
                 Produksi  : SPK (work_orders), bahan SPK,
                             laporan produksi, event downtime

      TETAP    - Master   : customers, suppliers, materials, products,
                            units, production_lines, machines
                 Akun     : users, roles, permissions
                 Stok     : stock_movements, material_rolls

    Backup database dibuat dulu ke storage/app/backups sehingga masih bisa
    dikembalikan. Logika penghapusannya ada di artisan command
    `transaksi:kosongkan` (lihat app/Console/Commands/KosongkanTransaksi.php).

.PARAMETER ProjectDir
    Lokasi folder project. Default: D:\erp-laravel-honicel

.PARAMETER Force
    Lewati konfirmasi (dipakai oleh setup-server-baru.ps1).

.PARAMETER NoBackup
    Lewati pembuatan backup. Hanya untuk situasi backup tidak mungkin.

.EXAMPLE
    .\kosongkan-transaksi.ps1
    .\kosongkan-transaksi.ps1 -Force
    .\kosongkan-transaksi.ps1 -ProjectDir 'E:\erp-laravel-honicel'
#>
[CmdletBinding()]
param(
    [string]$ProjectDir = 'C:\erp-laravel-honicel',
    [switch]$Force,
    [switch]$NoBackup
)

$ErrorActionPreference = 'Stop'

function Ok([string]$Pesan)   { Write-Host "  [OK] $Pesan" -ForegroundColor Green }
function Info([string]$Pesan) { Write-Host "  $Pesan" }
function Gagal([string]$Pesan) {
    Write-Host ''
    Write-Host "  GAGAL: $Pesan" -ForegroundColor Red
    exit 1
}

# Cari php.exe yang bisa menjalankan artisan: parameter -> install baru ->
# PATH -> Laragon (komputer lama).
function Cari-PHP([string]$Proyek) {
    $kandidat = @()
    if ($env:PHP_EXE) { $kandidat += $env:PHP_EXE }
    $kandidat += 'C:\erp-honicel\php\php.exe'
    $kandidat += (Join-Path $Proyek 'vendor\bin\php.exe')

    foreach ($k in $kandidat) {
        if ($k -and (Test-Path $k)) { return $k }
    }

    $cmd = Get-Command php -ErrorAction SilentlyContinue
    if ($cmd -and $cmd.Source -and (Test-Path $cmd.Source)) { return $cmd.Source }

    $laragon = Get-ChildItem 'C:\laragon\bin\php' -Directory -Filter 'php-*' -ErrorAction SilentlyContinue |
        Sort-Object Name -Descending | Select-Object -First 1
    if ($laragon) {
        $p = Join-Path $laragon.FullName 'php.exe'
        if (Test-Path $p) { return $p }
    }

    return $null
}

Write-Host ''
Write-Host '=== Kosongkan dokumen Pembelian & Penjualan ===' -ForegroundColor Cyan

if (-not (Test-Path (Join-Path $ProjectDir 'artisan'))) {
    Gagal "Folder project tidak ditemukan di '$ProjectDir'."
}
if (-not (Test-Path (Join-Path $ProjectDir 'database\database.sqlite'))) {
    Gagal "database\database.sqlite tidak ditemukan di '$ProjectDir'."
}

$php = Cari-PHP $ProjectDir
if (-not $php) {
    Gagal 'php.exe tidak ditemukan. Set variabel lingkungan PHP_EXE atau jalankan dari mesin yang sudah terpasang PHP.'
}
Info "PHP: $php"
Info "Project: $ProjectDir"
Write-Host ''
Write-Host '  DIHAPUS:' -ForegroundColor Yellow
Info '    Pembelian : PO, Memo Pengiriman, Penerimaan Barang, Tagihan Supplier'
Info '    Penjualan : Quotation, PO Customer, Sales Order, Surat Jalan, Invoice'
Info '    Keuangan  : Pembayaran (piutang & hutang)'
Info '    Produksi  : SPK, bahan SPK, laporan produksi, event downtime'
Write-Host '  TETAP:' -ForegroundColor Green
Info '    Master (customer, supplier, material, produk, unit, line/mesin)'
Info '    Akun user & role'
Info '    Stok (stock_movements, material_rolls)'
Write-Host ''

if (-not $Force) {
    $jawab = Read-Host '  Ketik YA untuk melanjutkan'
    if ($jawab -ne 'YA') {
        Info 'Dibatalkan. Tidak ada data yang diubah.'
        exit 1
    }
}

$phpArgs = @('artisan', 'transaksi:kosongkan', '--force')
if ($NoBackup) { $phpArgs += '--no-backup' } else { Info 'Backup dibuat dulu ke storage/app/backups.' }

Push-Location $ProjectDir
try {
    & $php @phpArgs
    $kode = $LASTEXITCODE
} finally {
    Pop-Location
}

if ($kode -ne 0) { Gagal "transaksi:kosongkan gagal (kode $kode). Periksa pesan di atas." }

Write-Host ''
Ok 'Dokumen Pembelian & Penjualan sudah kosong.'
Info 'Nomor dokumen berikutnya mulai dari 0001 (otomatis oleh DocumentNumberService).'
Write-Host ''
