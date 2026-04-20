@echo off
setlocal
cd /d "%~dp0"

echo MRSS Ingest - CLI setup (Windows)
echo ==================================

where php >nul 2>&1
if errorlevel 1 (
  echo ERROR: PHP not in PATH ^(need PHP 8.3+^).
  exit /b 1
)

where composer >nul 2>&1
if errorlevel 1 (
  echo ERROR: Composer not in PATH. See https://getcomposer.org
  exit /b 1
)

if not exist .env copy /Y .env.example .env

echo Composer install ...
composer install --no-dev --optimize-autoloader --no-interaction --no-ansi
if errorlevel 1 exit /b 1

echo APP_KEY ...
php artisan key:generate --force
if errorlevel 1 exit /b 1

php artisan config:clear --no-ansi 2>nul
php artisan view:clear --no-ansi 2>nul
php artisan cache:clear --no-ansi 2>nul

php artisan storage:link --force --no-ansi 2>nul

echo.
echo Done. Point your web server document root to:
echo   %CD%\public
echo Then open in browser: /install
echo.
pause
