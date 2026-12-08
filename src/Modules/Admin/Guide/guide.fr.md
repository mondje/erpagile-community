# Administration — prise en main

Créer les comptes, régler les droits, paramétrer les sociétés, installer les applications et consulter le journal d'audit. Ce module est réservé aux administrateurs.

## Ce que contient le module

| Menu | Écran |
|---|---|
| Organisation | [Sociétés](/admin/companies), [Applications](/admin/apps), [Import de données](/admin/import) |
| Accès | [Utilisateurs](/admin/users), [Journal d'audit](/admin/audit) |
| Serveur | [Connecter un appareil](/admin/devices), [Maintenance](/admin/maintenance) |

## Parcours avec la société de démonstration

Si la démonstration a été chargée avec `--users`, deux comptes existent déjà. Ils montrent les deux façons de donner des droits.

1. Ouvrez [Utilisateurs](/admin/users) et cherchez **Aïcha Koné** (Responsable RH).
2. Sur sa fiche, cliquez sur **Droits d'accès**. Elle a le niveau **Lecture** sur Ressources humaines et sur Paie : elle consulte tout, mais ne crée ni ne modifie rien.
3. Ouvrez **Droits fins** sur la ligne Ressources humaines. « Approuver » est coché pour les congés et pour les notes de frais : c'est la seule action d'écriture qu'elle peut faire. Les pastilles grisées sont celles que son niveau couvre déjà.
4. Revenez à la liste et ouvrez **Ibrahim Traoré** (Commercial). Il a le niveau **Écriture** sur le CRM et **Lecture** sur l'Inventaire : il crée ses devis et ses commandes, et consulte le stock sans pouvoir le modifier.
5. Ouvrez le [Journal d'audit](/admin/audit) : chaque création de la démonstration y figure, avec son auteur et sa date.

Pour voir l'application avec les yeux d'Aïcha, connectez-vous avec son email et le mot de passe affiché au chargement. Le guide [Ressources humaines](/hr/guide) poursuit le parcours avec elle.

## Créer un utilisateur

1. [Utilisateurs](/admin/users) › **Nouvel utilisateur**.
2. Renseignez identité, email, identifiant et mot de passe initial. Laissez **Compte actif** coché.
3. Choisissez le **profil** :
   - **Administrateur** : accès complet à tous les modules et à toutes les sociétés ; rien d'autre à régler ;
   - **Utilisateur** : n'accède à rien tant que vous ne lui avez pas donné de droits.
4. Enregistrez, puis cliquez sur **Droits d'accès**.

L'utilisateur change son mot de passe à la première connexion depuis son profil. Un compte qui quitte l'entreprise se **désactive** (décochez « Compte actif ») plutôt que de se supprimer : son historique reste lisible dans l'audit.

## Régler les droits d'accès

L'écran **Droits d'accès** se règle en trois temps.

**1. Un niveau par module.**

| Niveau | Permet |
|---|---|
| Aucun | Le module n'apparaît pas. |
| Lecture | Consulter et exporter. |
| Écriture | Lecture, plus créer et modifier. |
| Administration | Écriture, plus supprimer, valider, comptabiliser, approuver, paramétrer. |

**2. Les sociétés autorisées.** L'utilisateur ne voit que les données des sociétés cochées. Il se connecte sur la société **par défaut**.

**3. Les droits fins (facultatif).** Ils accordent une action précise sans relever tout le niveau, par exemple « Approuver les congés » pour une responsable en lecture, ou « Comptabiliser les factures » pour un comptable en écriture. Ils demandent au moins la lecture sur le module. Les **rôles** regroupent plusieurs droits fins sous un nom.

Règles de sécurité :

- personne ne modifie ses propres droits ;
- un non-administrateur ne touche pas aux droits d'un administrateur ;
- on n'accorde jamais un droit que l'on n'a pas soi-même.

## Paramétrer une société

[Sociétés](/admin/companies) › ouvrez la société ou créez-en une.

- **Pays et devise :** le pays détermine ce que la société reçoit à sa création. Ce sont le plan comptable (SYSCOHADA pour l'espace OHADA, PCG pour la France), les taxes, les mentions légales imprimées (RCCM, NCC, NINEA, SIRET…) et le régime de paie. La devise est celle du pays.
- **Mentions légales et coordonnées bancaires :** elles s'impriment sur les factures, les devis et les bulletins.
- **Logo :** PNG ou JPEG de 2 Mo au plus, imprimé en tête de tous les PDF.

Choisissez le pays dès la création : c'est lui qui fixe le plan comptable et la paie.

## Installer une application

[Applications](/admin/apps) liste les modules disponibles. **Installer** ajoute les écrans du module ; les modules dont il dépend sont installés d'abord, et le message les nomme. **Mettre à jour** applique une nouvelle version. **Désinstaller** retire les écrans sans effacer les données ; c'est refusé pour un module du socle ou requis par un autre.

## Reprendre vos données depuis Excel

[Import de données](/admin/import) reprend l'existant d'un tableur (Excel .xlsx ou CSV, 5 000 lignes au plus) dans n'importe quel écran où vous écrivez.

1. Choisissez ce que vous importez : clients, articles, fournisseurs, employés, plan comptable… (« Pour démarrer » regroupe les reprises habituelles). **Télécharger le modèle** donne un fichier aux bonnes colonnes.
2. Déposez le fichier. Les colonnes sont rapprochées des champs d'après leurs titres (« Raison sociale » → Nom, « Courriel » → Email) ; corrigez au besoin, ou donnez une **même valeur pour toutes les lignes** (le journal « AN », une date…).
3. **Vérifier** contrôle toutes les lignes comme une saisie à l'écran, sans rien enregistrer : chaque erreur donne la ligne, la colonne et la raison, et se télécharge en fichier.
4. **Importer** n'est possible qu'une fois tout vérifié : tout est enregistré, ou rien.

- Une relation (client d'une facture, compte d'une écriture) se donne par son nom, son code ou sa référence.
- **Mettre à jour si… existe déjà** réimporte un fichier corrigé sans doublon.
- Un document à lignes (écriture, facture, inventaire) : les lignes du fichier de même numéro forment un document. Pour les **soldes d'ouverture**, importez les écritures (journal « AN », date du premier jour) et choisissez « Valider l'écriture » après l'import ; pour le **stock de départ**, un inventaire physique avec ses lignes.

## Relier les téléphones et les postes

[Connecter un appareil](/admin/devices) affiche un QR code :

- lu avec l'appareil photo d'un téléphone, il ouvre ERP Agile dans le navigateur ; « Ajouter à l'écran d'accueil » en fait une application, qui s'ouvre même sans réseau ;
- lu avec l'application ERP Agile (bureau ou mobile), il la relie au serveur.

Choisissez un utilisateur pour que son email soit déjà rempli. Vérifiez l'adresse proposée : c'est celle que les appareils doivent joindre (le nom de domaine du serveur, de préférence en HTTPS). **Imprimer** sort le QR code sur une page à afficher au bureau.

## Entretenir le serveur

[Maintenance](/admin/maintenance) (administrateurs) remplace les lignes de commande :

1. **Mettre à jour ERP Agile** : sauvegarde, nouvelle version, redémarrage, mise à niveau de la base ; quelques minutes d'interruption.
2. **Mettre à niveau la base** : migrations du socle et des modules, modules mis à jour et leurs écrans, après l'arrivée d'un nouveau code.
3. **Synchroniser les modules**, **Migrer un module**, **Rejouer les écrans et menus** : un module, ou tous.
4. **Sauvegarder maintenant** : les sauvegardes se téléchargent depuis la même page, pour les garder hors du serveur.
5. **Charger la démonstration** : une société fictive complète, à côté des vôtres, pour découvrir ou former.

Une seule opération à la fois. Elle continue si vous quittez la page ; son journal s'affiche étape par étape, et chaque lancement est noté au journal d'audit.

## Le journal d'audit

Le [Journal d'audit](/admin/audit) (niveau Administration) enregistre :

- qui a créé, modifié ou supprimé quoi, et quand ; pour une modification, la valeur avant et après de chaque champ ;
- les connexions, réussies et refusées, avec l'adresse IP ;
- les sauvegardes et les restaurations.

Il ne se modifie pas. Les mots de passe y sont masqués.

## Bon à savoir

- **Sauvegarde :** elle se lance sur le serveur (`bin/console erpagile:backup`). La procédure complète est décrite dans `docs/SAUVEGARDE.md`.
- **Un utilisateur ne voit pas un module :** vérifiez son niveau sur ce module, puis que la société active fait partie de ses sociétés autorisées.
