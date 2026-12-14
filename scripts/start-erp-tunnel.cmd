@echo off

set "CLOUDFLARED=cloudflared"
if exist "C:\Program Files (x86)\cloudflared\cloudflared.exe" set "CLOUDFLARED=C:\Program Files (x86)\cloudflared\cloudflared.exe"

"%CLOUDFLARED%" tunnel --config "%USERPROFILE%\.cloudflared\erp-baru.yml" run erp-baru
