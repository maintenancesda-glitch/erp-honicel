# Watchdog ERP Honicel.
# Memastikan web server Apache (127.0.0.1:8000), tunnel Cloudflare domain utama
# (honicel-erp.my.id, service Windows "Cloudflared"), dan tunnel lama "erp-baru" hidup.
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

$cloudflared = if (Test-Path 'C:\Program Files (x86)\cloudflared\cloudflared.exe') { 'C:\Program Files (x86)\cloudflared\cloudflared.exe' } else { 'cloudflared' }
$httpd = 'C:\laragon\bin\apache\httpd-2.4.71-261112-Win64-VS18\bin\httpd.exe'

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

function Test-CloudflaredRunning {
    $p = @(Get-CimInstance Win32_Process -Filter "Name='cloudflared.exe'" -ErrorAction SilentlyContinue)
    return $p.Count -gt 0
}

function Start-ErpHonicelTunnel {
    # Tunnel domain utama honicel-erp.my.id dijalankan oleh service Windows
    # "Cloudflared" (token tunnel, auto-start saat boot). Bila service tidak
    # bisa dinyalakan tanpa hak admin, jalankan token tunnel sebagai proses
    # biasa (redundan - aman bila service juga hidup).
    $svc = Get-Service -Name 'Cloudflared' -ErrorAction SilentlyContinue
    if ($svc) {
        if ($svc.Status -eq 'Running') { return }
        try {
            Start-Service -Name 'Cloudflared' -ErrorAction Stop
            return
        } catch {
            Write-Log 'service Cloudflared gagal dinyalakan (perlu admin), fallback ke proses token tunnel'
        }
    }
    if (-not (Test-CloudflaredRunning)) {
        Start-Process -FilePath $cloudflared `
            -ArgumentList 'tunnel', 'run', '--token-file', 'C:\ProgramData\cloudflared\token' `
            -WindowStyle Hidden `
            -RedirectStandardOutput (Join-Path $logDir 'cloudflared-honicel.out.log') `
            -RedirectStandardError (Join-Path $logDir 'cloudflared-honicel.log')
    }
}

# --- 1. Web server Apache (port 8000) ---
if (-not (Test-LocalErp)) {
    Write-Log 'server 8000 tidak merespons, dijalankan ulang'
    $started = $false

    # Utamakan service Windows bila sudah terdaftar (httpd -k install, butuh admin).
    $svc = Get-Service -Name 'Apache2.4' -ErrorAction SilentlyContinue
    if ($svc) {
        try {
            Start-Service -Name 'Apache2.4' -ErrorAction Stop
            $started = $true
        } catch {
            Write-Log 'service Apache2.4 gagal dinyalakan, coba jalankan httpd.exe langsung'
        }
    }

    if (-not $started -and (Test-Path $httpd)) {
        Start-Process -FilePath $httpd -WindowStyle Hidden
        $started = $true
    }

    Start-Sleep -Seconds 5

    if (-not (Test-LocalErp)) {
        Write-Log 'PERINGATAN: server 8000 masih tidak merespons setelah dijalankan ulang'
    } else {
        Write-Log 'server 8000 (Apache) hidup kembali'
    }
}

# --- 2A. Tunnel domain utama: honicel-erp.my.id (service Windows "Cloudflared") ---
Start-ErpHonicelTunnel

# --- 2B. Tunnel Cloudflare ERP lama: nasikotaksidoarjo.my.id (erp-baru) ---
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
        if ($appUrl -like '*honicel-erp*') {
            Write-Log "domain $appUrl tidak dapat diakses, restart tunnel honicel-erp"
            $restarted = $false
            $svc = Get-Service -Name 'Cloudflared' -ErrorAction SilentlyContinue
            if ($svc -and $svc.Status -eq 'Running') {
                try {
                    Restart-Service -Name 'Cloudflared' -ErrorAction Stop
                    $restarted = $true
                } catch {
                    Write-Log 'restart service Cloudflared butuh hak admin, pakai fallback proses'
                }
            }
            if (-not $restarted) { Start-ErpHonicelTunnel }
        } else {
            Write-Log "domain $appUrl tidak dapat diakses, restart tunnel erp-baru"
            Get-ErpTunnel | ForEach-Object { Stop-Process -Id $_.ProcessId -Force }
            Start-Sleep -Seconds 2
            Start-Process -FilePath $cloudflared `
                -ArgumentList 'tunnel', '--config', "$env:USERPROFILE\.cloudflared\erp-baru.yml", 'run', 'erp-baru' `
                -WorkingDirectory $root -WindowStyle Hidden `
                -RedirectStandardOutput (Join-Path $logDir 'cloudflared-erp.out.log') `
                -RedirectStandardError (Join-Path $logDir 'cloudflared-erp.log')
        }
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
