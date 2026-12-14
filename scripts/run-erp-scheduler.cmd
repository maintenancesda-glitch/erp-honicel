@echo off
cd /d "%~dp0.."

set "PHP=php"
if exist "C:\php84\php.exe" set "PHP=C:\php84\php.exe"

"%PHP%" artisan schedule:run >> storage\logs\scheduler.log 2>&1
