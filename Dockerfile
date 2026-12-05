FROM php:8.2-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libzip-dev libicu-dev libonig-dev libpng-dev libjpeg-dev libwebp-dev unzip \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install pdo_mysql mysqli zip intl mbstring gd \
    && a2enmod rewrite headers expires \
    && rm -rf /var/lib/apt/lists/*

COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/skay.ini

WORKDIR /var/www/html

RUN mkdir -p storage/uploads storage/exports public/assets/avatars \
    && chown -R www-data:www-data /var/www/html
