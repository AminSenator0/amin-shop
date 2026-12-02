#!/bin/bash
set -e

cd /var/www/html

echo "Preparing Laravel directories..."

mkdir -p storage/app/public
mkdir -p storage/framework/cache
mkdir -p storage/framework/sessions
mkdir -p storage/framework/views
mkdir -p storage/logs
mkdir -p bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache

echo "Running database migrations..."

php artisan migrate --force

echo "Building Laravel caches..."

php artisan config:cache
php artisan view:cache

echo "Starting application..."

exec "$@"