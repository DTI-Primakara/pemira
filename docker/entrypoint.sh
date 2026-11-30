#!/bin/bash
set -e

echo "Running Laravel post-deployment tasks..."

# A new key on every deploy would sign everyone out and break encrypted values: refuse to start instead.
if [ -z "$APP_KEY" ] || [ "$APP_KEY" = "base64:" ]; then
    echo "APP_KEY is empty. Set it in the Coolify environment (php artisan key:generate --show)." >&2
    exit 1
fi

mkdir -p /var/www/storage/logs
mkdir -p /var/www/storage/framework/{sessions,views,cache}
mkdir -p /var/www/storage/app/public
mkdir -p /var/www/bootstrap/cache

chown -R www-data:www-data /var/www/storage /var/www/bootstrap/cache
chmod -R 775 /var/www/storage /var/www/bootstrap/cache

# First: composer ran with --no-scripts and the image has no package cache, so no other command can boot before it.
php artisan package:discover --ansi

if [ ! -L "public/storage" ]; then
    php artisan storage:link
fi

php artisan migrate --force

php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache

chown -R www-data:www-data /var/www/storage /var/www/bootstrap/cache
chmod -R 775 /var/www/storage /var/www/bootstrap/cache

echo "Laravel setup completed successfully!"

exec /usr/bin/supervisord -c /etc/supervisord.conf
