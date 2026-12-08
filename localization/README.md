# Packs pays

Ce qui distingue une société ivoirienne d'une société sénégalaise ou française est décrit ici, en données. Le code métier ne cite ni pays, ni numéro de compte, ni sigle.

```
localization/
├── _frameworks/
│   ├── syscohada.php             référentiel comptable : plan, journaux, comptes par rôle
│   ├── syscohada.statements.php  états financiers : postes du bilan et du compte de résultat
│   ├── pcg.php
│   └── pcg.statements.php
├── ci/                           Côte d'Ivoire
│   ├── country.php       devise, langue, référentiel, taxes, identifiants légaux
│   └── payroll.php       régime de paie : paramètres et rubriques
├── sn/                           Sénégal
│   ├── country.php
│   └── payroll.php
├── cm/                           Cameroun (pays et paie)
├── ml/                           Mali (pays et paie)
├── km/                           Comores (pays, sans paie ; franc comorien)
├── bj bf cf cg cd ga gn gq gw ne td tg/   autres États de l'OHADA (pays, sans paie)
└── fr/                           France (plan comptable général, sans paie)
    └── country.php
```

Référentiels disponibles : `syscohada` (OHADA) et `pcg` (France). Un pays sans `payroll.php` reçoit un régime de paie vide, dans sa devise, que le client complète de ses rubriques.

Le **pays de la société** (Administration → Sociétés, ou l'étape 2 de l'installation) désigne son pack. À la création de la société, chaque module installé la dote de ce que le pack prévoit :

- **Comptabilité :** plan comptable, journaux et taxes.
- **Paie :** régime de paie, avec ses paramètres et ses rubriques.

Tout reste modifiable par le client. Rejouer un pack (`erpagile:module:migrate`, ou « Compléter depuis le pack du pays » en paie) n'ajoute que ce qui manque.

## country.php

| Clé | Rôle |
|---|---|
| `code` | ISO 3166-1 alpha-2 (le nom du dossier, en minuscules) |
| `currency` | ISO 4217, devise proposée par défaut |
| `language` | langue des données de référence (libellés de comptes, journaux, taxes) |
| `framework` | référentiel comptable, nom d'un fichier de `_frameworks/` |
| `legal` | libellé (`label`), sigle imprimé (`short`) et exemple (`placeholder`) de `tradeRegister`, `taxId` et `taxRegime` |
| `taxes` | `[libellé, taux, portée sale/purchase/both, rôle ou numéro de compte]` |
| `fiscal_year_start` | facultatif, premier jour de l'exercice au format `MM-JJ` (`01-01` par défaut, imposé dans l'espace OHADA) |

Les libellés sont une chaîne ou une carte `{fr, en}`.

## demo.php (facultatif)

Scénario de démonstration du pays, chargé par `bin/console erpagile:demo:load --country=<pays>` : société, articles, fournisseurs, clients, achats, opportunités, ventes, prestations, salariés, congés, projets. Les dates sont des décalages en jours par rapport au jour du chargement. Voir `ci/demo.php`.

## _frameworks/{référentiel}.php

| Clé | Rôle |
|---|---|
| `roles` | compte qui tient chaque rôle utilisé par le logiciel : `receivable`, `payable`, `vat_collected`, `vat_deductible`, `income`, `expense`, `bank`, `cash`, `salaries`, `social_charges`, `employee_advances`, `payroll_payable`, `social_security`, `withholding_tax`, `other_taxes`, et pour la clôture `result_profit`, `result_loss`, `retained_earnings`, `retained_losses`… |
| `chart` | `code => [libellé, type, lettrable]`, type parmi asset, liability, equity, income, expense |
| `journals` | `code => [libellé, type, rôle du compte par défaut]` |
| `year_end` | journaux de la clôture : `closing_journal` (solde des comptes de résultat), `opening_journal` (à-nouveaux) |

Un référentiel est partagé par plusieurs pays (le SYSCOHADA par les 17 États de l'OHADA).

## _frameworks/{référentiel}.statements.php

Structure du bilan et du compte de résultat, exécutée par `FinancialStatements` sans connaissance du référentiel :

| Clé | Rôle |
|---|---|
| `result_classes` | classes des comptes de résultat (`6`, `7`, `8` en SYSCOHADA) |
| `income_statement.lines` | `poste => [préfixes, product\|charge]`, le préfixe le plus long l'emporte |
| `income_statement.layout` | ordre d'affichage ; `[poste, ['+TA', '-RA']]` est un solde intermédiaire |
| `income_statement.totals`, `figures`, `result` | soldes mis en avant, chiffres clés, poste du résultat net |
| `balance_sheet.assets` / `liabilities` | ordre d'affichage ; `['heading', libellé]` ouvre un groupe, `[poste, [postes]]` est un total |
| `balance_sheet.accounts` | `[préfixes, poste si solde débiteur, poste si solde créditeur]` |
| `balance_sheet.*` | postes du total actif et passif, du report à nouveau, du résultat, des capitaux propres, de la trésorerie, des comptes non classés |
| `vat` | préfixes des comptes de TVA collectée et déductible (rapprochement de la déclaration) |
| `labels` | libellé `{fr, en}` de chaque poste |

Sans ce fichier, les états affichent un contrôle « référentiel non décrit » au lieu de chiffres faux.

## Ajouter un pays

1. Créer `localization/{code}/country.php`, en désignant un référentiel existant ou en en ajoutant un.
2. Facultatif : ajouter `payroll.php` (voir `ci/payroll.php`).
3. Lancer `php bin/phpunit tests/Unit/Localization` : le test de contrat vérifie le pack (codes ISO, rôles de compte, postes, totaux, calcul d'un bulletin).
4. Faire vérifier les taux par un expert-comptable du pays et citer les sources en tête de fichier.

Le pays apparaît aussitôt dans l'assistant d'installation et dans la fiche société.

Côté code, `App\Core\Localization\Localization` lit les packs : `account($company, 'receivable')`, `legal($company, 'taxId', $locale)`, `currency($company)`.
