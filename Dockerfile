# EXTRACT for the course (Chapter 9): shows a non-root, minimal container.
# NOT TESTED by the author of this guide - build it only if Docker is installed, and read each line.
FROM php:8.3-cli-alpine

RUN apk add --no-cache unzip \
 && docker-php-ext-install pdo_mysql bcmath

WORKDIR /app
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts
COPY . .
RUN composer dump-autoload --optimize \
 && adduser -D -u 10001 app \
 && chown -R app:app storage bootstrap/cache

# never run as root inside the container
USER app
EXPOSE 8000
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
