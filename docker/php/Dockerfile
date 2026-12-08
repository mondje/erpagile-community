FROM php:8.3-fpm

# Install system dependencies for Alpine
RUN apt-get update && apt-get install -y \
    git \
    unzip \
    libicu-dev \
    libonig-dev \
    libzip-dev \
    libpq-dev \
    libpng-dev \
    libjpeg62-turbo-dev \
    && docker-php-ext-configure pgsql -with-pgsql=/usr/local/pgsql \
    && docker-php-ext-configure gd --with-jpeg \
    && docker-php-ext-install \
        pdo_pgsql \
        gd \
        intl \
        zip \
        opcache \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Client PostgreSQL 16 (pg_dump, pg_restore, psql) pour erpagile:backup et
# erpagile:restore. Il doit être de la version du serveur : celle de Debian est
# plus ancienne, on prend le dépôt officiel PostgreSQL.
RUN apt-get update && apt-get install -y --no-install-recommends curl ca-certificates \
    && install -d /usr/share/postgresql-common/pgdg \
    && curl -fsSL -o /usr/share/postgresql-common/pgdg/apt.postgresql.org.asc https://www.postgresql.org/media/keys/ACCC4CF8.asc \
    && . /etc/os-release \
    && echo "deb [signed-by=/usr/share/postgresql-common/pgdg/apt.postgresql.org.asc] https://apt.postgresql.org/pub/repos/apt ${VERSION_CODENAME}-pgdg main" > /etc/apt/sources.list.d/pgdg.list \
    && apt-get update && apt-get install -y --no-install-recommends postgresql-client-16 \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

# Increase memory limit
RUN { \
        echo "memory_limit=512M"; \
        echo "upload_max_filesize=100M"; \
        echo "post_max_size=100M"; \
        } > /usr/local/etc/php/conf.d/memory-limit.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/app

# Clés JWT et dépendances préparées au démarrage (voir entrypoint.sh)
COPY docker/php/entrypoint.sh /usr/local/bin/erp-entrypoint
# sed : retire les fins de ligne Windows (CRLF) si le dépôt a été cloné sous Windows
RUN sed -i 's/\r$//' /usr/local/bin/erp-entrypoint && chmod +x /usr/local/bin/erp-entrypoint
ENTRYPOINT ["erp-entrypoint"]
CMD ["php-fpm"]
