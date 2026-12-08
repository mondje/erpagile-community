# Ressources humaines — prise en main

Tenir le dossier de chaque employé, gérer les congés et les notes de frais, suivre les présences et recruter.

## Ce que contient le module

| Menu | Écrans |
|---|---|
| Tableau de bord | [Chiffres clés RH](/hr/dashboard) |
| Employés | [Tous les employés](/hr/employees), [Trombinoscope](/hr/employees/cards), [Organigramme](/hr/employees/orgchart), [Par statut](/hr/employees/kanban), [Départements](/hr/departments) |
| Congés | [Demandes de congés](/hr/leaves), [Suivi des demandes](/hr/leaves/kanban), [Calendrier des absences](/hr/leaves/calendar) |
| Recrutement | [Postes à pourvoir](/hr/jobs), [Pipeline des candidatures](/hr/applicants/kanban), [Toutes les candidatures](/hr/applicants) |
| Suivi | [Présences](/hr/attendances), [Notes de frais](/hr/expenses) |
| Configuration | [Types d'absence](/hr/leave-types) |

Le dossier RH sert aussi à la paie : le salarié, sa date d'embauche (pour l'ancienneté), sa date de sortie et ses congés approuvés sont repris sur ses bulletins.

## Parcours avec la société de démonstration

Ce parcours se fait avec le compte de la responsable RH, **Aïcha Koné**, créé par la démonstration avec `--users`. Elle est en **lecture** sur les RH et la Paie, avec un seul droit d'écriture : **approuver** les congés et les notes de frais.

1. Connectez-vous avec son email et le mot de passe affiché au chargement. L'accueil ne montre que les applications RH et Paie : ses droits n'ouvrent rien d'autre.
2. Ouvrez [Tous les employés](/hr/employees) : six salariés, du directeur général à la technicienne en contrat à durée déterminée. Ouvrez la fiche de **Moussa Ouattara** : sa **fin de contrat** est au dernier jour du mois dernier, date de son licenciement.
3. Ouvrez l'[Organigramme](/hr/employees/orgchart) : **Koffi N'Dri**, directeur général, en tête ; sous lui la comptable, le commercial, le magasinier et la technicienne. Le chauffeur-livreur, sorti le mois dernier, n'y figure plus. Le [Trombinoscope](/hr/employees/cards) montre les mêmes salariés en cartes, avec leur département et leurs coordonnées.
4. Ouvrez [Suivi des demandes](/hr/leaves/kanban). La demande d'Ibrahim Traoré (« Événement familial ») est **À valider**.
5. Ouvrez-la et cliquez sur **Approuver**. Elle passe en « Approuvée ». Aïcha ne peut ni la modifier ni la supprimer : son droit fin ne couvre que l'approbation.
6. Ouvrez le [Calendrier des absences](/hr/leaves/calendar) : le congé d'Yves Gnagne le mois dernier, celui d'Adjoua Brou dans trois semaines, et celui d'Ibrahim que vous venez d'approuver.

Le congé d'Yves Gnagne a été payé sur son bulletin du mois dernier : le guide [Paie](/payroll/guide) montre comment.

## Au quotidien

### Le dossier employé

[Tous les employés](/hr/employees) › **Nouvel employé** :

- **Identité et coordonnées**, matricule, département et manager ;
- **Contrat & rémunération** : type de contrat (CDI, CDD…), date d'embauche, poste, salaire mensuel brut indicatif ;
- **Fin de contrat** : à renseigner au départ du salarié ; sa paie en tient compte le mois de la sortie (solde de tout compte) ;
- **Compte utilisateur** : relie l'employé à son compte de connexion, pour qu'il saisisse lui-même ses demandes.

Ajoutez une **photo** (PNG ou JPEG) dans la section Identité : elle apparaît dans la liste, sur la fiche, dans le trombinoscope et l'organigramme.

### Organigramme

L'[Organigramme](/hr/employees/orgchart) se construit à partir du **manager** de chaque employé. Un employé sans manager est rattaché au **responsable de son département** (l'employé relié au compte utilisateur responsable du département), sinon il apparaît en tête. Filtrez par département ; cliquez sur une personne pour ouvrir sa fiche, sur le compteur pour replier son équipe.

La vue [Par statut](/hr/employees/kanban) range les employés en « En poste », « En congé », « Suspendu » et « Sorti ».

### Les congés

1. L'employé (ou la RH) crée la demande : [Demandes de congés](/hr/leaves) › **Nouvelle demande de congé** ; type d'absence, dates, demi-journée éventuelle, motif. Le nombre de jours ouvrés est calculé.
2. **Soumettre** : la demande passe « À valider ».
3. Le responsable fait **Approuver** ou **Refuser**.
4. Une demande s'annule avec **Annuler la demande**, y compris après approbation. Une demande refusée ou annulée peut être **Remettre en brouillon** pour être corrigée.

Les [types d'absence](/hr/leave-types) fixent pour chacun les droits annuels, s'il est **rémunéré**, s'il est **décompté du solde annuel** et s'il est **soumis à approbation**. Seuls les congés approuvés, rémunérés et décomptés sont payés en indemnité de congés sur le bulletin.

### Les notes de frais

[Notes de frais](/hr/expenses) › **Nouvelle note de frais** : objet, date de la dépense, catégorie et montant. Ensuite **Soumettre**, **Approuver** ou **Refuser**, puis **Marquer comme remboursée** une fois payée.

### Les présences

[Présences](/hr/attendances) › **Nouveau pointage** : arrivée et départ de chaque jour ; les heures sont calculées.

### Recruter

1. [Postes à pourvoir](/hr/jobs) › **Nouveau poste** : intitulé, département, type de contrat, nombre de postes, profil recherché.
2. Saisissez chaque **candidature** et faites-la avancer dans le [pipeline](/hr/applicants/kanban) : Nouvelle → Présélection → Entretien → Proposition.
3. **Embaucher** crée le dossier employé à partir de la candidature (nom, coordonnées, poste, département, prétentions). **Refuser la candidature** la clôt.

## Bon à savoir

- **Approuver sans tout ouvrir :** donnez à un responsable la lecture sur les RH plus le droit fin « Approuver » sur les congés, comme pour Aïcha (voir le guide [Administration](/admin/guide)).
- **Solde de congés :** l'écran RH suit les droits annuels par type d'absence ; le compteur légal des congés payés, acquis mois par mois, est tenu par la paie.
