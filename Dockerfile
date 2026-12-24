FROM php:8.4-cli

# mbstring: string handling for Symfony
# pdo_pgsql: PostgreSQL driver
# zip + unzip + git: Composer needs them to install/require packages
# inside the container (see docs/07, gotcha f)
RUN apt-get update && apt-get install -y --no-install-recommends \
        libonig-dev \
        libpq-dev \
        libzip-dev \
        unzip \
        git \
    && docker-php-ext-install -j"$(nproc)" mbstring pdo_pgsql zip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Install dependencies first (cached Docker layer). --no-scripts because
# bin/console does not exist yet at this point of the build.
COPY composer.json composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-scripts

COPY . .
RUN composer dump-autoload --optimize --no-interaction

EXPOSE 8000

CMD ["php", "-S", "0.0.0.0:8000", "-t", "public", "public/router.php"]
