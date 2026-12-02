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

echo "Creating storage symlink..."
php artisan storage:link || true

echo "Running database migrations..."
php artisan migrate --force

echo "Building Laravel caches..."
php artisan config:cache
php artisan view:cache

echo "Starting application..."

exec "$@"