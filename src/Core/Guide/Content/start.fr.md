# Premiers pas

Se connecter, trouver ses applications, changer de société et comprendre la logique commune à tous les écrans.

## Se connecter

Ouvrez l'adresse fournie par votre administrateur, puis saisissez votre email et votre mot de passe.

- **Mot de passe oublié :** cliquez sur le lien sous le formulaire. Vous recevez un email avec un lien valable une heure.
- **Connexion bloquée :** après 5 essais erronés, la connexion est bloquée 15 minutes.
- **« Ce compte est désactivé » :** demandez à l'administrateur de réactiver votre compte.

Changez votre mot de passe depuis votre profil, en haut à droite, avec [Changer mon mot de passe](/account/password). Une phrase de passe d'au moins 8 caractères convient bien, par exemple « Lagune-Plateau-2026! ».

## L'accueil

L'[accueil](/) présente les **applications** auxquelles vos droits donnent accès : Clients, Opportunités, Factures, Employés, Paie… Une application que vos droits n'ouvrent pas n'est pas affichée.

- **Favoris :** l'étoile d'une tuile la garde en tête de l'accueil.
- **Aller à… (Ctrl K) :** ouvre n'importe quel écran en tapant quelques lettres de son nom.
- **Langue et thème :** l'icône de langue bascule entre français et anglais ; la lune active le thème sombre.
- **Prise en main :** l'icône en forme de livre, dans la barre du haut, ouvre le guide du module affiché ; le lien « Prise en main » de l'accueil ouvre ce guide-ci.

## Plusieurs sociétés

Si vous travaillez pour plusieurs sociétés ou établissements, choisissez la société active avec le sélecteur, en haut à droite. Chaque société a ses clients, sa comptabilité, son stock et son personnel : rien n'est mélangé. Les montants sont toujours dans la devise de la société active.

## La logique des écrans

Tous les modules suivent la même logique :

| Écran | Ce qu'on y fait |
|---|---|
| **Liste** | Rechercher, filtrer, trier par colonne, exporter (CSV), sélectionner plusieurs lignes. |
| **Fiche** | Lire un enregistrement, ses lignes, et lancer les **actions** permises dans son état (Confirmer, Comptabiliser, Approuver…). |
| **Kanban** | Faire glisser des cartes d'une colonne à l'autre, par exemple une opportunité d'une étape à la suivante. |
| **Calendrier** | Voir les absences ou les activités dans le temps. |
| **Tableau de bord** | Chiffres clés et graphiques du module. |

Sous chaque fiche, le **fil d'activité** garde l'histoire de l'enregistrement : qui l'a créé, quels champs ont changé (avant → après), les **notes** internes de l'équipe (mentionnez un collègue avec « @ » : il est averti dans la Discussion ; joignez des fichiers) et les **activités** planifiées (appel, rendez-vous, email, tâche, échéance) avec leur date et la personne chargée. L'icône calendrier de la barre du haut ouvre **Mes activités** : en retard, aujourd'hui, à venir, sur toutes les fiches ; la pastille compte celles qui demandent votre attention.

Une action qui n'a pas de sens dans l'état du document n'est pas proposée : on ne livre pas une commande qui n'est pas expédiée. Un document validé (facture comptabilisée, écriture, campagne de paie) ne se modifie plus : on le corrige par un document inverse, avoir ou contre-passation. C'est une exigence comptable.

## Essayer avec la société de démonstration

L'administrateur peut charger une société fictive complète avec la commande `bin/console erpagile:demo:load --users`. Elle s'appelle « Démo — Lagune Équipement SARL », distribue du matériel de bureau à Abidjan et contient :

- 6 articles en stock, 2 fournisseurs et 5 clients ;
- des commandes clients à toutes les étapes, de « confirmée » à « payée » ;
- des factures, dont certaines restent à encaisser ;
- 6 salariés, trois mois de paie validée, un congé payé, un salarié licencié avec son solde de tout compte ;
- un projet en cours avec ses tâches et ses heures.

Avec `--users`, deux comptes sont créés : une responsable RH et un commercial. Leurs mots de passe s'affichent une seule fois, à la fin du chargement. Toutes les données sont fictives et ne touchent pas aux sociétés réelles.

Chaque guide de module commence par un parcours dans cette société : choisissez-la dans le sélecteur de société, puis suivez les étapes.

## Les guides par module

- [Administration](/admin/guide) : utilisateurs, droits, sociétés, applications, audit.
- [CRM et ventes](/crm/guide) : clients, pipeline, devis, commandes clients.
- [Achats](/purchase/guide) : fournisseurs, commandes, réception.
- [Inventaire](/inventory/guide) : stock, mouvements, entrepôts.
- [Comptabilité](/accounting/guide) : factures, règlements, lettrage, états, clôture.
- [Ressources humaines](/hr/guide) : employés, congés, notes de frais, recrutement.
- [Paie](/payroll/guide) : fiches de paie, campagnes, simulation, congés payés, départs, déclarations.
- [Projets](/project/guide) : projets, tâches, feuilles de temps.
- [Hôtel](/hotel/guide) : planning des chambres, réservations, arrivées et départs, folio, service des étages.
- [Caisse](/pos/guide) : sessions de caisse, encaissements, tickets, rapports Z et comptabilisation des ventes du jour.
- [Restaurant](/restaurant/guide) : plan de salle, prise de commande, écran cuisine, additions, report sur la chambre, réservations de tables.

## Questions fréquentes

**Un bouton attendu n'apparaît pas.**
Soit l'action n'a pas de sens dans l'état du document, soit vos droits ne la couvrent pas. Comptabiliser, approuver, valider ou supprimer demandent le niveau Administration du module, ou un droit fin accordé par l'administrateur.

**« Accès refusé : vos droits ne couvrent pas cette page ».**
Demandez à votre administrateur le niveau nécessaire sur le module.

**Un bandeau « Essai gratuit » s'affiche dans un module.**
Stock, Achats, Projets, la Caisse et l'administration sont gratuits. Les Ressources humaines, le CRM et la Comptabilité sont **freemium** : leur base reste gratuite et seules quelques applications (marquées « Premium ») demandent un abonnement. La Paie, l'Hôtel et le Restaurant sont **Premium** : tout le module en demande un. Chaque module payant s'essaie entièrement pendant 30 jours à partir de son installation ; ensuite, sans abonnement, la partie payante passe en lecture seule : vos données restent consultables et exportables. Dans [Applications](/admin/apps), l'administrateur clique sur **S'abonner**, paie en ligne, puis revient sur l'ERP : la licence s'active d'elle-même.

**Je me suis trompé sur un document validé.**
Passez le document inverse (avoir, contre-passation), puis le bon document.
