<?php

/*
 * Pack Mali — paie.
 *
 * Impôt sur les traitements et salaires (ITS, CGI art. 5 à 11) :
 * - base : salaires et indemnités imposables, moins les cotisations de retraite
 *   à la charge du salarié dans la limite de 4 % du brut (art. 7) ;
 * - indemnité de transport exonérée dans la limite de 10 % du salaire de base
 *   (arrêté 99-0894) ;
 * - barème annuel progressif (art. 10, loi n° 2016-10) : 0 % jusqu'à 330 000,
 *   puis 5, 12, 18, 26, 31 et 37 % au-delà de 3 494 130 FCFA ;
 * - réduction pour charges de famille (art. 11), en pourcentage de l'impôt :
 *   10 % pour le conjoint, 2,5 % par enfant à charge (10 enfants au plus) ;
 * - retenue du mois = impôt annuel ÷ 12.
 *
 * Cotisations INPS au 1er janvier 2025, sur la totalité du salaire (pas de
 * plafond) : retraite 3,6 % salarié et 5,4 % employeur ; assurance maladie
 * obligatoire (AMO) 3,06 % et 3,5 % ; prestations familiales 8 % et accidents
 * du travail 1 à 4 % selon le risque, à la charge de l'employeur.
 * Taxes patronales sur le brut versé : contribution forfaitaire (CFE) 3,5 %,
 * taxe logement 1 %, taxe de formation professionnelle 2 %, taxe emploi
 * jeunes 2 %. SMIG : 40 000 FCFA par mois.
 *
 * Sources : CLEISS (cotisations au Mali, 1er janvier 2025), Code général des
 * impôts publié par la DGI du Mali (dgi.gouv.ml/CGI, ITS), DGI du Mali
 * (« Les impôts à payer » : CFE, TL, TFP, TEJ).
 * Points à confirmer avec un expert-comptable local avant la première paie :
 * - déduction de la cotisation AMO de la base de l'ITS (le CGI ne cite que la
 *   retraite ; paramètre AMO_DEDUCTIBLE, 0 par défaut) ;
 * - taux de la taxe emploi jeunes : 2 % selon la DGI, le CLEISS cite une taxe
 *   ANPE de 1 % (paramètre TEJ_RATE) ;
 * - exonération des indemnités de logement, de représentation et de fonction
 *   (plafonds par arrêté) : à saisir en « Indemnité non imposable » ;
 * - enfant majeur infirme (10 %) : nombre de parts à corriger sur la fiche ;
 * - prime d'ancienneté de la convention collective applicable.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */

$earning = ['kind' => 'earning', 'taxable' => true, 'contributable' => true, 'debitAccount' => '661'];
$employerSocial = ['kind' => 'employer', 'method' => 'rate', 'category' => 'social', 'organization' => 'INPS', 'base' => 'CONTRIBUTABLE', 'debitAccount' => '664', 'creditAccount' => '431'];
$employerTax = ['kind' => 'employer', 'method' => 'rate', 'category' => 'tax', 'organization' => 'DGI', 'base' => 'GROSS', 'debitAccount' => '641', 'creditAccount' => '442'];

// Congés payés — Code du travail, art. 151 (deux jours et demi par mois, soit trente jours par an).
$leave = (require __DIR__.'/../_shared/paid_leave.php')([
    'daysPerMonth' => 2.5,
    'weekDays' => 7,
    'divisor' => 30,
    'fixed' => ['BASE', 'HOUSING', 'ALLOWANCE'],
    'unit' => ['fr' => 'jours calendaires', 'en' => 'calendar days'],
    'payAccount' => '6613',
]);

// Solde de tout compte — indemnité de licenciement : Code du travail, art. 53 (20 %, 25 %, 30 % ; un an d'ancienneté ; pas en cas de faute lourde).
$exit = (require __DIR__.'/../_shared/exit_settlement.php')([
    'minYears' => 1,
    'tiers' => [[5, 20], [10, 25], [null, 30]],
    'severanceAccount' => '6614',
    'leaveAccount' => '6613',
]);

return [
    'name' => ['fr' => 'Mali — paie 2025', 'en' => 'Mali — payroll 2025'],
    'currency' => 'XOF',
    'decimals' => 0,
    'incomeTaxLabel' => ['fr' => 'ITS', 'en' => 'Salary tax (ITS)'],
    'socialLabel' => ['fr' => 'INPS et AMO', 'en' => 'INPS and AMO'],
    'netAccount' => '422',
    'journalCode' => 'SAL',

    'parameters' => [
        ['code' => 'SMIG', 'value' => 40000, 'label' => ['fr' => 'SMIG mensuel', 'en' => 'Monthly minimum wage']],
        ['code' => 'PENSION_EMPLOYEE', 'value' => 3.6, 'label' => ['fr' => 'Retraite INPS, part salariale %', 'en' => 'INPS pension, employee %']],
        ['code' => 'PENSION_EMPLOYER', 'value' => 5.4, 'label' => ['fr' => 'Retraite INPS, part patronale %', 'en' => 'INPS pension, employer %']],
        ['code' => 'AMO_EMPLOYEE', 'value' => 3.06, 'label' => ['fr' => 'AMO, part salariale %', 'en' => 'Health insurance (AMO), employee %']],
        ['code' => 'AMO_EMPLOYER', 'value' => 3.5, 'label' => ['fr' => 'AMO, part patronale %', 'en' => 'Health insurance (AMO), employer %']],
        ['code' => 'FAMILY_BENEFITS_RATE', 'value' => 8, 'label' => ['fr' => 'Prestations familiales %', 'en' => 'Family benefits %']],
        ['code' => 'ACCIDENT_RATE', 'value' => 1, 'label' => ['fr' => 'Accidents du travail % (1 à 4 selon le risque)', 'en' => 'Work accidents % (1 to 4 by risk)']],
        ['code' => 'PENSION_DEDUCTION_CAP', 'value' => 4, 'label' => ['fr' => 'ITS : retraite déductible, % du brut au plus', 'en' => 'ITS: deductible pension, max % of gross']],
        ['code' => 'AMO_DEDUCTIBLE', 'value' => 0, 'label' => ['fr' => 'ITS : AMO déduite de la base (1 = oui, 0 = non)', 'en' => 'ITS: AMO deducted from the base (1 = yes, 0 = no)']],
        ['code' => 'TRANSPORT_EXEMPT_RATE', 'value' => 10, 'label' => ['fr' => 'Indemnité de transport exonérée, % du salaire de base', 'en' => 'Tax-free transport allowance, % of base salary']],
        ['code' => 'SPOUSE_REDUCTION', 'value' => 10, 'label' => ['fr' => 'ITS : réduction pour le conjoint %', 'en' => 'ITS: spouse reduction %']],
        ['code' => 'CHILD_REDUCTION', 'value' => 2.5, 'label' => ['fr' => 'ITS : réduction par enfant à charge %', 'en' => 'ITS: reduction per dependent child %']],
        ['code' => 'MAX_CHILDREN', 'value' => 10, 'label' => ['fr' => 'ITS : enfants retenus au plus', 'en' => 'ITS: maximum children counted']],
        ['code' => 'CFE_RATE', 'value' => 3.5, 'label' => ['fr' => 'Contribution forfaitaire employeur (CFE) %', 'en' => 'Employer flat contribution (CFE) %']],
        ['code' => 'HOUSING_TAX_RATE', 'value' => 1, 'label' => ['fr' => 'Taxe logement %', 'en' => 'Housing tax %']],
        ['code' => 'TRAINING_TAX_RATE', 'value' => 2, 'label' => ['fr' => 'Taxe de formation professionnelle %', 'en' => 'Vocational training tax %']],
        ['code' => 'TEJ_RATE', 'value' => 2, 'label' => ['fr' => 'Taxe emploi jeunes %', 'en' => 'Youth employment tax %']],
        ...$leave['parameters'],
        ...$exit['parameters'],
    ],

    'rules' => [
        // ── Gains ───────────────────────────────────────────────────────
        ['code' => 'BASE', 'sequence' => 10, 'method' => 'fixed', 'amount' => 'BASE_SALARY', 'name' => ['fr' => 'Salaire de base', 'en' => 'Base salary']] + $earning,
        ['code' => 'HOUSING', 'sequence' => 20, 'method' => 'fixed', 'amount' => 'HOUSING', 'name' => ['fr' => 'Indemnité de logement', 'en' => 'Housing allowance']] + $earning,
        ['code' => 'TRANSPORT', 'sequence' => 25, 'method' => 'fixed', 'amount' => 'TRANSPORT', 'exemption' => 'BASE_SALARY * TRANSPORT_EXEMPT_RATE / 100', 'name' => ['fr' => 'Indemnité de transport', 'en' => 'Transport allowance']] + $earning,
        ['code' => 'ALLOWANCE', 'sequence' => 30, 'method' => 'fixed', 'amount' => 'OTHER_ALLOWANCE', 'name' => ['fr' => 'Autres indemnités', 'en' => 'Other allowances']] + $earning,
        ['code' => 'BONUS', 'sequence' => 40, 'method' => 'input', 'name' => ['fr' => 'Prime imposable', 'en' => 'Taxable bonus']] + $earning,
        ['code' => 'OVERTIME', 'sequence' => 41, 'method' => 'input', 'name' => ['fr' => 'Heures supplémentaires', 'en' => 'Overtime']] + $earning,
        ['code' => 'EXEMPT', 'sequence' => 45, 'method' => 'input', 'taxable' => false, 'contributable' => false, 'name' => ['fr' => 'Indemnité non imposable', 'en' => 'Non-taxable allowance']] + $earning,

        // ── Retenues sociales ───────────────────────────────────────────
        ['code' => 'INPS_PENSION', 'sequence' => 100, 'kind' => 'deduction', 'method' => 'rate', 'base' => 'CONTRIBUTABLE', 'rate' => 'PENSION_EMPLOYEE', 'category' => 'social', 'organization' => 'INPS', 'declarationLine' => 'pension', 'creditAccount' => '431', 'name' => ['fr' => 'Retraite INPS', 'en' => 'INPS pension']],
        ['code' => 'AMO', 'sequence' => 105, 'kind' => 'deduction', 'method' => 'rate', 'base' => 'CONTRIBUTABLE', 'rate' => 'AMO_EMPLOYEE', 'category' => 'social', 'organization' => 'INPS', 'declarationLine' => 'amo', 'creditAccount' => '431', 'name' => ['fr' => 'Assurance maladie obligatoire (AMO)', 'en' => 'Mandatory health insurance (AMO)']],

        // ── Valeurs intermédiaires de l'impôt (non imprimées) ───────────
        ['code' => 'ITS_BASE', 'sequence' => 110, 'kind' => 'info', 'method' => 'formula', 'printed' => false,
            'amount' => 'max(0, TAXABLE - min(INPS_PENSION, TAXABLE * PENSION_DEDUCTION_CAP / 100) - (AMO_DEDUCTIBLE > 0 ? AMO : 0)) * 12',
            'name' => ['fr' => 'Revenu annuel imposable', 'en' => 'Annual taxable income']],
        ['code' => 'ITS_GROSS', 'sequence' => 111, 'kind' => 'info', 'method' => 'scale', 'base' => 'ITS_BASE', 'printed' => false,
            'scale' => [[330000, 0], [578400, 5], [1176400, 12], [1789733, 18], [2384195, 26], [3494130, 31], [null, 37]],
            'name' => ['fr' => 'Impôt annuel brut (barème)', 'en' => 'Gross annual tax (scale)']],
        ['code' => 'ITS_REDUCTION', 'sequence' => 112, 'kind' => 'info', 'method' => 'formula', 'printed' => false,
            'amount' => 'min(100, (MARRIED ? SPOUSE_REDUCTION : 0) + CHILD_REDUCTION * min(CHILDREN, MAX_CHILDREN))',
            'name' => ['fr' => 'Réduction pour charges de famille %', 'en' => 'Family tax reduction %'],
            'notes' => ['fr' => 'Conjoint : 10 % ; 2,5 % par enfant à charge, 10 enfants au plus (CGI art. 11).', 'en' => 'Spouse: 10%; 2.5% per dependent child, 10 children maximum (Tax code art. 11).']],

        // ── Impôt et autres retenues ────────────────────────────────────
        ['code' => 'ITS', 'sequence' => 120, 'kind' => 'deduction', 'method' => 'formula', 'amount' => 'ITS_GROSS * (100 - ITS_REDUCTION) / 100 / 12', 'category' => 'tax', 'organization' => 'DGI', 'declarationLine' => 'income_tax', 'creditAccount' => '447', 'name' => ['fr' => 'ITS (réduction {ITS_REDUCTION} %)', 'en' => 'Salary tax (ITS, {ITS_REDUCTION}% reduction)']],
        ['code' => 'DEDUCTION', 'sequence' => 140, 'kind' => 'deduction', 'method' => 'input', 'category' => 'other', 'creditAccount' => '421', 'name' => ['fr' => 'Retenue', 'en' => 'Deduction']],
        ['code' => 'ADVANCE', 'sequence' => 145, 'kind' => 'deduction', 'method' => 'input', 'category' => 'other', 'creditAccount' => '421', 'name' => ['fr' => 'Remboursement d\'avance', 'en' => 'Advance repayment']],

        // ── Charges patronales ──────────────────────────────────────────
        ['code' => 'ER_PENSION', 'sequence' => 200, 'rate' => 'PENSION_EMPLOYER', 'declarationLine' => 'pension', 'name' => ['fr' => 'Retraite INPS (patronale)', 'en' => 'INPS pension (employer)']] + $employerSocial,
        ['code' => 'ER_AMO', 'sequence' => 205, 'rate' => 'AMO_EMPLOYER', 'declarationLine' => 'amo', 'name' => ['fr' => 'AMO (patronale)', 'en' => 'AMO (employer)']] + $employerSocial,
        ['code' => 'ER_FAMILY', 'sequence' => 210, 'rate' => 'FAMILY_BENEFITS_RATE', 'declarationLine' => 'family', 'name' => ['fr' => 'Prestations familiales', 'en' => 'Family benefits']] + $employerSocial,
        ['code' => 'ER_ACCIDENT', 'sequence' => 220, 'rate' => 'ACCIDENT_RATE', 'declarationLine' => 'accident', 'name' => ['fr' => 'Accidents du travail', 'en' => 'Work accidents']] + $employerSocial,
        ['code' => 'ER_CFE', 'sequence' => 250, 'rate' => 'CFE_RATE', 'declarationLine' => 'cfe', 'name' => ['fr' => 'Contribution forfaitaire employeur (CFE)', 'en' => 'Employer flat contribution (CFE)']] + $employerTax,
        ['code' => 'ER_HOUSING_TAX', 'sequence' => 255, 'rate' => 'HOUSING_TAX_RATE', 'declarationLine' => 'housing_tax', 'name' => ['fr' => 'Taxe logement', 'en' => 'Housing tax']] + $employerTax,
        ['code' => 'ER_TRAINING', 'sequence' => 260, 'rate' => 'TRAINING_TAX_RATE', 'declarationLine' => 'training', 'name' => ['fr' => 'Taxe de formation professionnelle', 'en' => 'Vocational training tax']] + $employerTax,
        ['code' => 'ER_TEJ', 'sequence' => 265, 'rate' => 'TEJ_RATE', 'declarationLine' => 'tej', 'name' => ['fr' => 'Taxe emploi jeunes', 'en' => 'Youth employment tax']] + $employerTax,

        // ── Congés payés ────────────────────────────────────────────────
        ...$leave['rules'],

        // ── Solde de tout compte ────────────────────────────────────────
        ...$exit['rules'],
    ],

    'declarationLines' => [
        'pension' => ['fr' => 'Retraite INPS', 'en' => 'INPS pension'],
        'amo' => ['fr' => 'AMO', 'en' => 'Health insurance (AMO)'],
        'family' => ['fr' => 'Prestations familiales', 'en' => 'Family benefits'],
        'accident' => ['fr' => 'Accidents du travail', 'en' => 'Work accidents'],
        'income_tax' => ['fr' => 'ITS retenu', 'en' => 'Salary tax withheld'],
        'cfe' => ['fr' => 'CFE', 'en' => 'CFE'],
        'housing_tax' => ['fr' => 'Taxe logement', 'en' => 'Housing tax'],
        'training' => ['fr' => 'Taxe de formation professionnelle', 'en' => 'Vocational training tax'],
        'tej' => ['fr' => 'Taxe emploi jeunes', 'en' => 'Youth employment tax'],
    ],
];
