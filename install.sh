#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$ROOT"

echo "MRSS Ingest — CLI-Vorbereitung"
echo "=============================="

if ! command -v php >/dev/null 2>&1; then
    echo "Fehler: PHP ist nicht im PATH (mindestens PHP 8.3)." >&2
    exit 1
fi

if ! command -v composer >/dev/null 2>&1; then
    echo "Fehler: Composer nicht gefunden. Siehe https://getcomposer.org" >&2
    exit 1
fi

PHP_VER="$(php -r 'echo PHP_VERSION;')"
echo "PHP: $PHP_VER"

if [[ ! -f .env ]]; then
    cp .env.example .env
    echo ".env aus .env.example erstellt."
fi

echo "Composer install (ohne Dev-Dependencies) …"
composer install --no-dev --optimize-autoloader --no-interaction --no-ansi

echo "APP_KEY …"
php artisan key:generate --force

echo "Cache leeren …"
php artisan config:clear --no-ansi 2>/dev/null || true
php artisan view:clear --no-ansi 2>/dev/null || true
php artisan cache:clear --no-ansi 2>/dev/null || true

echo "Storage-Link …"
php artisan storage:link --force --no-ansi 2>/dev/null || true

chmod -R ug+rwx storage bootstrap/cache 2>/dev/null || true

echo ""
echo "Fertig. Als Nächstes:"
echo "  1. Webserver-Dokumentenstamm auf: $ROOT/public"
echo "  2. Im Browser öffnen: …/install  (Web-Installer für DB + Admin-Konto)"
echo ""
