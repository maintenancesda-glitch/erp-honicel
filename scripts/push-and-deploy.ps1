#Requires -Version 5.1
<#
.SYNOPSIS
    Push dari komputer kerja + deploy otomatis ke server lewat SSH.

.DESCRIPTION
    Satu perintah dari komputer kerja (TIDAK perlu datang ke komputer server):
      1. git push origin <branch>   (perubahan Anda naik ke GitHub)
      2. ssh <server> -> jalankan scripts\deploy.ps1 di server
         (fetch -> pull -> migrate -> cache -> verifikasi)

    Prasyarat (sekali saja di server): jalankan scripts\enable-ssh.ps1
    Prasyarat di komputer ini: ssh-keygen + key sudah disalin ke server
    (lihat docs/DEPLOY_VIA_SSH.md).

.PARAMETER SshHost
    Target SSH server, mis. 'admin@192.168.1.10' atau alias 'erp-server'
    (bisa diatur di C:\Users\<user>\.ssh\config).

.PARAMETER RemoteDir
    Lokasi project di server. Default: C:\erp-laravel-honicel

.PARAMETER Branch
    Branch yang dipush & dideploy. Default: main

.PARAMETER SkipMigrate
    Teruskan ke deploy.ps1: lewati migrate.

.PARAMETER NoPush
    Jangan push (hanya jalankan deploy di server).

.EXAMPLE
    .\push-and-deploy.ps1 -SshHost admin@192.168.1.10
    .\push-and-deploy.ps1 -SshHost erp-server -SkipMigrate
#>
[CmdletBinding()]
param(
    [Parameter(Mandatory = $true)]
    [string]$SshHost,
    [string]$RemoteDir = 'C:\erp-laravel-honicel',
    [string]$Branch = 'main',
    [switch]$SkipMigrate,
    [switch]$NoPush
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
Set-Location $root

# --- 0. Pra-pemeriksaan ------------------------------------------------------
$ssh = Get-Command ssh -ErrorAction SilentlyContinue
if (-not $ssh) { Write-Host '[GAGAL] ssh tidak ada di komputer ini (Windows 10/11 biasanya bawaan).' -ForegroundColor Red; exit 1 }

$dirty = @(git status --porcelain --untracked-files=no)
if ($dirty.Count -gt 0) {
    Write-Host '[PERINGATAN] Ada perubahan yang BELUM di-commit:' -ForegroundColor Yellow
    $dirty | ForEach-Object { Write-Host "           $_" -ForegroundColor Yellow }
    Write-Host '[PERINGATAN] Perubahan ini TIDAK akan ikut ter-deploy. Commit dulu, atau biarkan bila memang bukan untuk sekarang.' -ForegroundColor Yellow
}

# --- 1. Push ke GitHub -------------------------------------------------------
if ($NoPush) {
    Write-Host '[ ...] Push dilewati (-NoPush).'
} else {
    $status = git status -sb
    if ($status -match 'ahead (\d+)') {
        Write-Host "[ ...] Push $Branch ke origin ($($Matches[1]) commit)..."
        git push origin $Branch
        if ($LASTEXITCODE -ne 0) { Write-Host '[GAGAL] git push gagal - periksa kredensial GitHub.' -ForegroundColor Red; exit 1 }
        Write-Host '[OK]   Push berhasil.' -ForegroundColor Green
    } elseif ($status -match 'behind (\d+)') {
        Write-Host "[GAGAL] Lokal tertinggal $($Matches[1]) commit dari origin. Pull dulu (git pull), jangan deploy." -ForegroundColor Red
        exit 1
    } else {
        Write-Host '[OK]   Tidak ada commit baru untuk di-push.' -ForegroundColor Green
    }
}

# --- 2. Deploy di server via SSH --------------------------------------------
$remoteScript = "$RemoteDir\scripts\deploy.ps1"
$deployArgs = '-NoProfile -ExecutionPolicy Bypass -File "' + $remoteScript + '"'
if ($SkipMigrate) { $deployArgs += ' -SkipMigrate' }

Write-Host "[ ...] Menjalankan deploy di $SshHost ..."
& ssh -o ConnectTimeout=15 $SshHost "powershell $deployArgs"
$exit = $LASTEXITCODE

if ($exit -eq 0) {
    Write-Host '[OK]   DEPLOY SELESAI - server sudah versi terbaru.' -ForegroundColor Green
} elseif ($exit -eq 2) {
    Write-Host '[WARNING] Kode ter-deploy, tapi verifikasi HTTP gagal. Cek server (scripts\ensure-erp-running.ps1).' -ForegroundColor Yellow
} else {
    Write-Host "[GAGAL] Deploy di server gagal (exit code $exit). Lihat output di atas & storage\logs\deploy.log di server." -ForegroundColor Red
}
exit $exit
