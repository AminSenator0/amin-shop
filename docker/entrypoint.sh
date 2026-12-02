
#!/bin/bash
set -e

cd /var/www/html

echo "Preparing Laravel directories..."

mkdir -p \
    storage/app/public \
    storage/framework/cache \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache

echo "Checking storage symlink..."

if [ -L public/storage ]; then
    if [ "$(readlink -f public/storage)" != "$(readlink -f storage/app/public)" ]; then
        echo "ERROR: public/storage points to the wrong location."
        exit 1
    fi
elif [ -e public/storage ]; then
    echo "ERROR: public/storage exists but is not a symlink."
    exit 1
else
    php artisan storage:link
fi

echo "Running database migrations..."
php artisan migrate --force

echo "Building Laravel caches..."
php artisan config:cache
php artisan view:cache

echo "Starting application..."
exec "$@"
