# Mise en production d'ERP Agile

Ce guide décrit l'installation chez un client. La voie simple tient en quelques minutes et ne demande aucune ligne de commande ; la suite du document décrit le détail, pour une installation tenue à la main.

## 0. La voie simple

ERP Agile est livré en **images Docker publiées** (`ghcr.io/mondje/erpagile/php` et `ghcr.io/mondje/erpagile/web`) : rien n'est compilé chez le client. Tout se télécharge depuis le dépôt public **[github.com/mondje/erpagile](https://github.com/mondje/erpagile)** : application de bureau, dossier `deploy/` (archive `erpagile-deploy.zip` jointe à chaque version), installation en une ligne (`curl -fsSL https://raw.githubusercontent.com/mondje/erpagile/main/get.sh | sh`).

| Situation | Comment |
|---|---|
| Serveur = un PC du bureau (Windows, macOS, Linux) | Application **ERP Agile** › écran de connexion › **Installer ou gérer un serveur** › *Sur ce poste* : vérification de Docker, deux questions (réseau local ou nom de domaine), installation. |
| Serveur Linux distant (VPS, salle serveur) | Même écran, onglet *Serveur distant (SSH)* : adresse, compte, mot de passe ou clé ; l'application envoie les fichiers et lance `install.sh`. |
| Administrateur à l'aise avec un terminal | `curl -fsSL https://raw.githubusercontent.com/mondje/erpagile/main/get.sh \| sh`, ou `sh install.sh` dans le dossier `deploy/` (Docker proposé à l'installation, secrets créés au hasard). |

Ensuite :

- **Première connexion :** l'adresse affichée ouvre l'assistant (administrateur, société, modules).
- **Téléphones et postes :** Administration › **Connecter un appareil** affiche un QR code. L'appareil photo ouvre l'ERP dans le navigateur (« Ajouter à l'écran d'accueil » en fait une application, qui marche sans réseau) ; l'application ERP Agile le lit sur son premier écran et se relie au serveur.
- **Entretien :** Administration › **Maintenance** : mise à jour, mise à niveau de la base, modules, écrans, sauvegardes (téléchargeables), démonstration, en boutons. Sur le serveur, la même chose sans Docker à connaître : `sh erpagile.sh` (menu) ; dans l'application de bureau, les mêmes boutons.

L'interface est servie par le serveur lui-même (même adresse que l'API) : aucune adresse à configurer, pas de CORS. Les applications installées demandent l'adresse du serveur au premier lancement (`GET /system/instance` la vérifie).

**Nom de domaine ou réseau local ?** Avec un nom de domaine pointant vers le serveur, Caddy obtient seul le certificat HTTPS : téléphones en déplacement, caméra (codes-barres) et application mobile fonctionnent. Sans nom de domaine, ERP Agile répond en HTTP sur le réseau local : simple, mais la caméra et l'application mobile, qui exigent HTTPS, ne marcheront pas ; le navigateur des postes, si.

**Mises à jour :** le bouton « Mettre à jour ERP Agile » dépose une demande lue par le conteneur de mise à jour (`updater`, actif sous Linux et macOS), qui sauvegarde, tire les nouvelles images et redémarre ; la base est mise à niveau au démarrage du conteneur `php` (`erpagile:upgrade`). Sous Windows, la mise à jour se fait depuis l'application ERP Agile.

**Publication (éditeur) :** le code reste dans les dépôts privés ; ce qui est distribué part dans le dépôt public `mondje/erpagile`. Pour publier une version, augmentez le numéro (`VERSION` du backend, `version` de `package.json` et de `src-tauri/tauri.conf.json` côté frontend, même numéro partout) et poussez sur `main` : la CI publie les images `X.Y.Z`, `X.Y` et `stable`, recopie `deploy/` dans le dépôt public, y crée la version `vX.Y.Z` avec `erpagile-deploy.zip` et les installateurs de l'application de bureau. Chaque poussée sur `main` publie aussi les images `edge`, pour essai. Une étiquette git `vX.Y.Z` fait la même chose. Secret requis dans les deux dépôts : `DIST_TOKEN` (écriture du contenu de `mondje/erpagile`). Les images portent le lien vers le dépôt public (`org.opencontainers.image.source`) : rendez les paquets `erpagile/php` et `erpagile/web` publics une fois, après leur première publication (Packages › Package settings › Change visibility).

Pour une installation tenue à la main (sans les images), suivez les sections ci-dessous. Comptez une demi-journée.

## 1. Prérequis

- Serveur Linux 64 bits : 2 vCPU, 4 Go de mémoire et 40 Go de disque au minimum.
- Docker et Docker Compose v2.
- Un nom de domaine pointant vers le serveur (exemple ci-dessous : `erp.client.ci`).
- Un compte SMTP pour les emails (mot de passe oublié, envoi des factures).
- Une destination de sauvegarde hors du serveur : disque externe, NAS ou stockage objet.

### Installation sans Docker

L'image Docker fournit tout. Sur un PHP installé à la main (8.2 au moins), vérifiez les extensions avec `php -m` : `pdo_pgsql`, `intl`, `gd` (avec JPEG), `zip`, `mbstring`, `sodium`, `iconv`, `ctype`, `opcache`.

`gd` sert à dessiner le logo de la société dans les PDF (factures, bulletins, tickets de caisse). Sans elle, les documents sortent sans logo et le journal l'indique. Pour l'activer :

- Debian, Ubuntu : `sudo apt install php8.3-gd`, puis redémarrer PHP-FPM ou le serveur web.
- Windows (WAMP, XAMPP, PHP seul) : dans `php.ini`, retirer le `;` devant `extension=gd`, puis redémarrer le serveur.
- Pour le serveur intégré (`symfony serve`, `php -S`), c'est le `php.ini` affiché par `php --ini` qui compte.

## 2. Secrets et configuration

Créez `.env.prod.local` à la racine du backend. Ce fichier n'est jamais versionné ; ne copiez jamais `.env.prod` d'une autre installation.

```dotenv
APP_ENV=prod
APP_DEBUG=0
APP_SECRET=<64 caractères aléatoires : openssl rand -hex 32>

DATABASE_URL="postgresql://erp:<mot de passe fort>@database:5432/erpagile?serverVersion=16&charset=utf8"

# Clés JWT : la phrase de passe protège la clé privée (openssl rand -hex 32).
JWT_PASSPHRASE=<phrase de passe>

MAILER_DSN=smtp://<utilisateur>:<mot de passe>@<serveur smtp>:587
MAILER_FROM='ERP Agile <no-reply@client.ci>'

# Adresse publique du frontend : sert aux liens envoyés par email.
APP_FRONTEND_URL=https://erp.client.ci
CORS_ALLOW_ORIGIN='^https://erp\.client\.ci$'

# Adresse du proxy HTTPS, pour que la limitation des connexions voie l'adresse du client.
TRUSTED_PROXIES=127.0.0.1,REMOTE_ADDR

# Dossier des sauvegardes nocturnes (voir docs/SAUVEGARDE.md).
BACKUP_DIR=/srv/sauvegardes/erpagile
```

Puis générez les clés JWT. Le script `docker/php/entrypoint.sh` le fait aussi au premier démarrage du conteneur.

```bash
php bin/console lexik:jwt:generate-keypair --skip-if-exists
chmod 640 config/jwt/*.pem
```

## 3. Démarrage

```bash
docker compose up -d --build
docker compose exec php composer install --no-dev --optimize-autoloader
docker compose exec php php bin/console doctrine:migrations:migrate -n
docker compose exec php php bin/console erpagile:modules:sync
docker compose exec php php bin/console cache:warmup
```

Frontend :

```bash
cd erpagile-frontend
echo "VITE_API_BASE_URL=https://erp.client.ci" > .env.production
npm ci && npm run build        # produit dist/
```

Servez `dist/` avec le même nginx que l'API. Toute URL inconnue doit renvoyer `index.html` (application monopage).

### Fichiers déposés (logos, photos)

php-fpm écrit sous l'utilisateur `www-data` dans `public/uploads/`. Au démarrage, le conteneur `php` crée ce dossier et le lui attribue. Si l'enregistrement d'un logo signale « dossier non accessible en écriture » (ou, sur une version antérieure, « mkdir(): Permission denied »), redémarrez le conteneur, ou corrigez à la main :

```bash
docker compose exec php sh -c 'mkdir -p public/uploads/logos public/uploads/profile_photos && chown -R www-data:www-data public/uploads'
```

Ce dossier fait partie des sauvegardes (`erpagile:backup`).

## 4. HTTPS

ERP Agile ne doit jamais être exposé en HTTP. HTTPS est aussi ce qui permet aux téléphones d'ouvrir la caméra (contrôle d'accès) et à l'application de s'ouvrir sans serveur (service worker, Wi-Fi coupé) : le navigateur refuse les deux à une adresse `http://192.168…`. Le plus simple est Caddy, qui obtient et renouvelle seul le certificat Let's Encrypt :

```caddyfile
erp.client.ci {
    encode gzip
    handle /api/* {
        reverse_proxy 127.0.0.1:8080
    }
    handle /system/* {
        reverse_proxy 127.0.0.1:8080
    }
    # Fichiers déposés (logos, photos de profil).
    handle /uploads/* {
        reverse_proxy 127.0.0.1:8080
    }
    handle {
        root * /srv/erpagile-frontend/dist
        try_files {path} /index.html
        file_server
    }
}
```

Avec nginx : certbot, `proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;` et `X-Forwarded-Proto $scheme`.

Fermez au pare-feu tous les ports sauf 80 et 443, et 22 pour l'administration. PostgreSQL et Redis ne doivent pas être joignables de l'extérieur : retirez leurs `ports:` dans `compose.yaml` en production.

## 5. Première connexion

Ouvrez `https://erp.client.ci` : l'assistant d'installation crée l'administrateur, la société (pays et devise) et les modules.

## 6. Sécurité en place

| Mesure | Détail |
|---|---|
| Mots de passe | 8 caractères au moins et une robustesse moyenne, contrôlés avant hachage |
| Tentatives de connexion | 5 échecs par compte et par adresse, ou 20 par adresse : blocage de 15 minutes |
| Mot de passe oublié | Lien à usage unique valable 1 heure ; seule l'empreinte du jeton est stockée ; même réponse que le compte existe ou non |
| Sessions | Jeton JWT de 24 h ; un changement de mot de passe ferme les sessions ouvertes avant lui ; un compte désactivé est refusé immédiatement |
| Gestion des comptes | Réservée aux droits de l'administration ; seul un administrateur crée ou modifie un administrateur |

### Modules téléchargés depuis le Marketplace

Par défaut, le téléchargement est **désactivé** : seuls les modules livrés sur le disque (`src/Modules`) s'installent. Pour l'activer, renseignez dans l'environnement du serveur (`.env.local` ou variables du conteneur, jamais dans `.env`) :

| Variable | Contenu |
|---|---|
| `MARKETPLACE_URL` | Adresse HTTPS de l'API du Marketplace (HTTP n'est admis que vers la machine locale) |
| `MARKETPLACE_TOKEN` | Jeton d'accès de cette instance (secret) |
| `MARKETPLACE_PUBLIC_KEYS` | Clé(s) publique(s) Ed25519 de confiance fournies par l'éditeur, en base64, séparées par des virgules |

Un module est du code exécuté sur votre serveur. Avant d'écrire quoi que ce soit, l'instance vérifie :

1. que l'empreinte SHA-256 de l'archive reçue est bien celle annoncée ;
2. que la signature de l'éditeur (Ed25519) couvre ce code de module, cette version et cette empreinte, avec l'une des clés de confiance ;
3. que l'archive ne contient qu'un dossier de module, sans chemin qui en sorte, sans lien symbolique, et dans les limites de taille ;
4. que son manifeste déclare bien le module et la version attendus.

Le module est ensuite mis en place d'un seul coup ; une installation n'écrase jamais un module déjà présent. Le dossier `src/Modules` et `var/` doivent être accessibles en écriture par PHP.

**Écran Administration › Applications.** Avec le Marketplace configuré, il affiche aussi les modules publiés que le serveur n'a pas encore (« Télécharger et installer »), les versions plus récentes (« Mise à jour x.y.z »), le prix et l'essai gratuit.

**Mises à jour des modules, livrés avec l'ERP ou téléchargés.** « Mettre à jour » télécharge la version publiée si elle est plus récente, avec les mêmes contrôles. Puis :
- l'ancien dossier est mis de côté dans `var/module-backups/` (trois versions gardées par module) et remplacé d'un coup ;
- les migrations du module, son crochet `upgrade` et ses applications sont joués ;
- si l'une de ces étapes échoue, l'ancienne version des fichiers est remise en place ;
- le cache de Symfony est reconstruit à la fin de la requête (sans cela, la production ne verrait ni les nouvelles routes ni les nouveaux services).

Un module livré n'a rien à faire reconnaître pour être mis à jour ou pour que sa licence soit renouvelée.

> N'utilisez pas `composer install --classmap-authoritative` pour l'ERP : un module téléchargé ajoute des classes que seul le chargement PSR-4 trouve. `--optimize-autoloader` convient.

Côté éditeur (depuis le dépôt de l'éditeur : ces outils ne sont livrés ni dans l'image ni dans l'édition Communauté) : `erpagile:marketplace:keygen --out=/chemin/hors/du/projet/signing.key` crée la paire de clés (la clé secrète ne quitte pas ce fichier) ; `erpagile:module:package <code> --key-file=…` construit l'archive signée d'un module et sa fiche (`.json` : version, empreinte, signature, à servir dans les en-têtes `X-Module-Version`, `X-Module-Sha256`, `X-Module-Signature`).

### Licences des modules sur abonnement

Les modules métier (CRM, Achats, Inventaire, Comptabilité, RH, Paie, Projets, Ventes) sont vendus en **abonnement annuel par installation**, avec **30 jours d'essai gratuit** chacun, comptés à partir de son installation sur cette instance (désinstaller puis réinstaller ne relance pas l'essai, reculer l'horloge du serveur non plus). Le module Administration est toujours inclus. À la fin de l'essai, sans licence, le module passe en lecture seule.

1. Dans **Administration › Applications**, rubrique **Licences**, copiez l'**identifiant de cette installation** (ou `bin/console erpagile:instance:id`) et communiquez-le à l'éditeur.
2. Collez la clé reçue (`EAL1.…`) dans **Clé de licence**, puis **Activer la licence** (ou `bin/console erpagile:license:activate <clé>`). La clé est vérifiée sur place, sans connexion : elle doit être signée par l'éditeur (`MARKETPLACE_PUBLIC_KEYS`) et émise pour cette installation.

   Avec le Marketplace configuré, rien à copier : après un paiement en ligne ou un renouvellement, **Récupérer ma licence** (même rubrique) l'obtient et l'active. Le planificateur le fait aussi de lui-même deux fois par jour (tâche « Récupération de la licence »).
3. Trente jours avant l'échéance, un bandeau prévient dans le module. Après l'échéance, un délai de grâce (15 jours en général) laisse tout fonctionner.
4. Passé ce délai, le module est en **lecture seule** : les données restent consultables et exportables, mais rien ne s'y écrit, administrateurs compris, jusqu'à l'activation d'une nouvelle clé.

Changer de serveur en gardant la base conserve l'identifiant (il est stocké en base) ; une réinstallation sur une base neuve en crée un nouveau, pour lequel l'éditeur réémet la licence.

## 7. Mises à jour

Depuis l'écran **Administration › Maintenance** : « Mettre à jour ERP Agile » (images) ou « Mettre à jour depuis le dépôt » (installation git : sauvegarde, `git pull --rebase`, `composer install`, mise à niveau, cache). Sur une installation tenue à la main, l'équivalent en commandes :

```bash
git pull --rebase
docker compose exec php composer install --no-dev --optimize-autoloader
docker compose exec php php bin/console erpagile:upgrade      # migrations, modules mis à jour, écrans
docker compose exec php php bin/console cache:clear
```

`erpagile:upgrade` remplace la suite `doctrine:migrations:migrate`, `erpagile:modules:sync`, `erpagile:module:migrate` et `erpagile:module:reseed-ui` des modules mis à jour. Dans le dépôt de développement, `bin/erp` offre ces raccourcis (`bin/erp update`, `bin/erp reseed payroll`, `bin/erp demo`…).

Faites toujours une sauvegarde avant une mise à jour (voir `docs/SAUVEGARDE.md`).

## Tâches automatiques

Le conteneur `scheduler` (déploiement Docker) passe chaque minute et joue les tâches arrivées à échéance :

| Tâche | Par défaut |
|---|---|
| Sauvegarde quotidienne (14 gardées) | chaque nuit à 2 h, active |
| Récupération de la licence | toutes les 12 h, active |
| Entretiens préventifs (Maintenance) | chaque jour à 6 h, active |
| Appels de loyer du mois (Immobilier) | chaque jour à 5 h 30, active |
| Relance des factures impayées (Comptabilité) | chaque jour à 8 h 30, **désactivée** (elle écrit aux clients) |
| Purge du journal d'audit | le 1er du mois, **désactivée** |

Chaque tâche s'active, se règle (heure, fréquence, options) et se lance à la demande dans **Administration › Serveur › Tâches automatiques**, avec le résultat des dernières exécutions. L'écran signale aussi un planificateur arrêté. Un module absent ou en lecture seule (licence) voit ses tâches sautées.

Hors Docker : `* * * * * php bin/console erpagile:scheduler:run` dans la crontab. En ligne de commande : `erpagile:scheduler:list`, `erpagile:scheduler:run <tâche>`.


## Instance de démonstration publique

Réservé à la vitrine de l'éditeur : **toutes les données sont effacées chaque nuit**.

1. Installez une instance comme ci-dessus, avec tous les modules, et créez l'administrateur (gardé secret).
2. Activez une licence d'acquisition émise pour cette installation (`erpagile:instance:id`, puis back-office du Marketplace › fiche du client › « Vendre le logiciel » sans échéance, et `erpagile:license:sync` ou `erpagile:license:activate`) : les modules Premium restent ouverts.
3. Dans `.env` : `DEMO_MODE=1`, `DEMO_PASSWORD=<mot de passe public, 8 caractères au moins et assez robuste, par exemple Lagune-Demo-2026>`, `DEMO_RESET_AT=03:00` (facultatif) et `MAILER_DSN=null://null` (aucun email ne part).
4. `bin/console erpagile:demo:reset --save-base` : enregistre l'installation de base (administrateur, modules, licence) dans `var/demo/base.tar.gz`.
5. `bin/console erpagile:demo:reset` : restaure la base et charge la société de démonstration avec ses profils (direction, comptable, commercial, caisse, RH). Ensuite la tâche automatique « Remise à zéro de la démonstration » le refait chaque nuit, datée du jour.

L'écran de connexion propose alors un bouton par profil. Les profils ne touchent ni aux comptes (mot de passe, double authentification, droits), ni au serveur (maintenance, modules, licences, sociétés), n'envoient aucun email et ne déposent aucun fichier.
Sur le site public, renseignez `DEMO_URL` dans le `.env.local` du Marketplace.

## 8. Liste de contrôle avant la mise en service

- [ ] `APP_ENV=prod`, `APP_DEBUG=0`, secrets propres à l'installation
- [ ] HTTPS actif, HTTP redirigé
- [ ] Ports de la base et de Redis fermés
- [ ] Email de test reçu (« Mot de passe oublié » sur un compte réel)
- [ ] Planificateur actif (Administration › Serveur › Tâches automatiques : « Planificateur actif »), sauvegarde de la nuit réussie et copiée hors du serveur, restauration testée (`erpagile:restore`)
- [ ] Paramètres légaux de la paie et des taxes validés par l'expert-comptable du client
- [ ] Marketplace : laissé désactivé, ou `MARKETPLACE_URL` en HTTPS avec la clé publique de l'éditeur dans `MARKETPLACE_PUBLIC_KEYS`
