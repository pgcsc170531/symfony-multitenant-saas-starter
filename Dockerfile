# Salepoint ONLINE — PHP application image
#
# Same shape as PaySync's Dockerfile (php-fpm + docker-php-ext-install), pinned
# to PHP 7.4 because that is the runtime this application is proven on
# (docs/online/MULTITENANT.md, decision D2). Moving to PHP 8.1 requires
# CodeIgniter 3.1.13 and is a separate, tested stage.
#
# The 7.4 image is based on Debian bullseye, which has moved to the Debian
# archive; without the sed below apt-get returns 404 for every package.
FROM php:7.4-fpm-bullseye

RUN sed -i \
        -e 's|deb.debian.org|archive.debian.org|g' \
        -e 's|security.debian.org|archive.debian.org|g' \
        /etc/apt/sources.list \
    && apt-get -o Acquire::Check-Valid-Until=false update \
    && apt-get install -y --no-install-recommends \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
        libzip-dev \
        libonig-dev \
        libxml2-dev \
        unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        mysqli \
        pdo_mysql \
        gd \
        zip \
        mbstring \
        xml \
        exif \
        opcache \
    && rm -rf /var/lib/apt/lists/*

# PHP-FPM clears the environment by default; the tenant bootstrap reads SP_*
# through getenv(), so the pool must keep it.
RUN sed -i 's/^;*clear_env = .*/clear_env = no/' /usr/local/etc/php-fpm.d/www.conf \
    || echo 'clear_env = no' >> /usr/local/etc/php-fpm.d/www.conf

WORKDIR /var/www/html

COPY . .

RUN mkdir -p \
        application/cache \
        application/logs \
        assets/upload/products \
        assets/upload/expenses \
        assets/upload/shop_payments \
    && chown -R www-data:www-data \
        application/cache \
        application/logs \
        assets/upload \
        assets/img

EXPOSE 9000

CMD ["php-fpm"]
