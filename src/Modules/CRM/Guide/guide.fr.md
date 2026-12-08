# CRM et ventes — prise en main

Suivre les clients et les affaires en cours, puis vendre : du devis à la commande, de l'expédition à la facture.

## Ce que contient le module

| Menu | Écrans |
|---|---|
| Tableau de bord | [Chiffres clés du CRM](/crm/dashboard) |
| Pipeline | [Toutes les opportunités](/crm/opportunities), [Par étape (Kanban)](/crm/opportunities/kanban), [Prospects](/crm/leads), [Activités](/crm/activities) |
| Clients | [Clients](/crm/customers), [Contacts](/crm/contacts), [Interactions](/crm/interactions) |
| Ventes | [Devis](/crm/quotes), [Bons de commande](/crm/sales-orders) |
| Catalogue | [Produits](/crm/products), [Catégories](/crm/product-categories) |
| Marketing | [Campagnes](/crm/campaigns), [Modèles d'email](/crm/email-templates) |

## Parcours avec la société de démonstration

**1. Le pipeline.** Ouvrez [Par étape (Kanban)](/crm/opportunities/kanban). Cinq affaires sont réparties de « Prospection » à « Gagnée ». La plus grosse est le renouvellement du parc informatique de la Banque Atlantique Démo : 18,5 millions à 60 %. Faites glisser la carte de la Clinique des Deux Plateaux de « Négociation » à « Gagnée » : l'affaire change d'étape.

**2. Le tableau de bord.** Le [tableau de bord](/crm/dashboard) donne la valeur du pipeline et sa valeur **pondérée** : chaque affaire y compte pour son montant multiplié par sa probabilité. C'est la prévision de ventes la plus réaliste.

**3. Un client.** Ouvrez [Clients](/crm/customers) › **Cabinet Kouassi & Associés**. Sa fiche réunit ses statistiques (opportunités ouvertes et gagnées, valeur estimée) et ses échanges : interactions récentes et prochaines. Son interlocuteur, Paul Kouassi, est dans [Contacts](/crm/contacts).

**4. Les commandes à toutes les étapes.** Ouvrez [Bons de commande](/crm/sales-orders). Les cinq commandes montrent le cycle complet :

| Client | État | Action suivante proposée |
|---|---|---|
| Mairie de Cocody | confirmée | **Expédier (sortie de stock)** |
| Groupe Scolaire Les Palmiers | expédiée | **Livrer**, puis **Créer la facture** |
| Banque Atlantique Démo | facturée | rien : la facture attend son règlement en comptabilité |
| Clinique des Deux Plateaux | facture réglée en partie | rien : le reste est à encaisser |
| Cabinet Kouassi & Associés | facture payée | rien : le cycle est terminé |

**5. Expédier.** Ouvrez la commande de la Mairie de Cocody et cliquez sur **Expédier (sortie de stock)**. Les deux ordinateurs et les deux imprimantes sortent de l'entrepôt ; vérifiez-le dans l'[État du stock](/inventory/stock). Si un article manquait, rien ne sortirait et le message nommerait l'article.

**6. Livrer puis facturer.** Ouvrez la commande du Groupe Scolaire Les Palmiers, cliquez sur **Livrer**, puis sur **Créer la facture**. La facture brouillon s'ouvre, avec le client, les lignes, les remises et la TVA de la commande. Le guide [Comptabilité](/accounting/guide) explique comment la comptabiliser et l'encaisser.

Ces actions touchent au stock et à la comptabilité : elles demandent des droits sur l'Inventaire et la Comptabilité. Le compte de démonstration du commercial, en lecture seule sur l'Inventaire et sans accès à la Comptabilité, se les voit refuser ; faites-les avec un administrateur.

## Au quotidien

### Clients et contacts

[Clients](/crm/customers) › **Nouveau client** : une société ou un particulier, avec ses coordonnées. Ajoutez ensuite ses interlocuteurs dans [Contacts](/crm/contacts). Tracez chaque échange (appel, email, réunion) dans [Interactions](/crm/interactions), et planifiez ce qui reste à faire dans [Activités](/crm/activities).

Un contact intéressé qui n'est pas encore client se saisit comme [prospect](/crm/leads).

### Opportunités

Une opportunité est une affaire possible chez un client. Elle suit les étapes **Prospection → Qualification → Proposition → Négociation → Gagnée** ou **Perdue**. Renseignez le montant estimé, la probabilité et la date de clôture prévue. Avancez-la en faisant glisser sa carte dans le Kanban. **Mes opportunités** ne montre que les vôtres.

### Du devis à la facture

1. **Devis** ([Devis](/crm/quotes) › **Nouveau devis**) : saisissez les lignes à partir du [catalogue](/crm/products), téléchargez le **PDF**, puis faites **Envoyer devis**. Selon la réponse du client : **Accepter** ou **Refuser**. Un devis sans réponse passe à **Marquer comme expiré**.
2. **Bon de commande** ([Bons de commande](/crm/sales-orders) › **Nouveau bon de commande**) : client, lignes, remises et TVA, puis **Confirmer**. Les lignes et l'en-tête sont alors figés.
3. **Traiter** (facultatif) : la commande est en préparation.
4. **Expédier (sortie de stock)** : les articles sortent de l'entrepôt principal, en une fois.
5. **Livrer** : le client a reçu la marchandise.
6. **Créer la facture** : la facture brouillon s'ouvre en comptabilité.

Une commande ne se facture qu'une fois. Si sa facture est annulée, la commande peut être refacturée. Une commande s'**annule** tant qu'elle n'est pas expédiée, puis peut **Retourner au brouillon** pour être corrigée.

### L'espace client (portail)

Chaque client peut suivre ses affaires en ligne, sans vous appeler : ses **devis** (qu'il accepte ou refuse d'un clic), ses **commandes** et leur avancement, ses **factures** avec le reste à régler et les PDF, ses **contrats** récurrents et ses **demandes d'assistance** (il en ouvre une nouvelle et note le service une fois résolue). Il ne voit que ce qui le concerne, jamais les brouillons.

Sur la fiche d'un client, **Ouvrir l'espace client** crée l'accès (l'adresse email du client est reprise, vous pouvez en saisir une autre, par exemple celle du comptable). Puis **Inviter par email** : la personne reçoit un lien de connexion valable 7 jours. Il n'y a aucun mot de passe : plus tard, elle saisit son adresse sur la page de connexion de l'espace client et reçoit un nouveau lien (valable 30 minutes). La liste des accès est dans [Portail client](/crm/portal-accesses), avec la date de la dernière connexion. Décocher **Accès ouvert** déconnecte aussitôt la personne.

L'adresse de l'espace client est celle de votre ERP suivie de `/portal`.

### Catalogue

[Produits](/crm/products) : désignation, référence (SKU), prix de vente et coût. Les mêmes articles servent aux achats et au stock. Classez-les par [catégories](/crm/product-categories).

### Marketing

Préparez vos messages dans [Modèles d'email](/crm/email-templates), puis une [campagne](/crm/campaigns) : sa cible (contacts), son contenu, puis **Envoyer campagne**.

## Bon à savoir

- **Exporter :** toutes les listes s'exportent en CSV, lisible directement par Excel.
- **Un bouton manque :** vérifiez l'état du document ; une commande expédiée ne se modifie plus.
