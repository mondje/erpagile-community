<?php

/*
 * Scénario de démonstration : une PME de distribution d'équipements de bureau
 * à Abidjan. Chargé par `bin/console erpagile:demo:load --country=ci`.
 *
 * Toutes les dates sont des décalages en jours par rapport au jour du
 * chargement (négatif = dans le passé). Montants en francs CFA (XOF), HT.
 * Noms, adresses et numéros sont fictifs.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */

return [
    'company' => [
        'name' => 'Démo — Lagune Équipement SARL',
        'countryCode' => 'CI',
        'email' => 'contact@lagune-equipement.demo',
        'phone' => '+225 27 20 00 00 00',
        'city' => 'Abidjan',
        'address' => 'Boulevard de la République, Plateau',
        'description' => 'Société de démonstration : données fictives.',
    ],

    'products' => [
        'laptop' => ['name' => 'Ordinateur portable 14"', 'sku' => 'DEMO-PC14', 'price' => 450000, 'cost' => 340000],
        'screen' => ['name' => 'Écran 24" Full HD', 'sku' => 'DEMO-ECR24', 'price' => 95000, 'cost' => 68000],
        'printer' => ['name' => 'Imprimante laser réseau', 'sku' => 'DEMO-IMP01', 'price' => 185000, 'cost' => 132000],
        'chair' => ['name' => 'Fauteuil de bureau ergonomique', 'sku' => 'DEMO-FAU01', 'price' => 120000, 'cost' => 78000],
        'desk' => ['name' => 'Bureau 160 × 80', 'sku' => 'DEMO-BUR16', 'price' => 160000, 'cost' => 105000],
        'ups' => ['name' => 'Onduleur 1500 VA', 'sku' => 'DEMO-OND15', 'price' => 110000, 'cost' => 80000],
    ],

    'suppliers' => [
        'tech' => ['name' => 'Ivoire Informatique Distribution', 'email' => 'ventes@iid.demo', 'phone' => '+225 27 21 00 00 01', 'paymentTermDays' => 30],
        'mobilier' => ['name' => 'Mobilier Pro Treichville', 'email' => 'commandes@mobilierpro.demo', 'phone' => '+225 27 21 00 00 02', 'paymentTermDays' => 45],
    ],

    'customers' => [
        'banque' => ['name' => 'Banque Atlantique Démo', 'type' => 'company', 'email' => 'achats@banque.demo', 'phone' => '+225 27 22 00 00 10', 'contact' => ['firstName' => 'Mariam', 'lastName' => 'Koné', 'email' => 'm.kone@banque.demo']],
        'clinique' => ['name' => 'Clinique des Deux Plateaux', 'type' => 'company', 'email' => 'direction@clinique.demo', 'phone' => '+225 27 22 00 00 11', 'contact' => ['firstName' => 'Serge', 'lastName' => 'Yao', 'email' => 's.yao@clinique.demo']],
        'ecole' => ['name' => 'Groupe Scolaire Les Palmiers', 'type' => 'company', 'email' => 'econome@palmiers.demo', 'phone' => '+225 27 22 00 00 12', 'contact' => ['firstName' => 'Aminata', 'lastName' => 'Diabaté', 'email' => 'a.diabate@palmiers.demo']],
        'cabinet' => ['name' => 'Cabinet Kouassi & Associés', 'type' => 'company', 'email' => 'secretariat@kouassi.demo', 'phone' => '+225 27 22 00 00 13', 'contact' => ['firstName' => 'Paul', 'lastName' => 'Kouassi', 'email' => 'p.kouassi@kouassi.demo']],
        'mairie' => ['name' => 'Mairie de Cocody (démo)', 'type' => 'company', 'email' => 'marches@mairie.demo', 'phone' => '+225 27 22 00 00 14', 'contact' => ['firstName' => 'Fatou', 'lastName' => 'Bamba', 'email' => 'f.bamba@mairie.demo']],
    ],

    // Commandes fournisseurs reçues en stock, puis facturées ; `paid` : part réglée.
    'purchases' => [
        ['supplier' => 'tech', 'day' => -80, 'tax' => 18, 'paid' => 1.0, 'lines' => [['laptop', 10, 340000], ['screen', 8, 68000], ['printer', 4, 132000], ['ups', 5, 80000]]],
        ['supplier' => 'mobilier', 'day' => -60, 'tax' => 18, 'paid' => 0.5, 'lines' => [['chair', 12, 78000], ['desk', 6, 105000]]],
    ],

    'opportunities' => [
        ['customer' => 'banque', 'title' => 'Renouvellement du parc informatique 2027', 'estimatedValue' => 18500000, 'stage' => 'proposal', 'probability' => 60],
        ['customer' => 'clinique', 'title' => 'Équipement du nouveau pavillon', 'estimatedValue' => 7200000, 'stage' => 'negotiation', 'probability' => 75],
        ['customer' => 'ecole', 'title' => 'Salle informatique (30 postes)', 'estimatedValue' => 13800000, 'stage' => 'qualification', 'probability' => 35],
        ['customer' => 'mairie', 'title' => 'Mobilier des services techniques', 'estimatedValue' => 9600000, 'stage' => 'prospecting', 'probability' => 15],
        ['customer' => 'cabinet', 'title' => 'Imprimantes et onduleurs', 'estimatedValue' => 1450000, 'stage' => 'won', 'probability' => 100],
    ],

    // Commandes clients ; `until` : étape atteinte (confirmed, shipped, delivered, invoiced, partial, paid).
    'sales' => [
        ['customer' => 'cabinet', 'subject' => 'Postes de travail associés', 'day' => -55, 'tax' => 18, 'until' => 'paid', 'lines' => [['laptop', 3, 450000, 0], ['screen', 3, 95000, 0], ['chair', 3, 120000, 5]]],
        ['customer' => 'clinique', 'subject' => 'Accueil et secrétariat', 'day' => -35, 'tax' => 18, 'until' => 'partial', 'lines' => [['desk', 4, 160000, 0], ['chair', 6, 120000, 10], ['printer', 1, 185000, 0]]],
        ['customer' => 'banque', 'subject' => 'Agence de Marcory', 'day' => -3, 'tax' => 18, 'until' => 'invoiced', 'lines' => [['laptop', 4, 450000, 5], ['ups', 4, 110000, 0], [null, 1, 150000, 0]]],
        ['customer' => 'ecole', 'subject' => 'Bureau de la direction', 'day' => -4, 'tax' => 18, 'until' => 'shipped', 'lines' => [['desk', 1, 160000, 0], ['chair', 2, 120000, 0], ['screen', 2, 95000, 0]]],
        ['customer' => 'mairie', 'subject' => 'Équipement du service état civil', 'day' => -1, 'tax' => 18, 'until' => 'confirmed', 'lines' => [['laptop', 2, 450000, 0], ['printer', 2, 185000, 0]]],
    ],

    // Banque : relevé arrêté il y a 5 jours (règlements passés en banque + frais), rapproché automatiquement ;
    // les frais restent à enregistrer depuis le relevé (guide de la comptabilité).
    'bank' => [
        'name' => 'Compte courant SGCI',
        'bankName' => 'Société Générale Côte d\'Ivoire',
        'accountNumber' => 'CI008 01111 012345678901 25',
        'statementDay' => -5,
        'labels' => ['in' => 'VIR RECU', 'out' => 'VIR EMIS'],
        'fees' => [[-36, 'FRAIS DE TENUE DE COMPTE', -5000], [-20, 'COMMISSION SUR VIREMENT INTERNATIONAL', -12500], [-6, 'AGIOS TRIMESTRIELS', -8750]],
    ],

    // Prestations facturées directement (maintenance, installation).
    // Analytique : axe des activités ; les factures de ventes et de prestations y sont ventilées.
    'analytic' => [
        'plan' => 'Activités',
        'accounts' => [
            'sales' => ['EQUIP', 'Vente d\'équipements'],
            'services' => ['SERV', 'Services et maintenance'],
        ],
    ],

    // Budget de l'année en cours, par rôle de compte (jamais un numéro de compte).
    'budget' => [
        'name' => 'Budget annuel',
        'analytic' => null,
        'lines' => ['income' => 30000000, 'service_income' => 8000000, 'expense' => 12000000, 'salaries' => 18000000],
    ],

    // Facturation récurrente : un contrat mensuel en cours (factures déjà émises), un contrat
    // trimestriel qui démarre bientôt, un brouillon à activer (guide de la comptabilité).
    'recurring' => [
        ['customer' => 'cabinet', 'name' => 'Infogérance du parc informatique', 'frequency' => 'monthly', 'day' => -58, 'dueDays' => 15,
            'notes' => 'Assistance téléphonique et intervention sous 24 h ouvrées.', 'lines' => [['Infogérance — forfait mensuel (12 postes)', 1, 180000, 18]]],
        ['customer' => 'mairie', 'name' => 'Location de photocopieurs', 'frequency' => 'quarterly', 'day' => 20, 'dueDays' => 30,
            'lines' => [['Location de photocopieur multifonction', 2, 45000, 18]]],
        ['customer' => 'ecole', 'name' => 'Hébergement du site web', 'frequency' => 'yearly', 'day' => 12, 'dueDays' => 30, 'draft' => true,
            'lines' => [['Hébergement et nom de domaine — un an', 1, 150000, 18]]],
    ],

    'services' => [
        ['customer' => 'banque', 'label' => 'Contrat de maintenance — trimestre', 'amount' => 1800000, 'tax' => 18, 'day' => -85, 'paid' => true],
        ['customer' => 'clinique', 'label' => 'Installation et câblage réseau', 'amount' => 1200000, 'tax' => 18, 'day' => -70, 'paid' => true],
        ['customer' => 'ecole', 'label' => 'Formation des utilisateurs', 'amount' => 400000, 'tax' => 18, 'day' => -40, 'paid' => false],
        ['customer' => 'banque', 'label' => 'Contrat de maintenance — trimestre', 'amount' => 1800000, 'tax' => 18, 'day' => -2, 'paid' => false],
    ],

    // Départements de la société ; le compte administrateur en est le responsable.
    'departments' => [
        'direction' => 'Direction générale',
        'finance' => 'Comptabilité et finances',
        'sales' => 'Commercial',
        'logistics' => 'Logistique',
        'support' => 'Support technique',
    ],

    // `department` : clé de `departments` ; `manager` : clé d'un employé déclaré avant
    // (l'organigramme en est tiré).
    'employees' => [
        'dg' => ['department' => 'direction', 'firstName' => 'Koffi', 'lastName' => 'N\'Dri', 'jobTitle' => 'Directeur général', 'contractType' => 'permanent', 'hireDate' => '2016-03-01', 'email' => 'k.ndri@lagune-equipement.demo',
            'payroll' => ['baseSalary' => 1500000, 'housingAllowance' => 300000, 'transportAllowance' => 50000, 'maritalStatus' => 'married', 'childrenCount' => 3, 'executive' => true, 'leaveOpeningBalance' => 12]],
        'compta' => ['department' => 'finance', 'manager' => 'dg', 'firstName' => 'Adjoua', 'lastName' => 'Brou', 'jobTitle' => 'Comptable', 'contractType' => 'permanent', 'hireDate' => '2019-09-02', 'email' => 'a.brou@lagune-equipement.demo',
            'payroll' => ['baseSalary' => 550000, 'housingAllowance' => 100000, 'transportAllowance' => 30000, 'maritalStatus' => 'married', 'childrenCount' => 1, 'leaveOpeningBalance' => 8]],
        'commercial' => ['department' => 'sales', 'manager' => 'dg', 'firstName' => 'Ibrahim', 'lastName' => 'Traoré', 'jobTitle' => 'Commercial', 'contractType' => 'permanent', 'hireDate' => '2021-01-04', 'email' => 'i.traore@lagune-equipement.demo',
            'payroll' => ['baseSalary' => 400000, 'housingAllowance' => 80000, 'transportAllowance' => 30000, 'maritalStatus' => 'single', 'childrenCount' => 0, 'leaveOpeningBalance' => 4]],
        'magasin' => ['department' => 'logistics', 'manager' => 'dg', 'firstName' => 'Yves', 'lastName' => 'Gnagne', 'jobTitle' => 'Magasinier', 'contractType' => 'permanent', 'hireDate' => '2022-06-01', 'email' => 'y.gnagne@lagune-equipement.demo',
            'payroll' => ['baseSalary' => 180000, 'housingAllowance' => 40000, 'transportAllowance' => 30000, 'maritalStatus' => 'married', 'childrenCount' => 2, 'leaveOpeningBalance' => 10]],
        'technicien' => ['department' => 'support', 'manager' => 'dg', 'firstName' => 'Awa', 'lastName' => 'Coulibaly', 'jobTitle' => 'Technicienne support', 'contractType' => 'fixed_term', 'hireDate' => '2025-02-03', 'email' => 'a.coulibaly@lagune-equipement.demo',
            'payroll' => ['baseSalary' => 300000, 'housingAllowance' => 60000, 'transportAllowance' => 30000, 'maritalStatus' => 'single', 'childrenCount' => 0]],
        // Licencié à la fin du mois dernier : son dernier bulletin porte le solde de tout compte
        // (préavis d'un mois payé, indemnité de licenciement, congés restant dus).
        'livreur' => ['department' => 'logistics', 'manager' => 'magasin', 'firstName' => 'Moussa', 'lastName' => 'Ouattara', 'jobTitle' => 'Chauffeur-livreur', 'contractType' => 'permanent', 'hireDate' => '2018-04-02', 'email' => 'm.ouattara@lagune-equipement.demo',
            'exit' => ['reason' => 'dismissal', 'noticeMonths' => 1],
            'payroll' => ['baseSalary' => 220000, 'housingAllowance' => 40000, 'transportAllowance' => 30000, 'maritalStatus' => 'married', 'childrenCount' => 2, 'leaveOpeningBalance' => 9]],
    ],

    // Paie validée sur les N derniers mois (historique des bulletins, compteur de congés).
    'payrollMonths' => 3,
    // Rubriques saisies sur les bulletins (`month` : décalage en mois) : la moyenne des
    // derniers mois dépasse alors le salaire fixe, et l'allocation de congés aussi.
    'payrollInputs' => [
        ['employee' => 'magasin', 'month' => -2, 'code' => 'OVERTIME', 'label' => 'Heures supplémentaires (inventaire)', 'amount' => 45000],
        ['employee' => 'commercial', 'month' => -1, 'code' => 'BONUS', 'label' => 'Prime sur objectifs', 'amount' => 60000],
    ],
    // Provision pour congés payés comptabilisée à la fin du mois dernier.
    'leaveProvision' => true,

    // `day` : décalage depuis aujourd'hui ; ou `month` (décalage en mois) et `on` (jour du mois, format relatif).
    'leaves' => [
        // Pris le mois dernier, du lundi au lundi : 7 jours ouvrables payés en allocation de congés.
        ['employee' => 'magasin', 'type' => 'CP', 'month' => -1, 'on' => 'second monday of this month', 'length' => 8, 'reason' => 'Congé annuel', 'approved' => true],
        ['employee' => 'compta', 'type' => 'CP', 'day' => 20, 'length' => 5, 'reason' => 'Congé annuel', 'approved' => true],
        ['employee' => 'commercial', 'type' => 'CP', 'day' => 40, 'length' => 3, 'reason' => 'Événement familial', 'approved' => false],
    ],

    'projects' => [
        ['name' => 'Déploiement réseau — Clinique des Deux Plateaux', 'customer' => 'clinique', 'budget' => 2500000, 'day' => -30, 'tasks' => [
            ['Relevé des locaux et plan de câblage', 'done', 6],
            ['Commande du matériel réseau', 'done', 2],
            ['Câblage des étages', 'in_progress', 14],
            ['Configuration des postes', 'todo', 0],
            ['Recette avec le client', 'todo', 0],
        ]],
    ],

    // Hôtel (si le module est installé) : la Résidence Lagune, 8 chambres.
    // Dates relatives au jour du chargement ; `in` / `out` : arrivée et départ enregistrés.
    'hotel' => [
        'settings' => ['hotelName' => 'Résidence Lagune', 'stars' => 3, 'taxRate' => 18, 'cityTaxLabel' => 'Taxe de séjour', 'cityTaxPerNight' => 1000, 'depositPercent' => 30,
            'cancellationPolicy' => 'Annulation sans frais jusqu\'à 48 heures avant l\'arrivée ; au-delà, la première nuit est due.'],
        'roomTypes' => [
            'std' => ['name' => 'Chambre Standard', 'code' => 'STD', 'capacity' => 2, 'maxChildren' => 1, 'baseRate' => 35000, 'bedType' => '1 lit double', 'sizeSqm' => 18, 'color' => '#0F766E', 'amenities' => 'Climatisation, Wi-Fi, TV'],
            'dlx' => ['name' => 'Chambre Deluxe', 'code' => 'DLX', 'capacity' => 2, 'maxChildren' => 2, 'baseRate' => 55000, 'bedType' => '1 lit king size', 'sizeSqm' => 26, 'color' => '#B45309', 'amenities' => 'Climatisation, Wi-Fi, TV, minibar, balcon'],
            'suite' => ['name' => 'Suite Lagune', 'code' => 'STE', 'capacity' => 4, 'maxChildren' => 2, 'baseRate' => 95000, 'bedType' => '1 lit king size, 1 canapé-lit', 'sizeSqm' => 45, 'color' => '#7C3AED', 'amenities' => 'Salon, vue lagune, minibar, coffre-fort'],
        ],
        'rooms' => [
            ['101', '1', 'std'], ['102', '1', 'std'], ['103', '1', 'std', 'dirty'], ['104', '1', 'std', 'out_of_order'],
            ['201', '2', 'dlx'], ['202', '2', 'dlx'], ['203', '2', 'dlx'], ['301', '3', 'suite'],
        ],
        'seasons' => [['name' => 'Haute saison', 'type' => 'dlx', 'from' => 20, 'to' => 34, 'rate' => 70000]],
        'guests' => [
            'kouassi' => ['firstName' => 'Jean-Marc', 'lastName' => 'Kouassi', 'phone' => '+225 07 11 22 33 44', 'email' => 'jm.kouassi@exemple.ci', 'nationality' => 'Ivoirienne', 'organization' => 'Clinique des Deux Plateaux', 'vip' => true, 'notes' => 'Chambre calme, étage élevé.'],
            'diallo' => ['firstName' => 'Fatou', 'lastName' => 'Diallo', 'phone' => '+221 77 555 12 12', 'email' => 'fatou.diallo@exemple.sn', 'nationality' => 'Sénégalaise'],
            'bamba' => ['firstName' => 'Michel', 'lastName' => 'Bamba', 'phone' => '+225 05 44 33 22 11', 'nationality' => 'Ivoirienne'],
            'laurent' => ['firstName' => 'Sophie', 'lastName' => 'Laurent', 'phone' => '+33 6 12 34 56 78', 'email' => 'sophie.laurent@exemple.fr', 'nationality' => 'Française'],
            'yao' => ['firstName' => 'Koffi', 'lastName' => 'Yao', 'phone' => '+225 01 02 03 04 05', 'nationality' => 'Ivoirienne'],
            'aka' => ['firstName' => 'Grace', 'lastName' => 'Aka', 'phone' => '+225 07 98 76 54 32', 'nationality' => 'Ivoirienne'],
        ],
        'stays' => [
            // Parti ce matin après 3 nuits, réglé en mobile money.
            ['guest' => 'yao', 'type' => 'std', 'room' => '101', 'from' => -3, 'to' => 0, 'adults' => 1, 'source' => 'phone', 'in' => true, 'out' => true,
                'charges' => [['restaurant', 'Dîner', 2, 8500]], 'payments' => [['mobile_money', 'full']]],
            // En séjour, départ aujourd'hui : solde à encaisser.
            ['guest' => 'bamba', 'type' => 'std', 'room' => '102', 'from' => -2, 'to' => 0, 'adults' => 2, 'source' => 'walk_in', 'in' => true,
                'charges' => [['bar', 'Consommations au bar', 1, 12000]], 'payments' => [['cash', 40000]]],
            // En séjour, client VIP, folio en cours.
            ['guest' => 'kouassi', 'type' => 'dlx', 'room' => '201', 'from' => -1, 'to' => 2, 'adults' => 1, 'source' => 'corporate', 'billTo' => 'Clinique des Deux Plateaux', 'in' => true,
                'charges' => [['restaurant', 'Petit-déjeuner', 1, 6000], ['laundry', 'Repassage de chemises', 3, 1500]]],
            // Arrivée aujourd'hui, chambre à attribuer à l'arrivée.
            ['guest' => 'diallo', 'type' => 'dlx', 'from' => 0, 'to' => 3, 'adults' => 2, 'source' => 'online_agency', 'specialRequests' => 'Arrivée vers 22 h.', 'payments' => [['card', 30000]]],
            // Suite réservée pour la semaine prochaine, acompte versé.
            ['guest' => 'laurent', 'type' => 'suite', 'room' => '301', 'from' => 6, 'to' => 10, 'adults' => 2, 'children' => 1, 'source' => 'website', 'payments' => [['bank_transfer', 120000]]],
            // Option à confirmer en haute saison.
            ['guest' => 'aka', 'type' => 'dlx', 'from' => 22, 'to' => 25, 'adults' => 2, 'source' => 'email', 'tentative' => true],
        ],
    ],

    // Restaurant « Le Lagon » de la Résidence (modules Caisse et Restaurant).
    // Historique : 13 jours de service rejoués, sessions de caisse comptabilisées
    // (celle d'hier reste à comptabiliser) ; aujourd'hui : service en cours.
    'restaurant' => [
        'settings' => ['restaurantName' => 'Le Lagon', 'defaultTaxRate' => 18, 'serviceRate' => 0, 'roomCharge' => true, 'kitchenAlertMinutes' => 20,
            'receiptFooter' => "Merci de votre visite au Lagon !\nWi-Fi : Lagon-Invites"],
        'registers' => [
            ['name' => 'Bar de la piscine', 'code' => 'BAR', 'location' => 'Piscine', 'defaultFloat' => 20000, 'color' => '#0E7490', 'receiptFooter' => 'À bientôt au bord de la piscine !'],
        ],
        'restaurantFloat' => 30000,
        'areas' => [
            'salle' => ['name' => 'Salle', 'color' => '#B91C1C', 'tables' => [['S1', 4, 'square'], ['S2', 4, 'square'], ['S3', 6, 'rectangle'], ['S4', 2, 'round'], ['S5', 2, 'round'], ['S6', 8, 'rectangle']]],
            'terrasse' => ['name' => 'Terrasse lagune', 'color' => '#0F766E', 'tables' => [['T1', 4, 'round'], ['T2', 4, 'round'], ['T3', 6, 'rectangle'], ['T4', 2, 'round']]],
            'bar' => ['name' => 'Bar', 'color' => '#7C3AED', 'tables' => [['B1', 2, 'round'], ['B2', 2, 'round']]],
        ],
        'categories' => [
            'entrees' => ['name' => 'Entrées', 'station' => 'kitchen', 'color' => '#65A30D', 'icon' => 'salad'],
            'plats' => ['name' => 'Plats', 'station' => 'kitchen', 'color' => '#B45309', 'icon' => 'tools-kitchen-2'],
            'grillades' => ['name' => 'Grillades', 'station' => 'kitchen', 'color' => '#B91C1C', 'icon' => 'flame'],
            'desserts' => ['name' => 'Desserts', 'station' => 'pastry', 'color' => '#DB2777', 'icon' => 'ice-cream'],
            'boissons' => ['name' => 'Boissons', 'station' => 'bar', 'color' => '#0E7490', 'icon' => 'glass'],
            'cocktails' => ['name' => 'Cocktails', 'station' => 'bar', 'color' => '#7C3AED', 'icon' => 'glass-full'],
        ],
        'items' => [
            'avocat' => ['entrees', 'Avocat aux crevettes', 4500, 'Avocat, crevettes, sauce cocktail.', 'Crustacés'],
            'salade' => ['entrees', 'Salade lagune', 3500, 'Salade verte, tomates, œuf, thon.', null],
            'soupe' => ['entrees', 'Soupe de poisson', 4000, null, 'Poisson'],
            'poulet' => ['plats', 'Poulet braisé, attiéké', 6500, 'Demi-poulet mariné, braisé au feu de bois.', null, true],
            'kedjenou' => ['plats', 'Kedjenou de poulet', 7000, 'Poulet mijoté à l\'étouffée, légumes.', null],
            'garba' => ['plats', 'Garba royal', 4000, 'Thon frit, attiéké, piment frais.', 'Poisson'],
            'sauce' => ['plats', 'Sauce graine, riz', 6000, null, null],
            'capitaine' => ['grillades', 'Capitaine braisé', 9500, 'Poisson entier braisé, alloco, attiéké.', 'Poisson', true],
            'brochettes' => ['grillades', 'Brochettes de bœuf', 7500, 'Quatre brochettes, frites ou alloco.', null],
            'gambas' => ['grillades', 'Gambas grillées', 12000, null, 'Crustacés'],
            'fruits' => ['desserts', 'Salade de fruits', 2500, 'Ananas, mangue, papaye de saison.', null],
            'moelleux' => ['desserts', 'Moelleux au chocolat', 3500, null, 'Gluten, œuf, lait'],
            'eau' => ['boissons', 'Eau minérale 1,5 l', 1000, null, null],
            'bissap' => ['boissons', 'Jus de bissap', 1500, 'Fait maison, gingembre.', null],
            'biere' => ['boissons', 'Bière locale 65 cl', 1500, null, null],
            'soda' => ['boissons', 'Soda', 1000, null, null],
            'cafe' => ['boissons', 'Café expresso', 1000, null, null],
            'mojito' => ['cocktails', 'Mojito', 4500, null, null],
            'lagon' => ['cocktails', 'Cocktail Lagon', 5000, 'Rhum, mangue, passion, citron vert.', null, true],
        ],
        // Gabarits des commandes d'un service passé : table, couverts, plats, règlements.
        'service' => [
            ['S1', 2, [['poulet', 2], ['bissap', 2]], ['cash']],
            ['T1', 4, [['avocat', 2], ['capitaine', 2], ['brochettes', 2], ['biere', 4]], ['card']],
            ['S3', 6, [['salade', 2], ['kedjenou', 3], ['garba', 3], ['eau', 2], ['soda', 4], ['fruits', 3]], ['mobile_money', 'cash']],
            ['B1', 2, [['mojito', 2], ['lagon', 1]], ['cash']],
            ['T2', 3, [['soupe', 1], ['gambas', 2], ['sauce', 1], ['bissap', 3], ['moelleux', 2], ['cafe', 3]], ['card']],
            [null, 1, [['garba', 2], ['soda', 2]], ['mobile_money']],
        ],
        'historyDays' => 13,
        // Aujourd'hui : service en cours.
        'today' => [
            // Déjà réglée ce midi.
            ['table' => 'T1', 'covers' => 2, 'items' => [['capitaine', 1], ['poulet', 1], ['biere', 2]], 'send' => true, 'pay' => ['cash']],
            // Emporté réglé par Mobile Money.
            ['table' => null, 'customer' => 'Moussa Koné', 'items' => [['garba', 3], ['soda', 3]], 'send' => true, 'pay' => ['mobile_money']],
            // En cours : plats en cuisine, l'un est prêt.
            ['table' => 'S2', 'covers' => 4, 'items' => [['avocat', 2], ['kedjenou', 2], ['brochettes', 2], ['bissap', 4]], 'send' => true, 'ready' => ['avocat']],
            // Addition remise, à encaisser.
            ['table' => 'T3', 'covers' => 5, 'items' => [['salade', 1], ['capitaine', 3], ['gambas', 2], ['biere', 5], ['fruits', 3]], 'send' => true, 'served' => true, 'bill' => true],
            // Commande prise, pas encore envoyée.
            ['table' => 'S4', 'covers' => 2, 'items' => [['poulet', 1], ['sauce', 1], ['eau', 1]], 'notes' => ['poulet' => 'Sans piment']],
            // Client de l'hôtel : déjeuner porté sur sa chambre.
            ['table' => 'B2', 'covers' => 1, 'items' => [['lagon', 1], ['gambas', 1]], 'send' => true, 'room' => 'Kouassi'],
        ],
        'bookings' => [
            ['customerName' => 'Fatou Diallo', 'phone' => '+221 77 555 12 12', 'day' => 0, 'time' => '20:00', 'partySize' => 4, 'table' => 'T2', 'occasion' => 'Anniversaire', 'notes' => 'Gâteau à prévoir au dessert.'],
            ['customerName' => 'Clinique des Deux Plateaux', 'phone' => '+225 27 22 44 55 66', 'day' => 1, 'time' => '13:00', 'partySize' => 8, 'table' => 'S6', 'occasion' => 'Repas d\'affaires'],
            ['customerName' => 'Koffi Yao', 'phone' => '+225 01 02 03 04 05', 'day' => 0, 'time' => '19:30', 'partySize' => 2, 'status' => 'requested'],
            ['customerName' => 'Sophie Laurent', 'phone' => '+33 6 12 34 56 78', 'day' => 6, 'time' => '20:30', 'partySize' => 3, 'table' => 'T1', 'notes' => 'Chaise bébé.'],
        ],
    ],

    // Supérette « Lagune Market » : articles à code-barres (EAN-13 : 12 chiffres,
    // la clé est calculée au chargement), packs, articles pesés (PLU de la
    // balance), stock initial, 13 jours de ventes, tickets du jour, un retour.
    'retail' => [
        'settings' => ['storeName' => 'Lagune Market', 'defaultTaxRate' => 18, 'pricesIncludeTax' => true, 'allowNegativeStock' => true,
            'maxCashierDiscount' => 10, 'returnDays' => 15, 'scalePrefix' => '2', 'scalePluDigits' => 6, 'scaleValue' => 'weight', 'scaleDecimals' => 3,
            'receiptFooter' => "Merci de votre visite chez Lagune Market !\nOuvert 7 j/7 de 7 h 30 à 21 h"],
        'float' => 25000,
        'categories' => ['epicerie' => 'Épicerie', 'boissons' => 'Boissons', 'frais' => 'Fruits et légumes', 'hygiene' => 'Hygiène et entretien', 'bricolage' => 'Bricolage et quincaillerie'],
        // clé => [catégorie, nom, référence, EAN (12 chiffres) ou null, prix TTC, stock, options]
        'products' => [
            'riz' => ['epicerie', 'Riz parfumé 5 kg', 'LM-RIZ5', '619000100001', 6500, 40, []],
            'huile' => ['epicerie', 'Huile végétale 1 L', 'LM-HUI1', '619000100002', 1500, 60, []],
            'sucre' => ['epicerie', 'Sucre en morceaux 1 kg', 'LM-SUC1', '619000100003', 1000, 50, []],
            'lait' => ['epicerie', 'Lait concentré sucré 397 g', 'LM-LAIT', '619000100004', 750, 80, ['taxRate' => 9]],
            'cafe' => ['epicerie', 'Café moulu 250 g', 'LM-CAF2', '619000100005', 2500, 25, []],
            'pates' => ['epicerie', 'Spaghetti 500 g', 'LM-SPA5', '619000100006', 600, 90, []],
            'eau' => ['boissons', 'Eau minérale 1,5 L', 'LM-EAU15', '619000100011', 500, 240, []],
            'jus' => ['boissons', 'Jus d\'orange 1 L', 'LM-JUS1', '619000100012', 1800, 30, []],
            'soda' => ['boissons', 'Soda cola 33 cl', 'LM-COL33', '619000100013', 500, 144, []],
            'savon' => ['hygiene', 'Savon de Marseille 300 g', 'LM-SAV3', '619000100021', 700, 70, []],
            'lessive' => ['hygiene', 'Lessive en poudre 1 kg', 'LM-LES1', '619000100022', 2200, 35, []],
            'papier' => ['hygiene', 'Papier toilette × 4', 'LM-PAP4', '619000100023', 1600, 40, []],
            'tomates' => ['frais', 'Tomates fraîches', 'LM-TOM', null, 1200, 30, ['unit' => 'kg', 'weighed' => true, 'plu' => '101']],
            'bananes' => ['frais', 'Bananes douces', 'LM-BAN', null, 800, 25, ['unit' => 'kg', 'weighed' => true, 'plu' => '102']],
            'oignons' => ['frais', 'Oignons', 'LM-OIG', null, 900, 40, ['unit' => 'kg', 'weighed' => true, 'plu' => '103']],
            'pointes' => ['bricolage', 'Pointes 70 mm (vrac)', 'LM-PTE70', null, 2000, 15, ['unit' => 'kg']],
            'ampoule' => ['bricolage', 'Ampoule LED 9 W', 'LM-LED9', '619000100031', 1500, 50, []],
            'cable' => ['bricolage', 'Câble électrique 2,5 mm²', 'LM-CAB25', null, 450, 200, ['unit' => 'm']],
            'cadenas' => ['bricolage', 'Cadenas laiton 40 mm', 'LM-CAD40', '619000100032', 3500, 12, []],
        ],
        // Conditionnements : article, libellé, EAN (12 chiffres), unités, prix du pack.
        'packs' => [
            ['eau', 'Pack de 6', '619000200011', 6, 2700],
            ['soda', 'Pack de 24', '619000200013', 24, 11000],
        ],
        // Paniers types des jours passés : articles (quantité ; « #article » = son pack), règlements.
        'baskets' => [
            [[['riz', 1], ['huile', 2], ['sucre', 1], ['tomates', 1.25]], ['cash']],
            [[['eau', 6], ['soda', 4], ['jus', 1]], ['mobile_money']],
            [[['savon', 3], ['lessive', 1], ['papier', 2]], ['cash']],
            [[['ampoule', 4], ['cable', 15], ['pointes', 0.5]], ['card']],
            [[['lait', 4], ['cafe', 1], ['pates', 3], ['bananes', 1.5]], ['cash']],
            [[['riz', 2], ['eau', 12], ['oignons', 2]], ['mobile_money', 'cash']],
            [[['cadenas', 1], ['ampoule', 2]], ['card']],
        ],
        'historyDays' => 13,
        // Aujourd'hui : tickets réglés, un ticket en attente, un ticket en cours à la caisse.
        'today' => [
            ['items' => [['riz', 1], ['huile', 1], ['lait', 2], ['tomates', 0.85]], 'pay' => ['cash']],
            ['items' => [['#soda', 1], ['#eau', 1]], 'customer' => 'Groupe Scolaire Les Palmiers', 'pay' => ['mobile_money']],
            ['items' => [['cable', 25], ['ampoule', 3], ['pointes', 1]], 'pay' => ['card']],
            ['items' => [['savon', 2], ['papier', 1], ['bananes', 1.2]], 'hold' => 'Dame au foulard rouge'],
            ['items' => [['cafe', 1], ['sucre', 2], ['eau', 6]], 'open' => true],
        ],
        // Retour sur un ticket d'hier : article et quantité, motif.
        'return' => ['day' => 1, 'product' => 'ampoule', 'quantity' => 1, 'reason' => 'Ampoule défectueuse'],
    ],

    // Espace loisirs « Lagune Loisirs » de la Résidence (modules Caisse et
    // Billetterie) : piscine, toboggan, aire de jeux, mini-golf, spa à créneaux ;
    // 13 jours de ventes et d'entrées rejoués (sessions comptabilisées sauf
    // celle d'hier) ; aujourd'hui : ventes, entrées et refus au contrôle,
    // billets portés sur la chambre de M. Kouassi, groupes attendus.
    'ticketing' => [
        'settings' => ['venueName' => 'Lagune Loisirs', 'defaultTaxRate' => 18, 'weekendDays' => '6,7', 'roomCharge' => true, 'passbackMinutes' => 10, 'slotGraceMinutes' => 15,
            'groupMinParticipants' => 15, 'groupDiscountRate' => 15, 'depositRate' => 30,
            'ticketFooter' => "Billet non remboursable une fois utilisé.\nConservez-le jusqu'à la sortie."],
        'float' => 20000,
        // clé => champs de l'attraction
        'attractions' => [
            'piscine' => ['name' => 'Piscine du lagon', 'code' => 'PISC', 'category' => 'pool', 'location' => 'Bord de lagune', 'color' => '#0E7490', 'openingTime' => '08:00', 'closingTime' => '20:00',
                'creditCost' => 2000, 'rules' => 'Bonnet de bain obligatoire. Enfants de moins de 12 ans accompagnés.', 'description' => 'Bassin de 25 m et pataugeoire, transats et parasols.'],
            'toboggan' => ['name' => 'Toboggan géant', 'code' => 'TOBO', 'category' => 'ride', 'location' => 'Piscine', 'color' => '#2563EB', 'openingTime' => '10:00', 'closingTime' => '19:00',
                'creditCost' => 1500, 'minHeight' => 120, 'rules' => 'Taille minimum 1,20 m. Une personne à la fois.'],
            'jeux' => ['name' => 'Aire de jeux', 'code' => 'JEUX', 'category' => 'playground', 'location' => 'Jardin', 'color' => '#16A34A', 'openingTime' => '09:00', 'closingTime' => '19:00',
                'creditCost' => 1000, 'rules' => 'De 3 à 12 ans, sous la surveillance d\'un adulte.'],
            'golf' => ['name' => 'Mini-golf', 'code' => 'GOLF', 'category' => 'sport', 'location' => 'Jardin', 'color' => '#65A30D', 'openingTime' => '09:00', 'closingTime' => '21:00', 'creditCost' => 2000],
            'spa' => ['name' => 'Spa Lagune', 'code' => 'SPA', 'category' => 'spa', 'location' => 'Bâtiment B', 'color' => '#9333EA', 'openingTime' => '10:00', 'closingTime' => '21:00',
                'slotMinutes' => 60, 'capacity' => 4, 'closedDays' => '1', 'minAge' => 16, 'rules' => 'Fermé le lundi. Présentez-vous 10 minutes avant le créneau.'],
        ],
        // clé => [nom, nature, attractions, tarifs [visiteur, prix, prix du week-end], options]
        'offers' => [
            'piscine' => ['Entrée piscine', 'single', ['piscine'], [['Adulte', 3000, 4000], ['Enfant (3-11 ans)', 2000, 2500]], ['color' => '#0E7490']],
            'toboggan' => ['Toboggan géant', 'single', ['toboggan'], [['Descente', 1500, null]], ['color' => '#2563EB']],
            'jeux' => ['Aire de jeux', 'single', ['jeux'], [['Enfant', 1500, 2000]], ['color' => '#16A34A']],
            'golf' => ['Mini-golf, 18 trous', 'single', ['golf'], [['Adulte', 2500, null], ['Enfant (3-11 ans)', 1500, null]], ['color' => '#65A30D']],
            'spa' => ['Hammam et massage', 'single', ['spa'], [['Séance d\'une heure', 15000, 18000]], ['color' => '#9333EA', 'taxRate' => 18]],
            'pass' => ['Pass Lagune journée', 'day_pass', [], [['Adulte', 10000, 12000], ['Enfant (3-11 ans)', 6000, 7500]],
                ['color' => '#F59E0B', 'featured' => true, 'description' => 'Piscine, toboggan, aire de jeux et mini-golf à volonté pour la journée (spa non compris).']],
            'carte' => ['Carte Fun 10 000', 'credit', ['piscine', 'toboggan', 'jeux', 'golf'], [['Carte', 10000, null]], ['creditAmount' => 10000, 'validityDays' => 90, 'color' => '#DB2777',
                'description' => 'Chaque attraction débite son prix de la carte, rechargeable au guichet.']],
            'carnet' => ['Carnet 10 bains', 'multi', ['piscine'], [['Adulte', 25000, null]], ['uses' => 10, 'validityDays' => 90, 'color' => '#0891B2']],
            'abonnement' => ['Abonnement piscine mensuel', 'subscription', ['piscine'], [['Adulte', 30000, null]], ['validityDays' => 30, 'color' => '#0F766E']],
        ],
        'historyDays' => 13,
        // Ventes d'une journée passée : billets [formule, tarif, nombre, attractions visitées], règlements.
        'baskets' => [
            [[['piscine', 'Adulte', 2, ['piscine']], ['piscine', 'Enfant (3-11 ans)', 2, ['piscine']], ['toboggan', 'Descente', 2, ['toboggan']]], ['cash']],
            [[['pass', 'Adulte', 2, ['piscine', 'toboggan', 'golf']], ['pass', 'Enfant (3-11 ans)', 1, ['piscine', 'jeux', 'toboggan']]], ['card']],
            [[['jeux', 'Enfant', 3, ['jeux']], ['golf', 'Adulte', 1, ['golf']]], ['mobile_money']],
            [[['carte', 'Carte', 1, ['piscine', 'toboggan', 'toboggan', 'golf']]], ['cash']],
            [[['piscine', 'Adulte', 1, ['piscine']]], ['cash']],
            [[['golf', 'Adulte', 2, ['golf']], ['golf', 'Enfant (3-11 ans)', 2, ['golf']]], ['card', 'cash']],
            [[['carnet', 'Adulte', 1, ['piscine', 'piscine', 'piscine']]], ['mobile_money']],
        ],
        // Aujourd'hui : ventes réglées (avec leurs entrées), en cours, sur la chambre, une séance de spa.
        'today' => [
            ['items' => [['pass', 'Adulte', 2, ['piscine', 'toboggan']], ['pass', 'Enfant (3-11 ans)', 2, ['piscine', 'jeux']]], 'customer' => 'Famille Ouattara', 'pay' => ['card']],
            ['items' => [['piscine', 'Adulte', 3, ['piscine']]], 'pay' => ['cash']],
            ['items' => [['carte', 'Carte', 1, ['toboggan', 'golf']]], 'customer' => 'Aya N\'Guessan', 'pay' => ['mobile_money']],
            ['items' => [['abonnement', 'Adulte', 1, ['piscine']]], 'customer' => 'Serge Gnagne', 'pay' => ['mobile_money']],
            ['items' => [['spa', 'Séance d\'une heure', 1, []]], 'customer' => 'Fatou Diallo', 'slot' => true, 'pay' => ['card']],
            ['items' => [['piscine', 'Adulte', 1, ['piscine']], ['toboggan', 'Descente', 2, ['toboggan']]], 'room' => 'Kouassi'],
            ['items' => [['jeux', 'Enfant', 2, []], ['golf', 'Adulte', 1, []]], 'customer' => 'M. et Mme Kané', 'open' => true],
        ],
        // Refus au contrôle : billet relu (déjà utilisé), pass repassé trop vite, code inconnu.
        'refusals' => true,
        // Réservations de groupe : jour, heure, participants, formule et tarif, acompte, arrivée.
        'groups' => [
            ['organisation' => 'École primaire Les Cocotiers', 'contactName' => 'Mme Koffi', 'phone' => '+225 07 08 09 10 11', 'day' => 0, 'time' => '09:30', 'participants' => 32,
                'offer' => 'piscine', 'rate' => 'Enfant (3-11 ans)', 'deposit' => ['bank_transfer', 'required'], 'arrive' => 30, 'pay' => ['cash'], 'notes' => '4 accompagnateurs, pique-nique au jardin.'],
            ['organisation' => 'Comité d\'entreprise SIR', 'contactName' => 'M. Diomandé', 'phone' => '+225 27 21 23 45 67', 'email' => 'ce@sir.demo', 'day' => 5, 'time' => '10:00', 'participants' => 45,
                'offer' => 'pass', 'rate' => 'Adulte', 'deposit' => ['mobile_money', 'required'], 'confirm' => true, 'notes' => 'Déjeuner au restaurant Le Lagon réservé à part.'],
            ['organisation' => 'Anniversaire de Léa', 'contactName' => 'Mme Bamba', 'phone' => '+225 05 44 33 22 11', 'day' => 2, 'time' => '15:00', 'participants' => 12,
                'offer' => 'jeux', 'rate' => 'Enfant', 'notes' => 'Gâteau apporté par la famille.'],
            ['organisation' => 'Centre aéré Les Dauphins', 'contactName' => 'M. Yapi', 'phone' => '+225 01 22 33 44 55', 'day' => 9, 'time' => '09:00', 'participants' => 25,
                'offer' => 'pass', 'rate' => 'Enfant (3-11 ans)', 'confirm' => true, 'deposit' => ['cash', 50000]],
        ],
    ],

    // Officine « Pharmacie de la Lagune » (modules Caisse, Stock et Pharmacie) :
    // médicaments à code-barres (EAN-13 : 12 chiffres, clé calculée au
    // chargement), lots aux péremptions variées (dont un périmé et des lots
    // proches de la péremption), tiers payants, patients, 13 jours de
    // délivrances (ordonnances, parts des assureurs, créances transmises puis
    // payées), et la journée en cours avec ses ordonnances à délivrer.
    'pharmacy' => [
        'settings' => ['pharmacyName' => 'Pharmacie de la Lagune', 'pharmacistName' => 'Dr Aya Kouamé', 'defaultTaxRate' => 0, 'nearExpiryDays' => 90,
            'receiptFooter' => "Pharmacie de la Lagune — Dr Aya Kouamé\nOuverte 7 j/7 de 8 h à 22 h. Gardez vos médicaments hors de portée des enfants."],
        'float' => 30000,
        // clé => [nom commercial, DCI, forme, dosage, conditionnement, liste, laboratoire, prix TTC, EAN (12 chiffres), remboursé, stock minimal, lots]
        // lot = [numéro, péremption (jours à partir d'aujourd'hui), quantité reçue, prix d'achat]
        'medicines' => [
            'paracetamol' => ['Paracétamol 500 mg', 'Paracétamol', 'tablet', '500 mg', 'Boîte de 16 comprimés', 'otc', 'Lagune Pharma', 800, '619100000001', true, 30,
                [['PA2410', 45, 60, 450], ['PA2502', 420, 80, 450]]],
            'ibuprofene' => ['Ibuprofène 400 mg', 'Ibuprofène', 'tablet', '400 mg', 'Boîte de 20 comprimés', 'otc', 'Lagune Pharma', 1500, '619100000002', true, 15,
                [['IB2501', 300, 40, 900]]],
            'amoxicilline' => ['Amoxicilline 1 g', 'Amoxicilline', 'tablet', '1 g', 'Boîte de 12 comprimés', 'list_i', 'Atlantique Génériques', 3200, '619100000003', true, 10,
                [['AM2409', 70, 10, 1900], ['AM2506', 540, 30, 1900]]],
            'artemether' => ['Artéméther-Luméfantrine 20/120 mg', 'Artéméther + luméfantrine', 'tablet', '20 mg/120 mg', 'Boîte de 24 comprimés', 'list_i', 'Atlantique Génériques', 2800, '619100000004', true, 15,
                [['AL2505', 400, 50, 1600]]],
            'sro' => ['Sels de réhydratation orale', 'Sels de réhydratation', 'sachet', '20,5 g', 'Sachet', 'otc', 'Lagune Pharma', 250, '619100000005', true, 40,
                [['SR2503', 600, 120, 120]]],
            'metformine' => ['Metformine 850 mg', 'Metformine', 'tablet', '850 mg', 'Boîte de 30 comprimés', 'list_ii', 'Atlantique Génériques', 2400, '619100000006', true, 10,
                [['MF2411', 25, 4, 1300], ['MF2507', 380, 40, 1300]]],
            'amlodipine' => ['Amlodipine 5 mg', 'Amlodipine', 'tablet', '5 mg', 'Boîte de 30 comprimés', 'list_i', 'Atlantique Génériques', 3500, '619100000007', true, 10,
                [['AD2504', 500, 14, 2000]]],
            'sirop' => ['Sirop antitussif enfant', 'Carbocistéine', 'syrup', '2 %', 'Flacon de 125 ml', 'otc', 'Lagune Pharma', 2200, '619100000008', false, 8,
                [['ST2406', -5, 4, 1200], ['ST2412', 200, 25, 1200]]],
            'vitamine' => ['Vitamine C 500 mg', 'Acide ascorbique', 'tablet', '500 mg', 'Tube de 20 comprimés effervescents', 'otc', 'Lagune Pharma', 1800, '619100000009', false, 10,
                [['VC2503', 360, 40, 900]]],
            'collyre' => ['Collyre antiseptique', 'Céthexonium', 'eye_drops', '0,25 mg/ml', 'Flacon de 10 ml', 'otc', 'Atlantique Génériques', 1900, '619100000010', true, 6,
                [['CO2501', 80, 12, 1000]]],
            'insuline' => ['Insuline rapide 100 UI/ml', 'Insuline humaine', 'injection', '100 UI/ml', 'Flacon de 10 ml', 'list_i', 'Atlantique Génériques', 9500, '619100000011', true, 4,
                [['IN2504', 150, 8, 6500]], 'Entre 2 et 8 °C'],
            'thermometre' => ['Thermomètre électronique', 'Thermomètre', 'device', null, 'Unité', 'otc', 'Lagune Pharma', 3000, '619100000012', false, 3,
                [['TH2601', 1500, 10, 1700]]],
        ],
        // Tiers payants : clé => [nom, code, taux, délai de paiement (jours), téléphone]
        'insurers' => [
            'map' => ['Mutuelle des Agents Publics', 'MAP', 80, 30, '+225 27 20 00 11 22'],
            'las' => ['Lagune Assurances Santé', 'LAS', 70, 45, '+225 27 22 33 44 55'],
        ],
        // Patients : clé => [nom, téléphone, tiers payant, n° d'assuré, allergies]
        'patients' => [
            'kouassi' => ['Kouassi Ange', '+225 07 08 09 10 11', 'map', 'MAP-104522', null],
            'diallo' => ['Diallo Mariam', '+225 05 44 33 22 11', 'las', 'LAS-77812', 'Aspirine'],
            'nguessan' => ['N\'Guessan Paul', '+225 01 23 45 67 89', 'map', 'MAP-208340', null],
            'toure' => ['Touré Fatou', '+225 07 55 66 77 88', null, null, null],
        ],
        // Délivrances types des jours passés : médicaments (boîtes), règlement de la part du patient, patient (avec son tiers payant), ordonnance (prescripteur).
        'baskets' => [
            [[['paracetamol', 2], ['sro', 4]], ['cash'], null, null],
            [[['amoxicilline', 1], ['paracetamol', 1]], ['cash'], 'kouassi', 'Dr Koffi'],
            [[['vitamine', 1], ['ibuprofene', 1]], ['mobile_money'], null, null],
            [[['artemether', 1], ['paracetamol', 1]], ['mobile_money'], 'diallo', 'Dr Bamba'],
            [[['sirop', 1]], ['cash'], null, null],
            [[['metformine', 1], ['amlodipine', 1]], ['card'], 'nguessan', 'Dr Koffi'],
            [[['collyre', 1], ['sro', 2]], ['cash'], null, null],
        ],
        'prescribers' => ['Dr Koffi' => 'Clinique de la Riviera', 'Dr Bamba' => 'CHU de Cocody'],
        'historyDays' => 13,
        // Créances des tiers payants : transmises au-delà de 6 jours, payées au-delà de 10.
        'claims' => ['submitAfter' => 6, 'payAfter' => 10],
        // Aujourd'hui : délivrances réglées, ordonnances à délivrer, une délivrance en cours au comptoir.
        'today' => [
            ['items' => [['paracetamol', 1], ['vitamine', 1]], 'pay' => ['cash']],
            ['items' => [['artemether', 1], ['sro', 3]], 'patient' => 'kouassi', 'prescriber' => 'Dr Bamba', 'pay' => ['mobile_money']],
            ['items' => [['ibuprofene', 1]], 'pay' => ['card']],
            ['items' => [['thermometre', 1], ['paracetamol', 2]], 'open' => true],
        ],
        // Réapprovisionnement (module Achats) : commande confirmée chez le grossiste, à réceptionner lot par lot.
        'supplier' => ['name' => 'Grossiste Lagune Distribution', 'email' => 'commandes@lagune-distribution.demo', 'phone' => '+225 27 21 55 66 77'],
        'purchaseOrder' => [['amlodipine', 20, 2000], ['metformine', 30, 1300], ['sirop', 12, 1200]],
        // Ordonnances à délivrer au comptoir (jours à partir d'aujourd'hui, médicaments, posologie).
        'prescriptions' => [
            ['patient' => 'diallo', 'prescriber' => 'Dr Koffi', 'day' => 0, 'lines' => [['amoxicilline', 1, '1 comprimé matin et soir pendant 6 jours'], ['paracetamol', 1, '1 comprimé jusqu\'à 3 fois par jour si fièvre']]],
            ['patient' => 'nguessan', 'prescriber' => 'Dr Bamba', 'day' => -1, 'lines' => [['insuline', 1, 'Selon le schéma du médecin'], ['metformine', 2, '1 comprimé matin et soir au repas']]],
        ],
    ],

    // Comptes de démonstration (option --users) : droits fins en plus du niveau.
    // Gestion locative « Lagune Immobilier » (module Immobilier) : trois
    // propriétaires, trois biens, dix lots ; des baux commencés il y a 3 à
    // 24 mois (loyers rejoués depuis l'entrée, au prorata du premier mois),
    // payés à l'heure, en retard ou en partie ; une sortie le mois dernier
    // (dépôt restitué avec retenue), un bail à échéance proche, un brouillon ;
    // des dépenses et les relevés de gérance du mois dernier.
    //   start : [mois avant le mois en cours, jour] ; endInDays : échéance
    //   relative à aujourd'hui ; pay : ontime | late (2 derniers mois échus
    //   impayés) | late1 (dernier mois échu impayé) | partial (dernier mois
    //   échu réglé à moitié) ; exit : [mois avant, jour] de la sortie.
    'estate' => [
        'settings' => ['feeRate' => 10, 'paymentDay' => 5, 'graceDays' => 5,
            'noticeFooter' => "Règlement à l'agence (espèces), par virement ou par Orange Money au 07 07 12 34 56 en rappelant le numéro de l'avis.",
            'receiptFooter' => 'Lagune Immobilier — gestion locative, Cocody Riviera 3, Abidjan.'],
        'owners' => [
            'kouame' => ['kind' => 'person', 'name' => 'Kouamé Adjoua', 'phone' => '+225 07 08 21 45 67', 'email' => 'adjoua.kouame@lagune-equipement.demo', 'city' => 'Abidjan', 'feeRate' => 8,
                'bankDetails' => "NSIA Banque — CI042 01001 012345678901 23\nTitulaire : Kouamé Adjoua"],
            'sci' => ['kind' => 'company', 'name' => 'SCI Les Cocotiers', 'phone' => '+225 27 20 31 44 00', 'email' => 'gerance@sci-cocotiers.demo', 'city' => 'Abidjan', 'feeRate' => 7,
                'bankDetails' => 'SGBCI — CI008 01111 020304050607 89'],
            'traore' => ['kind' => 'person', 'name' => 'Traoré Ibrahim', 'phone' => '+225 05 44 18 92 30', 'city' => 'Grand-Bassam', 'bankDetails' => 'Orange Money : 05 44 18 92 30'],
        ],
        'properties' => [
            'palmiers' => ['name' => 'Résidence Les Palmiers', 'code' => 'PALM', 'kind' => 'building', 'owner' => 'kouame', 'address' => 'Rue des Jardins, lot 214', 'district' => 'Cocody Riviera 3', 'city' => 'Abidjan', 'yearBuilt' => 2016,
                'description' => 'Résidence de 5 appartements sur deux niveaux, gardiennage, parking intérieur, groupe électrogène.'],
            'baobab' => ['name' => 'Immeuble Le Baobab', 'code' => 'BAOB', 'kind' => 'mixed', 'owner' => 'sci', 'address' => 'Boulevard de la République', 'district' => 'Plateau', 'city' => 'Abidjan', 'yearBuilt' => 2009,
                'description' => 'Magasins en rez-de-chaussée, bureaux à l\'étage, parkings en sous-sol.'],
            'azur' => ['name' => 'Villa Azur', 'code' => 'AZUR', 'kind' => 'villa', 'owner' => 'traore', 'address' => 'Quartier France', 'district' => 'Quartier France', 'city' => 'Grand-Bassam', 'yearBuilt' => 2020,
                'description' => 'Villa de 5 pièces avec piscine, à 200 m de la plage.'],
        ],
        //  [bien, lot, nature, étage, m², pièces, loyer, charges]
        'units' => [
            ['palmiers', 'A1', 'apartment', 'RDC', 85, 3, 250000, 15000],
            ['palmiers', 'A2', 'apartment', 'RDC', 85, 3, 250000, 15000],
            ['palmiers', 'B1', 'apartment', '1', 110, 4, 320000, 20000],
            ['palmiers', 'B2', 'apartment', '1', 110, 4, 320000, 20000],
            ['palmiers', 'S1', 'studio', '2', 35, 1, 120000, 10000],
            ['baobab', 'M1', 'shop', 'RDC', 60, 0, 400000, 25000],
            ['baobab', 'M2', 'shop', 'RDC', 45, 0, 300000, 20000],
            ['baobab', 'BUR3', 'office', '3', 90, 0, 450000, 30000],
            ['baobab', 'P1', 'parking', 'SS', 12, 0, 30000, 0],
            ['azur', 'V', 'house', '', 220, 5, 650000, 0],
        ],
        'tenants' => [
            'kone' => ['kind' => 'person', 'name' => 'Koné Awa', 'phone' => '+225 07 11 22 33 44', 'email' => 'awa.kone@lagune-equipement.demo', 'idType' => 'CNI', 'idNumber' => 'CI0012345678', 'occupation' => 'Enseignante', 'employer' => 'Lycée Sainte-Marie', 'guarantorName' => 'Koné Ibrahima', 'guarantorPhone' => '+225 07 55 66 77 88'],
            'diallo' => ['kind' => 'person', 'name' => 'Diallo Moussa', 'phone' => '+225 05 21 43 65 87', 'email' => 'moussa.diallo@lagune-equipement.demo', 'idType' => 'Passeport', 'idNumber' => 'GN4471205', 'occupation' => 'Commercial', 'employer' => 'Orange Côte d\'Ivoire'],
            'bamba' => ['kind' => 'person', 'name' => 'Bamba Mariam', 'phone' => '+225 01 02 03 04 05', 'email' => 'mariam.bamba@lagune-equipement.demo', 'idType' => 'CNI', 'idNumber' => 'CI0098765432', 'occupation' => 'Médecin', 'employer' => 'CHU de Cocody'],
            'ouattara' => ['kind' => 'person', 'name' => 'Ouattara Seydou', 'phone' => '+225 07 98 76 54 32', 'idType' => 'CNI', 'idNumber' => 'CI0055544433', 'occupation' => 'Étudiant', 'guarantorName' => 'Ouattara Lassina', 'guarantorPhone' => '+225 05 12 12 12 12'],
            'mode' => ['kind' => 'company', 'name' => 'Boutique Mode Plateau SARL', 'phone' => '+225 27 20 22 11 00', 'email' => 'contact@modeplateau.demo', 'idType' => 'RCCM', 'idNumber' => 'CI-ABJ-2019-B-12345', 'occupation' => 'Prêt-à-porter'],
            'cabinet' => ['kind' => 'company', 'name' => 'Cabinet N\'Cho & Associés', 'phone' => '+225 27 20 33 44 55', 'email' => 'secretariat@ncho-associes.demo', 'idType' => 'RCCM', 'idNumber' => 'CI-ABJ-2015-B-54321', 'occupation' => 'Expertise comptable'],
            'yeo' => ['kind' => 'person', 'name' => 'Yéo Fatou', 'phone' => '+225 07 45 45 45 45', 'email' => 'fatou.yeo@lagune-equipement.demo', 'idType' => 'CNI', 'idNumber' => 'CI0033322211', 'occupation' => 'Directrice commerciale'],
            'mensah' => ['kind' => 'person', 'name' => 'Mensah Kofi', 'phone' => '+225 05 67 67 67 67', 'idType' => 'Passeport', 'idNumber' => 'GH1188776', 'occupation' => 'Ingénieur'],
            'soro' => ['kind' => 'company', 'name' => 'Ets Soro Distribution', 'phone' => '+225 27 21 00 98 76', 'email' => 'direction@soro-distribution.demo', 'idType' => 'RCCM', 'idNumber' => 'CI-ABJ-2022-B-77881', 'occupation' => 'Distribution alimentaire'],
        ],
        'leases' => [
            ['unit' => 'palmiers/A1', 'tenant' => 'kone', 'start' => [14, 1], 'depositMonths' => 2, 'pay' => 'ontime', 'method' => 'mobile_money'],
            ['unit' => 'palmiers/A2', 'tenant' => 'diallo', 'start' => [8, 15], 'depositMonths' => 2, 'pay' => 'late', 'method' => 'cash'],
            ['unit' => 'palmiers/B1', 'tenant' => 'bamba', 'start' => [20, 1], 'endInDays' => 40, 'depositMonths' => 2, 'pay' => 'ontime', 'method' => 'bank_transfer'],
            ['unit' => 'palmiers/S1', 'tenant' => 'ouattara', 'start' => [3, 10], 'depositMonths' => 1, 'pay' => 'partial', 'method' => 'mobile_money'],
            ['unit' => 'palmiers/B2', 'tenant' => 'mensah', 'start' => [12, 1], 'exit' => [1, 20], 'exitReason' => 'Mutation professionnelle', 'depositMonths' => 2, 'retained' => 60000, 'pay' => 'ontime', 'method' => 'bank_transfer'],
            ['unit' => 'baobab/M1', 'tenant' => 'mode', 'start' => [24, 1], 'kind' => 'commercial', 'frequency' => 'quarterly', 'depositMonths' => 3, 'pay' => 'ontime', 'method' => 'cheque'],
            ['unit' => 'baobab/BUR3', 'tenant' => 'cabinet', 'start' => [10, 1], 'kind' => 'professional', 'depositMonths' => 2, 'pay' => 'ontime', 'method' => 'bank_transfer'],
            ['unit' => 'baobab/P1', 'tenant' => 'yeo', 'start' => [6, 1], 'depositMonths' => 1, 'pay' => 'ontime', 'method' => 'mobile_money'],
            ['unit' => 'azur/V', 'tenant' => 'yeo', 'start' => [5, 1], 'depositMonths' => 2, 'pay' => 'late1', 'method' => 'bank_transfer'],
            ['unit' => 'baobab/M2', 'tenant' => 'soro', 'start' => [-1, 1], 'kind' => 'commercial', 'depositMonths' => 3, 'draft' => true],
        ],
        //  [bien, lot ou null, jours avant aujourd'hui, nature, libellé, fournisseur, montant, à la charge du propriétaire]
        'expenses' => [
            ['palmiers', 'A2', 50, 'repair', 'Remplacement du chauffe-eau', 'Plomberie Ivoire Services', 85000, true],
            ['palmiers', null, 30, 'maintenance', 'Peinture de la cage d\'escalier', 'Déco Bâtiment', 240000, true],
            ['azur', 'V', 25, 'maintenance', 'Entretien de la piscine', 'Aqua Bassam', 60000, true],
            ['baobab', null, 12, 'tax', 'Impôt foncier — premier acompte', 'Direction générale des impôts', 380000, true],
            ['baobab', 'M2', 6, 'repair', 'Réfection de la vitrine du magasin', 'Alu Verre Plateau', 145000, true],
            ['palmiers', null, 3, 'fees', 'Frais de rédaction d\'acte (agence)', 'Lagune Immobilier', 25000, false],
        ],
        //  Relevés de gérance du mois dernier : paid (reversé) | validated | draft.
        'statements' => [['kouame', 'paid'], ['sci', 'validated'], ['traore', 'draft']],

        // ── Transaction : biens confiés à la vente, acquéreurs, visites, offres. ──
        'sales' => [
            'owners' => [
                'ahoua' => ['kind' => 'person', 'name' => 'Ahoua Bernadette', 'phone' => '+225 07 77 31 20 10', 'email' => 'b.ahoua@lagune-equipement.demo', 'city' => 'Abidjan'],
                'gnahore' => ['kind' => 'person', 'name' => 'Gnahoré Didier', 'phone' => '+225 05 03 60 70 80', 'city' => 'Abidjan'],
            ],
            'properties' => [
                'golf' => ['name' => 'Villa Riviera Golf', 'kind' => 'villa', 'owner' => 'ahoua', 'address' => 'Rue du Golf, lot 37', 'district' => 'Riviera Golf', 'city' => 'Abidjan', 'yearBuilt' => 2012],
                'marcory' => ['name' => 'Duplex Zone 4', 'kind' => 'house', 'owner' => 'gnahore', 'address' => 'Rue Pierre et Marie Curie', 'district' => 'Marcory Zone 4', 'city' => 'Abidjan', 'yearBuilt' => 2018],
                'terrain' => ['name' => 'Terrain Bingerville 600 m²', 'kind' => 'land', 'owner' => 'traore', 'address' => 'Lotissement Akandjé', 'district' => 'Akandjé', 'city' => 'Bingerville'],
                'angre' => ['name' => 'Appartement Angré 8e tranche', 'kind' => 'building', 'owner' => 'kouame', 'address' => 'Carrefour Djibi', 'district' => 'Cocody Angré', 'city' => 'Abidjan', 'yearBuilt' => 2019],
            ],
            'buyers' => [
                'koffi' => ['name' => 'Koffi Jean-Marc', 'phone' => '+225 07 09 88 77 66', 'email' => 'jm.koffi@lagune-equipement.demo', 'wantedKind' => 'house', 'wantedCity' => 'Riviera', 'minRooms' => 5, 'budgetMax' => 190000000, 'financing' => 'loan', 'source' => 'Site internet'],
                'sangare' => ['name' => 'Sangaré Mamadou', 'phone' => '+225 05 55 12 34 56', 'wantedKind' => 'house', 'wantedCity' => 'Marcory', 'minRooms' => 4, 'budgetMax' => 100000000, 'financing' => 'cash', 'source' => 'Panneau'],
                'diabate' => ['name' => 'Diabaté Clarisse', 'phone' => '+225 07 40 50 60 70', 'email' => 'clarisse.diabate@lagune-equipement.demo', 'wantedKind' => 'land', 'wantedCity' => 'Bingerville', 'budgetMax' => 32000000, 'financing' => 'cash', 'source' => 'Recommandation'],
                'nguessan' => ['name' => 'N\'Guessan Paul', 'phone' => '+225 01 40 41 42 43', 'wantedKind' => 'apartment', 'wantedCity' => 'Cocody', 'minRooms' => 3, 'budgetMax' => 60000000, 'financing' => 'mixed', 'source' => 'Site internet'],
                'kouadio' => ['name' => 'Kouadio Estelle', 'phone' => '+225 07 21 21 21 21', 'wantedKind' => 'house', 'wantedCity' => 'Riviera', 'minRooms' => 4, 'budgetMax' => 200000000, 'financing' => 'loan', 'source' => 'Salon de l\'immobilier'],
            ],
            //  key => [bien, titre, nature du mandat, prix demandé, honoraires %, m², pièces, début (jours avant), description, étape]
            'mandates' => [
                'golf' => ['golf', 'Villa 6 pièces avec piscine, Riviera Golf', 'exclusive', 185000000, 5, 320, 6, 45,
                    'Villa sur 800 m² de terrain : 5 chambres dont une suite parentale, salon double, cuisine équipée, piscine, dépendance pour le personnel, groupe électrogène. Titre foncier.', 'under_offer'],
                'marcory' => ['marcory', 'Duplex 4 pièces, Marcory Zone 4', 'simple', 95000000, 4, 180, 4, 20,
                    'Duplex récent dans une rue calme : 3 chambres, terrasse, deux places de parking. ACD en cours.', 'active'],
                'terrain' => ['terrain', 'Terrain de 600 m² viabilisé, Bingerville', 'simple', 30000000, 5, 600, 0, 75,
                    'Terrain plat, viabilisé (eau, électricité), lotissement approuvé, ACD disponible.', 'sold'],
                'angre' => ['angre', 'Appartement 3 pièces, Angré 8e tranche', 'simple', 55000000, 5, 95, 3, 2,
                    'Appartement au 2e étage, deux chambres, balcon, résidence gardiennée.', 'draft'],
            ],
            //  [mandat, acquéreur, jours (négatif = passé), heure, état, intérêt, compte rendu]
            'visits' => [
                ['golf', 'koffi', -38, '10:00', 'done', 4, 'Très intéressé par la piscine ; demande les plans et le titre foncier.'],
                ['golf', 'kouadio', -30, '16:00', 'done', 3, 'Trouve le prix élevé, attend l\'accord de sa banque.'],
                ['golf', 'koffi', -21, '11:00', 'done', 5, 'Seconde visite avec son épouse ; offre à venir.'],
                ['golf', 'kouadio', 1, '09:30', 'planned', null, null],
                ['marcory', 'sangare', -12, '15:00', 'done', 4, 'Aime le quartier ; voudrait un rabais pour refaire la cuisine.'],
                ['marcory', 'sangare', 0, '17:00', 'planned', null, null],
                ['marcory', 'nguessan', 3, '10:00', 'planned', null, null],
                ['terrain', 'diabate', -60, '09:00', 'done', 5, 'Terrain conforme à sa recherche.'],
            ],
            //  [mandat, acquéreur, montant, jours avant, issue]
            'offers' => [
                ['golf', 'kouadio', 170000000, 18, 'rejected'],
                ['golf', 'koffi', 178000000, 15, 'accepted'],
                ['marcory', 'sangare', 88000000, 4, 'pending'],
                ['terrain', 'diabate', 28500000, 14, 'accepted'],
            ],
            //  Vente du terrain : [mandat, jours avant, notaire]
            'sold' => [['terrain', 10, 'Me Kacou Rosine, notaire à Cocody']],
        ],

        // ── Syndic : une copropriété, ses lots et tantièmes, appels de fonds, assemblées. ──
        'syndic' => [
            'condominium' => ['name' => 'Résidence Les Flamboyants', 'code' => 'FLAM', 'address' => 'Boulevard Latrille, lot 112', 'district' => 'Cocody Angré', 'city' => 'Abidjan',
                'registration' => 'Règlement de copropriété du 12/03/2015', 'annualBudget' => 12000000, 'callsPerYear' => 4, 'worksFundRate' => 5, 'managementFee' => 1800000,
                'bankDetails' => "Syndicat des copropriétaires Les Flamboyants\nEcobank — CI059 01045 121212121212 34"],
            'coOwners' => [
                'assi' => ['kind' => 'person', 'name' => 'Assi Marcel', 'phone' => '+225 07 13 13 13 13'],
                'konan' => ['kind' => 'person', 'name' => 'Konan Brigitte', 'phone' => '+225 05 14 14 14 14', 'email' => 'b.konan@lagune-equipement.demo'],
                'fofana' => ['kind' => 'person', 'name' => 'Fofana Lacina', 'phone' => '+225 07 15 15 15 15'],
                'gnagne' => ['kind' => 'person', 'name' => 'Gnagne Éric', 'phone' => '+225 01 16 16 16 16'],
                'doumbia' => ['kind' => 'person', 'name' => 'Doumbia Salif', 'phone' => '+225 05 17 17 17 17'],
                'aka' => ['kind' => 'person', 'name' => 'Aka Rose', 'phone' => '+225 07 18 18 18 18'],
            ],
            //  [lot, nature, étage, m², tantièmes, copropriétaire (clé de coOwners ou de owners)]
            'lots' => [
                ['A01', 'apartment', 'RDC', 95, 120, 'assi'],
                ['A02', 'apartment', 'RDC', 95, 120, 'konan'],
                ['A11', 'apartment', '1', 110, 140, 'fofana'],
                ['A12', 'apartment', '1', 110, 140, 'kouame'],
                ['A21', 'apartment', '2', 110, 140, 'gnagne'],
                ['A22', 'apartment', '2', 110, 140, 'doumbia'],
                ['A31', 'apartment', '3', 150, 170, 'aka'],
                ['M01', 'shop', 'RDC', 40, 30, 'sci'],
            ],
            //  Copropriétaires qui ont réglé la provision du trimestre.
            'provisionPaid' => ['assi', 'konan', 'fofana', 'kouame', 'aka'],
            //  Travaux votés à la dernière assemblée : [libellé, montant, échéance (jours, négatif = passée), copropriétaires qui ont payé]
            'works' => ['Remplacement de la pompe de surpression (AG du {agDate})', 1600000, -20, ['assi', 'konan', 'fofana', 'aka', 'sci']],
            'meetings' => [
                ['kind' => 'ordinary', 'days' => -75, 'time' => '18:00', 'location' => 'Salle commune, rez-de-chaussée', 'state' => 'held', 'attendance' => 790,
                    'agenda' => "1. Approbation des comptes de l'exercice écoulé\n2. Quitus au syndic\n3. Budget prévisionnel de l'exercice\n4. Remplacement de la pompe de surpression",
                    'minutes' => "Résolution 1 : comptes approuvés à l'unanimité des présents.\nRésolution 2 : quitus donné au syndic (680 voix pour, 110 abstentions).\nRésolution 3 : budget prévisionnel de 12 000 000 FCFA adopté.\nRésolution 4 : remplacement de la pompe de surpression voté pour 1 600 000 FCFA, appelé en une fois."],
                ['kind' => 'extraordinary', 'days' => 25, 'time' => '18:30', 'location' => 'Salle commune, rez-de-chaussée', 'state' => 'convened',
                    'agenda' => "1. Réfection de l'étanchéité de la toiture : devis et vote\n2. Installation de caméras de surveillance\n3. Questions diverses"],
            ],
        ],

        // ── Promotion : programmes neufs, lots, réservations. ──
        'promotion' => [
            'programs' => [
                'ebene' => ['name' => 'Résidence Les Jardins d\'Ébène', 'code' => 'EBENE', 'address' => 'Route de Bingerville, PK 12', 'district' => 'Feh Kessé', 'city' => 'Bingerville',
                    'permitNumber' => 'PC 2025-0417/MCLU', 'status' => 'construction', 'launch' => -240, 'delivery' => 420,
                    'description' => 'Deux bâtiments R+3 de 12 appartements du 2 au 4 pièces, piscine commune, aire de jeux, parking sécurisé. Livraison prévue au 1er trimestre 2028.'],
                'akwaba' => ['name' => 'Villas Akwaba', 'code' => 'AKWA', 'address' => 'Mondoukou', 'district' => 'Mondoukou', 'city' => 'Grand-Bassam',
                    'permitNumber' => 'PC 2026-0102/MCLU', 'status' => 'planning', 'launch' => 30, 'delivery' => 700,
                    'description' => 'Six villas de 4 pièces avec jardin, à 300 m de la plage.'],
            ],
            //  [programme, lot, nature, bâtiment, étage, m², pièces, prix]
            'lots' => [
                ['ebene', 'A-001', 'apartment', 'A', 'RDC', 62, 2, 32000000],
                ['ebene', 'A-002', 'apartment', 'A', 'RDC', 85, 3, 42000000],
                ['ebene', 'A-101', 'apartment', 'A', '1', 62, 2, 33500000],
                ['ebene', 'A-102', 'apartment', 'A', '1', 85, 3, 44000000],
                ['ebene', 'A-201', 'apartment', 'A', '2', 85, 3, 45500000],
                ['ebene', 'A-301', 'apartment', 'A', '3', 120, 4, 65000000],
                ['ebene', 'B-001', 'apartment', 'B', 'RDC', 62, 2, 32000000],
                ['ebene', 'B-101', 'apartment', 'B', '1', 85, 3, 44000000],
                ['ebene', 'B-102', 'apartment', 'B', '1', 62, 2, 33500000],
                ['ebene', 'B-201', 'apartment', 'B', '2', 85, 3, 45500000],
                ['ebene', 'B-301', 'apartment', 'B', '3', 120, 4, 65000000],
                ['ebene', 'B-302', 'apartment', 'B', '3', 120, 4, 65000000],
                ['akwaba', 'V1', 'house', '', '', 160, 4, 85000000],
                ['akwaba', 'V2', 'house', '', '', 160, 4, 85000000],
                ['akwaba', 'V3', 'house', '', '', 160, 4, 85000000],
                ['akwaba', 'V4', 'house', '', '', 180, 4, 92000000],
                ['akwaba', 'V5', 'house', '', '', 180, 4, 92000000],
                ['akwaba', 'V6', 'house', '', '', 200, 5, 105000000],
            ],
            //  Appartement témoin : retiré de la vente.
            'blocked' => ['ebene/A-002'],
            'buyers' => [
                'yao' => ['name' => 'Yao Serge', 'phone' => '+225 07 61 62 63 64', 'email' => 'serge.yao@lagune-equipement.demo', 'financing' => 'loan', 'source' => 'Bureau de vente'],
                'cisse' => ['name' => 'Cissé Aminata', 'phone' => '+225 05 71 72 73 74', 'financing' => 'cash', 'source' => 'Bureau de vente'],
                'tanoh' => ['name' => 'Tanoh Guy-Roland', 'phone' => '+225 01 81 82 83 84', 'financing' => 'mixed', 'source' => 'Salon de l\'immobilier'],
                'ehui' => ['name' => 'Éhui Laure', 'phone' => '+225 07 91 92 93 94', 'financing' => 'loan', 'source' => 'Site internet'],
                'meite' => ['name' => 'Méité Abou', 'phone' => '+225 05 31 32 33 34', 'financing' => 'cash', 'source' => 'Bureau de vente'],
            ],
            //  [lot, acquéreur, remise, réservé (jours avant), échéances appelées [jours avant], réglées (nombre), acte (jours avant) ou null, état final]
            'reservations' => [
                ['ebene/A-301', 'yao', 2000000, 220, [220, 150, 60], 3, 200, 'deed_signed'],
                ['ebene/B-101', 'cisse', 0, 120, [120, 40], 1, null, 'reserved'],
                ['ebene/A-101', 'tanoh', 500000, 45, [45], 1, null, 'reserved'],
                ['ebene/B-201', 'ehui', 0, 0, [], 0, null, 'draft'],
                ['ebene/B-102', 'meite', 0, 90, [90], 0, null, 'cancelled'],
            ],
        ],
    ],

    // ── Discussion (comptes de démonstration créés avec --users) : canaux et
    //    messages des dernières heures ; « admin » = l'administrateur qui charge. ──
    // Fabrication : l'atelier monte lui-même ses bureaux 160 × 80. Composants
    // reçus en stock, deux postes de charge, une nomenclature et des ordres à
    // tous les stades. [quantité, étape, échéance en jours, quantité bonne, rebut]
    'manufacturing' => [
        'components' => [
            'plateau' => ['name' => 'Plateau mélaminé 160 × 80', 'sku' => 'DEMO-PLT16', 'price' => 52000, 'cost' => 38000, 'stock' => 12],
            'pietement' => ['name' => 'Piètement métal bureau', 'sku' => 'DEMO-PIE01', 'price' => 30000, 'cost' => 22000, 'stock' => 8],
            'visserie' => ['name' => 'Kit de visserie bureau', 'sku' => 'DEMO-VIS01', 'price' => 2500, 'cost' => 1500, 'stock' => 40],
            'chant' => ['name' => 'Bande de chant 5 m', 'sku' => 'DEMO-CHA05', 'price' => 4000, 'cost' => 2500, 'stock' => 20],
        ],
        'workcenters' => [
            'decoupe' => ['code' => 'DECOUPE', 'name' => 'Découpe et chants', 'costPerHour' => 7500],
            'assemblage' => ['code' => 'ASSEMB', 'name' => 'Assemblage', 'costPerHour' => 6000],
        ],
        'bom' => [
            'product' => 'desk',
            'variant' => 'Standard',
            'lines' => [['plateau', 1, 0], ['pietement', 1, 0], ['visserie', 1, 0], ['chant', 1, 10]],
            'operations' => [['Découpe et pose des chants', 'decoupe', 20], ['Assemblage et contrôle', 'assemblage', 25]],
        ],
        'orders' => [
            [4, 'done', -3, 4, 0],
            [3, 'in_progress', 2, null, null],
            [6, 'confirmed', 6, null, null],
            [2, 'draft', -2, null, null],
        ],
    ],

    // Maintenance et parc : véhicules, groupe électrogène, chariot, climatiseurs, serveur.
    // Relevés : [jours avant aujourd'hui, compteur]. Achat : [jours avant, valeur] ; garantie : jours à partir d'aujourd'hui.
    'maintenance' => [
        'parts' => [
            'huile' => ['name' => 'Huile moteur 15W40 (bidon 5 L)', 'sku' => 'DEMO-HUI5L', 'price' => 24000, 'cost' => 18000, 'stock' => 10],
            'filtre_huile' => ['name' => 'Filtre à huile Hilux', 'sku' => 'DEMO-FHUIL', 'price' => 6500, 'cost' => 4500, 'stock' => 4],
            'filtre_air' => ['name' => 'Filtre à air groupe 60 kVA', 'sku' => 'DEMO-FAIR60', 'price' => 16000, 'cost' => 12000, 'stock' => 2],
            'courroie' => ['name' => 'Courroie d\'alternateur Kangoo', 'sku' => 'DEMO-COUR1', 'price' => 11000, 'cost' => 8000, 'stock' => 2],
        ],
        'equipment' => [
            'hilux' => ['code' => 'VEH-01', 'name' => 'Pick-up de livraison', 'category' => 'Véhicules', 'manufacturer' => 'Toyota', 'model' => 'Hilux 2.4 D', 'serial' => '4521 HJ 01', 'location' => 'Dépôt de Yopougon',
                'meterUnit' => 'km', 'readings' => [[60, 43900], [30, 46100], [7, 48100], [0, 48600]], 'purchase' => [700, 21500000], 'warranty' => 395, 'technician' => true],
            'kangoo' => ['code' => 'VEH-02', 'name' => 'Utilitaire du service technique', 'category' => 'Véhicules', 'manufacturer' => 'Renault', 'model' => 'Kangoo', 'serial' => '8830 GF 01', 'location' => 'Siège, Plateau',
                'meterUnit' => 'km', 'readings' => [[45, 109800], [15, 111400], [0, 112300]], 'purchase' => [1600, 12800000], 'warranty' => null, 'technician' => true],
            'groupe' => ['code' => 'GE-01', 'name' => 'Groupe électrogène 60 kVA', 'category' => 'Énergie', 'manufacturer' => 'SDMO', 'model' => 'J60K', 'serial' => 'SD-60-77812', 'location' => 'Local technique du siège',
                'meterUnit' => 'hours', 'readings' => [[90, 1810], [30, 1890], [0, 1940]], 'purchase' => [1100, 14500000], 'warranty' => null, 'technician' => true],
            'chariot' => ['code' => 'CHA-01', 'name' => 'Chariot élévateur de l\'entrepôt', 'category' => 'Machines et outillage', 'manufacturer' => 'Toyota', 'model' => '8FD25', 'serial' => 'TF-25-0193', 'location' => 'Dépôt de Yopougon',
                'meterUnit' => 'hours', 'readings' => [[30, 3080], [0, 3120]], 'purchase' => [1300, 18000000], 'warranty' => null, 'technician' => true],
            'clim_serveurs' => ['code' => 'CLIM-01', 'name' => 'Climatiseur de la salle des serveurs', 'category' => 'Climatisation et froid', 'manufacturer' => 'Daikin', 'model' => 'FTXM50', 'serial' => 'DK-50-44102', 'location' => 'Siège, 1er étage',
                'meterUnit' => null, 'readings' => [], 'purchase' => [500, 950000], 'warranty' => 230, 'technician' => true],
            'clim_showroom' => ['code' => 'CLIM-02', 'name' => 'Climatiseur cassette du showroom', 'category' => 'Climatisation et froid', 'manufacturer' => 'LG', 'model' => 'UT36', 'serial' => 'LG-36-11873', 'location' => 'Showroom de Marcory',
                'meterUnit' => null, 'readings' => [], 'purchase' => [900, 2400000], 'warranty' => null, 'technician' => true],
            'serveur' => ['code' => 'IT-01', 'name' => 'Serveur de fichiers', 'category' => 'Informatique et bureautique', 'manufacturer' => 'Dell', 'model' => 'PowerEdge T150', 'serial' => 'DL-T150-5XK2', 'location' => 'Siège, salle des serveurs',
                'meterUnit' => null, 'readings' => [], 'purchase' => [300, 3200000], 'warranty' => 800, 'technician' => false],
        ],
        //  [équipement, objet, nature, priorité, étape, arrête l'équipement, jours avant aujourd'hui (déclaration), pièces [[pièce, qté]], main-d'œuvre, prestataire, heures passées, compte rendu, arrêt (h)]
        //  Étapes : new, in_progress, waiting, done. Une intervention nouvelle déclarée avant aujourd'hui et prévue ce jour-là est en retard.
        'requests' => [
            ['clim_showroom', 'Le climatiseur du showroom ne refroidit plus', 'corrective', 'high', 'done', true, 6, [], 0, 45000, 2, 'Fuite sur le raccord du groupe extérieur reprise, recharge en gaz R410A par Froid Service CI.', 26],
            ['kangoo', 'Courroie d\'alternateur qui siffle au démarrage', 'corrective', 'normal', 'done', false, 12, [['courroie', 1]], 10000, 0, 1.5, 'Courroie d\'alternateur remplacée, tension réglée.', 0],
            ['groupe', 'Remplacement du filtre à air', 'preventive', 'normal', 'done', true, 25, [['filtre_air', 1]], 5000, 0, 1, 'Filtre à air remplacé, essai en charge de 15 minutes concluant.', 2],
            ['chariot', 'Fuite hydraulique sur le vérin de levage', 'corrective', 'urgent', 'in_progress', true, 1, [], 0, 0, null, null, 0],
            ['kangoo', 'Plaquettes de frein avant à changer', 'corrective', 'high', 'waiting', false, 3, [], 0, 0, null, null, 0],
            ['serveur', 'Ventilateur bruyant sur le serveur de fichiers', 'corrective', 'normal', 'new', false, 0, [], 0, 0, null, null, 0],
            ['groupe', 'Démarrage automatique à vérifier après la coupure', 'corrective', 'high', 'new', false, 3, [], 0, 0, null, null, 0],
        ],
        //  [équipement, entretien, tous les N jours, tous les N au compteur, dernier entretien (jours avant), au compteur, arrête l'équipement, durée prévue (h)]
        'plans' => [
            ['hilux', 'Vidange et filtre à huile', null, 5000, 40, 45000, true, 2],
            ['kangoo', 'Vidange et filtre à huile', null, 7500, 120, 105000, true, 2],
            ['groupe', 'Entretien des 250 heures', 180, 250, 25, 1700, true, 3],
            ['clim_serveurs', 'Nettoyage des filtres et contrôle du gaz', 90, null, 95, null, false, 1],
            ['chariot', 'Révision annuelle', 365, null, 200, null, true, 6],
        ],
    ],

    // Service client : tickets à tous les stades. [objet, client, article, nature, priorité, canal, étape, heures écoulées, solution, note]
    // Étapes : new, open, waiting, resolved, closed. Un ticket ancien encore ouvert passe en retard.
    'helpdesk' => [
        'tickets' => [
            ['L\'imprimante réseau n\'imprime plus en recto verso', 'banque', 'printer', 'incident', 'high', 'phone', 'open', 30, null, null],
            ['Demande de devis pour 5 onduleurs supplémentaires', 'clinique', 'ups', 'request', 'normal', 'email', 'new', 2, null, null],
            ['Écran qui scintille après la mise à jour', 'ecole', 'screen', 'incident', 'normal', 'walk_in', 'waiting', 20, null, null],
            ['Facture de mars : montant de TVA contesté', 'cabinet', null, 'complaint', 'high', 'email', 'new', 7, null, null],
            ['Ordinateur portable qui ne démarre plus', 'mairie', 'laptop', 'incident', 'urgent', 'phone', 'open', 3, null, null],
            ['Comment activer la garantie étendue ?', 'banque', 'laptop', 'question', 'low', 'whatsapp', 'resolved', 50, 'Garantie activée depuis le portail du fabricant avec le numéro de série ; certificat envoyé par email.', 5],
            ['Fauteuil livré avec un accoudoir cassé', 'clinique', 'chair', 'complaint', 'normal', 'phone', 'closed', 120, 'Accoudoir de remplacement livré et posé sur place.', 4],
            ['Réglage du partage d\'imprimante sur le réseau', 'ecole', 'printer', 'question', 'normal', 'phone', 'closed', 200, 'Imprimante ajoutée par son adresse IP sur les 6 postes de l\'économat.', 5],
            ['Onduleur qui bipe en continu', 'cabinet', 'ups', 'incident', 'high', 'walk_in', 'resolved', 70, 'Batterie en fin de vie remplacée sous garantie.', 3],
        ],
    ],

    'discuss' => [
        'channels' => [
            'ventes' => ['name' => 'ventes', 'description' => 'Commandes, relances et objectifs du mois', 'kind' => 'public', 'owner' => 'commercial', 'members' => ['admin', 'rh']],
            'direction' => ['name' => 'direction', 'description' => 'Décisions et points hebdomadaires', 'kind' => 'private', 'owner' => 'admin', 'members' => ['rh']],
        ],
        //  [conversation (canal ou dm:compte), auteur, minutes avant maintenant, texte (@{compte} = nom de la personne), mentions, réaction (émoji, par)]
        'messages' => [
            ['ventes', 'commercial', 190, 'Bonjour à tous ! La SIB confirme la commande de 40 climatiseurs, livraison souhaitée avant la fin du mois.', [], ['🎉', 'admin']],
            ['ventes', 'admin', 182, 'Excellent travail ! @{commercial} pense à vérifier le stock du dépôt de Yopougon avant de confirmer la date.', ['commercial'], null],
            ['ventes', 'commercial', 175, 'C\'est vérifié : 28 en stock, le reste arrive par le conteneur de jeudi.', [], ['👍', 'admin']],
            ['ventes', 'rh', 95, 'Petit rappel : les notes de frais d\'octobre sont à déposer avant vendredi.', [], null],
            ['direction', 'admin', 140, 'Point de la semaine : chiffre d\'affaires en hausse de 12 %, deux recrutements à lancer au service technique.', [], null],
            ['direction', 'rh', 128, '@{admin} j\'ai préparé les fiches de poste, je te les envoie ce soir.', ['admin'], ['🙏', 'admin']],
            ['dm:commercial', 'commercial', 45, 'Tu as un moment pour valider la remise de 5 % demandée par Orange CI ?', [], null],
            ['dm:commercial', 'admin', 38, 'Oui, valide-la si la commande dépasse 10 millions.', [], null],
            ['dm:commercial', 'commercial', 12, 'Parfait, je leur envoie le devis révisé.', [], null],
        ],
    ],

    // Agenda : chargé avec les comptes de démonstration (--users). Jour 0 = lundi de la semaine en cours.
    'agenda' => [
        'timezone' => 'Africa/Abidjan',
        //  clé => [titre, organisateur, jour, début, fin (journée entière : nombre de jours), participants, options]
        'events' => [
            'point' => ['Point commercial de la semaine', 'admin', 0, '09:00', '09:45', ['commercial', 'rh'], ['recurrence' => 'weekly', 'location' => 'Salle de réunion']],
            'matin' => ['Point du matin, service technique', 'admin', 0, '08:00', '08:15', [], ['recurrence' => 'daily', 'until' => 4]],
            'banque' => ['Visite de la Banque Atlantique', 'commercial', 1, '10:00', '11:30', ['admin'], ['customer' => 'banque', 'location' => 'Plateau, tour Atlantique', 'description' => 'Présenter l\'offre de maintenance des climatiseurs des agences.']],
            'salon' => ['Salon Batimat Abidjan', 'commercial', 2, null, 2, [], ['location' => 'Parc des expositions']],
            'entretiens' => ['Entretiens : techniciens frigoristes', 'rh', 2, '14:00', '17:00', ['admin'], ['location' => 'Bureau RH']],
            'perso' => ['Rendez-vous personnel', 'admin', 3, '12:00', '13:00', [], ['privacy' => 'private']],
            'formation' => ['Formation sécurité incendie', 'rh', 4, '09:00', '11:00', ['admin', 'commercial'], ['videoUrl' => 'https://meet.jit.si/lagune-formation-securite']],
            'clinique' => ['Réunion de chantier, Clinique des Deux Plateaux', 'admin', 8, '15:00', '16:30', ['commercial'], ['customer' => 'clinique', 'location' => 'Deux Plateaux']],
        ],
        //  [événement, personne, réponse]
        'responses' => [
            ['point', 'commercial', 'accepted'],
            ['point', 'rh', 'accepted'],
            ['banque', 'admin', 'accepted'],
            ['entretiens', 'admin', 'tentative'],
            ['formation', 'commercial', 'accepted'],
        ],
    ],

    'users' => [
        ['key' => 'rh', 'firstName' => 'Aïcha', 'lastName' => 'Koné', 'email' => 'rh@lagune-equipement.demo', 'jobTitle' => 'Responsable RH',
            'modules' => ['hr' => 'READ', 'payroll' => 'READ'], 'permissions' => ['hr' => ['approve_leaves', 'approve_expenses']]],
        ['key' => 'commercial', 'firstName' => 'Ibrahim', 'lastName' => 'Traoré', 'email' => 'commercial@lagune-equipement.demo', 'jobTitle' => 'Commercial',
            'modules' => ['crm' => 'WRITE', 'inventory' => 'READ']],
        // Profils de l'instance de démonstration publique (écran de connexion).
        ['key' => 'direction', 'firstName' => 'Koffi', 'lastName' => 'N\'Dri', 'email' => 'direction@lagune-equipement.demo', 'jobTitle' => 'Direction',
            'modules' => ['crm' => 'ADMIN', 'sales' => 'ADMIN', 'inventory' => 'ADMIN', 'purchase' => 'ADMIN', 'accounting' => 'ADMIN', 'hr' => 'ADMIN', 'payroll' => 'ADMIN', 'project' => 'ADMIN',
                'pos' => 'ADMIN', 'retail' => 'ADMIN', 'restaurant' => 'ADMIN', 'hotel' => 'ADMIN', 'ticketing' => 'ADMIN', 'pharmacy' => 'ADMIN', 'estate' => 'ADMIN',
                'helpdesk' => 'ADMIN', 'manufacturing' => 'ADMIN', 'maintenance' => 'ADMIN', 'documents' => 'ADMIN']],
        ['key' => 'comptable', 'firstName' => 'Adjoua', 'lastName' => 'Brou', 'email' => 'comptable@lagune-equipement.demo', 'jobTitle' => 'Comptable',
            'modules' => ['accounting' => 'ADMIN', 'crm' => 'READ', 'purchase' => 'READ', 'payroll' => 'READ']],
        ['key' => 'caisse', 'firstName' => 'Yves', 'lastName' => 'Gnagne', 'email' => 'caisse@lagune-equipement.demo', 'jobTitle' => 'Caisse',
            'modules' => ['pos' => 'WRITE', 'retail' => 'WRITE', 'restaurant' => 'WRITE', 'ticketing' => 'WRITE', 'pharmacy' => 'WRITE', 'crm' => 'READ', 'inventory' => 'READ']],
    ],
];
