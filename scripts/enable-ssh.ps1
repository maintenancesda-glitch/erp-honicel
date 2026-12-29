#Requires -Version 5.1
<#
.SYNOPSIS
    Sekali-pasang: aktifkan SSH (OpenSSH Server) di Windows Server.

.DESCRIPTION
    Agar project bisa di-update dari komputer kerja tanpa harus berdiri di
    komputer server. Script ini (SEKALI saja, dengan hak admin):
      1. Memasang OpenSSH Server bila belum ada
      2. Menjalankan service sshd & set start otomatis
      3. Membuka firewall port 22
      4. (Opsional) mengatur PowerShell sebagai default shell SSH

    Setelah ini, dari komputer kerja: ssh <user>@<ip-server>

.PARAMETER DefaultShellPowerShell
    Jadikan PowerShell sebagai shell default saat SSH (default: ya).

.EXAMPLE
    .\enable-ssh.ps1
#>
[CmdletBinding()]
param(
    [switch]$NoPowerShellDefault
)

$ErrorActionPreference = 'Stop'

function Ok   { param([string]$m) Write-Host "[OK]   $m" -ForegroundColor Green }
function Info { param([string]$m) Write-Host "[ ...] $m" }
function Gagal{ param([string]$m) Write-Host "[GAGAL] $m" -ForegroundColor Red; exit 1 }

# --- 0. Hak admin ---
$identity = [Security.Principal.WindowsIdentity]::GetCurrent()
$principal = New-Object Security.Principal.WindowsPrincipal($identity)
if (-not $principal.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    Gagal 'Script ini butuh hak admin. Klik kanan PowerShell -> Run as administrator.'
}

# --- 1. Pasang OpenSSH Server bila belum ada ---
$sshd = Get-Service -Name 'sshd' -ErrorAction SilentlyContinue
if (-not $sshd) {
    Info 'Memasang OpenSSH Server...'
    $capability = Get-WindowsCapability -Online -Name 'OpenSSH.Server*' -ErrorAction SilentlyContinue
    if ($capability -and $capability.State -ne 'Installed') {
        Add-WindowsCapability -Online -Name $capability.Name | Out-Null
    } elseif (-not $capability) {
        # Windows Server lama: pakai fitur Optional
        Install-WindowsFeature -Name OpenSSH-Server -IncludeManagementTools | Out-Null
    }
    $sshd = Get-Service -Name 'sshd' -ErrorAction SilentlyContinue
    if (-not $sshd) { Gagal 'OpenSSH Server gagal dipasang. Pasang manual: Settings -> Apps -> Optional features -> OpenSSH Server.' }
    Ok 'OpenSSH Server terpasang.'
} else {
    Ok 'OpenSSH Server sudah terpasang.'
}

# --- 2. Service sshd: start + otomatis ---
Set-Service -Name 'sshd' -StartupType Automatic
if ((Get-Service 'sshd').Status -ne 'Running') { Start-Service 'sshd' }
Start-Sleep -Seconds 2
if ((Get-Service 'sshd').Status -ne 'Running') { Gagal 'Service sshd tidak mau jalan. Cek event viewer Application log.' }
Ok 'Service sshd berjalan (start otomatis saat boot).'

# Agent auth (opsional tapi disarankan)
$sshAgent = Get-Service -Name 'ssh-agent' -ErrorAction SilentlyContinue
if ($sshAgent) {
    Set-Service -Name 'ssh-agent' -StartupType Automatic
    if ($sshAgent.Status -ne 'Running') { Start-Service 'ssh-agent' -ErrorAction SilentlyContinue }
}

# --- 3. Firewall port 22 ---
$rule = Get-NetFirewallRule -Name 'OpenSSH-Server-In-TCP' -ErrorAction SilentlyContinue
if (-not $rule) {
    New-NetFirewallRule -Name 'OpenSSH-Server-In-TCP' -DisplayName 'OpenSSH Server (sshd)' `
        -Enabled True -Direction Inbound -Protocol TCP -Action Allow -LocalPort 22 | Out-Null
    Ok 'Firewall rule port 22 dibuat.'
} elseif (-not $rule.Enabled) {
    Enable-NetFirewallRule -Name 'OpenSSH-Server-In-TCP'
    Ok 'Firewall rule port 22 diaktifkan.'
} else {
    Ok 'Firewall port 22 sudah terbuka.'
}

# --- 4. Default shell PowerShell (agar perintah Windows jalan natural) ---
if (-not $NoPowerShellDefault) {
    $key = 'HKLM:\SOFTWARE\OpenSSH'
    if (-not (Test-Path $key)) { New-Item -Path $key -Force | Out-Null }
    Set-ItemProperty -Path $key -Name DefaultShell -Value 'C:\Windows\System32\WindowsPowerShell\v1.0\powershell.exe'
    Ok 'Default shell SSH diatur ke PowerShell.'
}

# --- 5. Info koneksi ---
$ip = (Get-NetIPAddress -AddressFamily IPv4 |
        Where-Object { $_.IPAddress -notlike '127.*' -and $_.IPAddress -notlike '169.254.*' } |
        Select-Object -First 1).IPAddress
$user = $env:USERNAME

Write-Host ''
Write-Host '======================================================' -ForegroundColor Cyan
Write-Host ' SSH aktif. Dari KOMPUTER KERJA, jalankan:' -ForegroundColor Cyan
Write-Host "   ssh $user@$ip" -ForegroundColor White
Write-Host ' Lalu di server:' -ForegroundColor Cyan
Write-Host '   cd <folder-project>' -ForegroundColor White
Write-Host '   powershell -File .\scripts\deploy.ps1' -ForegroundColor White
Write-Host '======================================================' -ForegroundColor Cyan
Write-Host ''
Write-Host 'REKOMENDASI KEAMANAN: pakai kunci SSH, bukan password.'
Write-Host '1. Di komputer kerja (bila belum ada kunci): ssh-keygen -t ed25519'
Write-Host '2. Salin public key ke server:'
Write-Host '   type $env:USERPROFILE\.ssh\id_ed25519.pub | ssh user@server "Add-Content -Path $env:ProgramData\ssh\administrators_authorized_keys -Value *LASTLINE*; icacls $env:ProgramData\ssh\administrators_authorized_keys /inheritance:r /grant ''Administrators:F'' /grant ''SYSTEM:F''"'
Write-Host '3. (Opsional) Matikan login password: Set-ItemProperty HKLM:\SYSTEM\CurrentControlSet\Control\sshd -Name PasswordAuthentication -Value 0'
