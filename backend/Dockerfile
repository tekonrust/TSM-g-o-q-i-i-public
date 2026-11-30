# syntax=docker/dockerfile:1

# --- Stage 1: autoloader (and any runtime Composer packages) ---------------
FROM composer:2.11 AS vendor
WORKDIR /app
COPY composer.json composer.lock* ./
# No runtime packages today; once composer.lock is committed, install them.
RUN if [ -f composer.lock ]; then \
      composer install --no-dev --no-interaction --no-progress --no-scripts --no-autoloader --ignore-platform-reqs; \
    fi
COPY src ./src
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative

# --- Stage 2: runtime --------------------------------------------------------
FROM php:8.3-apache
RUN docker-php-ext-install pdo_mysql \
 && a2enmod headers \
 && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-app.ini"
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf

WORKDIR /var/www/html
COPY --from=vendor /app/vendor ./vendor
COPY public ./public
COPY src ./src
COPY bin ./bin

# All configuration and secrets come from environment variables at run time.
EXPOSE 80
HEALTHCHECK --interval=10s --timeout=3s --start-period=10s --retries=6 \
  CMD curl -fsS http://localhost/api/health || exit 1
