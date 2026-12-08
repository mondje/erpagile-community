<?php

/*
 * Pack Côte d'Ivoire — paie.
 *
 * Impôt sur les traitements et salaires (ITS) unifié depuis le 1er janvier 2024
 * (ordonnance 2023-719) : barème mensuel progressif sur le brut imposable, moins
 * la réduction pour charges de famille (5 500 FCFA par demi-part au-delà de la
 * première, 5 parts au plus).
 * CNPS au 1er janvier 2025 : retraite 6,3 % salarié / 7,7 % employeur plafonnée
 * à 3 375 000 FCFA ; prestations familiales 5 %, maternité 0,75 %, accidents du
 * travail 2 à 5 %, plafonnés à 70 000 FCFA ; CMU 500 FCFA par part.
 * Contribution employeur 1,2 % (expatriés 10,4 %), taxe d'apprentissage 0,4 %,
 * formation professionnelle continue 1,2 %.
 *
 * Sources : CLEISS (cotisations CNPS), PwC Tax Summaries (taxes patronales),
 * barème ITS 2024 publié. À faire valider par un expert-comptable local.
 *
 * Libellés en français et en anglais : le pack s'applique dans la langue de
 * l'utilisateur qui l'installe ; tout reste modifiable ensuite.
 */

$employerSocial = ['kind' => 'employer', 'method' => 'rate', 'category' => 'social', 'organization' => 'CNPS', 'debitAccount' => '664', 'creditAccount' => '431'];
$employerTax = ['kind' => 'employer', 'method' => 'rate', 'category' => 'tax', 'organization' => 'DGI', 'debitAccount' => '641', 'creditAccount' => '442', 'base' => 'TAXABLE'];
$earning = ['kind' => 'earning', 'taxable' => true, 'contributable' => true, 'debitAccount' => '661'];
$cnpsBase = 'max(CONTRIBUTABLE, round(SMIG * PRESENCE))';

// Congés payés — Code du travail 2015, art. 25.1 (2,2 jours ouvrables par mois de service effectif) et 25.7 (allocation au moins égale à la rémunération habituelle).
$leave = (require __DIR__.'/../_shared/paid_leave.php')([
    'daysPerMonth' => 2.2,
    'weekDays' => 6,
    'divisor' => 26,
    'fixed' => ['BASE', 'SENIORITY_BONUS', 'HOUSING', 'ALLOWANCE'],
    'unit' => ['fr' => 'jours ouvrables', 'en' => 'working days'],
    'payAccount' => '6613',
]);

// Solde de tout compte — indemnité de licenciement : décret 96-201 (30 % par année jusqu'à 5 ans, 35 % de 6 à 10 ans, 40 % au-delà ; un an d'ancienneté).
$exit = (require __DIR__.'/../_shared/exit_settlement.php')([
    'minYears' => 1,
    'tiers' => [[5, 30], [10, 35], [null, 40]],
    'severanceAccount' => '6614',
    'leaveAccount' => '6613',
]);

return [
    'name' => ['fr' => 'Côte d\'Ivoire — paie 2024', 'en' => 'Côte d\'Ivoire — payroll 2024'],
    'currency' => 'XOF',
    'decimals' => 0,
    'incomeTaxLabel' => ['fr' => 'ITS', 'en' => 'Salary tax (ITS)'],
    'socialLabel' => ['fr' => 'CNPS', 'en' => 'CNPS'],
    'netAccount' => '422',
    'journalCode' => 'SAL',

    'parameters' => [
        ['code' => 'SMIG', 'value' => 75000, 'label' => ['fr' => 'SMIG mensuel', 'en' => 'Monthly minimum wage']],
        ['code' => 'PENSION_CEILING', 'value' => 3375000, 'label' => ['fr' => 'Plafond CNPS retraite', 'en' => 'CNPS pension ceiling']],
        ['code' => 'SHORT_CEILING', 'value' => 70000, 'label' => ['fr' => 'Plafond prestations familiales, maternité, AT', 'en' => 'Family / maternity / accident ceiling']],
        ['code' => 'PENSION_EMPLOYEE_RATE', 'value' => 6.3, 'label' => ['fr' => 'Retraite, part salariale %', 'en' => 'Pension, employee %']],
        ['code' => 'PENSION_EMPLOYER_RATE', 'value' => 7.7, 'label' => ['fr' => 'Retraite, part patronale %', 'en' => 'Pension, employer %']],
        ['code' => 'FAMILY_RATE', 'value' => 5, 'label' => ['fr' => 'Prestations familiales %', 'en' => 'Family benefits %']],
        ['code' => 'MATERNITY_RATE', 'value' => 0.75, 'label' => ['fr' => 'Assurance maternité %', 'en' => 'Maternity insurance %']],
        ['code' => 'ACCIDENT_RATE', 'value' => 2, 'label' => ['fr' => 'Accidents du travail % (2 à 5 selon le secteur)', 'en' => 'Work accidents % (2 to 5 by sector)']],
        ['code' => 'CMU_EMPLOYEE', 'value' => 500, 'label' => ['fr' => 'CMU, part salariale', 'en' => 'CMU, employee']],
        ['code' => 'CMU_EMPLOYER', 'value' => 500, 'label' => ['fr' => 'CMU, part patronale', 'en' => 'CMU, employer']],
        ['code' => 'EMPLOYER_TAX_LOCAL', 'value' => 1.2, 'label' => ['fr' => 'Contribution employeur, personnel local %', 'en' => 'Employer contribution, local staff %']],
        ['code' => 'EMPLOYER_TAX_EXPAT', 'value' => 10.4, 'label' => ['fr' => 'Contribution employeur, expatriés %', 'en' => 'Employer contribution, expatriates %']],
        ['code' => 'APPRENTICESHIP_RATE', 'value' => 0.4, 'label' => ['fr' => 'Taxe d\'apprentissage %', 'en' => 'Apprenticeship tax %']],
        ['code' => 'TRAINING_RATE', 'value' => 1.2, 'label' => ['fr' => 'Formation professionnelle continue %', 'en' => 'Continuing training tax %']],
        ['code' => 'TRANSPORT_EXEMPTION', 'value' => 30000, 'label' => ['fr' => 'Indemnité de transport exonérée', 'en' => 'Tax-free transport allowance']],
        ['code' => 'HALF_PART_REDUCTION', 'value' => 5500, 'label' => ['fr' => 'Réduction ITS par demi-part', 'en' => 'Tax reduction per half part']],
        ['code' => 'MAX_PARTS', 'value' => 5, 'label' => ['fr' => 'Parts fiscales maximales', 'en' => 'Maximum tax parts']],
        ['code' => 'SENIORITY_MIN_YEARS', 'value' => 2, 'label' => ['fr' => 'Prime d\'ancienneté : à partir de (ans)', 'en' => 'Seniority bonus: from (years)']],
        ['code' => 'SENIORITY_START_RATE', 'value' => 2, 'label' => ['fr' => 'Prime d\'ancienneté : taux d\'ouverture %', 'en' => 'Seniority bonus: starting rate %']],
        ['code' => 'SENIORITY_STEP', 'value' => 1, 'label' => ['fr' => 'Prime d\'ancienneté : majoration annuelle %', 'en' => 'Seniority bonus: yearly step %']],
        ['code' => 'SENIORITY_MAX_RATE', 'value' => 25, 'label' => ['fr' => 'Prime d\'ancienneté : taux maximal %', 'en' => 'Seniority bonus: maximum rate %']],
        ...$leave['parameters'],
        ...$exit['parameters'],
    ],

    'rules' => [
        // ── Gains ───────────────────────────────────────────────────────
        ['code' => 'BASE', 'sequence' => 10, 'method' => 'fixed', 'amount' => 'BASE_SALARY', 'name' => ['fr' => 'Salaire de base', 'en' => 'Base salary']] + $earning,
        ['code' => 'SENIORITY_BONUS', 'sequence' => 15, 'method' => 'rate', 'base' => 'BASE', 'rate' => 'min(SENIORITY_MAX_RATE, SENIORITY_START_RATE + (SENIORITY - SENIORITY_MIN_YEARS) * SENIORITY_STEP)', 'conditionExpr' => 'SENIORITY >= SENIORITY_MIN_YEARS', 'name' => ['fr' => 'Prime d\'ancienneté ({SENIORITY} ans)', 'en' => 'Seniority bonus ({SENIORITY} years)']] + $earning,
        ['code' => 'HOUSING', 'sequence' => 20, 'method' => 'fixed', 'amount' => 'HOUSING', 'name' => ['fr' => 'Indemnité de logement', 'en' => 'Housing allowance']] + $earning,
        ['code' => 'TRANSPORT', 'sequence' => 25, 'method' => 'fixed', 'amount' => 'TRANSPORT', 'exemption' => 'TRANSPORT_EXEMPTION', 'name' => ['fr' => 'Indemnité de transport', 'en' => 'Transport allowance']] + $earning,
        ['code' => 'ALLOWANCE', 'sequence' => 30, 'method' => 'fixed', 'amount' => 'OTHER_ALLOWANCE', 'name' => ['fr' => 'Autres indemnités', 'en' => 'Other allowances']] + $earning,
        ['code' => 'BONUS', 'sequence' => 40, 'method' => 'input', 'name' => ['fr' => 'Prime imposable', 'en' => 'Taxable bonus']] + $earning,
        ['code' => 'OVERTIME', 'sequence' => 41, 'method' => 'input', 'name' => ['fr' => 'Heures supplémentaires', 'en' => 'Overtime']] + $earning,
        ['code' => 'EXEMPT', 'sequence' => 45, 'method' => 'input', 'taxable' => false, 'contributable' => false, 'name' => ['fr' => 'Indemnité non imposable', 'en' => 'Non-taxable allowance']] + $earning,

        // ── Parts fiscales (valeur intermédiaire) ───────────────────────
        ['code' => 'PARTS', 'sequence' => 100, 'kind' => 'info', 'method' => 'formula', 'printed' => false,
            'amount' => 'TAX_PARTS_OVERRIDE > 0 ? min(TAX_PARTS_OVERRIDE, MAX_PARTS) : min(MAX_PARTS, (MARRIED ? 2 : (CHILDREN > 0 ? (WIDOWED ? 2 : 1.5) : 1)) + 0.5 * CHILDREN)',
            'name' => ['fr' => 'Parts fiscales', 'en' => 'Tax parts'],
            'notes' => ['fr' => 'Marié : 2 parts ; parent seul : 1,5 ; veuf avec enfant : 2 ; +0,5 par enfant ; 5 au plus. Un nombre saisi sur la fiche l\'emporte.', 'en' => 'Married: 2 parts; single parent: 1.5; widowed with child: 2; +0.5 per child; 5 maximum. A number entered on the profile prevails.']],

        // ── Retenues salariales ─────────────────────────────────────────
        ['code' => 'CNPS_PENSION', 'sequence' => 110, 'kind' => 'deduction', 'method' => 'rate', 'base' => "min({$cnpsBase}, PENSION_CEILING)", 'rate' => 'PENSION_EMPLOYEE_RATE', 'category' => 'social', 'organization' => 'CNPS', 'declarationLine' => 'pension', 'creditAccount' => '431', 'name' => ['fr' => 'CNPS retraite', 'en' => 'CNPS pension']],
        ['code' => 'ITS', 'sequence' => 120, 'kind' => 'deduction', 'method' => 'scale', 'base' => 'TAXABLE', 'category' => 'tax', 'organization' => 'DGI', 'declarationLine' => 'income_tax', 'creditAccount' => '447',
            'scale' => [[75000, 0], [240000, 16], [800000, 21], [2400000, 24], [8000000, 28], [null, 32]],
            'name' => ['fr' => 'ITS (barème)', 'en' => 'Salary tax (scale)']],
        ['code' => 'RICF', 'sequence' => 125, 'kind' => 'deduction', 'method' => 'formula', 'amount' => '-min(ITS, (PARTS - 1) * 2 * HALF_PART_REDUCTION)', 'conditionExpr' => 'PARTS > 1', 'category' => 'tax', 'organization' => 'DGI', 'declarationLine' => 'income_tax', 'creditAccount' => '447', 'name' => ['fr' => 'Réduction pour charges de famille ({PARTS} parts)', 'en' => 'Family tax reduction ({PARTS} parts)']],
        ['code' => 'CMU', 'sequence' => 130, 'kind' => 'deduction', 'method' => 'fixed', 'amount' => 'CMU_EMPLOYEE', 'category' => 'social', 'organization' => 'CNPS', 'declarationLine' => 'cmu', 'creditAccount' => '431', 'name' => ['fr' => 'CMU', 'en' => 'CMU']],
        ['code' => 'DEDUCTION', 'sequence' => 140, 'kind' => 'deduction', 'method' => 'input', 'category' => 'other', 'creditAccount' => '421', 'name' => ['fr' => 'Retenue', 'en' => 'Deduction']],
        ['code' => 'ADVANCE', 'sequence' => 145, 'kind' => 'deduction', 'method' => 'input', 'category' => 'other', 'creditAccount' => '421', 'name' => ['fr' => 'Remboursement d\'avance', 'en' => 'Advance repayment']],

        // ── Charges patronales ──────────────────────────────────────────
        ['code' => 'ER_PENSION', 'sequence' => 200, 'base' => 'CNPS_PENSION_BASE', 'rate' => 'PENSION_EMPLOYER_RATE', 'declarationLine' => 'pension', 'name' => ['fr' => 'CNPS retraite (patronale)', 'en' => 'CNPS pension (employer)']] + $employerSocial,
        ['code' => 'ER_FAMILY', 'sequence' => 210, 'base' => "min({$cnpsBase}, SHORT_CEILING)", 'rate' => 'FAMILY_RATE', 'declarationLine' => 'family', 'name' => ['fr' => 'Prestations familiales', 'en' => 'Family benefits']] + $employerSocial,
        ['code' => 'ER_MATERNITY', 'sequence' => 220, 'base' => "min({$cnpsBase}, SHORT_CEILING)", 'rate' => 'MATERNITY_RATE', 'declarationLine' => 'maternity', 'name' => ['fr' => 'Assurance maternité', 'en' => 'Maternity insurance']] + $employerSocial,
        ['code' => 'ER_ACCIDENT', 'sequence' => 230, 'base' => "min({$cnpsBase}, SHORT_CEILING)", 'rate' => 'ACCIDENT_RATE', 'declarationLine' => 'accident', 'name' => ['fr' => 'Accidents du travail', 'en' => 'Work accidents']] + $employerSocial,
        ['code' => 'ER_CMU', 'sequence' => 240, 'method' => 'fixed', 'amount' => 'CMU_EMPLOYER', 'declarationLine' => 'cmu', 'name' => ['fr' => 'CMU (patronale)', 'en' => 'CMU (employer)']] + $employerSocial,
        ['code' => 'ER_TAX', 'sequence' => 250, 'rate' => 'EXPATRIATE ? EMPLOYER_TAX_EXPAT : EMPLOYER_TAX_LOCAL', 'declarationLine' => 'employer_tax', 'name' => ['fr' => 'Contribution employeur', 'en' => 'Employer contribution']] + $employerTax,
        ['code' => 'ER_APPRENTICESHIP', 'sequence' => 260, 'rate' => 'APPRENTICESHIP_RATE', 'declarationLine' => 'apprenticeship', 'name' => ['fr' => 'Taxe d\'apprentissage', 'en' => 'Apprenticeship tax']] + $employerTax,
        ['code' => 'ER_TRAINING', 'sequence' => 270, 'rate' => 'TRAINING_RATE', 'declarationLine' => 'training', 'name' => ['fr' => 'Formation professionnelle continue', 'en' => 'Continuing training tax']] + $employerTax,

        // ── Congés payés ────────────────────────────────────────────────
        ...$leave['rules'],

        // ── Solde de tout compte ────────────────────────────────────────
        ...$exit['rules'],
    ],

    // Libellés des lignes de déclaration (état des cotisations).
    'declarationLines' => [
        'pension' => ['fr' => 'Retraite', 'en' => 'Pension'],
        'family' => ['fr' => 'Prestations familiales', 'en' => 'Family benefits'],
        'maternity' => ['fr' => 'Maternité', 'en' => 'Maternity'],
        'accident' => ['fr' => 'Accidents du travail', 'en' => 'Work accidents'],
        'cmu' => ['fr' => 'CMU', 'en' => 'CMU'],
        'income_tax' => ['fr' => 'ITS retenu', 'en' => 'Salary tax withheld'],
        'employer_tax' => ['fr' => 'Contribution employeur', 'en' => 'Employer contribution'],
        'apprenticeship' => ['fr' => 'Taxe d\'apprentissage', 'en' => 'Apprenticeship tax'],
        'training' => ['fr' => 'Formation professionnelle continue', 'en' => 'Continuing training tax'],
    ],
];
