FROM php:8.3-apache

WORKDIR /var/www/apps/sicare

# Enable Apache modules required by clean URLs and security headers
RUN a2enmod rewrite headers

# Install system dependencies, PHP extensions, and Redis extension for UnifiedSessionHandler
RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    curl \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    libonig-dev \
    libxml2-dev \
    libicu-dev \
    libzip-dev \
    zip \
    unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql mbstring exif pcntl bcmath gd intl zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/*

# Install Composer 2
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Copy shared PHP core package & app source (workspace-root Docker build context)
COPY packages/php-core /var/www/packages/php-core
COPY apps/sicare/composer.json /var/www/apps/sicare/composer.json
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-scripts

COPY apps/sicare /var/www/apps/sicare
RUN composer dump-autoload --optimize --no-dev

# Configure Apache DocumentRoot to point to apps/sicare/public
ENV APACHE_DOCUMENT_ROOT=/var/www/apps/sicare/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

# Ensure runtime writable directories belong to www-data
RUN mkdir -p /var/www/apps/sicare/storage/framework/cache \
             /var/www/apps/sicare/storage/framework/sessions \
             /var/www/apps/sicare/storage/logs \
             /var/www/apps/sicare/storage/secured_storage \
             /var/www/apps/sicare/public/uploads \
    && chown -R www-data:www-data /var/www/apps/sicare/storage /var/www/apps/sicare/public/uploads

HEALTHCHECK --interval=30s --timeout=5s --start-period=15s --retries=3 \
    CMD curl -fsS http://127.0.0.1/ >/dev/null || exit 1

EXPOSE 80
