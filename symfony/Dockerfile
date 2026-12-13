# Salepoint — Symfony application image (P0)
#
# PHP 8.2 because Symfony 7.4 requires it and because PHP 7.4 (the CI3 runtime)
# is end-of-life. This container serves the app on :8091 for the strangler
# period; production will move to php-fpm + nginx once P6 lands.
FROM php:8.2-cli

# pdo_mysql is what the screens need. `zip` and `gd` are for the Excel exports:
# PhpSpreadsheet refuses to install without them (it requires ext-zip to write an
# .xlsx and ext-gd to load one — F0.4). `unzip` + `git` are for composer (it
# refuses to unpack without one of them).
RUN apt-get update \
 && apt-get install -y --no-install-recommends unzip git \
      libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install -j"$(nproc)" pdo_mysql zip gd \
 && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# The source is bind-mounted in development (docker-compose), so nothing is
# copied here on purpose: one source of truth on the host, no stale copies.
EXPOSE 8091

# `php -S` is deliberate for P0: it removes nginx/fpm from the debugging
# surface while we are proving tenancy. See docs 03 §2.
CMD ["php", "-d", "variables_order=EGPCS", "-S", "0.0.0.0:8091", "-t", "public", "public/router.php"]
