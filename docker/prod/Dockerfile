# Image de production du backend ERP Agile (php-fpm, code et dépendances).
#
# Construite et publiée par la CI (ghcr.io/mondje/erpagile/php) : rien n'est
# compilé chez le client. Les données vivent dans des volumes (base,
# fichiers déposés, clés, modules téléchargés, sauvegardes), l'image est
# remplacée telle quelle à chaque mise à jour.
FROM php:8.3-fpm AS base

RUN apt-get update && apt-get install -y --no-install-recommends \
        unzip libicu-dev libonig-dev libzip-dev libpq-dev libpng-dev libjpeg62-turbo-dev \
        curl ca-certificates \
    && docker-php-ext-configure gd --with-jpeg \
    && docker-php-ext-install pdo_pgsql gd intl zip opcache \
    && pecl install redis && docker-php-ext-enable redis \
    && install -d /usr/share/postgresql-common/pgdg \
    && curl -fsSL -o /usr/share/postgresql-common/pgdg/apt.postgresql.org.asc https://www.postgresql.org/media/keys/ACCC4CF8.asc \
    && . /etc/os-release \
    && echo "deb [signed-by=/usr/share/postgresql-common/pgdg/apt.postgresql.org.asc] https://apt.postgresql.org/pub/repos/apt ${VERSION_CODENAME}-pgdg main" > /etc/apt/sources.list.d/pgdg.list \
    && apt-get update && apt-get install -y --no-install-recommends postgresql-client-16 \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

RUN { \
        echo "memory_limit=512M"; \
        echo "upload_max_filesize=100M"; \
        echo "post_max_size=100M"; \
        echo "expose_php=Off"; \
        echo "opcache.enable=1"; \
        echo "opcache.memory_consumption=192"; \
        echo "opcache.max_accelerated_files=30000"; \
        echo "opcache.validate_timestamps=1"; \
        echo "opcache.revalidate_freq=2"; \
    } > /usr/local/etc/php/conf.d/erpagile.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/app

FROM base AS build
ENV COMPOSER_ALLOW_SUPERUSER=1 APP_ENV=prod
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
# --optimize-autoloader, jamais --classmap-authoritative : un module téléchargé
# depuis le Marketplace ajoute des classes que seul le chargement PSR-4 trouve.
# Publisher tools (key generation, licence issuing, module packaging) never
# ship to customers: they belong to the publisher's own checkout.
RUN rm -f src/Command/LicenseIssueCommand.php src/Command/MarketplaceKeygenCommand.php src/Command/PackageModuleCommand.php \
    && composer dump-autoload --no-dev --optimize \
    && rm -rf var/* tests docker/php .env.dev .env.test \
    && mkdir -p var public/uploads config/jwt
# Official Marketplace known at build time: Premium modules (commercial licence)
# are left out of the public image and downloaded, signed, from the Marketplace.
# Without it the image keeps them, so that no installation loses a module.
ARG ERPAGILE_MARKETPLACE_URL=""
ARG ERPAGILE_MARKETPLACE_PUBLIC_KEYS=""
RUN if [ -n "$ERPAGILE_MARKETPLACE_URL" ] && [ -n "$ERPAGILE_MARKETPLACE_PUBLIC_KEYS" ]; then \
        for manifest in src/Modules/*/module.php; do \
            grep -q "LicenseRef-ERPAgile-Commercial" "$manifest" && rm -rf "$(dirname "$manifest")"; \
        done; \
        composer dump-autoload --no-dev --optimize; \
    fi; ls src/Modules

FROM base AS production
ARG ERPAGILE_MARKETPLACE_URL=""
ARG ERPAGILE_MARKETPLACE_PUBLIC_KEYS=""
ENV APP_ENV=prod APP_DEBUG=0 ERPAGILE_IMAGE=1 \
    ERPAGILE_MARKETPLACE_URL=$ERPAGILE_MARKETPLACE_URL \
    ERPAGILE_MARKETPLACE_PUBLIC_KEYS=$ERPAGILE_MARKETPLACE_PUBLIC_KEYS
COPY --from=build /var/www/app /var/www/app
# Official keys pinned in the image, outside the environment and the volumes:
# licences are only accepted when signed by the publisher (MarketplaceConfig).
RUN if [ -n "$ERPAGILE_MARKETPLACE_PUBLIC_KEYS" ]; then \
        mkdir -p /usr/local/etc/erpagile \
        && echo "$ERPAGILE_MARKETPLACE_PUBLIC_KEYS" | tr ',' '\n' | sed 's/^ *//;s/ *$//' > /usr/local/etc/erpagile/official-keys \
        && chmod 444 /usr/local/etc/erpagile/official-keys; \
    fi
# Modules livrés avec cette version : recopiés au démarrage dans le volume des
# modules (src/Modules), qui garde aussi ceux téléchargés depuis le Marketplace.
RUN mkdir -p /opt/erpagile && cp -a src/Modules /opt/erpagile/modules \
    && cp docker/prod/entrypoint.sh /usr/local/bin/erp-entrypoint \
    && sed -i 's/\r$//' /usr/local/bin/erp-entrypoint && chmod +x /usr/local/bin/erp-entrypoint
HEALTHCHECK --interval=30s --timeout=5s --start-period=120s CMD php -r 'exit(@fsockopen("127.0.0.1", 9000) ? 0 : 1);' || exit 1
ENTRYPOINT ["erp-entrypoint"]
CMD ["php-fpm"]
