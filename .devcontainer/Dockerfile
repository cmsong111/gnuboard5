FROM php:8.5-apache-trixie

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git libfreetype-dev libjpeg62-turbo-dev libpng-dev libwebp-dev libxml2-dev libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" exif gd mysqli soap zip \
    && rm -rf /var/lib/apt/lists/* \
    && useradd --create-home --shell /bin/bash developer

COPY plugin/board-s3/composer.json plugin/board-s3/composer.lock /opt/gnuboard/board-s3/
RUN COMPOSER_ALLOW_SUPERUSER=1 composer --working-dir=/opt/gnuboard/board-s3 install \
    --no-dev --no-plugins --no-scripts --no-interaction --no-cache --prefer-dist
ENV G5_ATTACHMENT_S3_AUTOLOAD=/opt/gnuboard/board-s3/vendor/autoload.php

COPY plugin/oidc/composer.json plugin/oidc/composer.lock /opt/gnuboard/oidc/
RUN COMPOSER_ALLOW_SUPERUSER=1 composer --working-dir=/opt/gnuboard/oidc install \
    --no-dev --no-plugins --no-scripts --no-interaction --no-cache --prefer-dist
ENV G5_OIDC_AUTOLOAD=/opt/gnuboard/oidc/vendor/autoload.php

COPY .devcontainer/gnuboard.conf /etc/apache2/conf-available/gnuboard.conf
COPY .devcontainer/uploads.ini /usr/local/etc/php/conf.d/99-gnuboard-uploads.ini
RUN a2enmod rewrite && a2enconf gnuboard
