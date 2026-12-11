#!/bin/sh
set -eu
cd /app/apps/laravel
test -n "${APP_KEY:-}" || { echo 'APP_KEY is required'; exit 1; }
test -n "${DATABASE_URL:-}" || { echo 'DATABASE_URL is required'; exit 1; }
test -n "${DATABASE_URL_UNPOOLED:-}" || { echo 'DATABASE_URL_UNPOOLED is required'; exit 1; }
php artisan config:clear
php artisan pesolens:initialize --no-interaction
php artisan config:cache
php artisan route:cache
php artisan view:cache
sed "s/__PORT__/${PORT:-10000}/g" /etc/nginx/pesolens.template > /etc/nginx/sites-enabled/default
exec /usr/bin/supervisord -n -c /etc/supervisor/supervisord.conf
