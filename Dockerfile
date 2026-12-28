FROM php:8.3-fpm-alpine

# Install system dependencies
RUN apk add --no-cache \
    bash \
    git \
    curl \
    zip \
    unzip \
    icu-dev \
    oniguruma-dev \
    libzip-dev \
    mysql-client \
    && docker-php-ext-install \
        pdo \
        pdo_mysql \
        mbstring \
        zip \
        exif \
        pcntl \
        bcmath \
        intl \
        opcache

# phpredis, for the Redis cache store (CACHE_STORE=redis on the server)
RUN apk add --no-cache --virtual .build-deps $PHPIZE_DEPS \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps

COPY docker/php/uploads.ini $PHP_INI_DIR/conf.d/uploads.ini

# Install Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www/html

# Copy full application source first
COPY . .

# Install PHP dependencies
RUN composer install --no-dev --optimize-autoloader --no-interaction

# Permissions
RUN chown -R www-data:www-data storage bootstrap/cache

# Every container caches config, routes and events from its .env before it starts its command.
COPY docker/entrypoint.sh /usr/local/bin/aram-entrypoint
RUN chmod +x /usr/local/bin/aram-entrypoint
ENTRYPOINT ["aram-entrypoint"]

# Expose FPM port
EXPOSE 9000

CMD ["php-fpm"]