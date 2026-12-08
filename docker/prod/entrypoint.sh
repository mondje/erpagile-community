#!/bin/sh
# Démarrage du conteneur de production (php-fpm ou worker).
#
# À chaque démarrage, et donc après chaque mise à jour de l'image :
#   1. modules livrés recopiés dans le volume des modules (sans toucher aux
#      modules téléchargés) ;
#   2. clés JWT créées si absentes (volume des clés) ;
#   3. cache de l'ancienne version effacé ;
#   4. base attendue, puis mise à niveau (erpagile:upgrade) et cache préparé.
# Seul le conteneur php-fpm fait les étapes 2 à 4 ; le worker attend qu'il ait fini.
# Une étape en échec laisse un avertissement : le service démarre quand même,
# l'écran Maintenance permet de relancer la mise à niveau.
cd /var/www/app || exec "$@"

php docker/prod/sync-modules.php /opt/erpagile/modules src/Modules || echo "[erpagile] recopie des modules impossible" >&2

if [ "$1" = "php-fpm" ]; then
    mkdir -p config/jwt var public/uploads/logos public/uploads/profile_photos var/updater
    if [ ! -f config/jwt/private.pem ] || [ ! -f config/jwt/public.pem ]; then
        echo "[erpagile] clés JWT : création"
        php bin/console lexik:jwt:generate-keypair --overwrite --no-interaction || echo "[erpagile] clés JWT impossibles à créer" >&2
    fi
    rm -rf var/cache/prod var/cache/install-* var/ready

    # La base peut démarrer après nous (premier lancement, redémarrage du serveur).
    tries=0
    # pg_isready lit l'adresse de la base (sans les paramètres propres à Doctrine).
    until pg_isready -q -d "${DATABASE_URL%%\?*}"; do
        tries=$((tries + 1))
        if [ "$tries" -ge 60 ]; then echo "[erpagile] base de données injoignable" >&2; break; fi
        sleep 2
    done

    if [ "${AUTO_UPGRADE:-1}" = "1" ]; then
        php bin/console erpagile:upgrade --no-interaction || echo "[erpagile] mise à niveau en échec : voir Administration › Maintenance" >&2
    fi
    php bin/console cache:warmup --no-interaction >/dev/null || echo "[erpagile] préparation du cache en échec" >&2
    touch var/ready

    chmod 644 config/jwt/*.pem 2>/dev/null
    chown -R www-data:www-data var public/uploads src/Modules config/jwt 2>/dev/null
else
    # Worker : attend la fin de la mise à niveau faite par php-fpm.
    tries=0
    while [ ! -f var/ready ] && [ "$tries" -lt 150 ]; do tries=$((tries + 1)); sleep 2; done
fi

exec "$@"
