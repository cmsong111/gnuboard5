FROM php:8.5-apache-trixie

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git libfreetype-dev libjpeg62-turbo-dev libpng-dev libwebp-dev libxml2-dev libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" exif gd mysqli soap zip \
    && rm -rf /var/lib/apt/lists/* \
    && useradd --create-home --shell /bin/bash developer

COPY gnuboard.conf /etc/apache2/conf-available/gnuboard.conf
RUN a2enmod rewrite && a2enconf gnuboard
