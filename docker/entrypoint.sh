#!/bin/sh
set -eu

PORT="${PORT:-10000}"
export PORT

# Render-generated secrets are Base64 text; Laravel expects the base64: prefix.
APP_KEY_VALUE="${APP_KEY:-}"
case "$APP_KEY_VALUE" in
    base64:*) ;;
    *) if [ "${#APP_KEY_VALUE}" -eq 44 ]; then export APP_KEY="base64:${APP_KEY_VALUE}"; fi ;;
esac

if [ -n "${RENDER_EXTERNAL_HOSTNAME:-}" ]; then
    export APP_URL="${APP_URL:-https://${RENDER_EXTERNAL_HOSTNAME}}"
fi

mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

sed -i "s/<VirtualHost \*:10000>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf
sed -i "s/^Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf

su -s /bin/sh www-data -c 'php artisan optimize'
exec apache2-foreground
