#!/bin/sh
# Container start: fill in what the platform knows, cache config, migrate,
# then hand over to Apache.
set -e
cd /var/www/khata

# Render generates APP_KEY as plain base64 of 32 random bytes; Laravel
# wants it prefixed.
case "${APP_KEY:-}" in
    "") echo "APP_KEY is not set." >&2; exit 1 ;;
    base64:*) ;;
    *) export APP_KEY="base64:${APP_KEY}" ;;
esac

# Render tells the service its own address.
if [ -n "${RENDER_EXTERNAL_HOSTNAME:-}" ]; then
    export APP_URL="${APP_URL:-https://${RENDER_EXTERNAL_HOSTNAME}}"
    export SESSION_DOMAIN="${SESSION_DOMAIN:-${RENDER_EXTERNAL_HOSTNAME}}"
    export SANCTUM_STATEFUL_DOMAINS="${SANCTUM_STATEFUL_DOMAINS:-${RENDER_EXTERNAL_HOSTNAME}}"
fi

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan migrate --force

chown -R www-data:www-data storage bootstrap/cache
exec apache2-foreground
