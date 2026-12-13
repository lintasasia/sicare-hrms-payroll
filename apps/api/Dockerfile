FROM php:8.3-apache

WORKDIR /var/www/apps/api

RUN a2enmod rewrite headers \
    && apt-get update && apt-get install -y --no-install-recommends curl zip unzip git \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql mbstring bcmath \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY packages/php-core /var/www/packages/php-core
COPY apps/api/composer.json /var/www/apps/api/composer.json
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-scripts

COPY apps/api /var/www/apps/api
RUN composer dump-autoload --optimize --no-dev

ENV APACHE_DOCUMENT_ROOT=/var/www/apps/api/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
    CMD curl -fsS http://127.0.0.1/health >/dev/null || exit 1

EXPOSE 80
