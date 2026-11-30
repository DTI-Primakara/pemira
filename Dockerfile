# Pinned to a patch release (CVE fixes), not a floating 8.4 tag. Debian trixie base.
FROM php:8.4.28-apache

RUN apt-get update && apt-get install -y \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype-dev \
    libonig-dev \
    libzip-dev \
    libicu-dev \
    libgmp-dev \
    ca-certificates \
    zip \
    unzip \
    git \
    curl \
    supervisor \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_mysql mbstring zip exif pcntl gd gmp intl opcache \
    && pecl install -o -f redis && rm -rf /tmp/pear && docker-php-ext-enable redis

RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

# Node only builds the assets (Vite); node_modules is removed after the build.
RUN curl -fsSL https://deb.nodesource.com/setup_22.x | bash - \
    && apt-get install -y nodejs \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/

ENV APACHE_DOCUMENT_ROOT=/var/www/public
RUN sed -ri -e 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!/var/www/!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/apache2.conf /etc/apache2/conf-available/*.conf

# Apache logs to stdout/stderr, so Coolify shows them.
RUN echo "ServerName localhost" >> /etc/apache2/apache2.conf \
    && sed -i 's|ErrorLog ${APACHE_LOG_DIR}/error.log|ErrorLog /dev/stderr|g' /etc/apache2/apache2.conf \
    && sed -i 's|CustomLog ${APACHE_LOG_DIR}/access.log combined|CustomLog /dev/stdout combined|g' /etc/apache2/apache2.conf \
    && a2enmod rewrite

RUN mkdir -p /var/log/supervisor && chown -R www-data:www-data /var/log/supervisor

RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php/pemira.ini "$PHP_INI_DIR/conf.d/zz-pemira.ini"
COPY docker/supervisor/ /etc/

# Composer and npm dependencies first, so these layers are cached between builds.
COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-scripts --no-autoloader --prefer-dist

COPY package.json package-lock.json ./
RUN npm ci

# The build runs `php artisan wayfinder:generate` (Wayfinder Vite plugin), so PHP and vendor come first.
# Dev packages go after the build; the package cache that still names them goes too (entrypoint rebuilds it).
COPY . .
RUN composer dump-autoload --no-scripts \
    && NODE_ENV=production npm run build \
    && composer install --no-interaction --no-dev --no-scripts --optimize-autoloader --prefer-dist \
    && rm -rf node_modules bootstrap/cache/*.php

RUN chown -R www-data:www-data /var/www \
    && chmod -R 775 /var/www/storage /var/www/bootstrap/cache

COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 80

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
