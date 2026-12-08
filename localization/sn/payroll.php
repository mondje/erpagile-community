<?php

/*
 * Pack Sénégal — paie.
 *
 * Impôt sur le revenu (retenue à la source, CGI art. 173 et suivants) :
 * - revenu annuel imposable = brut imposable × 12, moins un abattement de 30 %
 *   (frais professionnels et retraite obligatoire) plafonné à 900 000 FCFA ;
 * - barème annuel progressif : 0 % jusqu'à 630 000, 20 %, 30 %, 35 %, 37 %,
 *   40 % au-delà de 13 500 000, 43 % au-delà de 50 000 000 ;
 * - réduction pour charges de famille : pourcentage de l'impôt selon le nombre
 *   de parts (10 % à 1,5 part … 45 % à 5 parts), bornée par un minimum et un
 *   maximum ; 1 part (célibataire), 1,5 (marié), +0,5 par enfant, 5 au plus ;
 * - impôt du mois = impôt annuel ÷ 12.
 * TRIMF (taxe représentative de l'impôt du minimum fiscal) : forfait annuel
 * selon le revenu brut annuel, retenu par douzième.
 *
 * Cotisations au 1er janvier 2026 :
 * - IPRES régime général : 5,6 % salarié, 8,4 % employeur, plafond mensuel
 *   432 000 FCFA ; régime complémentaire des cadres : 2,4 % et 3,6 %, plafond
 *   1 296 000 FCFA ;
 * - CSS : prestations familiales 7 % et accidents du travail 1, 3 ou 5 %
 *   (employeur), plafond 63 000 FCFA ;
 * - IPM (institution de prévoyance maladie) : taux de l'institution de
 *   l'entreprise, 2 à 7,5 % de chaque côté, assiette 60 000 à 250 000 FCFA ;
 * - CFCE (contribution forfaitaire à la charge de l'employeur) : 3 % du brut.
 * SMIG : 64 223 FCFA par mois (2023).
 *
 * Sources : CLEISS (cotisations au Sénégal, 2026), PwC Tax Summaries
 * (barème IR, CFCE, IPM), OpenFisca Sénégal (réduction pour charges de
 * famille, parts), calculateurs publics concordants (TRIMF, abattement).
 * Points à confirmer avec un expert-comptable local avant la première paie :
 * parts du conjoint sans revenu, exonération de l'indemnité de transport,
 * taux IPM et accidents du travail de l'entreprise, convention collective
 * (prime d'ancienneté).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */

$earning = ['kind' => 'earning', 'taxable' => true, 'contributable' => true, 'debitAccount' => '661'];
$employerSocial = ['kind' => 'employer', 'method' => 'rate', 'category' => 'social', 'debitAccount' => '664'];
$annual = 'TAXABLE * 12';

// Réduction pour charges de famille (annuelle) : [parts, taux %, minimum, maximum].
$reductions = [[5, 45, 800000, 3180000], [4.5, 40, 700000, 2755000], [4, 35, 600000, 2490000], [3.5, 30, 500000, 2030000], [3, 25, 400000, 1650000], [2.5, 20, 300000, 1100000], [2, 15, 200000, 650000], [1.5, 10, 100000, 300000]];
$family = '0';
foreach (array_reverse($reductions) as [$parts, $rate, $min, $max]) {
    $family = "(PARTS >= {$parts} ? max({$min}, min({$max}, IR_GROSS * {$rate} / 100)) : {$family})";
}

// TRIMF annuelle selon le revenu brut annuel : [jusqu'à, montant].
$trimf = '36000';
foreach (array_reverse([[600000, 900], [1000000, 3600], [2000000, 4800], [7000000, 12000], [12000000, 18000]]) as [$upTo, $amount]) {
    $trimf = "({$annual} < {$upTo} ? {$amount} : {$trimf})";
}

// Congés payés — Code du travail (deux jours ouvrables par mois de service ; allocation égale au salaire habituel).
$leave = (require __DIR__.'/../_shared/paid_leave.php')([
    'daysPerMonth' => 2,
    'weekDays' => 6,
    'divisor' => 26,
    'fixed' => ['BASE', 'SENIORITY_BONUS', 'HOUSING', 'ALLOWANCE'],
    'unit' => ['fr' => 'jours ouvrables', 'en' => 'working days'],
    'payAccount' => '6613',
]);

// Solde de tout compte — indemnité de licenciement : Convention collective nationale interprofessionnelle, art. 30 (25 %, 30 %, 40 % ; un an d'ancienneté).
$exit = (require __DIR__.'/../_shared/exit_settlement.php')([
    'minYears' => 1,
    'tiers' => [[5, 25], [10, 30], [null, 40]],
    'severanceAccount' => '6614',
    'leaveAccount' => '6613',
]);

return [
    'name' => ['fr' => 'Sénégal — paie 2026', 'en' => 'Senegal — payroll 2026'],
    'currency' => 'XOF',
    'decimals' => 0,
    'incomeTaxLabel' => ['fr' => 'IR', 'en' => 'Income tax (IR)'],
    'socialLabel' => ['fr' => 'IPRES et IPM', 'en' => 'IPRES and IPM'],
    'netAccount' => '422',
    'journalCode' => 'SAL',

    'parameters' => [
        ['code' => 'SMIG', 'value' => 64223, 'label' => ['fr' => 'SMIG mensuel', 'en' => 'Monthly minimum wage']],
        ['code' => 'IPRES_RG_CEILING', 'value' => 432000, 'label' => ['fr' => 'Plafond IPRES régime général', 'en' => 'IPRES general scheme ceiling']],
        ['code' => 'IPRES_RG_EMPLOYEE', 'value' => 5.6, 'label' => ['fr' => 'IPRES régime général, part salariale %', 'en' => 'IPRES general, employee %']],
        ['code' => 'IPRES_RG_EMPLOYER', 'value' => 8.4, 'label' => ['fr' => 'IPRES régime général, part patronale %', 'en' => 'IPRES general, employer %']],
        ['code' => 'IPRES_RC_CEILING', 'value' => 1296000, 'label' => ['fr' => 'Plafond IPRES cadres', 'en' => 'IPRES executives ceiling']],
        ['code' => 'IPRES_RC_EMPLOYEE', 'value' => 2.4, 'label' => ['fr' => 'IPRES cadres, part salariale %', 'en' => 'IPRES executives, employee %']],
        ['code' => 'IPRES_RC_EMPLOYER', 'value' => 3.6, 'label' => ['fr' => 'IPRES cadres, part patronale %', 'en' => 'IPRES executives, employer %']],
        ['code' => 'CSS_CEILING', 'value' => 63000, 'label' => ['fr' => 'Plafond CSS', 'en' => 'CSS ceiling']],
        ['code' => 'FAMILY_RATE', 'value' => 7, 'label' => ['fr' => 'Prestations familiales %', 'en' => 'Family benefits %']],
        ['code' => 'ACCIDENT_RATE', 'value' => 1, 'label' => ['fr' => 'Accidents du travail % (1, 3 ou 5 selon le risque)', 'en' => 'Work accidents % (1, 3 or 5 by risk)']],
        ['code' => 'IPM_FLOOR', 'value' => 60000, 'label' => ['fr' => 'IPM : assiette minimale', 'en' => 'IPM: minimum base']],
        ['code' => 'IPM_CEILING', 'value' => 250000, 'label' => ['fr' => 'IPM : plafond', 'en' => 'IPM: ceiling']],
        ['code' => 'IPM_EMPLOYEE', 'value' => 3, 'label' => ['fr' => 'IPM, part salariale % (0 sans IPM)', 'en' => 'IPM, employee % (0 if none)']],
        ['code' => 'IPM_EMPLOYER', 'value' => 3, 'label' => ['fr' => 'IPM, part patronale % (0 sans IPM)', 'en' => 'IPM, employer % (0 if none)']],
        ['code' => 'CFCE_RATE', 'value' => 3, 'label' => ['fr' => 'CFCE %', 'en' => 'CFCE (employer payroll tax) %']],
        ['code' => 'ABATEMENT_RATE', 'value' => 30, 'label' => ['fr' => 'IR : abattement %', 'en' => 'IR: allowance %']],
        ['code' => 'ABATEMENT_CAP', 'value' => 900000, 'label' => ['fr' => 'IR : plafond annuel de l\'abattement', 'en' => 'IR: yearly allowance cap']],
        ['code' => 'MARRIED_PARTS', 'value' => 0.5, 'label' => ['fr' => 'Parts ajoutées au mariage', 'en' => 'Parts added when married']],
        ['code' => 'CHILD_PARTS', 'value' => 0.5, 'label' => ['fr' => 'Parts par enfant à charge', 'en' => 'Parts per dependent child']],
        ['code' => 'MAX_PARTS', 'value' => 5, 'label' => ['fr' => 'Parts fiscales maximales', 'en' => 'Maximum tax parts']],
        ['code' => 'TRANSPORT_EXEMPTION', 'value' => 20800, 'label' => ['fr' => 'Indemnité de transport exonérée', 'en' => 'Tax-free transport allowance']],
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

        // ── Valeurs intermédiaires de l'impôt (non imprimées) ───────────
        ['code' => 'PARTS', 'sequence' => 100, 'kind' => 'info', 'method' => 'formula', 'printed' => false,
            'amount' => 'TAX_PARTS_OVERRIDE > 0 ? min(TAX_PARTS_OVERRIDE, MAX_PARTS) : min(MAX_PARTS, 1 + (MARRIED ? MARRIED_PARTS : 0) + (WIDOWED and CHILDREN > 0 ? 0.5 : 0) + CHILD_PARTS * CHILDREN)',
            'name' => ['fr' => 'Parts fiscales', 'en' => 'Tax parts'],
            'notes' => ['fr' => 'Célibataire : 1 part ; marié : 1,5 ; veuf avec enfant : +0,5 ; +0,5 par enfant ; 5 au plus. Un nombre saisi sur la fiche l\'emporte (conjoint sans revenu, par exemple).', 'en' => 'Single: 1 part; married: 1.5; widowed with child: +0.5; +0.5 per child; 5 maximum. A number entered on the profile prevails (e.g. spouse without income).']],
        ['code' => 'IR_BASE', 'sequence' => 101, 'kind' => 'info', 'method' => 'formula', 'printed' => false,
            'amount' => "max(0, {$annual} - min({$annual} * ABATEMENT_RATE / 100, ABATEMENT_CAP))",
            'name' => ['fr' => 'Revenu annuel imposable', 'en' => 'Annual taxable income']],
        ['code' => 'IR_GROSS', 'sequence' => 102, 'kind' => 'info', 'method' => 'scale', 'base' => 'IR_BASE', 'printed' => false,
            'scale' => [[630000, 0], [1500000, 20], [4000000, 30], [8000000, 35], [13500000, 37], [50000000, 40], [null, 43]],
            'name' => ['fr' => 'Impôt annuel brut (barème)', 'en' => 'Gross annual tax (scale)']],
        ['code' => 'IR_FAMILY', 'sequence' => 103, 'kind' => 'info', 'method' => 'formula', 'printed' => false,
            'amount' => "min(IR_GROSS, {$family})",
            'name' => ['fr' => 'Réduction annuelle pour charges de famille', 'en' => 'Annual family tax reduction']],

        // ── Retenues salariales ─────────────────────────────────────────
        ['code' => 'IPRES_RG', 'sequence' => 110, 'kind' => 'deduction', 'method' => 'rate', 'base' => 'min(CONTRIBUTABLE, IPRES_RG_CEILING)', 'rate' => 'IPRES_RG_EMPLOYEE', 'category' => 'social', 'organization' => 'IPRES', 'declarationLine' => 'ipres_general', 'creditAccount' => '432', 'name' => ['fr' => 'IPRES régime général', 'en' => 'IPRES general scheme']],
        ['code' => 'IPRES_RC', 'sequence' => 111, 'kind' => 'deduction', 'method' => 'rate', 'base' => 'min(CONTRIBUTABLE, IPRES_RC_CEILING)', 'rate' => 'IPRES_RC_EMPLOYEE', 'conditionExpr' => 'EXECUTIVE', 'category' => 'social', 'organization' => 'IPRES', 'declarationLine' => 'ipres_executive', 'creditAccount' => '432', 'name' => ['fr' => 'IPRES cadres', 'en' => 'IPRES executives']],
        ['code' => 'IPM', 'sequence' => 115, 'kind' => 'deduction', 'method' => 'rate', 'base' => 'min(max(CONTRIBUTABLE, IPM_FLOOR), IPM_CEILING)', 'rate' => 'IPM_EMPLOYEE', 'conditionExpr' => 'IPM_EMPLOYEE > 0', 'category' => 'social', 'organization' => 'IPM', 'declarationLine' => 'ipm', 'creditAccount' => '433', 'name' => ['fr' => 'IPM (maladie)', 'en' => 'IPM (health)']],
        ['code' => 'IR', 'sequence' => 120, 'kind' => 'deduction', 'method' => 'formula', 'amount' => 'max(0, IR_GROSS - IR_FAMILY) / 12', 'category' => 'tax', 'organization' => 'DGID', 'declarationLine' => 'income_tax', 'creditAccount' => '447', 'name' => ['fr' => 'Impôt sur le revenu ({PARTS} parts)', 'en' => 'Income tax ({PARTS} parts)']],
        ['code' => 'TRIMF', 'sequence' => 125, 'kind' => 'deduction', 'method' => 'formula', 'amount' => "{$trimf} / 12", 'conditionExpr' => 'TAXABLE > 0', 'category' => 'tax', 'organization' => 'DGID', 'declarationLine' => 'trimf', 'creditAccount' => '447', 'name' => ['fr' => 'TRIMF', 'en' => 'TRIMF (minimum tax)']],
        ['code' => 'DEDUCTION', 'sequence' => 140, 'kind' => 'deduction', 'method' => 'input', 'category' => 'other', 'creditAccount' => '421', 'name' => ['fr' => 'Retenue', 'en' => 'Deduction']],
        ['code' => 'ADVANCE', 'sequence' => 145, 'kind' => 'deduction', 'method' => 'input', 'category' => 'other', 'creditAccount' => '421', 'name' => ['fr' => 'Remboursement d\'avance', 'en' => 'Advance repayment']],

        // ── Charges patronales ──────────────────────────────────────────
        ['code' => 'ER_IPRES_RG', 'sequence' => 200, 'base' => 'IPRES_RG_BASE', 'rate' => 'IPRES_RG_EMPLOYER', 'organization' => 'IPRES', 'declarationLine' => 'ipres_general', 'creditAccount' => '432', 'name' => ['fr' => 'IPRES régime général (patronale)', 'en' => 'IPRES general (employer)']] + $employerSocial,
        ['code' => 'ER_IPRES_RC', 'sequence' => 205, 'base' => 'IPRES_RC_BASE', 'rate' => 'IPRES_RC_EMPLOYER', 'conditionExpr' => 'EXECUTIVE', 'organization' => 'IPRES', 'declarationLine' => 'ipres_executive', 'creditAccount' => '432', 'name' => ['fr' => 'IPRES cadres (patronale)', 'en' => 'IPRES executives (employer)']] + $employerSocial,
        ['code' => 'ER_FAMILY', 'sequence' => 210, 'base' => 'min(CONTRIBUTABLE, CSS_CEILING)', 'rate' => 'FAMILY_RATE', 'organization' => 'CSS', 'declarationLine' => 'family', 'creditAccount' => '431', 'name' => ['fr' => 'Prestations familiales', 'en' => 'Family benefits']] + $employerSocial,
        ['code' => 'ER_ACCIDENT', 'sequence' => 220, 'base' => 'min(CONTRIBUTABLE, CSS_CEILING)', 'rate' => 'ACCIDENT_RATE', 'organization' => 'CSS', 'declarationLine' => 'accident', 'creditAccount' => '431', 'name' => ['fr' => 'Accidents du travail', 'en' => 'Work accidents']] + $employerSocial,
        ['code' => 'ER_IPM', 'sequence' => 230, 'base' => 'min(max(CONTRIBUTABLE, IPM_FLOOR), IPM_CEILING)', 'rate' => 'IPM_EMPLOYER', 'conditionExpr' => 'IPM_EMPLOYER > 0', 'organization' => 'IPM', 'declarationLine' => 'ipm', 'creditAccount' => '433', 'name' => ['fr' => 'IPM (patronale)', 'en' => 'IPM (employer)']] + $employerSocial,
        ['code' => 'ER_CFCE', 'sequence' => 250, 'kind' => 'employer', 'method' => 'rate', 'base' => 'TAXABLE', 'rate' => 'CFCE_RATE', 'category' => 'tax', 'organization' => 'DGID', 'declarationLine' => 'cfce', 'debitAccount' => '641', 'creditAccount' => '442', 'name' => ['fr' => 'CFCE', 'en' => 'CFCE (employer payroll tax)']],

        // ── Congés payés ────────────────────────────────────────────────
        ...$leave['rules'],

        // ── Solde de tout compte ────────────────────────────────────────
        ...$exit['rules'],
    ],

    'declarationLines' => [
        'ipres_general' => ['fr' => 'IPRES régime général', 'en' => 'IPRES general scheme'],
        'ipres_executive' => ['fr' => 'IPRES cadres', 'en' => 'IPRES executives'],
        'ipm' => ['fr' => 'IPM', 'en' => 'IPM'],
        'family' => ['fr' => 'Prestations familiales', 'en' => 'Family benefits'],
        'accident' => ['fr' => 'Accidents du travail', 'en' => 'Work accidents'],
        'income_tax' => ['fr' => 'IR retenu', 'en' => 'Income tax withheld'],
        'trimf' => ['fr' => 'TRIMF', 'en' => 'TRIMF'],
        'cfce' => ['fr' => 'CFCE', 'en' => 'CFCE'],
    ],
];
