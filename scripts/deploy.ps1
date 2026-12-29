#Requires -Version 5.1
<#
.SYNOPSIS
    Deploy ERP Honicel di komputer server lewat git pull (tanpa edit langsung).

.DESCRIPTION
    Dijalankan DI SERVER (biasanya lewat SSH dari komputer kerja):
      1. Pastikan tidak ada file ter-track yang diedit langsung di server
      2. git fetch + pull --ff-only dari origin
      3. composer install (hanya bila composer.lock berubah)
      4. php artisan migrate --force (bisa dilewati dengan -SkipMigrate)
      5. config:cache / route:cache / view:cache
      6. (Opsional) restart service Apache2.4
      7. Verifikasi HTTP lokal 127.0.0.1:8000/admin/login

    Semua langkah dicatat ke storage/logs/deploy.log.

    Script ini idempotent: aman dijalankan berulang.

.PARAMETER Branch
    Branch yang akan di-deploy. Default: main

.PARAMETER SkipMigrate
    Lewati langkah migrate (mis. bila hanya perubahan view/JS).

.PARAMETER SkipCache
    Lewati pembuatan cache (config/route/view).

.PARAMETER RestartApache
    Restart service Apache2.4 setelah deploy (butuh hak admin).

.EXAMPLE
    .\deploy.ps1
    .\deploy.ps1 -SkipMigrate
    .\deploy.ps1 -RestartApache
#>
[CmdletBinding()]
param(
    [string]$Branch = 'main',
    [switch]$SkipMigrate,
    [switch]$SkipCache,
    [switch]$RestartApache
)

$ErrorActionPreference = 'Stop'

$root = Split-Path -Parent $PSScriptRoot
Set-Location $root

$logFile = Join-Path $root 'storage\logs\deploy.log'
$startedAt = Get-Date

function Write-Log {
    param([string]$Message, [string]$Level = 'INFO')
    $line = '{0} [{1}] {2}' -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $Level, $Message
    Write-Host $line
    $dir = Split-Path -Parent $logFile
    if (-not (Test-Path $dir)) { New-Item -ItemType Directory -Path $dir -Force | Out-Null }
    $line | Add-Content -Path $logFile -Encoding UTF8
}

function Stop-Deploy {
    param([string]$Message)
    Write-Log $Message -Level 'GAGAL'
    exit 1
}

function Get-PhpExe {
    $cmd = Get-Command php -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }
    $candidates = @('C:\php84\php.exe', 'C:\erp-honicel\php\php.exe')
    foreach ($p in $candidates) { if (Test-Path $p) { return $p } }
    $laragon = Get-ChildItem 'C:\laragon\bin\php\*\php.exe' -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($laragon) { return $laragon.FullName }
    throw 'php.exe tidak ditemukan (PATH, C:\php84, C:\erp-honicel\php, atau Laragon).'
}

function Invoke-PhpArtisan {
    param([string[]]$ArtisanArgs)
    & $script:phpExe artisan @ArtisanArgs
    if ($LASTEXITCODE -ne 0) { Stop-Deploy "php artisan $($ArtisanArgs -join ' ') gagal (exit code $LASTEXITCODE)." }
}

Write-Log '================ DEPLOY DIMULAI ================'
Write-Log "Project : $root"
Write-Log "Branch  : $Branch"

# --- 0. Pra-pemeriksaan ------------------------------------------------------
if (-not (Test-Path (Join-Path $root 'artisan'))) { Stop-Deploy "Folder $root bukan project Laravel (artisan tidak ada)." }

$phpExe = $null
try { $phpExe = Get-PhpExe } catch { Stop-Deploy $_.Exception.Message }
Write-Log "PHP     : $phpExe"

$dirty = @(git status --porcelain --untracked-files=no)
if ($dirty.Count -gt 0) {
    Write-Log 'File ter-track yang berubah di server:' -Level 'PERINGATAN'
    $dirty | ForEach-Object { Write-Log "  $_" -Level 'PERINGATAN' }
    Stop-Deploy 'Ada file project yang diedit langsung di server. Kembalikan dulu (git checkout -- <file>) atau push perubahannya dari komputer kerja, supaya tidak hilang saat pull.'
}

# --- 1. Fetch & bandingkan dengan remote -------------------------------------
Write-Log 'git fetch...'
git fetch origin $Branch
if ($LASTEXITCODE -ne 0) { Stop-Deploy 'git fetch gagal (cek koneksi internet & kredensial git di server).' }

$localSha  = (git rev-parse HEAD).Trim()
$remoteSha = (git rev-parse "origin/$Branch").Trim()

if ($localSha -eq $remoteSha) {
    Write-Log "Sudah terbaru ($($localSha.Substring(0,7))) - tidak ada yang di-pull."
} else {
    Write-Log "Lokal $($localSha.Substring(0,7)) -> remote $($remoteSha.Substring(0,7))"

    # --- 2. Pull (fast-forward saja, tanpa merge lokal) ---
    Write-Log "git pull --ff-only origin $Branch ..."
    git pull --ff-only origin $Branch
    if ($LASTEXITCODE -ne 0) { Stop-Deploy 'git pull gagal. Kemungkinan riwayat lokal berbeda - jangan di-merge manual di server, selesaikan dari komputer kerja.' }
    $newSha = (git rev-parse HEAD).Trim()
    Write-Log "Pull OK -> commit $($newSha.Substring(0,7))."

    # --- 3. Composer bila dependensi berubah ---
    $depChanged = @(git diff --name-only "$($localSha)..$($newSha)" -- composer.json composer.lock)
    if ($depChanged.Count -gt 0) {
        $composer = Get-Command composer -ErrorAction SilentlyContinue
        if ($composer) {
            Write-Log 'composer.lock berubah -> composer install --no-dev --optimize-autoloader'
            & $composer.Source install --no-dev --optimize-autoloader --no-interaction
            if ($LASTEXITCODE -ne 0) { Stop-Deploy 'composer install gagal.' }
        } else {
            Write-Log 'composer.lock berubah TAPI composer tidak ada di server - vendor tidak diperbarui!' -Level 'PERINGATAN'
        }
    }
}

# --- 4. Migrate --------------------------------------------------------------
if ($SkipMigrate) {
    Write-Log 'Migrate DILEWATI (-SkipMigrate).' -Level 'PERINGATAN'
} else {
    Write-Log 'php artisan migrate --force...'
    Invoke-PhpArtisan @('migrate', '--force')
    Write-Log 'Migrate OK.'
}

# --- 5. Cache ---------------------------------------------------------------
if ($SkipCache) {
    Write-Log 'Cache DILEWATI (-SkipCache).' -Level 'PERINGATAN'
} else {
    Write-Log 'config:cache, route:cache, view:cache...'
    Invoke-PhpArtisan @('config:cache')
    Invoke-PhpArtisan @('route:cache')
    Invoke-PhpArtisan @('view:cache')
    Write-Log 'Cache OK.'
}

# --- 6. (Opsional) restart Apache -------------------------------------------
if ($RestartApache) {
    try {
        Restart-Service -Name 'Apache2.4' -Force -ErrorAction Stop
        Write-Log 'Service Apache2.4 direstart.'
    } catch {
        Write-Log "Restart Apache2.4 gagal (butuh hak admin): $($_.Exception.Message)" -Level 'PERINGATAN'
    }
}

# --- 7. Verifikasi aplikasi masih hidup --------------------------------------
Start-Sleep -Seconds 2
$verified = $false
try {
    $resp = Invoke-WebRequest -Uri 'http://127.0.0.1:8000/admin/login' -UseBasicParsing -TimeoutSec 15
    $verified = $true
    Write-Log "Verifikasi HTTP OK (status $($resp.StatusCode))."
} catch {
    if ($_.Exception.Response) {
        $verified = $true
        Write-Log 'Verifikasi HTTP OK (server merespons).'
    } else {
        Write-Log 'Server TIDAK merespons di 127.0.0.1:8000!' -Level 'PERINGATAN'
        Write-Log 'Coba jalankan: .\scripts\ensure-erp-running.ps1' -Level 'PERINGATAN'
    }
}

$elapsed = (Get-Date) - $startedAt
$finalSha = (git rev-parse HEAD).Trim()
Write-Log "================ DEPLOY SELESAI ($([int]$elapsed.TotalSeconds) detik, HEAD $($finalSha.Substring(0,7))) ================"

if (-not $verified) { exit 2 }
exit 0
