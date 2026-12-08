<?php

/*
 * Plan comptable général français (règlement ANC n° 2014-03 modifié).
 *
 * Même format que syscohada.php : comptes par rôle, plan de départ, journaux.
 * Les numéros diffèrent du SYSCOHADA (banque 512, caisse 530, TVA collectée
 * 44571, salaires 641…) : le logiciel ne les cite jamais, il demande un rôle.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */

return [
    'code' => 'pcg',
    'name' => ['fr' => 'Plan comptable général (PCG)', 'en' => 'French chart of accounts (PCG)'],

    'roles' => [
        'receivable' => '411',
        'payable' => '401',
        'vat_collected' => '44571',
        'vat_deductible' => '44566',
        'vat_due' => '44551',
        'income' => '707',
        'service_income' => '706',
        'expense' => '607',
        'bank' => '512',
        'cash' => '530',
        'suspense' => '471',
        'salaries' => '641',
        'leave_pay' => '6412',
        'leave_liability' => '4282',
        'severance_pay' => '6414',
        'social_charges' => '645',
        'payroll_taxes' => '631',
        'employee_advances' => '425',
        'payroll_payable' => '421',
        'social_security' => '431',
        'withholding_tax' => '4421',
        'retained_earnings' => '110',
        'retained_losses' => '119',
        'result_profit' => '120',
        'result_loss' => '129',
        'fx_gain' => '766',
        'fx_loss' => '666',
        'cash_shortage' => '658',
        'cash_overage' => '758',
        'cash_transfer' => '580',
        'insurer_receivable' => '4118',
        'bad_debt' => '654',
        'other_taxes' => '447',
    ],

    'chart' => [
        // Classe 1 — Capitaux
        '101' => [['fr' => 'Capital', 'en' => 'Share capital'], 'equity', false],
        '1061' => [['fr' => 'Réserve légale', 'en' => 'Legal reserve'], 'equity', false],
        '1068' => [['fr' => 'Autres réserves', 'en' => 'Other reserves'], 'equity', false],
        '110' => [['fr' => 'Report à nouveau (solde créditeur)', 'en' => 'Retained earnings'], 'equity', false],
        '119' => [['fr' => 'Report à nouveau (solde débiteur)', 'en' => 'Accumulated losses'], 'equity', false],
        '120' => [['fr' => 'Résultat de l\'exercice (bénéfice)', 'en' => 'Profit for the year'], 'equity', false],
        '129' => [['fr' => 'Résultat de l\'exercice (perte)', 'en' => 'Loss for the year'], 'equity', false],
        '164' => [['fr' => 'Emprunts auprès des établissements de crédit', 'en' => 'Bank loans'], 'liability', false],

        // Classe 2 — Immobilisations
        '205' => [['fr' => 'Concessions, brevets, licences, logiciels', 'en' => 'Licences and software'], 'asset', false],
        '2154' => [['fr' => 'Matériel industriel', 'en' => 'Industrial equipment'], 'asset', false],
        '2182' => [['fr' => 'Matériel de transport', 'en' => 'Vehicles'], 'asset', false],
        '2183' => [['fr' => 'Matériel de bureau et matériel informatique', 'en' => 'Office and IT equipment'], 'asset', false],
        '2184' => [['fr' => 'Mobilier', 'en' => 'Furniture'], 'asset', false],
        '275' => [['fr' => 'Dépôts et cautionnements versés', 'en' => 'Deposits and guarantees paid'], 'asset', false],
        '2805' => [['fr' => 'Amortissements des logiciels', 'en' => 'Amortisation of software'], 'asset', false],
        '28154' => [['fr' => 'Amortissements du matériel industriel', 'en' => 'Depreciation of industrial equipment'], 'asset', false],
        '28182' => [['fr' => 'Amortissements du matériel de transport', 'en' => 'Depreciation of vehicles'], 'asset', false],
        '28183' => [['fr' => 'Amortissements du matériel de bureau et informatique', 'en' => 'Depreciation of office and IT equipment'], 'asset', false],
        '28184' => [['fr' => 'Amortissements du mobilier', 'en' => 'Depreciation of furniture'], 'asset', false],

        // Classe 3 — Stocks
        '31' => [['fr' => 'Matières premières', 'en' => 'Raw materials'], 'asset', false],
        '37' => [['fr' => 'Stocks de marchandises', 'en' => 'Goods for resale'], 'asset', false],

        // Classe 4 — Tiers
        '401' => [['fr' => 'Fournisseurs', 'en' => 'Suppliers'], 'liability', true],
        '4091' => [['fr' => 'Fournisseurs, avances et acomptes versés', 'en' => 'Advances to suppliers'], 'asset', true],
        '411' => [['fr' => 'Clients', 'en' => 'Customers'], 'asset', true],
        '4118' => [['fr' => 'Clients, organismes de tiers payant', 'en' => 'Customers, third-party payers'], 'asset', true],
        '4191' => [['fr' => 'Clients, avances et acomptes reçus', 'en' => 'Customer advances'], 'liability', true],
        '421' => [['fr' => 'Personnel, rémunérations dues', 'en' => 'Salaries payable'], 'liability', true],
        '425' => [['fr' => 'Personnel, avances et acomptes', 'en' => 'Staff advances'], 'asset', true],
        '4282' => [['fr' => 'Dettes provisionnées pour congés à payer', 'en' => 'Accrued paid leave'], 'liability', false],
        '431' => [['fr' => 'Sécurité sociale', 'en' => 'Social security'], 'liability', false],
        '437' => [['fr' => 'Autres organismes sociaux', 'en' => 'Other social bodies'], 'liability', false],
        '4421' => [['fr' => 'Prélèvements à la source (impôt sur le revenu)', 'en' => 'Income tax withheld at source'], 'liability', false],
        '444' => [['fr' => 'État, impôt sur les bénéfices', 'en' => 'Corporate income tax payable'], 'liability', false],
        '44551' => [['fr' => 'TVA à décaisser', 'en' => 'VAT payable'], 'liability', false],
        '44562' => [['fr' => 'TVA déductible sur immobilisations', 'en' => 'Input VAT on fixed assets'], 'asset', false],
        '44566' => [['fr' => 'TVA déductible sur autres biens et services', 'en' => 'Input VAT on goods and services'], 'asset', false],
        '44567' => [['fr' => 'Crédit de TVA à reporter', 'en' => 'VAT credit carried forward'], 'asset', false],
        '44571' => [['fr' => 'TVA collectée', 'en' => 'Output VAT'], 'liability', false],
        '447' => [['fr' => 'Autres impôts, taxes et versements assimilés', 'en' => 'Other taxes payable'], 'liability', false],
        '471' => [['fr' => 'Compte d\'attente', 'en' => 'Suspense account'], 'asset', false],
        '486' => [['fr' => 'Charges constatées d\'avance', 'en' => 'Prepaid expenses'], 'asset', false],
        '487' => [['fr' => 'Produits constatés d\'avance', 'en' => 'Deferred income'], 'liability', false],

        // Classe 5 — Trésorerie
        '512' => [['fr' => 'Banques', 'en' => 'Bank'], 'asset', false],
        '530' => [['fr' => 'Caisse', 'en' => 'Cash'], 'asset', false],
        '580' => [['fr' => 'Virements internes', 'en' => 'Internal transfers'], 'asset', false],

        // Classe 6 — Charges
        '601' => [['fr' => 'Achats stockés, matières premières', 'en' => 'Purchases of raw materials'], 'expense', false],
        '6037' => [['fr' => 'Variation des stocks de marchandises', 'en' => 'Change in inventories of goods'], 'expense', false],
        '606' => [['fr' => 'Achats non stockés de matières et fournitures', 'en' => 'Non-stocked supplies'], 'expense', false],
        '607' => [['fr' => 'Achats de marchandises', 'en' => 'Purchases of goods'], 'expense', false],
        '611' => [['fr' => 'Sous-traitance générale', 'en' => 'Subcontracting'], 'expense', false],
        '613' => [['fr' => 'Locations', 'en' => 'Rentals'], 'expense', false],
        '615' => [['fr' => 'Entretien et réparations', 'en' => 'Maintenance and repairs'], 'expense', false],
        '616' => [['fr' => 'Primes d\'assurances', 'en' => 'Insurance premiums'], 'expense', false],
        '622' => [['fr' => 'Rémunérations d\'intermédiaires et honoraires', 'en' => 'Fees'], 'expense', false],
        '623' => [['fr' => 'Publicité, publications, relations publiques', 'en' => 'Advertising'], 'expense', false],
        '624' => [['fr' => 'Transports de biens et transports collectifs du personnel', 'en' => 'Transport'], 'expense', false],
        '625' => [['fr' => 'Déplacements, missions et réceptions', 'en' => 'Travel and entertainment'], 'expense', false],
        '626' => [['fr' => 'Frais postaux et de télécommunications', 'en' => 'Postage and telecommunications'], 'expense', false],
        '627' => [['fr' => 'Services bancaires et assimilés', 'en' => 'Bank charges'], 'expense', false],
        '631' => [['fr' => 'Impôts, taxes et versements assimilés sur rémunérations', 'en' => 'Payroll taxes'], 'expense', false],
        '635' => [['fr' => 'Autres impôts, taxes et versements assimilés', 'en' => 'Other taxes'], 'expense', false],
        '641' => [['fr' => 'Rémunérations du personnel', 'en' => 'Salaries and wages'], 'expense', false],
        '6412' => [['fr' => 'Congés payés', 'en' => 'Paid leave'], 'expense', false],
        '6414' => [['fr' => 'Indemnités et avantages divers', 'en' => 'Severance and other benefits'], 'expense', false],
        '645' => [['fr' => 'Charges de sécurité sociale et de prévoyance', 'en' => 'Social security contributions'], 'expense', false],
        '658' => [['fr' => 'Charges diverses de gestion courante', 'en' => 'Miscellaneous operating expenses'], 'expense', false],
        '654' => [['fr' => 'Pertes sur créances irrécouvrables', 'en' => 'Bad debt losses'], 'expense', false],
        '661' => [['fr' => 'Charges d\'intérêts', 'en' => 'Interest expense'], 'expense', false],
        '666' => [['fr' => 'Pertes de change financières', 'en' => 'Foreign exchange losses'], 'expense', false],
        '6811' => [['fr' => 'Dotations aux amortissements des immobilisations', 'en' => 'Depreciation expense'], 'expense', false],
        '695' => [['fr' => 'Impôts sur les bénéfices', 'en' => 'Corporate income tax'], 'expense', false],

        // Classe 7 — Produits
        '701' => [['fr' => 'Ventes de produits finis', 'en' => 'Sales of finished products'], 'income', false],
        '706' => [['fr' => 'Prestations de services', 'en' => 'Services rendered'], 'income', false],
        '707' => [['fr' => 'Ventes de marchandises', 'en' => 'Sales of goods'], 'income', false],
        '708' => [['fr' => 'Produits des activités annexes', 'en' => 'Ancillary income'], 'income', false],
        '758' => [['fr' => 'Produits divers de gestion courante', 'en' => 'Miscellaneous operating income'], 'income', false],
        '766' => [['fr' => 'Gains de change financiers', 'en' => 'Foreign exchange gains'], 'income', false],
        '768' => [['fr' => 'Autres produits financiers', 'en' => 'Other financial income'], 'income', false],
    ],

    'journals' => [
        'VT' => [['fr' => 'Ventes', 'en' => 'Sales'], 'sale', 'income'],
        'HA' => [['fr' => 'Achats', 'en' => 'Purchases'], 'purchase', 'expense'],
        'BQ' => [['fr' => 'Banque', 'en' => 'Bank'], 'bank', 'bank'],
        'CA' => [['fr' => 'Caisse', 'en' => 'Cash'], 'cash', 'cash'],
        'OD' => [['fr' => 'Opérations diverses', 'en' => 'Miscellaneous'], 'general', null],
        'AN' => [['fr' => 'À-nouveaux', 'en' => 'Opening balances'], 'general', null],
    ],

    // Clôture d'exercice : journal de l'écriture qui solde les comptes de
    // résultat, journal des à-nouveaux de l'exercice suivant.
    'year_end' => ['closing_journal' => 'OD', 'opening_journal' => 'AN'],
];
