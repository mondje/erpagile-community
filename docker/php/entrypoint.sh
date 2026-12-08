#!/bin/sh
# Démarrage du conteneur PHP : dépendances et clés JWT prêtes avant php-fpm.
#
# Les clés JWT (config/jwt/*.pem) sont des secrets : elles ne sont pas versionnées.
# Sur un dépôt fraîchement cloné, ou si JWT_PASSPHRASE a changé, elles sont
# (re)générées ici. Sans cela, la connexion échoue en 500 :
# « An error occurred while trying to encode the JWT token ».
#
# Ce script ne doit JAMAIS empêcher le démarrage : chaque étape peut échouer en
# laissant un avertissement, la commande du conteneur est toujours lancée.
cd /var/www/app || exec "$@"

if [ ! -f vendor/autoload_runtime.php ]; then
    composer install --no-interaction --prefer-dist || echo "[entrypoint] composer install a échoué" >&2
fi

# Seul le conteneur php-fpm s'occupe des clés (le worker partage le même dossier).
if [ "$1" = "php-fpm" ] && [ -f vendor/autoload.php ]; then
    # Vérifie que la clé privée s'ouvre avec la passphrase effective (.env puis
    # .env.local) et correspond à la clé publique. Extension PHP openssl : pas
    # besoin du binaire openssl dans l'image.
    if ! php -r '
        require "vendor/autoload.php";
        (new Symfony\Component\Dotenv\Dotenv())->bootEnv(".env");
        $dir = "config/jwt/";
        if (!is_file($dir."private.pem") || !is_file($dir."public.pem")) exit(1);
        $key = @openssl_pkey_get_private(file_get_contents($dir."private.pem"), $_SERVER["JWT_PASSPHRASE"] ?? "");
        if (!$key) exit(1);
        exit(trim(openssl_pkey_get_details($key)["key"]) === trim(file_get_contents($dir."public.pem")) ? 0 : 1);
    '; then
        echo "[entrypoint] Clés JWT absentes ou passphrase différente : génération."
        mkdir -p config/jwt
        php bin/console lexik:jwt:generate-keypair --overwrite --no-interaction \
            && php bin/console cache:clear --no-interaction >/dev/null \
            || echo "[entrypoint] génération des clés JWT impossible" >&2
    fi
    # php-fpm tourne sous www-data : les clés et le cache doivent lui être accessibles.
    chmod 644 config/jwt/*.pem 2>/dev/null
    mkdir -p var && chown -R www-data:www-data var 2>/dev/null
fi

# Fichiers déposés (logos, photos de profil) : php-fpm les écrit sous www-data.
# Le dossier du projet est monté depuis l'hôte (root ou l'utilisateur de la
# machine) : sans cela, le premier logo échoue en « mkdir(): Permission denied ».
# Le worker n'est pas concerné, seul php-fpm reçoit les envois.
if [ "$1" = "php-fpm" ]; then
    mkdir -p public/uploads/logos public/uploads/profile_photos \
        && chown -R www-data:www-data public/uploads 2>/dev/null \
        || echo "[entrypoint] public/uploads non modifiable : droits à donner à www-data" >&2
fi

exec "$@"
