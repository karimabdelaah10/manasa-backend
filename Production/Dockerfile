# Production image: the code and vendor/ are inside the image (no mount)
FROM php:8.3-fpm

RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip supervisor libzip-dev libicu-dev libpng-dev libjpeg-dev libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql zip intl gd bcmath opcache pcntl \
    && pecl install redis && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY .docker/php/php.ini /usr/local/etc/php/conf.d/zz-manasa.ini
COPY .docker/supervisor/prod.conf /etc/supervisor/supervisord.conf
COPY Production/entrypoint.sh /usr/local/bin/entrypoint
COPY Production/fix-permission /usr/local/bin/fix-permission
RUN chmod +x /usr/local/bin/entrypoint /usr/local/bin/fix-permission

WORKDIR /var/www/app

COPY core/composer.json core/composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader

COPY core/ .
RUN composer dump-autoload --optimize --no-dev \
    && php artisan package:discover --ansi \
    && fix-permission

USER www-data
ENTRYPOINT ["entrypoint"]
