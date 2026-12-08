# ERP Agile — édition Communauté

ERP Agile est une suite de gestion open core, installée sur **votre** serveur : clients et ventes, achats, stock, projets, caisse, documents, discussion, agenda, ressources humaines et comptabilité.

Ce dépôt contient le **serveur de l'édition Communauté** : le socle et les modules gratuits, sous licence libre, ainsi que les modules freemium (RH, CRM, Comptabilité), dont le code est fourni. Les modules Premium (Paie, Hôtel, Restaurant, Point de vente, Billetterie, Pharmacie, Immobilier, Service client, Fabrication, Maintenance…) s'installent depuis le **Marketplace ERP Agile**, auquel chaque installation est reliée.

- Site, documentation et forum : voir le lien « Propulsé par ERP Agile » de l'écran de connexion.
- Installation pour une entreprise, sans compiler : [mondje/erpagile](https://github.com/mondje/erpagile).

## Les éditions

| | Communauté (ce dépôt) | Officielle |
|---|---|---|
| Socle, modules gratuits | ✅ LGPL v3 | ✅ |
| RH, CRM, Comptabilité | ✅ code fourni, applications premium sous licence | ✅ |
| Modules Premium | depuis le Marketplace, sous licence | ✅ |
| Prix | gratuit | abonnement mensuel, annuel, ou acquisition |

## Démarrer en développement

Il faut Docker et Git.

```sh
git clone <ce dépôt> erpagile && cd erpagile
docker compose up -d                 # PostgreSQL, Redis, PHP, nginx sur http://localhost:8080
docker compose exec php composer install
bin/erp migrate                      # base, modules, écrans
```

L'interface web se lance à part (dépôt de l'interface, `npm run dev` sur http://localhost:5173), ou utilisez l'image `ghcr.io/mondje/erpagile/web`.

Commandes utiles : `bin/erp update`, `bin/erp demo` (société de démonstration), `bin/erp console …`. Tests : `bin/prepare-test-db` puis `php vendor/bin/phpunit`.

## Écrire un module

Un module est un dossier de `src/Modules/` :

```
src/Modules/MonModule/
├── module.php          manifeste : code, version, licence, dépendances, applications
├── Domain/Entity/      entités Doctrine (tables préfixées)
├── Application/        logique métier
├── UI/Controller/      API (souvent un ResourceController : liste, fiche, formulaire)
├── Installer/          Installer.php : vues, menus, données de référence
├── Migrations/         VersionAAAAMMJJHHMMSS.php
├── translations/       textes fr et en
├── Guide/              guide.fr.md et guide.en.md (prise en main dans l'application)
└── LICENSE.txt         la licence de votre module
```

Les écrans se déclarent côté serveur (`ViewKit::resource()` : liste, formulaire, fiche, kanban, calendrier, tableau de bord) : un module n'a en général besoin d'aucun code d'interface. Inspirez-vous des modules `Project`, `Documents` ou `Inventory`.

Publiez votre module sur le Marketplace (espace éditeur) : il est vérifié, signé, puis proposé à toutes les installations. Vous fixez son prix ; vous touchez la part prévue par le programme éditeurs.

## Licences

- Socle et modules gratuits : **GNU LGPL v3 ou ultérieure** (`LICENSE`, `COPYING`).
- RH, CRM, Comptabilité : **Licence Freemium ERP Agile** (`LICENSE.txt` de chaque module).
- Conditions additionnelles et marque : `NOTICE`. En particulier, la mention **« Propulsé par ERP Agile »** et son lien restent visibles sur l'écran de connexion et dans « À propos », dans toute version, modifiée ou non. Le nom et le logo « ERP Agile » ne s'utilisent que pour indiquer l'origine du logiciel.

## Contribuer

Lisez `CONTRIBUTING.md` (règles de code et accord de contribution). Questions et entraide : le forum de la communauté.

---

**English.** ERP Agile Community edition: the server core and free modules under LGPL v3, plus the freemium modules (HR, CRM, Accounting) as source-available. Premium modules install from the ERP Agile Marketplace. Keep the "Powered by ERP Agile" notice (see `NOTICE`). Contributions: `CONTRIBUTING.md`.
