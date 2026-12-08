# PHP-FPM für die lokale Entwicklung (Produktion: PHP 8.5 mit pdo_mysql, gd, zlib, openssl)
FROM php:8.5-fpm

RUN apt-get update && apt-get install -y --no-install-recommends \
        git \
        unzip \
        zip \
        libzip-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
        libwebp-dev \
        libavif-dev \
    && rm -rf /var/lib/apt/lists/*

# Team-Logos: Upload als JPEG/PNG/GIF/WebP/AVIF, gespeichert als WebP (action.php)
RUN docker-php-ext-configure gd --with-jpeg --with-webp --with-avif \
    && docker-php-ext-install pdo_mysql gd zip

RUN pecl install xdebug && docker-php-ext-enable xdebug

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# dev.sh führt Befehle mit der UID des Entwicklers aus: Git soll das Projekt trotzdem als sicher ansehen
RUN git config --system --add safe.directory '*'
