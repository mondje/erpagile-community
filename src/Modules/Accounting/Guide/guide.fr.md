# Comptabilité — prise en main

Facturer, encaisser, payer les fournisseurs, lettrer, produire les états et clôturer l'exercice. Les écritures se passent d'elles-mêmes : vous travaillez sur des factures et des règlements, la comptabilité suit.

## Ce que contient le module

| Menu | Écrans |
|---|---|
| Tableau de bord | [Chiffres clés](/accounting/dashboard) |
| Clients | [Factures clients](/accounting/customer-invoices), [Clients](/crm/customers) |
| Fournisseurs | [Factures fournisseurs](/accounting/supplier-bills), [Fournisseurs](/purchase/suppliers) |
| Trésorerie | [Règlements](/accounting/payments), [Rapprochement bancaire](/accounting/bank-reconciliation), [Relevés bancaires](/accounting/bank-statements), [Comptes bancaires](/accounting/bank-accounts) |
| Comptabilité | [Écritures](/accounting/entries), [Balance générale](/accounting/balance), [Grand livre](/accounting/reports/general-ledger), [Lettrage](/accounting/reconciliation), [Exercices et clôture](/accounting/fiscal-years) |
| États financiers | [Bilan](/accounting/reports/balance-sheet), [Compte de résultat](/accounting/reports/income-statement), [Déclaration de TVA](/accounting/reports/vat) |
| Configuration | [Plan comptable](/accounting/accounts), [Journaux](/accounting/journals), [Taxes](/accounting/taxes), [Taux de change](/accounting/exchange-rates) |

Le plan comptable, les journaux et les taxes sont posés à la création de la société, selon son pays : SYSCOHADA pour l'espace OHADA, PCG pour la France.

## Parcours avec la société de démonstration

**1. Le tableau de bord.** Ouvrez le [tableau de bord](/accounting/dashboard) : chiffre d'affaires, encaissements du mois, reste à encaisser, factures en retard et meilleurs clients. Les montants sont en francs CFA, la devise de la société.

**2. Les factures clients.** Ouvrez [Factures clients](/accounting/customer-invoices). Les indicateurs du haut donnent le facturé, le **reste à encaisser** et le nombre de factures en retard. La facture « Formation des utilisateurs » du Groupe Scolaire Les Palmiers, émise il y a 40 jours, est **en retard** : son échéance est signalée.

**3. Comptabiliser.** Si vous avez suivi le guide [CRM et ventes](/crm/guide), la facture brouillon de la commande du Groupe Scolaire Les Palmiers attend en tête de liste. Ouvrez-la, relisez-la, puis cliquez sur **Comptabiliser**. Elle reçoit son numéro définitif et son écriture est passée : client au débit, ventes et TVA au crédit. Ouvrez [Écritures](/accounting/entries) pour la voir.

**4. Encaisser.** Ouvrez la facture de la Banque Atlantique Démo de 2 714 000 : c'est celle de la commande pour l'agence de Marcory, dont elle porte la référence. Puis **Enregistrer un règlement** : journal de banque, montant total, référence du virement. La facture passe à **Payée** et elle est **lettrée** automatiquement avec son règlement.

**5. Le lettrage.** Ouvrez [Lettrage](/accounting/reconciliation) et choisissez le compte clients. Les lignes non lettrées sont les pièces encore ouvertes, par exemple la facture de la Clinique des Deux Plateaux réglée en partie, avec son acompte.

**6. Les états.** Ouvrez la [Balance générale](/accounting/balance), puis le [Compte de résultat](/accounting/reports/income-statement) et le [Bilan](/accounting/reports/balance-sheet) : les ventes, les achats, la paie des trois derniers mois et la provision pour congés payés y figurent déjà. Les contrôles affichés (actif = passif, résultat = produits − charges) doivent être verts. La [Déclaration de TVA](/accounting/reports/vat) rapproche la TVA collectée et la TVA déductible de la période.

## Au quotidien

### Facturer un client

Une facture naît de deux façons :

- depuis une commande client, avec **Créer la facture** (voir le guide [CRM et ventes](/crm/guide)) ;
- directement, pour une prestation : [Factures clients](/accounting/customer-invoices) › **Nouvelle facture client**.

Le cycle est le suivant :

1. **Brouillon** : la facture se modifie librement.
2. **Comptabiliser** : elle est numérotée, son écriture est passée, elle ne se modifie plus.
3. **Envoyer par email** : elle part au client avec son PDF joint ; la date et le destinataire sont gardés sur la fiche.
4. **Enregistrer un règlement**, une ou plusieurs fois : les règlements partiels sont acceptés. La facture passe à **Payée** quand le reste dû est nul.

**Relancer le client** : une facture échue et impayée (filtre **Échéance › En retard** des [factures clients](/accounting/customer-invoices?overdue=true), ou la tuile « Factures en retard » du tableau de bord) se relance par email, PDF joint : le courrier rappelle l'échéance dépassée et le reste à régler. Vous pouvez saisir une autre adresse et ajouter un message ; le nombre de relances et la date de la dernière restent sur la fiche.

Un brouillon se met à **Annuler**. Une facture comptabilisée ne s'annule pas et ne se supprime pas : on émet un **avoir**. Créez une **Nouvelle facture client** de type « Avoir client », reprenant les lignes à annuler, puis comptabilisez-le.

### Les factures récurrentes

Pour ce qui se facture à intervalle régulier (infogérance, maintenance, location, abonnement, honoraires), créez un contrat dans [Factures récurrentes](/accounting/recurring-invoices) › **Nouveau contrat** : le client, le **rythme** (mensuel, trimestriel, semestriel, annuel, « tous les 2 mois »…), la date de la **première facture**, une date de fin si le contrat en a une, et les **lignes** facturées à chaque échéance. Les échéances suivantes tombent le même jour du mois (un contrat du 31 est facturé le dernier jour des mois plus courts).

Cliquez sur **Activer**. Chaque matin, la tâche automatique « Factures récurrentes » crée la facture de chaque échéance arrivée, la **comptabilise** et, si vous l'avez coché, l'**envoie** au client par email avec son PDF. Les notes du contrat et la période couverte sont imprimées sur la facture ; la référence du contrat aussi. Une échéance n'est jamais facturée deux fois, et un contrat repris en retard rattrape les échéances passées.

Dans la société de démonstration, le contrat « Infogérance du parc informatique » du Cabinet Kouassi & Associés a déjà émis ses factures mensuelles : la fiche du contrat les liste sous **Factures émises**. **Facturer maintenant** émet tout de suite la prochaine échéance, en avance. La « Location de photocopieurs » de la Mairie de Cocody démarre bientôt ; « Hébergement du site web » attend d'être activé. **Suspendre** arrête les factures sans perdre le contrat ; **Terminer** le clôt. Si une facture n'a pas pu être comptabilisée ou envoyée (client sans adresse email, par exemple), le motif s'affiche dans **Dernier incident**.

### La facture électronique certifiée (Côte d'Ivoire)

Quand le pays de la société impose la certification des factures (facture normalisée électronique, FNE), ouvrez [Facturation électronique](/accounting/einvoice-settings) : saisissez la clé API de votre espace entreprise sur la plateforme de la DGI, votre point de vente et votre établissement, puis cochez **Certifier les factures clients**. L'adresse de test est préremplie ; remplacez-la par l'adresse de production que la DGI vous remet après validation de vos spécimens.

Chaque facture client comptabilisée est alors envoyée à la plateforme : elle reçoit son **numéro de certification** et un **QR code**, imprimés sur le PDF. Un client qui a un identifiant fiscal (fiche client) est facturé en B2B ; une facture en devise étrangère en B2F. Si la plateforme refuse (téléphone du client manquant, taux de TVA inconnu…), la facture reste comptabilisée, le motif s'affiche sur la fiche et **Certifier la facture** la renvoie une fois le problème corrigé. Pour un avoir, indiquez en référence le numéro de la facture d'origine.

### Les factures fournisseurs

Même cycle dans [Factures fournisseurs](/accounting/supplier-bills) : saisissez la facture reçue avec sa référence, **Comptabiliser** (fournisseur au crédit, achats et TVA déductible au débit), puis **Enregistrer un règlement** quand vous la payez. L'échéance suit le délai de paiement du fournisseur.

### Le lettrage

Une facture entièrement réglée se lettre **automatiquement** avec ses règlements. Pour les autres cas, comme un acompte, un règlement groupé de plusieurs factures ou un trop-perçu :

1. ouvrez [Lettrage](/accounting/reconciliation), choisissez le compte (clients, fournisseurs…) et, si besoin, le tiers ;
2. cochez des lignes qui s'équilibrent : l'écran affiche l'écart ;
3. cliquez sur **Lettrer**.

Chaque lettrage reçoit un code (A, B… AA). Il se défait avec l'icône placée à côté de son code. Supprimer un règlement défait son lettrage et rouvre la facture.

### La banque et le rapprochement bancaire

1. [Comptes bancaires](/accounting/bank-accounts) › **Nouveau compte bancaire** : nom, banque ou opérateur (Mobile Money compris), numéro, et le journal de la banque, dont le compte par défaut porte le solde comptable.
2. Chaque mois, **Nouveau relevé** : date du relevé ; le solde de départ reprend celui du relevé précédent.
3. [Rapprochement bancaire](/accounting/bank-reconciliation) › **Importer le relevé** : le fichier téléchargé depuis la banque (OFX, CSV ou Excel). Les lignes déjà importées ne sont pas reprises, et chaque mouvement qui a une seule écriture du même montant à quelques jours près est rapproché aussitôt.
4. Pour les autres lignes, cochez la ou les écritures proposées jusqu'à ce que le reste soit nul (une remise de plusieurs chèques), puis **Rapprocher**. Ce qui manque en comptabilité (frais, agios, virement non saisi) s'enregistre par **Enregistrer l'écriture**, avec le compte de contrepartie ; une ligne sans objet s'**écarte**.
5. Quand tout est rapproché et que l'écart est nul, **Clôturer le relevé**.

L'écran sans relevé choisi montre la trésorerie : solde comptable de chaque compte, solde du dernier relevé, ce qui reste à rapprocher.

### Les écritures diverses

[Écritures](/accounting/entries) › **Nouvelle écriture** : journal des opérations diverses, date, libellé, lignes au débit et au crédit, puis **Valider l'écriture**. Elle doit être équilibrée. Les écritures automatiques (ventes, achats, règlements, paie) se consultent ici mais ne se modifient pas.

### Les devises étrangères

Une facture peut être établie dans une autre devise que celle de la société. Saisissez d'abord le cours dans [Taux de change](/accounting/exchange-rates) : un cours vaut jusqu'au cours suivant. Entre franc CFA et euro, la parité fixe est appliquée d'office.

- La facture est comptabilisée au cours de sa date. Sans cours, la comptabilisation est refusée et le message le dit.
- Au règlement, l'écart entre le cours de la facture et celui du jour est passé en gain ou en perte de change.

### L'analytique et les budgets

L'analytique lit les résultats selon un autre point de vue que le plan comptable : par projet, par agence, par chantier.

1. Créez un **axe** ([Axes analytiques](/accounting/analytic-plans)), par exemple « Activités », puis ses **comptes analytiques** ([Comptes analytiques](/accounting/analytic-accounts)) : la société de démonstration a EQUIP (vente d'équipements) et SERV (services et maintenance).
2. Sur chaque ligne de facture (ou d'écriture diverse), choisissez le compte analytique dans la colonne **Analytique**. À la validation, il suit le produit ou la charge de la ligne — jamais le client, le fournisseur ni la TVA.
3. Le [Résultat analytique](/accounting/reports/analytic) donne, pour la période choisie, produits, charges et marge de chaque compte analytique ; un contrôle indique la part non ventilée.
4. Un [Budget](/accounting/budgets) fixe des montants prévus par compte général, pour toute la société ou pour un compte analytique. [Budgets : prévu et réalisé](/accounting/reports/budgets) compare au réalisé depuis le début du budget et signale les charges qui dépassent leur budget.

### Les états

| État | Pour quoi faire |
|---|---|
| [Balance générale](/accounting/balance) | Totaux et soldes de chaque compte sur une période ; exportable. |
| [Grand livre](/accounting/reports/general-ledger) | Le détail des écritures d'un compte, avec son solde d'ouverture. |
| [Bilan](/accounting/reports/balance-sheet), [Compte de résultat](/accounting/reports/income-statement) | Présentés selon le référentiel du pays, avec l'exercice précédent en comparaison. |
| [Déclaration de TVA](/accounting/reports/vat) | TVA collectée et déductible de la période, rapprochée des comptes. |

Tous s'impriment en PDF.

## La fin d'exercice

Ouvrez [Exercices et clôture](/accounting/fiscal-years).

- **Verrouiller jusqu'au** : plus aucune écriture n'est acceptée jusqu'à cette date. Servez-vous-en pour les périodes déjà déclarées (TVA du mois, par exemple).
- **Clôturer l'exercice**, après son dernier jour, une fois tous les brouillons comptabilisés ou supprimés. Les comptes de charges et de produits sont soldés vers le résultat (bénéfice ou perte), et les **à-nouveaux** ouvrent l'exercice suivant, client par client et fournisseur par fournisseur pour les comptes lettrables.

La clôture est **définitive**. Faites-la avec votre expert-comptable, après une sauvegarde. Ces deux actions demandent le niveau Administration ou le droit fin « Gérer » sur les exercices comptables.

## Bon à savoir

- **Une facture refuse de se comptabiliser :** le message en donne la cause : facture sans ligne, période verrouillée, exercice clôturé, cours de change manquant, compte absent du plan.
- **Droits :** saisir des brouillons demande l'écriture ; comptabiliser, valider une écriture et clôturer demandent le niveau Administration, ou le droit fin correspondant (« Comptabiliser » sur les factures, par exemple).
- **Plan comptable :** ajoutez vos sous-comptes dans [Plan comptable](/accounting/accounts) ; ne supprimez pas un compte déjà mouvementé.
