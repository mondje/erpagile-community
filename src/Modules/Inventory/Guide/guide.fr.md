# Inventaire — prise en main

Savoir ce qu'il y a en stock, où, et pour quelle valeur ; enregistrer les entrées, sorties, transferts et ajustements.

## Ce que contient le module

| Menu | Écrans |
|---|---|
| Opérations | [État du stock](/inventory/stock), [Mouvements de stock](/inventory/moves), [Inventaires physiques](/inventory/counts) |
| Configuration | [Entrepôts](/inventory/warehouses), [Articles](/crm/products) |

Le stock bouge aussi depuis les autres modules : une commande fournisseur **réceptionnée** le fait entrer, une commande client **expédiée** le fait sortir.

## Parcours avec la société de démonstration

1. Ouvrez l'[État du stock](/inventory/stock). Pour chaque article et chaque entrepôt, vous lisez la quantité, le **coût moyen** et la **valeur**. Il reste 3 ordinateurs portables : 10 achetés, 3 vendus au Cabinet Kouassi et 4 à la Banque Atlantique.
2. Ouvrez [Mouvements de stock](/inventory/moves). On y retrouve les deux réceptions fournisseurs et les livraisons des commandes clients, chacune avec son **origine** (la référence de la commande).
3. Dans le CRM, expédiez la commande de la Mairie de Cocody (**Expédier (sortie de stock)**). Revenez à l'état du stock : il ne reste plus qu'un ordinateur et une imprimante.
4. Faites un inventaire physique : [Inventaires physiques](/inventory/counts) › **Nouvel inventaire**, entrepôt principal, puis **Ajouter les articles en stock**. Sur la ligne « Onduleur 1500 VA », saisissez **0** en quantité comptée (un onduleur abîmé), puis **Valider l'inventaire**. Un ajustement de -1 est passé : le stock d'onduleurs tombe à zéro et l'article apparaît **en rupture**.

## Au quotidien

### Les types de mouvement

| Type | Usage | Effet sur le stock |
|---|---|---|
| Réception | entrée hors commande fournisseur (don, retour client) | + quantité |
| Livraison | sortie hors commande client (casse, échantillon) | − quantité |
| Transfert interne | d'un entrepôt vers un autre (renseignez l'entrepôt de destination) | − à la source, + à la destination |
| Ajustement | écart constaté à l'inventaire | quantité positive ou négative |

Un mouvement est créé en **brouillon** et ne compte qu'une fois **validé** (**Valider le mouvement**). Un brouillon s'annule ; un mouvement validé ne se modifie plus : on passe un mouvement inverse.

Une sortie supérieure au stock disponible est refusée, avec le nom de l'article et les quantités en cause.

### Les entrepôts

[Entrepôts](/inventory/warehouses) › **Nouvel entrepôt** : code, nom, adresse, responsable. L'entrepôt **par défaut** reçoit les commandes fournisseurs qui n'en précisent pas et sert les expéditions des commandes clients.

### Faire un inventaire

1. [Inventaires physiques](/inventory/counts) › **Nouvel inventaire** : l'entrepôt à compter et la date.
2. **Ajouter les articles en stock** crée une ligne par article présent dans l'entrepôt, avec le **stock calculé**. Un article absent du stock s'ajoute à la main (bouton d'ajout de ligne).
3. Saisissez la **quantité comptée** de chaque article, au fil du comptage ; l'**écart** et sa valeur s'affichent aussitôt. Une ligne laissée vide n'est pas comptée : l'article reste tel quel.
4. **Valider l'inventaire** : chaque écart devient un **ajustement** validé, dont l'origine est la référence de l'inventaire (INV-…). Les ventes faites pendant le comptage sont prises en compte : l'écart est relu au moment de la validation.

Valider demande le droit de validation des inventaires (niveau Administration) : un écart change la valeur du stock. Les médicaments de la Pharmacie, suivis par lots, ne s'inventorient pas ici.

## Bon à savoir

- **Coût moyen :** chaque entrée au prix d'achat recalcule le coût moyen pondéré de l'article. La valeur du stock est la quantité multipliée par ce coût.
- **Articles :** ils sont communs aux ventes, aux achats et au stock ; on les crée dans le [catalogue](/crm/products).
- **Droits :** consulter le stock demande la lecture ; passer des mouvements demande l'écriture sur l'Inventaire.
