FROM composer:2 AS composer
FROM php:8.4-apache-bookworm
RUN apt-get update && apt-get install -y --no-install-recommends libpng-dev libjpeg62-turbo-dev libfreetype6-dev libwebp-dev libzip-dev libicu-dev unzip gosu curl \
 && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
 && docker-php-ext-install -j2 gd zip intl bcmath pdo_mysql pcntl opcache \
 && a2enmod rewrite headers \
 && rm -rf /var/lib/apt/lists/*
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
WORKDIR /var/www/html
COPY . .
RUN test -f public/build/manifest.json \
 && mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
 && COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader \
 && chown -R www-data:www-data storage bootstrap/cache
COPY deploy/staging/apache.conf /etc/apache2/sites-available/000-default.conf
COPY deploy/staging/php.ini /usr/local/etc/php/conf.d/rejify.ini
COPY deploy/staging/entrypoint.sh /usr/local/bin/rejify-entrypoint
RUN chmod +x /usr/local/bin/rejify-entrypoint
ENTRYPOINT ["rejify-entrypoint"]
CMD ["apache2-foreground"]
