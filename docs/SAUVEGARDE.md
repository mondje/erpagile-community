# Sauvegarde et restauration

Une sauvegarde qui n'a jamais été restaurée n'est pas une sauvegarde. Ce guide décrit comment les produire, où les garder et comment les restaurer, puis comment vérifier régulièrement qu'elles fonctionnent.

## 1. Contenu d'une sauvegarde

`bin/console erpagile:backup` produit une archive datée, `erpagile-AAAAMMJJ-HHMMSS.tar.gz`, qui contient :

| Élément | Contenu |
|---|---|
| `database.dump` | La base complète (toutes les sociétés, tous les modules), au format de `pg_dump`. |
| `uploads/` | Les fichiers déposés par les utilisateurs, par exemple les photos de profil. |
| `manifest.json` | La date, le serveur d'origine, les modules installés et leurs versions. |

L'archive ne contient **aucun secret** : ni `.env.prod.local`, ni les clés JWT (`config/jwt/*.pem`). Conservez-les à part, dans un coffre-fort ou un gestionnaire de mots de passe. Sans eux, on peut quand même restaurer, mais il faut en générer de nouveaux, et les utilisateurs se reconnectent.

L'archive contient en revanche toutes les données de l'entreprise : salaires, clients, comptabilité. Protégez-la comme telle. Elle est créée avec les droits `0640`. Pour la chiffrer avant de la sortir du serveur, voir la section 3.

## 2. Sauvegarde automatique

Le dossier par défaut est `var/backups`. Pour en choisir un autre, définissez `BACKUP_DIR` dans `.env.prod.local`, par exemple un disque monté : `BACKUP_DIR=/srv/sauvegardes/erpagile`.

**Avec le déploiement Docker (`deploy/`), rien à faire** : le conteneur `scheduler` fait une sauvegarde chaque nuit à 2 h et garde les 14 plus récentes. L'heure, le nombre conservé et le résultat de chaque nuit se règlent et se lisent dans **Administration › Serveur › Tâches automatiques**. Une sauvegarde en échec y apparaît en rouge.

Sans Docker, lancez le planificateur chaque minute par cron, sur le serveur (`crontab -e`) :

```cron
* * * * * cd /srv/erpagile-backend && php bin/console erpagile:scheduler:run >> /var/log/erpagile-scheduler.log 2>&1
```

Une sauvegarde à la main reste possible à tout moment (voir les commandes ci-dessous) ; elle renvoie un code de sortie non nul en cas d'échec, à brancher sur votre supervision si vous le souhaitez.

Commandes utiles :

```bash
bin/console erpagile:backup                     # une sauvegarde maintenant
bin/console erpagile:backup --dir=/mnt/nas      # vers un autre dossier
bin/console erpagile:backup --list              # sauvegardes présentes
```

## 3. Copie hors du serveur

Une sauvegarde gardée sur le même disque disparaît avec lui en cas de panne, de vol ou de rançongiciel. Copiez chaque nuit les archives ailleurs, par exemple :

```cron
# 3 h : copie vers un NAS (rsync) ou un stockage objet (rclone)
0 3 * * * rsync -a --delete /srv/erpagile-backend/var/backups/ sauvegarde@nas.local:/volume1/erpagile/
0 3 * * * rclone sync /srv/erpagile-backend/var/backups/ distant:erpagile-sauvegardes
```

Pour chiffrer une archive avant de l'envoyer :

```bash
gpg --symmetric --cipher-algo AES256 erpagile-20261003-021500.tar.gz
```

Règle simple : trois copies, sur deux supports différents, dont une hors du site.

## 4. Restaurer

```bash
docker compose exec php php bin/console erpagile:restore var/backups/erpagile-20261003-021500.tar.gz
```

La commande :

1. affiche le contenu de la sauvegarde (date, serveur, modules) et demande confirmation (`--force` pour l'automatiser) ;
2. **sauvegarde l'état actuel** par précaution (`--no-safety-backup` pour s'en passer) ;
3. vide la base et la recharge entièrement, en une seule transaction : en cas d'erreur, la base reste dans l'état précédent ;
4. remplace les fichiers des utilisateurs ;
5. rejoue les migrations, pour mettre à niveau une sauvegarde plus ancienne que le code installé (`--skip-migrations` pour s'en passer).

Le code doit comporter les modules présents dans la sauvegarde : ils sont listés dans le manifeste. Pour restaurer sur un serveur neuf :

1. installez ERP Agile en suivant `docs/DEPLOIEMENT.md`, jusqu'au démarrage des conteneurs, sans lancer l'assistant d'installation ;
2. copiez l'archive sur le serveur ;
3. lancez `erpagile:restore`.

L'utilisateur de la base doit être propriétaire du schéma `public`. C'est le cas avec le `compose.yaml` fourni.

## 5. Tester la restauration chaque mois

Sur une machine de test, jamais sur la production :

```bash
bin/console erpagile:restore /chemin/vers/la/derniere/sauvegarde.tar.gz --force
```

Puis connectez-vous et vérifiez quelques points :

- la dernière facture saisie est présente ;
- la balance générale est équilibrée ;
- le dernier bulletin de paie est présent ;
- les photos de profil s'affichent.

Notez la date du test et la durée de la restauration : c'est votre délai de reprise réel.

## 6. Prérequis techniques

- `pg_dump`, `pg_restore` et `psql`, dans la version du serveur PostgreSQL (16). L'image `docker/php/Dockerfile` les installe depuis le dépôt officiel de PostgreSQL. Si vous reconstruisez une ancienne image : `docker compose build php`.
- Base PostgreSQL. Les autres moteurs ne sont pas pris en charge par ces commandes.
- Espace disque : comptez environ deux fois la taille de la base pendant la sauvegarde, car l'archive est construite dans le dossier temporaire.
