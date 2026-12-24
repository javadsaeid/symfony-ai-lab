FROM php:8.4-cli

# mbstring: string handling for Symfony
# pdo_pgsql: PostgreSQL driver (used in later steps for chat memory / vector store)
RUN apt-get update && apt-get install -y --no-install-recommends \
        libonig-dev \
        libpq-dev \
    && docker-php-ext-install -j"$(nproc)" mbstring pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

EXPOSE 8000

CMD ["php", "-S", "0.0.0.0:8000", "-t", "public", "public/router.php"]
