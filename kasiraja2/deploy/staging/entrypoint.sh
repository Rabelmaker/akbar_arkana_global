#!/bin/sh
set -eu
cd /var/www/html
mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs
if [ ! -e public/storage ]; then
 ln -s /var/www/html/storage/app/public public/storage
fi
chown -R www-data:www-data storage bootstrap/cache
if [ "$1" = "apache2-foreground" ]; then
 exec docker-php-entrypoint "$@"
fi
exec gosu www-data "$@"
