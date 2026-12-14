# Memasang autostart ERP Honicel tanpa jendela CMD.
# Membuat/merapikan shortcut di folder Startup yang menjalankan
# scripts\ensure-erp-running.ps1 lewat wscript (tanpa jendela).
#
# Jalankan sekali: powershell -NoProfile -ExecutionPolicy Bypass -File scripts\install-autostart.ps1

$ErrorActionPreference = 'Stop'

$root = Split-Path -Parent $PSScriptRoot
$launcher = Join-Path $root 'scripts\run-hidden.vbs'
$watchdog = Join-Path $root 'scripts\ensure-erp-running.ps1'

foreach ($file in @($launcher, $watchdog)) {
    if (-not (Test-Path $file)) { throw "File tidak ditemukan: $file" }
}

$startup = Join-Path $env:APPDATA 'Microsoft\Windows\Start Menu\Programs\Startup'
$shortcutPath = Join-Path $startup 'Honicel ERP.lnk'

$shell = New-Object -ComObject WScript.Shell
$shortcut = $shell.CreateShortcut($shortcutPath)
$shortcut.TargetPath = 'wscript.exe'
$shortcut.Arguments = '//B //Nologo "' + $launcher + '" "' + $watchdog + '"'
$shortcut.WorkingDirectory = $root
$shortcut.WindowStyle = 7
$shortcut.Description = 'Honicel ERP: server + tunnel tanpa jendela'
$shortcut.Save()

$check = $shell.CreateShortcut($shortcutPath)
Write-Output "Shortcut : $shortcutPath"
Write-Output "Target   : $($check.TargetPath)"
Write-Output "Arguments: $($check.Arguments)"
