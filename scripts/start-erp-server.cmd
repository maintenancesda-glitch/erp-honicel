@echo off
cd /d "%~dp0.."

set "PHP=php"
if exist "C:\php84\php.exe" set "PHP=C:\php84\php.exe"

"%PHP%" artisan serve --host=127.0.0.1 --port=8000
