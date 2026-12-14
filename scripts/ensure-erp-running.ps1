# Watchdog ERP Honicel.
# Memastikan server PHP (127.0.0.1:8000) dan tunnel Cloudflare "erp-baru" hidup.
# Dijalankan tanpa jendela lewat scripts\run-hidden.vbs, dari:
#   - shortcut Startup "Honicel ERP.lnk" saat login
#   - Scheduled Task "Honicel ERP Watchdog" tiap 5 menit
# Semua kejadian dicatat di storage/logs/watchdog.log.

$ErrorActionPreference = 'SilentlyContinue'

$root = Split-Path -Parent $PSScriptRoot
Set-Location $root

$logDir = Join-Path $root 'storage\logs'
$log = Join-Path $logDir 'watchdog.log'

function Write-Log([string]$message) {
    "$(Get-Date -Format 'yyyy-MM-dd HH:mm:ss') $message" | Add-Content -Path $log -Encoding UTF8
}

$php = if (Test-Path 'C:\php84\php.exe') { 'C:\php84\php.exe' } else { 'php' }
$cloudflared = if (Test-Path 'C:\Program Files (x86)\cloudflared\cloudflared.exe') { 'C:\Program Files (x86)\cloudflared\cloudflared.exe' } else { 'cloudflared' }

function Test-LocalErp {
    try {
        $response = Invoke-WebRequest -Uri 'http://127.0.0.1:8000/admin/login' -UseBasicParsing -TimeoutSec 10
        return $response.StatusCode -eq 200
    } catch {
        # Respons HTTP apa pun (redirect/419) berarti server hidup.
        if ($_.Exception.Response) { return $true }
        return $false
    }
}

function Get-ErpTunnel {
    Get-CimInstance Win32_Process -Filter "Name='cloudflared.exe'" |
        Where-Object { $_.CommandLine -like '*erp-baru*' }
}

# --- 1. Server PHP ---
if (-not (Test-LocalErp)) {
    Write-Log 'server 8000 tidak merespons, dijalankan ulang'
    Start-Process -FilePath $php `
        -ArgumentList 'artisan', 'serve', '--host=127.0.0.1', '--port=8000' `
        -WorkingDirectory $root -WindowStyle Hidden `
        -RedirectStandardOutput (Join-Path $logDir 'serve-8000.log') `
        -RedirectStandardError (Join-Path $logDir 'serve-8000.err.log')
    Start-Sleep -Seconds 5

    if (-not (Test-LocalErp)) {
        Write-Log 'PERINGATAN: server 8000 masih tidak merespons setelah dijalankan ulang'
    } else {
        Write-Log 'server 8000 hidup kembali'
    }
}

# --- 2. Tunnel Cloudflare ERP ---
if (-not (Get-ErpTunnel)) {
    Write-Log 'tunnel erp-baru tidak jalan, dijalankan ulang'
    Start-Process -FilePath $cloudflared `
        -ArgumentList 'tunnel', '--config', "$env:USERPROFILE\.cloudflared\erp-baru.yml", 'run', 'erp-baru' `
        -WorkingDirectory $root -WindowStyle Hidden `
        -RedirectStandardOutput (Join-Path $logDir 'cloudflared-erp.out.log') `
        -RedirectStandardError (Join-Path $logDir 'cloudflared-erp.log')
    Start-Sleep -Seconds 8
}

# --- 3. Cek domain dari luar (tunnel bisa hidup tapi tanpa konektor sehat) ---
$appUrl = $null
$envFile = Join-Path $root '.env'
if (Test-Path $envFile) {
    $line = Select-String -Path $envFile -Pattern '^APP_URL=(.+)$' | Select-Object -First 1
    if ($line) { $appUrl = $line.Matches.Groups[1].Value.Trim().Trim('"') }
}

function Test-PublicErp {
    try {
        $response = Invoke-WebRequest -Uri "$($appUrl.TrimEnd('/'))/admin/login" -UseBasicParsing -TimeoutSec 15
        return $response.StatusCode -eq 200
    } catch {
        return $false
    }
}

if ($appUrl -and (Test-LocalErp)) {
    # Dua kali gagal berturut-turut baru dianggap tunnel bermasalah, supaya
    # gangguan jaringan sesaat tidak memicu restart tunnel terus-menerus.
    $publicOk = Test-PublicErp
    if (-not $publicOk) {
        Start-Sleep -Seconds 10
        $publicOk = Test-PublicErp
    }

    if (-not $publicOk) {
        Write-Log "domain $appUrl tidak dapat diakses, restart tunnel erp-baru"
        Get-ErpTunnel | ForEach-Object { Stop-Process -Id $_.ProcessId -Force }
        Start-Sleep -Seconds 2
        Start-Process -FilePath $cloudflared `
            -ArgumentList 'tunnel', '--config', "$env:USERPROFILE\.cloudflared\erp-baru.yml", 'run', 'erp-baru' `
            -WorkingDirectory $root -WindowStyle Hidden `
            -RedirectStandardOutput (Join-Path $logDir 'cloudflared-erp.out.log') `
            -RedirectStandardError (Join-Path $logDir 'cloudflared-erp.log')
        Start-Sleep -Seconds 10

        try {
            $retry = Invoke-WebRequest -Uri "$($appUrl.TrimEnd('/'))/admin/login" -UseBasicParsing -TimeoutSec 15
            if ($retry.StatusCode -eq 200) { Write-Log 'tunnel pulih, domain kembali 200' }
            else { Write-Log "PERINGATAN: domain masih bermasalah (status $($retry.StatusCode))" }
        } catch {
            Write-Log 'PERINGATAN: domain masih tidak dapat diakses setelah restart tunnel'
        }
    }
}
