FROM php:8.2-apache

RUN apt-get update && apt-get install -y \
    libpng-dev libjpeg-dev libfreetype6-dev libzip-dev unzip \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install pdo_mysql gd zip \
 && a2enmod rewrite headers \
 && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html
RUN mkdir -p /var/www/html/uploads && chown -R www-data:www-data /var/www/html/uploads

COPY .docker/php.ini /usr/local/etc/php/conf.d/app.ini
