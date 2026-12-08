# Achats — prise en main

Gérer les fournisseurs, passer les commandes, réceptionner la marchandise en stock et suivre ce qui reste à recevoir.

## Ce que contient le module

| Menu | Écrans |
|---|---|
| Tableau de bord | [Chiffres clés des achats](/purchase/dashboard) |
| Commandes | [Bons de commande](/purchase/orders), [Suivi des commandes](/purchase/orders/kanban) |
| Fournisseurs | [Fournisseurs](/purchase/suppliers), [Articles](/crm/products) |

La facture du fournisseur et son règlement se traitent en comptabilité, dans [Factures fournisseurs](/accounting/supplier-bills).

## Parcours avec la société de démonstration

1. Ouvrez [Fournisseurs](/purchase/suppliers). Ivoire Informatique Distribution est payé à 30 jours, Mobilier Pro Treichville à 45 jours.
2. Ouvrez [Bons de commande](/purchase/orders). Les deux commandes de la démonstration sont **reçues** : leurs articles sont entrés en stock au prix d'achat.
3. Ouvrez [Factures fournisseurs](/accounting/supplier-bills). La facture d'Ivoire Informatique Distribution est payée. Celle de Mobilier Pro Treichville ne l'est qu'à moitié : son **reste à payer** apparaît sur la fiche.
4. Passez une nouvelle commande pour vous exercer : **Nouvelle commande fournisseur**, fournisseur Mobilier Pro Treichville, une ligne de 5 « Fauteuil de bureau ergonomique » à 78 000. Enregistrez.
5. Sur la fiche, faites **Marquer comme envoyée**, puis **Confirmer la commande**, puis **Réceptionner**. Ouvrez l'[État du stock](/inventory/stock) : les 5 fauteuils sont arrivés.

## Au quotidien

### Fournisseurs

[Fournisseurs](/purchase/suppliers) › **Nouveau fournisseur** : raison sociale, interlocuteur, coordonnées, identifiant fiscal et **délai de paiement** en jours. Ce délai fixe l'échéance de ses factures.

### Le cycle d'une commande

| Étape | Action | Effet |
|---|---|---|
| Brouillon | saisie des lignes | modifiable |
| Envoyée | **Marquer comme envoyée** | la commande est partie chez le fournisseur |
| Confirmée | **Confirmer la commande** | le fournisseur l'a acceptée ; elle compte dans l'engagé |
| Reçue | **Réceptionner** | les quantités entrent en stock |

À la réception, chaque article entre dans l'**entrepôt de réception** de la commande, ou à défaut dans l'entrepôt principal, au prix unitaire de la commande : ce prix alimente le coût moyen du stock. Les lignes sans article (frais, services) n'entrent pas en stock.

Une commande se met à **Annuler** tant qu'elle n'est pas reçue, puis peut être **Remettre en brouillon**.

Le [Suivi des commandes](/purchase/orders/kanban) montre les commandes par étape ; faites glisser une carte pour l'avancer.

### La facture du fournisseur

Quand la facture arrive, saisissez-la dans [Factures fournisseurs](/accounting/supplier-bills) › **Nouvelle facture fournisseur**, avec la référence de la commande, puis faites **Comptabiliser**. Le guide [Comptabilité](/accounting/guide) explique la suite : règlement et lettrage.

## Le tableau de bord

Le [tableau de bord](/purchase/dashboard) répond à trois questions :

- **Qu'attend-on ?** Commandes à réceptionner et livraisons en retard.
- **Combien est engagé ?** Le montant commandé mais pas encore reçu (TTC).
- **Avec qui ?** Les principaux fournisseurs et les achats des six derniers mois.

## Bon à savoir

- Les articles achetés sont ceux du [catalogue](/crm/products), communs aux ventes et au stock.
- Une commande reçue ne se modifie plus : un retour au fournisseur se saisit comme mouvement de stock (voir le guide [Inventaire](/inventory/guide)).
