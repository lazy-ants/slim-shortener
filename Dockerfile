FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-progress --prefer-dist --optimize-autoloader

FROM php:8.3-cli-alpine AS test
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-progress --prefer-dist
COPY . .
RUN vendor/bin/phpunit

FROM php:8.3-cli-alpine
WORKDIR /app
ENV BASE_URL=http://localhost:8080 DB_PATH=/data/links.sqlite
COPY --from=vendor /app/vendor ./vendor
COPY src ./src
COPY public ./public
RUN mkdir -p /data && chown www-data:www-data /data
USER www-data
VOLUME /data
EXPOSE 8080
CMD ["php", "-S", "0.0.0.0:8080", "-t", "public"]
