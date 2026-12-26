FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

FROM php:8.3-apache
RUN apt-get update && apt-get install -y --no-install-recommends mariadb-client \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install pdo_mysql \
    && a2enmod rewrite remoteip \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php.ini $PHP_INI_DIR/conf.d/dis.ini
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY . /var/www/html
COPY --from=vendor /app/vendor /var/www/html/vendor
RUN mkdir -p storage/cache storage/proofs && chown -R www-data:www-data storage
# schema.sql is re-runnable, so every deploy applies new tables and columns before serving.
CMD ["sh", "-c", "MYSQL_PWD=\"$DB_PASS\" mariadb --skip-ssl -h \"$DB_HOST\" -P \"$DB_PORT\" -u \"$DB_USER\" \"$DB_NAME\" < schema.sql && { php bin/tidy_listings.php || true; } && exec apache2-foreground"]
