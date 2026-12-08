# Guide de l'utilisateur — ERP Agile

Ce guide suit le quotidien d'une entreprise, de l'arrivée d'un client au bilan de fin d'année. Il s'adresse aux utilisateurs. L'installation et la sauvegarde sont décrites à part, dans `DEPLOIEMENT.md` et `SAUVEGARDE.md`.

> **Guides de prise en main par module :** chaque module a son guide pas à pas, en français et en anglais, lisible dans l'application (icône en forme de livre de la barre du haut, ou lien « Prise en main » de l'accueil). Chacun commence par un parcours dans la société de démonstration. Les sources sont dans `src/Modules/*/Guide/` et `src/Core/Guide/Content/`.

> **Pour essayer sans risque :** l'administrateur peut charger une société de démonstration (`bin/console erpagile:demo:load`). Elle contient des clients, du stock, des ventes facturées et encaissées, des salariés et trois mois de paie : un congé payé pris le mois dernier, un salarié licencié avec son solde de tout compte, la provision pour congés payés comptabilisée. Avec `--users`, deux comptes de démonstration sont créés (une responsable RH en lecture qui peut approuver les congés et les notes de frais, un commercial) ; leurs mots de passe s'affichent une seule fois. Toutes ses données sont fictives. Elle apparaît dans le sélecteur de société, en haut à droite, et ne touche pas aux sociétés réelles.

---

## 1. Premiers pas

### Se connecter

Ouvrez l'adresse fournie par votre administrateur, puis saisissez votre email et votre mot de passe.

- **Mot de passe oublié :** cliquez sur le lien sous le formulaire. Un email contient un lien valable une heure.
- **Connexion bloquée :** après 5 essais erronés, la connexion est bloquée 15 minutes.
- **« Ce compte est désactivé » :** demandez à l'administrateur de réactiver votre compte.

Changez votre mot de passe depuis votre profil, en haut à droite, avec « Changer mon mot de passe ». Il doit compter au moins 8 caractères et être assez robuste : une phrase de passe convient bien, par exemple « Lagune-Plateau-2026! ».

### L'accueil

L'accueil présente les **applications** auxquelles vous avez droit : Clients, Opportunités, Factures, Employés, Paie… Seules celles que vos droits ouvrent sont affichées.

- **Favoris :** cliquez sur l'étoile d'une tuile pour la garder en tête de l'accueil.
- **Recherche :** le champ « Aller à… » (raccourci Ctrl K) ouvre n'importe quel écran.
- **Thème et langue :** l'icône de langue bascule entre français et anglais, la lune active le thème sombre.

### Plusieurs sociétés

Si vous travaillez pour plusieurs sociétés ou établissements, changez de société avec le sélecteur. Chaque société a ses propres clients, sa propre comptabilité et son propre personnel. Rien n'est mélangé.

### Les écrans

Tous les modules suivent la même logique d'écran :

- **Liste :** recherche, filtres, tri par colonne, export et sélection multiple.
- **Fiche :** toutes les informations d'un enregistrement, ses lignes, et les **actions** possibles dans son état actuel (Confirmer, Comptabiliser, Approuver…). Une action qui n'a pas de sens dans l'état du document n'est pas proposée.
- **Kanban :** les cartes se déplacent d'une colonne à l'autre, par exemple les opportunités d'une étape à la suivante.
- **Calendrier :** congés, activités.
- **Tableau de bord :** chiffres clés et graphiques du module.

### Fil d'activité et mes activités

Sous chaque fiche, le **fil d'activité** réunit :

- l'**historique** : création et modifications, champ par champ (avant → après), avec leur auteur ; la case « Afficher les modifications » les masque ;
- les **notes** internes : visibles par l'équipe seulement ; « @ » mentionne un collègue qui lit le module (il reçoit un message dans la Discussion) ; fichiers joints (25 Mo au plus), lisibles par ceux qui voient la fiche ;
- les **activités** planifiées : à faire, appel, rendez-vous, email, échéance ; date, personne chargée, précisions. « Faite » demande un compte rendu facultatif, qui reste dans l'historique.

L'icône calendrier de la barre du haut ouvre **Mes activités** (en retard, aujourd'hui, à venir), sur toutes les fiches de tous les modules ; on y marque une activité faite ou on ouvre la fiche. La pastille compte les activités en retard (rouge) et du jour.

Un document validé (facture comptabilisée, écriture, campagne de paie) ne se modifie plus. On le corrige par un document inverse, comme un avoir ou une contre-passation. C'est une exigence comptable.

---

## 2. Administration (administrateurs)

### Créer un utilisateur

**Administration › Accès › Utilisateurs › Nouvel utilisateur.**

Laissez « Compte actif » coché. Le profil **Administrateur** ouvre tout. Pour un **Utilisateur**, il faut ensuite donner des droits.

### Droits d'accès

Sur la fiche de l'utilisateur, cliquez sur le bouton **Droits d'accès**. Choisissez un niveau par module :

| Niveau | Permet |
|---|---|
| Aucun | Le module n'apparaît pas. |
| Lecture | Consulter et exporter. |
| Écriture | Lecture, plus créer et modifier. |
| Administration | Écriture, plus supprimer, valider, comptabiliser, approuver, clôturer. |

Cochez aussi les sociétés auxquelles l'utilisateur a accès, et sa société par défaut. Un utilisateur ne modifie jamais ses propres droits, et n'accorde jamais plus que ce qu'il a lui-même.

### Sociétés

**Administration › Organisation › Sociétés.** Le **pays** d'une société détermine ce qui lui est donné à sa création :

- le plan comptable (SYSCOHADA pour l'espace OHADA, PCG pour la France) ;
- les taxes ;
- les mentions légales imprimées (RCCM, NCC, NINEA, SIRET…) ;
- la paie.

La devise est celle du pays. Renseignez les mentions légales et les coordonnées bancaires : elles figurent sur les factures et les devis.

### Applications

**Administration › Organisation › Applications** installe, met à jour ou retire un module. Les modules dont il dépend sont installés d'abord.

### Journal d'audit

**Administration › Accès › Journal d'audit** (niveau Administration). Il enregistre :

- qui a créé, modifié ou supprimé quoi, et quand ;
- pour une modification, la valeur avant et après de chaque champ ;
- les connexions, réussies et refusées ;
- les sauvegardes.

Le journal ne se modifie pas.

---

## 3. CRM et ventes

### Clients et contacts

**CRM › Clients.** Un client (société ou particulier) a un ou plusieurs contacts. La fiche 360° réunit ses opportunités, ses devis, ses commandes et ses échanges.

### Opportunités

**CRM › Pipeline.** Une opportunité suit les étapes Prospection → Qualification → Proposition → Négociation → Gagnée ou Perdue. Faites glisser les cartes dans la vue Kanban. Le tableau de bord montre le pipeline pondéré par la probabilité de chaque affaire.

### Du devis à la facture

1. **Devis** (CRM › Ventes › Devis) : saisissez les lignes, imprimez-le en PDF, puis faites Envoyer. Le client répond : Accepter ou Rejeter.
2. **Bon de commande** (CRM › Ventes › Bons de commande), une fois le devis accepté : renseignez les lignes et la TVA, puis faites **Confirmer**. Les lignes sont alors figées.
3. **Expédier (sortie de stock)** : les articles sortent de l'entrepôt principal. S'il en manque, rien ne sort et le message indique l'article et les quantités.
4. **Livrer** : la commande passe à « livrée ».
5. **Créer la facture** : la facture brouillon reprend le client, les lignes, les remises et la TVA, puis s'ouvre. Relisez-la, puis faites **Comptabiliser**.

Une commande ne se facture qu'une fois. Si sa facture est annulée, la commande peut être refacturée.

---

## 4. Achats et stock

1. **Achats › Fournisseurs** : coordonnées et délai de paiement.
2. **Achats › Bons de commande** : faites Envoyer, puis Confirmer, puis **Réceptionner**. Les articles entrent en stock.
3. **Comptabilité › Fournisseurs › Factures fournisseurs** : saisissez la facture reçue, puis comptabilisez-la.

**Inventaire › État du stock** donne la quantité par article et par entrepôt, ainsi que sa valeur. Les mouvements (entrées, sorties, transferts, ajustements d'inventaire) ne comptent qu'une fois **validés**. Une sortie supérieure au stock est refusée.

---

## 5. Comptabilité

### Factures et règlements

- **Comptabiliser** une facture la numérote (FAC-2026-0001) et passe automatiquement son écriture : client au débit, ventes et TVA au crédit.
- **Enregistrer un règlement** depuis la facture : choisissez le journal de banque ou de caisse et le montant. Les règlements partiels sont acceptés. La facture passe à « payée » quand le reste dû est nul.
- Supprimer un règlement passe une contre-passation et rouvre la facture.
- Pour annuler une facture comptabilisée, faites un **avoir**.

### Lettrage

**Comptabilité › Lettrage.** Une facture entièrement réglée est lettrée **automatiquement** avec ses règlements. Pour les autres cas, par exemple un acompte ou un règlement groupé :

1. choisissez le compte (411 Clients, 401 Fournisseurs…), filtrez par tiers si besoin ;
2. cochez des lignes qui s'équilibrent : l'écran affiche l'écart ;
3. cliquez sur **Lettrer**.

Les lignes non lettrées sont les pièces encore ouvertes. Un lettrage se défait avec l'icône à côté de son code.

### Écritures diverses

**Comptabilité › Écritures › Nouvelle écriture** : choisissez le journal (OD) et la date, saisissez les lignes, puis **Validez**. L'écriture doit être équilibrée.

### États

- **Balance générale :** totaux et soldes par compte, sur une période ; exportable.
- **Grand livre :** le détail des écritures par compte, avec le solde d'ouverture.
- **Bilan** et **Compte de résultat :** présentés selon le référentiel du pays (SYSCOHADA, PCG), avec l'exercice précédent en comparaison. Les contrôles affichés (actif = passif, résultat = produits − charges) doivent tous être verts.
- **Déclaration de TVA :** TVA collectée et déductible de la période, rapprochée des comptes.

Tous ces états s'impriment en PDF.

### Banque et rapprochement bancaire

**Trésorerie › Comptes bancaires** : un compte par banque ou portefeuille Mobile Money, relié au journal de la banque. Chaque mois, un **relevé** : **Trésorerie › Rapprochement bancaire** › **Importer le relevé** (OFX, CSV ou Excel téléchargé depuis la banque) ; les mouvements qui correspondent à une seule écriture sont rapprochés aussitôt. Pour les autres, cochez les écritures jusqu'à ce que le reste soit nul, ou **Enregistrez l'écriture** des frais et agios directement depuis le relevé. Quand tout est rapproché et l'écart nul, **Clôturez le relevé**. L'écran montre aussi la trésorerie : solde comptable de chaque compte et solde du dernier relevé.

### Analytique et budgets

- **Axes** (Projets, Agences, Chantiers…) et **comptes analytiques** (Comptabilité › Analytique et budgets).
- Colonne **Analytique** sur les lignes de facture et d'écriture : le compte analytique suit le produit ou la charge à la validation.
- **Résultat analytique** : produits, charges et marge par compte analytique sur une période ; la part non ventilée est signalée.
- **Budgets** : montants prévus par compte général, pour toute la société ou un compte analytique ; **Budgets : prévu et réalisé** compare au réalisé et signale les charges en dépassement.

### Taux de change

Une facture peut être établie dans une autre devise que celle de la société. Saisissez les cours dans **Comptabilité › Configuration › Taux de change**. Un cours vaut jusqu'au cours suivant. Pour le franc CFA, la parité fixe avec l'euro est prise automatiquement.

- La facture est comptabilisée au cours de sa date.
- Au règlement, l'écart de cours est passé en gain ou en perte de change.

### Fin d'exercice

**Comptabilité › Exercices et clôture.**

- **Verrouiller jusqu'au** (niveau Administration) : plus aucune écriture n'est acceptée jusqu'à cette date. Utilisez-le pour les périodes déjà déclarées.
- **Clôturer l'exercice**, après son dernier jour, une fois tous les brouillons validés ou supprimés. Les comptes de résultat sont soldés vers le résultat (bénéfice ou perte), et les **à-nouveaux** ouvrent l'exercice suivant. La clôture est **définitive**. Faites-la avec votre expert-comptable.

---

## 6. Ressources humaines

- **Employés :** dossier, contrat, poste et ancienneté.
- **Congés :** l'employé crée sa demande, puis la soumet. Le responsable (niveau Administration du module RH) l'approuve ou la refuse. Le nombre de jours ouvrés est calculé, et le calendrier des absences montre qui est absent et quand.
- **Notes de frais :** même cycle (brouillon, soumise, approuvée).
- **Recrutement :** postes ouverts et candidatures, avec un kanban par étape.

---

## 7. Paie

1. **Paie › Salariés › Fiches de paie :** une fiche par salarié, avec salaire de base, indemnités, situation de famille, nombre d'enfants et statut cadre.
2. **Paie › Paie du mois › Campagnes de paie › Nouvelle campagne :** choisissez le mois. Les bulletins de tous les salariés sont calculés selon le régime du pays : cotisations, impôts, ancienneté.
3. Ajoutez sur un bulletin les éléments variables du mois, comme les primes ou les retenues. Le bulletin est recalculé.
4. **Valider** la campagne : l'écriture de paie est passée en comptabilité et les bulletins se figent.
5. **Payer** : l'écriture de règlement des salaires est passée.

6. **Fichier de virements (CSV)**, sur la campagne validée : le net à payer de chaque salarié payé par virement, à importer dans votre banque. Le récapitulatif signale les salariés sans compte bancaire.

**Déclarations :** Paie › Déclarations › Cotisations et impôts donne l'état de la période par organisme. Il s'exporte en PDF, en CSV, et en **déclaration nominative CSV** (une ligne par salarié, avec les parts salariale et patronale par organisme). Ces fichiers servent à remplir ou importer les déclarations sur les portails des organismes.

Les bulletins s'impriment en PDF. Les taux et plafonds du pays sont dans **Paie › Configuration › Régime de paie**. Faites-les valider par votre expert-comptable avant la première paie.

---

## 8. Projets

- **Projets :** client, budget et dates.
- **Tâches :** le tableau des tâches est un kanban (À faire, En cours, En revue, Terminé).
- **Feuilles de temps :** les heures passées par tâche. Le tableau de bord montre les heures du mois, le budget des projets en cours et les heures par projet.

---

## 9. Caisse, point de vente, restaurant et loisirs

**Caisse (module gratuit).** Chaque poste d'encaissement est une **caisse** (Caisse › Configuration › Caisses). Le matin, **Ouvrir une session** sur la caisse et compter le fond remis dans le tiroir ; le soir, **Fermer la caisse** en saisissant les espèces comptées : l'application calcule ce qui était attendu, enregistre l'écart et imprime le **rapport Z**. Pendant la journée, les retraits (remise en banque) et petites dépenses s'ajoutent dans **Mouvements d'espèces**. Un encaissement ne se supprime pas : il se **rembourse**, ce que seuls les responsables peuvent faire. **Comptabiliser** écrit les ventes de la session dans le journal de caisse (espèces, banque, ventes hors taxes, TVA, écart).

**Restaurant (module sur abonnement).** La **Prise de commande** affiche le plan de salle : touchez une table, indiquez les couverts, touchez les plats de la carte, puis **Envoyer en cuisine**. L'**Écran cuisine** montre les bons par ordre d'arrivée, avec leur temps d'attente ; un toucher fait passer un plat en préparation, puis prêt. **Addition** imprime la note ; **Encaisser** règle tout ou partie (addition partagée), en espèces avec la monnaie à rendre, par carte ou Mobile Money, dans la caisse du restaurant. Un client de l'hôtel peut voir son repas **porté sur sa chambre**. Les **réservations de tables** s'installent d'un clic à l'arrivée du client.

Les prix de la carte sont TTC ; la TVA en est extraite. Les boissons reliées à un article de stock sortent du stock à chaque vente si le réglage est activé.

**Point de vente (module sur abonnement).** Pour une supérette, une boutique ou une quincaillerie : l'écran **Caisse** garde le curseur dans la zone de lecture, la douchette (USB ou Bluetooth, sans installation) y lit les codes-barres. Tapez **3*** avant un code pour en vendre trois ; un **code de conditionnement** vend un pack ou un carton au prix du pack ; une **étiquette de balance** (EAN-13 commençant par 2) donne le poids et le prix des articles pesés. Les touches de fonction ouvrent la recherche (F2), la quantité (F4), la remise (F6), la vérification de prix (F7), la mise en attente (F8) et l'encaissement (F12). Le client paie en un ou plusieurs modes ; en espèces, la monnaie à rendre s'affiche. Le stock sort au règlement, le ticket de caisse s'imprime sur le rouleau. Une vente réglée se rembourse par un **retour** (articles et quantités rendus, remise en stock). Les articles et leurs prix sont ceux du catalogue (CRM › Produits) : unité de vente, TVA propre, vente au poids et code PLU de la balance s'y règlent.

**Billetterie et loisirs (module sur abonnement).** Pour la piscine, les manèges, l'aire de jeux ou le spa d'un complexe : chaque **attraction** a ses horaires, ses consignes et, au besoin, des **créneaux** avec un nombre de places. Les **formules** sont des entrées, des forfaits journée, des carnets de passages, des cartes à crédit ou des abonnements, avec leurs tarifs (adulte, enfant, prix du week-end). Au **Guichet**, touchez une formule puis un tarif, choisissez le créneau s'il le faut, encaissez par la caisse ou portez la vente sur la chambre d'un client de l'hôtel : un billet est imprimé par visiteur, avec son QR code. Au **Contrôle d'accès**, sur un téléphone, l'agent choisit son attraction et lit les billets (caméra, douchette ou code saisi) : l'écran passe au vert ou au rouge avec la raison du refus (déjà utilisé, autre attraction, hors créneau, crédit insuffisant, anti-retour). Les **groupes** (écoles, entreprises) se réservent avec un devis, une remise et un acompte encaissé ; le jour venu, **Accueillir le groupe** ouvre la vente, acompte déduit.

---

## 10. Immobilier (gestion locative, transaction, syndic, promotion)

**Immobilier (module sur abonnement).** Pour un gérant, une agence, un syndic ou un promoteur. **Gestion locative** : Le **patrimoine** se décrit en **propriétaires**, **biens** (immeuble, villa, local…) et **lots** loués séparément, chacun avec son loyer de référence. Un **bail** relie un lot et un locataire : prise d'effet, échéance (ou aucune), loyer et charges par mois ou par trimestre, jour d'échéance, dépôt de garantie. **Mettre en vigueur** vérifie que le lot est libre et appelle les loyers échus, le premier au prorata en cas d'entrée en cours de mois.

Chaque mois, **Émettre les appels du mois** crée l'**appel de loyer** de chaque bail en cours (jamais deux fois la même période). L'**avis d'échéance** se remet ou s'envoie par **Relancer le locataire** ; les règlements (partiels ou complets, sans jamais dépasser le reste dû) s'ajoutent sur l'appel, et la **quittance** se délivre quand il est soldé. Les **impayés** et les jours de retard se suivent dans Loyers › Impayés. À la **sortie** du locataire, le loyer de la dernière période est ramené au prorata et le **dépôt de garantie** se restitue, retenues déduites.

Pour le compte des propriétaires, les **dépenses** des biens (travaux, impôt foncier, assurance) à leur charge sont déduites du **relevé de gérance** : loyers encaissés sur la période, honoraires de gestion, dépenses, net à reverser. Validé, il est figé ; **Enregistrer le reversement** note le virement. Le tableau de bord suit le taux d'occupation, le recouvrement du mois et les baux arrivant à échéance.

**Transaction (agence).** Un **mandat de vente** (simple ou exclusif) confie un bien ou un lot à l'agence : prix demandé, prix net vendeur, honoraires, durée, annonce avec photo. Les **acquéreurs** notent leur recherche et leur budget ; l'application rapproche biens et acquéreurs. Les **visites** se planifient dans un calendrier et se terminent par un compte rendu. **Accepter une offre** refuse les autres et met le bien sous offre ; **Enregistrer la vente** fige prix, acquéreur, notaire et honoraires, et imprime la **note d'honoraires**.

**Syndic de copropriété.** Une copropriété décrit ses **lots et tantièmes**, son budget annuel et le nombre d'appels par an. **Appeler la provision de la période** répartit l'appel du trimestre entre les copropriétaires au prorata des tantièmes ; les travaux votés s'appellent de la même façon. Le règlement de chaque part se saisit sur l'appel ; les **charges impayées** se suivent à part. Les **assemblées générales** se convoquent (convocation imprimée) et s'enregistrent avec le quorum et le procès-verbal.

**Promotion immobilière.** Un **programme** réunit ses lots neufs, leurs prix et leur situation (disponible, réservé, vendu, bloqué). Une **réservation** reprend le prix du lot et propose l'échéancier des appels de fonds suivant les travaux (5 % à la réservation, 30 % aux fondations, 35 % hors d'eau, 25 % à l'achèvement, 5 % à la livraison) ; chaque étape s'appelle par un avis, se règle, puis l'**acte de vente** et la **livraison** s'enregistrent. Un désistement remet le lot en vente.

---

## 11. Import de données

**Administration › Organisation › Import de données** reprend vos données existantes depuis Excel (.xlsx) ou un CSV : clients, fournisseurs, articles, employés, plan comptable, soldes d'ouverture, stock de départ… dans tout écran où vous avez le droit d'écrire.

1. Choisissez ce que vous importez ; **Télécharger le modèle** donne un fichier aux bonnes colonnes.
2. Déposez le fichier : les colonnes sont rapprochées des champs d'après leurs titres ; corrigez au besoin, ou donnez une même valeur à toutes les lignes.
3. **Vérifier** contrôle chaque ligne sans rien enregistrer et liste les erreurs (ligne, colonne, raison), téléchargeables.
4. **Importer** : tout est enregistré, ou rien.

Une relation se donne par son nom ou son code ; « Mettre à jour si… existe déjà » évite les doublons à la réimportation ; les lignes d'un document (écriture, facture, inventaire) se regroupent par leur numéro.

## 12. Discussion

L'icône des bulles, dans la barre du haut, ouvre la discussion de l'équipe ; une pastille y compte les messages non lus. Le module est gratuit et ouvert à tous les utilisateurs actifs, sans réglage de droits.

- **Canaux :** publics (chacun peut les trouver et les rejoindre, loupe à côté de « Canaux ») ou privés (sur invitation). Le canal « Général » réunit tout le monde à l'installation.
- **Messages directs :** à une ou plusieurs personnes (huit au plus), bouton « + » de « Messages directs ».
- **Écrire :** Entrée envoie, Maj+Entrée va à la ligne ; « @ » mentionne un membre (son message est surligné chez lui et compté à part) ; on répond à un message, on y réagit par un émoji, on modifie ou supprime le sien.
- **Notes vocales :** le micro enregistre jusqu'à 10 minutes (le navigateur demande l'autorisation, et n'ouvre le micro qu'en HTTPS).
- **Documents et images :** trombone, glisser-déposer ou coller ; 10 fichiers et 25 Mo par message. Les fichiers ne sont lisibles que par les membres de la conversation.
- **Recherche :** la zone de recherche trouve conversations et messages.
- Le propriétaire d'un canal le renomme, l'archive, invite ou retire des membres ; un administrateur peut tout gérer.

## 13. Agenda

L'agenda partagé de l'équipe (menu **Agenda**, ouvert à tous les utilisateurs) :

- **Vues** jour, semaine, mois et liste (la liste par défaut sur téléphone) ; **Aujourd'hui** et les flèches pour naviguer ; le petit calendrier pour sauter à un jour.
- **Créer :** clic sur un créneau libre ou **Nouvel événement** : titre, horaire (ou journée entière), participants, lieu, lien de visioconférence, répétition, visibilité. Les invités sont prévenus dans la Discussion ; un participant déjà pris à ce moment est signalé.
- **Déplacer :** faire glisser un événement (le vôtre, non répété) ; le nouvel horaire est envoyé aux participants, qui répondent à nouveau.
- **Répondre :** Accepter, Peut-être ou Refuser, depuis le détail de l'événement.
- **Agendas de collègues :** « Ajouter un agenda » les affiche à côté du vôtre, chacun dans sa couleur ; un événement privé apparaît « Occupé ».
- **Mes activités** (fil d'activité des fiches) s'affichent le jour de leur échéance.
- **Répétition :** chaque jour, semaine, mois ou année ; à la suppression, « Cette occurrence » ou « Toute la série ».
- **Ajouter à mon calendrier :** fichier .ics pour Outlook, Google Agenda ou le téléphone.

---

## 14. Documents (GED)

Menu **Documents** : les fichiers de la société rangés en dossiers.

- **Dossiers** de départ (Général, Contrats, Factures fournisseurs, Ressources humaines, Administratif et juridique), sous-dossiers, dossiers **privés** (visibles de leur propriétaire seul).
- **Envoyer des fichiers** ou les glisser dans la page (20 à la fois, 50 Mo chacun) ; aperçu des PDF et des images ; nom, étiquettes, description et dossier modifiables sur place.
- **Versions :** « Nouvelle version » garde les précédentes, téléchargeables et restaurables.
- **Recherche** par nom, étiquette, description ou nom de fichier ; filtres Récents, Mes documents, Archivés.
- **Fiche liée :** le fil d'activité de chaque fiche affiche « Documents (n) » ; les fichiers envoyés depuis cette liste sont liés à la fiche.
- **Partager :** lien de téléchargement pour une personne sans compte, valable jusqu'à une date (90 jours au plus), affiché une seule fois, révocable.

---

## 15. Service client (SAV)

Menu **Service client** : les demandes des clients suivies de bout en bout.

- **Ticket** par demande (question, panne, demande, réclamation), reçu par téléphone, email, WhatsApp ou au comptoir ; numéro SAV-…, coordonnées reprises de la fiche du client.
- **Priorité et délais :** chaque priorité fixe un délai de première réponse et un délai de résolution (Délais et réglages) ; un ticket qui dépasse une échéance passe **En retard**.
- **Étapes :** Prendre en charge, En attente du client, Reprendre, Résoudre (solution obligatoire), Clore, Rouvrir ; tableau kanban où l'on glisse les cartes.
- **Équipes** d'agents, équipe par défaut ; listes Mes tickets, Non attribués, En retard.
- **Satisfaction** du client notée de 1 à 5 ; tableau de bord (ouverts, en retard, délai moyen de résolution, satisfaction moyenne).

---

## 16. Fabrication

Menu **Fabrication** : ce que l'atelier produit, avec quoi et à quel coût.

- **Postes de charge** (ateliers, machines) avec leur coût horaire.
- **Nomenclatures** : composants d'un article fabriqué (quantité par lot, taux de perte) et opérations (poste, durée) ; coût de revient calculé.
- **Ordres de fabrication** : composants prévus depuis la nomenclature, contrôle des disponibilités (colonne Manque), Commencer, puis **Terminer la fabrication** (quantité bonne, rebut, temps passé) : les composants sortent du stock, le produit fini y entre à son coût réel.
- **Depuis une commande client** confirmée : « Lancer la fabrication » prépare les ordres des articles fabriqués.
- Tableau de bord : ordres ouverts, prêts, bloqués, en retard, production et taux de rebut du mois.

---

## 17. Questions fréquentes

**Un bouton attendu n'apparaît pas.**
Soit l'action n'a pas de sens dans l'état du document (on ne livre pas une commande non expédiée), soit vos droits ne la couvrent pas. Comptabiliser, approuver ou supprimer demandent le niveau Administration du module.

**« Accès refusé : vos droits ne couvrent pas cette page ».**
Demandez à votre administrateur le niveau nécessaire sur le module.

**Une facture refuse de se comptabiliser.**
Le message indique la cause :
- facture sans ligne ;
- période verrouillée ou exercice clôturé ;
- cours de change manquant ;
- compte absent du plan.

**Je me suis trompé sur une facture comptabilisée.**
Faites un avoir, puis une nouvelle facture. Une facture comptabilisée ne se modifie ni ne se supprime.
