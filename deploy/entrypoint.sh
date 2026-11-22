#!/bin/sh
set -e

cd /var/www/html

mkdir -p \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache \
    public/static

chown -R www-data:www-data storage bootstrap/cache public/static 2>/dev/null || true

rm -f public/storage public/template-assets
php artisan storage:link --relative >/dev/null 2>&1 || ln -s ../storage/app/public public/storage
ln -s ../templates public/template-assets

if [ "${RUN_SETUP:-0}" = "1" ]; then
    until gosu www-data php artisan db:show >/dev/null 2>&1; do
        echo "Waiting for the database..."
        sleep 2
    done

    gosu www-data php artisan package:discover --ansi
    gosu www-data php artisan migrate --force
    gosu www-data php artisan optimize
fi

if [ "${1:-}" = "php" ]; then
    exec gosu www-data "$@"
fi

exec "$@"
