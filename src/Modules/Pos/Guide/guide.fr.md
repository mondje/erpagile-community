# Caisse — prise en main

Encaisser au comptoir, au bar ou au restaurant : ouverture et fermeture de caisse, encaissements par mode, remboursements, mouvements d'espèces, tickets et rapports Z, comptabilisation des ventes du jour.

## Ce que contient le module

| Menu | Écrans |
|---|---|
| Tableau de bord | [Chiffres clés de la caisse](/pos/dashboard) |
| Sessions | [Sessions ouvertes](/pos/sessions?open=true), [Mes sessions](/pos/sessions?mine=true), [À comptabiliser](/pos/sessions?status=closed), [Toutes les sessions](/pos/sessions) |
| Encaissements | [Encaissements du jour](/pos/payments?today=true), [Remboursements](/pos/payments?kind=refund), [Tous les encaissements](/pos/payments) |
| Configuration | [Caisses](/pos/registers) |

## Parcours avec la société de démonstration

1. Ouvrez [Caisses](/pos/registers) : la **Caisse principale** a été créée à l'installation ; le **Restaurant** et le **Bar de la piscine** ont la leur. Chacune porte son fond de caisse habituel et les textes de ses tickets.
2. Ouvrez [Sessions ouvertes](/pos/sessions?open=true), puis la session du restaurant : encaissements du jour, totaux par mode (espèces, carte, Mobile Money) et **Tiroir-caisse** avec les espèces attendues. Téléchargez le **Rapport de caisse (X / Z)** : en cours de journée, c'est un rapport X.
3. Dans **Mouvements d'espèces**, ajoutez un **Retrait** de 20 000 pour une remise en banque : les espèces attendues baissent d'autant.
4. Cliquez sur **Fermer la caisse** et saisissez les espèces comptées : l'écart s'affiche, le rapport devient un rapport Z.
5. Ouvrez [À comptabiliser](/pos/sessions?status=closed), puis la session fermée, et cliquez sur **Comptabiliser** : les ventes, la TVA et l'écart sont écrits dans le journal de caisse.
6. Ouvrez le [tableau de bord](/pos/dashboard) : ventes du jour, ticket moyen, ventes par heure, par mode d'encaissement et par activité.

## Au quotidien

### Ouvrir la caisse

[Toutes les sessions](/pos/sessions) › **Ouvrir une session** : choisissez la caisse et comptez le fond remis dans le tiroir (laissé vide, c'est le fond habituel de la caisse). Une caisse n'a qu'une session ouverte à la fois ; le caissier est celui qui l'ouvre.

### Encaisser

Le restaurant (et demain la billetterie) encaisse directement dans la session ouverte. Pour une vente qui ne vient d'aucun module, [Tous les encaissements](/pos/payments) › **Vente au comptoir** : libellé, montant TTC, mode, et en espèces le montant remis par le client — la monnaie à rendre est calculée. Chaque encaissement reçoit un numéro de ticket et s'imprime sur rouleau de 58 ou 80 mm.

Un encaissement enregistré ne se modifie pas et ne se supprime pas : on le **rembourse**, en tout ou en partie, dans la session ouverte. Le remboursement est un droit à part, qu'on réserve aux responsables.

### Fermer la caisse

**Fermer la caisse** demande les espèces comptées, fond compris. Le montant attendu (fond + espèces nettes + apports − retraits et dépenses) est figé, l'écart est enregistré et imprimé sur le rapport Z. Une session fermée par erreur se rouvre tant qu'elle n'est pas comptabilisée.

## Bon à savoir

- **Comptabilité :** la comptabilisation demande le module Comptabilité et un journal de caisse. Espèces au compte de caisse, carte, Mobile Money, chèque et virement au compte de banque, ventes hors taxes et TVA collectée, écart en charge ou en produit divers.
- **Droits :** ouvrir et fermer une caisse demande l'écriture sur le module ; rouvrir une session (`manage_cash_sessions`), comptabiliser (`post_cash_sessions`) et rembourser (`approve_refunds`) sont des droits du niveau Administration.
- **Tickets :** l'en-tête reprend l'adresse et les identifiants de la société, sauf si la caisse a son propre en-tête ; le pied est celui de la caisse.
