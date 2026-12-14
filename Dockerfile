FROM php:8.4-apache

# PHP extensions
RUN apt-get update \
    && apt-get install -y --no-install-recommends libzip-dev libpq-dev \
    && docker-php-ext-install zip pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*

# Composer
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# Apache
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
RUN a2enmod headers

EXPOSE 80
