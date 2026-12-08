<?php

/*
 * Référentiel comptable SYSCOHADA révisé (Acte uniforme OHADA relatif au droit
 * comptable, en vigueur depuis 2018), commun aux 17 États de l'OHADA.
 *
 * Un pays le désigne par `'framework' => 'syscohada'` dans son country.php.
 *
 * - `roles` : comptes dont le logiciel a besoin (clients, TVA collectée,
 *   rémunérations dues…). Le code ne cite jamais un numéro de compte : il
 *   demande un rôle, et le référentiel du pays de la société répond.
 * - `chart` : plan de départ donné à chaque société. Le client l'enrichit
 *   librement ; une nouvelle version du pack n'ajoute que les comptes absents.
 *   code => [libellé {fr, en}, type, lettrable]
 *   type : asset | liability | equity | income | expense
 * - `journals` : code => [libellé, type, rôle du compte par défaut ou null]
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */

return [
    'code' => 'syscohada',
    'name' => ['fr' => 'SYSCOHADA révisé', 'en' => 'Revised SYSCOHADA (OHADA)'],

    'roles' => [
        'receivable' => '411',
        'payable' => '401',
        'vat_collected' => '4431',
        'vat_deductible' => '4452',
        'vat_due' => '4441',
        'income' => '701',
        'service_income' => '706',
        'expense' => '601',
        'bank' => '521',
        'cash' => '571',
        'suspense' => '471',
        'salaries' => '661',
        'social_charges' => '664',
        'payroll_taxes' => '641',
        'employee_advances' => '421',
        'payroll_payable' => '422',
        'leave_pay' => '6613',
        'leave_liability' => '4281',
        'severance_pay' => '6614',
        'social_security' => '431',
        'withholding_tax' => '447',
        'retained_earnings' => '121',
        'retained_losses' => '129',
        'result_profit' => '131',
        'result_loss' => '139',
        'fx_gain' => '776',
        'fx_loss' => '676',
        'cash_shortage' => '658',
        'cash_overage' => '758',
        'cash_transfer' => '585',
        'insurer_receivable' => '4118',
        'bad_debt' => '651',
        'other_taxes' => '442',
    ],

    'chart' => [
        // Classe 1 — Ressources durables
        '101' => [['fr' => 'Capital social', 'en' => 'Share capital'], 'equity', false],
        '111' => [['fr' => 'Réserve légale', 'en' => 'Legal reserve'], 'equity', false],
        '118' => [['fr' => 'Autres réserves', 'en' => 'Other reserves'], 'equity', false],
        '121' => [['fr' => 'Report à nouveau créditeur', 'en' => 'Retained earnings'], 'equity', false],
        '129' => [['fr' => 'Report à nouveau débiteur', 'en' => 'Accumulated losses'], 'equity', false],
        '131' => [['fr' => 'Résultat net : bénéfice', 'en' => 'Net result: profit'], 'equity', false],
        '139' => [['fr' => 'Résultat net : perte', 'en' => 'Net result: loss'], 'equity', false],
        '162' => [['fr' => 'Emprunts auprès des établissements de crédit', 'en' => 'Bank loans'], 'liability', false],

        // Classe 2 — Actif immobilisé
        '213' => [['fr' => 'Logiciels et sites internet', 'en' => 'Software and websites'], 'asset', false],
        '241' => [['fr' => 'Matériel et outillage industriel et commercial', 'en' => 'Industrial and commercial equipment'], 'asset', false],
        '244' => [['fr' => 'Matériel et mobilier de bureau', 'en' => 'Office equipment and furniture'], 'asset', false],
        '245' => [['fr' => 'Matériel de transport', 'en' => 'Vehicles'], 'asset', false],
        '275' => [['fr' => 'Dépôts et cautionnements versés', 'en' => 'Deposits and guarantees paid'], 'asset', false],
        '2813' => [['fr' => 'Amortissements des logiciels', 'en' => 'Depreciation of software'], 'asset', false],
        '2841' => [['fr' => 'Amortissements du matériel et outillage', 'en' => 'Depreciation of equipment'], 'asset', false],
        '2844' => [['fr' => 'Amortissements du matériel de bureau', 'en' => 'Depreciation of office equipment'], 'asset', false],
        '2845' => [['fr' => 'Amortissements du matériel de transport', 'en' => 'Depreciation of vehicles'], 'asset', false],

        // Classe 3 — Stocks
        '311' => [['fr' => 'Marchandises', 'en' => 'Goods for resale'], 'asset', false],
        '321' => [['fr' => 'Matières premières', 'en' => 'Raw materials'], 'asset', false],

        // Classe 4 — Tiers
        '401' => [['fr' => 'Fournisseurs', 'en' => 'Suppliers'], 'liability', true],
        '409' => [['fr' => 'Fournisseurs débiteurs, avances versées', 'en' => 'Advances to suppliers'], 'asset', true],
        '411' => [['fr' => 'Clients', 'en' => 'Customers'], 'asset', true],
        '4118' => [['fr' => 'Clients, organismes de tiers payant', 'en' => 'Customers, third-party payers'], 'asset', true],
        '419' => [['fr' => 'Clients créditeurs, avances reçues', 'en' => 'Customer advances'], 'liability', true],
        '421' => [['fr' => 'Personnel, avances et acomptes', 'en' => 'Staff advances'], 'asset', true],
        '422' => [['fr' => 'Personnel, rémunérations dues', 'en' => 'Salaries payable'], 'liability', true],
        '4281' => [['fr' => 'Dettes provisionnées pour congés à payer', 'en' => 'Accrued paid leave'], 'liability', false],
        '431' => [['fr' => 'Sécurité sociale', 'en' => 'Social security'], 'liability', false],
        '432' => [['fr' => 'Caisses de retraite', 'en' => 'Pension funds'], 'liability', false],
        '433' => [['fr' => 'Autres organismes sociaux', 'en' => 'Other social bodies'], 'liability', false],
        '441' => [['fr' => 'État, impôt sur les bénéfices', 'en' => 'Corporate income tax payable'], 'liability', false],
        '442' => [['fr' => 'État, autres impôts et taxes', 'en' => 'Other taxes payable'], 'liability', false],
        '4431' => [['fr' => 'TVA facturée sur ventes', 'en' => 'Output VAT on sales'], 'liability', false],
        '4441' => [['fr' => 'État, TVA due', 'en' => 'VAT payable'], 'liability', false],
        '4449' => [['fr' => 'État, crédit de TVA à reporter', 'en' => 'VAT credit carried forward'], 'asset', false],
        '4452' => [['fr' => 'TVA récupérable sur achats', 'en' => 'Input VAT on purchases'], 'asset', false],
        '447' => [['fr' => 'État, impôts retenus à la source', 'en' => 'Taxes withheld at source'], 'liability', false],
        '471' => [['fr' => 'Comptes d\'attente', 'en' => 'Suspense account'], 'asset', false],
        '476' => [['fr' => 'Charges constatées d\'avance', 'en' => 'Prepaid expenses'], 'asset', false],
        '477' => [['fr' => 'Produits constatés d\'avance', 'en' => 'Deferred income'], 'liability', false],

        // Classe 5 — Trésorerie
        '521' => [['fr' => 'Banques', 'en' => 'Bank'], 'asset', false],
        '571' => [['fr' => 'Caisse', 'en' => 'Cash'], 'asset', false],
        '585' => [['fr' => 'Virements de fonds', 'en' => 'Internal transfers'], 'asset', false],

        // Classe 6 — Charges des activités ordinaires
        '601' => [['fr' => 'Achats de marchandises', 'en' => 'Purchases of goods'], 'expense', false],
        '6031' => [['fr' => 'Variation des stocks de marchandises', 'en' => 'Change in inventories of goods'], 'expense', false],
        '604' => [['fr' => 'Achats stockés de matières et fournitures', 'en' => 'Purchases of materials and supplies'], 'expense', false],
        '605' => [['fr' => 'Autres achats', 'en' => 'Other purchases'], 'expense', false],
        '611' => [['fr' => 'Transports sur achats', 'en' => 'Freight on purchases'], 'expense', false],
        '622' => [['fr' => 'Locations et charges locatives', 'en' => 'Rent and service charges'], 'expense', false],
        '624' => [['fr' => 'Entretien, réparations et maintenance', 'en' => 'Maintenance and repairs'], 'expense', false],
        '625' => [['fr' => 'Primes d\'assurance', 'en' => 'Insurance premiums'], 'expense', false],
        '626' => [['fr' => 'Études, recherches et documentation', 'en' => 'Studies, research and documentation'], 'expense', false],
        '627' => [['fr' => 'Publicité, publications, relations publiques', 'en' => 'Advertising and public relations'], 'expense', false],
        '628' => [['fr' => 'Frais de télécommunications', 'en' => 'Telecommunications'], 'expense', false],
        '631' => [['fr' => 'Frais bancaires', 'en' => 'Bank charges'], 'expense', false],
        '632' => [['fr' => 'Rémunérations d\'intermédiaires et de conseils', 'en' => 'Fees and consulting'], 'expense', false],
        '638' => [['fr' => 'Autres charges externes', 'en' => 'Other external charges'], 'expense', false],
        '641' => [['fr' => 'Impôts et taxes directs', 'en' => 'Direct taxes and duties'], 'expense', false],
        '658' => [['fr' => 'Charges diverses', 'en' => 'Miscellaneous expenses'], 'expense', false],
        '651' => [['fr' => 'Pertes sur créances clients', 'en' => 'Losses on trade receivables'], 'expense', false],
        '661' => [['fr' => 'Rémunérations directes versées au personnel national', 'en' => 'Salaries and wages'], 'expense', false],
        '6613' => [['fr' => 'Congés payés', 'en' => 'Paid leave'], 'expense', false],
        '6614' => [['fr' => 'Indemnités de préavis, de licenciement et de recherche d\'embauche', 'en' => 'Notice and severance pay'], 'expense', false],
        '664' => [['fr' => 'Charges sociales', 'en' => 'Social security contributions'], 'expense', false],
        '671' => [['fr' => 'Intérêts des emprunts', 'en' => 'Interest on loans'], 'expense', false],
        '676' => [['fr' => 'Pertes de change', 'en' => 'Foreign exchange losses'], 'expense', false],
        '681' => [['fr' => 'Dotations aux amortissements d\'exploitation', 'en' => 'Depreciation expense'], 'expense', false],

        // Classe 7 — Produits des activités ordinaires
        '701' => [['fr' => 'Ventes de marchandises', 'en' => 'Sales of goods'], 'income', false],
        '706' => [['fr' => 'Services vendus', 'en' => 'Services rendered'], 'income', false],
        '707' => [['fr' => 'Produits accessoires', 'en' => 'Ancillary income'], 'income', false],
        '758' => [['fr' => 'Produits divers', 'en' => 'Miscellaneous income'], 'income', false],
        '771' => [['fr' => 'Intérêts de prêts', 'en' => 'Interest income'], 'income', false],
        '776' => [['fr' => 'Gains de change', 'en' => 'Foreign exchange gains'], 'income', false],

        // Classe 8 — Autres charges et produits
        '891' => [['fr' => 'Impôts sur les bénéfices de l\'exercice', 'en' => 'Income tax for the year'], 'expense', false],
    ],

    'journals' => [
        'VEN' => [['fr' => 'Ventes', 'en' => 'Sales'], 'sale', 'income'],
        'ACH' => [['fr' => 'Achats', 'en' => 'Purchases'], 'purchase', 'expense'],
        'BNQ' => [['fr' => 'Banque', 'en' => 'Bank'], 'bank', 'bank'],
        'CAI' => [['fr' => 'Caisse', 'en' => 'Cash'], 'cash', 'cash'],
        'OD' => [['fr' => 'Opérations diverses', 'en' => 'Miscellaneous'], 'general', null],
        'AN' => [['fr' => 'À-nouveaux', 'en' => 'Opening balances'], 'general', null],
    ],

    // Clôture d'exercice : journal de l'écriture qui solde les comptes de
    // résultat, journal des à-nouveaux de l'exercice suivant.
    'year_end' => ['closing_journal' => 'OD', 'opening_journal' => 'AN'],
];
