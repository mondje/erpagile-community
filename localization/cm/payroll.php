<?php

/*
 * Pack Cameroun — paie.
 *
 * CNSS (CLEISS, au 1er janvier 2024) :
 * - pensions vieillesse, invalidité, décès : 4,2 % salarié et 4,2 % employeur,
 *   plafond mensuel 750 000 FCFA ;
 * - prestations familiales : 7 % employeur (régime général ; 5,65 % agricole,
 *   3,7 % enseignement privé), plafond 750 000 FCFA ;
 * - accidents du travail : 1,75 %, 2,5 % ou 5 % employeur selon le risque,
 *   sur la totalité du salaire.
 * IRPP (PwC Tax Summaries) : abattement de 30 % pour frais professionnels,
 * déduction de la cotisation de retraite salariale et d'un abattement annuel
 * de 500 000 FCFA ; barème annuel 10 % jusqu'à 2 000 000, 15 % jusqu'à
 * 3 000 000, 25 % jusqu'à 5 000 000, 35 % au-delà, majoré de 10 % de
 * centimes additionnels communaux (CAC) ; salaires inférieurs à 62 000 FCFA
 * exonérés.
 * Crédit foncier (CFC) : 1 % salarié, 1,5 % employeur ; Fonds national de
 * l'emploi (FNE) : 1 % employeur (2,5 % au total à la charge de l'employeur,
 * PwC). Redevance audiovisuelle (RAV, 13 000 FCFA au-delà de 1 000 000) et
 * taxe de développement local (TDL, 3 000 à 30 000 FCFA par an) par tranches.
 * SMIG : 60 000 FCFA par mois hors secteur agricole (décret 2023/00338/PM).
 *
 * À faire confirmer par un expert-comptable camerounais avant la première
 * paie : les tranches intermédiaires de la RAV et de la TDL (seules leurs
 * bornes extrêmes sont confirmées par les sources), le régime des indemnités
 * (logement, transport) dans les assiettes, le taux d'accidents du travail de
 * l'entreprise.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */

$earning = ['kind' => 'earning', 'taxable' => true, 'contributable' => true, 'debitAccount' => '661'];
$employerSocial = ['kind' => 'employer', 'method' => 'rate', 'category' => 'social', 'organization' => 'CNSS', 'debitAccount' => '664', 'creditAccount' => '431'];
$employerTax = ['kind' => 'employer', 'method' => 'rate', 'category' => 'tax', 'organization' => 'DGI', 'debitAccount' => '641', 'creditAccount' => '442', 'base' => 'TAXABLE'];
$cnssBase = 'min(CONTRIBUTABLE, CNSS_CEILING)';

// Montant mensuel par tranche de salaire : [jusqu'à (inclus), montant], dernier montant au-delà.
$bands = static function (string $variable, array $bands, int $beyond): string {
    $expression = (string) $beyond;
    foreach (array_reverse($bands) as [$upTo, $amount]) {
        $expression = "({$variable} <= {$upTo} ? {$amount} : {$expression})";
    }

    return $expression;
};

// RAV mensuelle selon le salaire brut.
$rav = $bands('GROSS', [[50000, 0], [100000, 750], [200000, 1950], [300000, 3250], [400000, 4550], [500000, 5850], [600000, 7150], [700000, 8450], [800000, 9750], [900000, 11050], [1000000, 12350]], 13000);
// TDL annuelle selon le salaire de base mensuel, retenue par douzième.
$tdl = $bands('BASE', [[62000, 0], [75000, 3000], [100000, 6000], [125000, 9000], [150000, 12000], [200000, 15000], [250000, 18000], [500000, 24000]], 30000);

// Congés payés — Code du travail, art. 89 (un jour et demi ouvrable par mois de service effectif).
$leave = (require __DIR__.'/../_shared/paid_leave.php')([
    'daysPerMonth' => 1.5,
    'weekDays' => 6,
    'divisor' => 26,
    'fixed' => ['BASE', 'HOUSING', 'ALLOWANCE'],
    'unit' => ['fr' => 'jours ouvrables', 'en' => 'working days'],
    'payAccount' => '6613',
]);

// Solde de tout compte — indemnité de licenciement : arrêté 016/MTPS/SG/CJ du 26 mai 1993 (20 % à 40 % par tranche de cinq ans ; deux ans d'ancienneté).
$exit = (require __DIR__.'/../_shared/exit_settlement.php')([
    'minYears' => 2,
    'tiers' => [[5, 20], [10, 25], [15, 30], [20, 35], [null, 40]],
    'severanceAccount' => '6614',
    'leaveAccount' => '6613',
]);

return [
    'name' => ['fr' => 'Cameroun — paie 2026', 'en' => 'Cameroon — payroll 2026'],
    'currency' => 'XAF',
    'decimals' => 0,
    'incomeTaxLabel' => ['fr' => 'IRPP', 'en' => 'Income tax (IRPP)'],
    'socialLabel' => ['fr' => 'CNSS', 'en' => 'CNSS'],
    'netAccount' => '422',
    'journalCode' => 'SAL',

    'parameters' => [
        ['code' => 'SMIG', 'value' => 60000, 'label' => ['fr' => 'SMIG mensuel (hors secteur agricole)', 'en' => 'Monthly minimum wage (non-agricultural)']],
        ['code' => 'CNSS_CEILING', 'value' => 750000, 'label' => ['fr' => 'Plafond CNSS', 'en' => 'CNSS ceiling']],
        ['code' => 'PENSION_EMPLOYEE_RATE', 'value' => 4.2, 'label' => ['fr' => 'Pension, part salariale %', 'en' => 'Pension, employee %']],
        ['code' => 'PENSION_EMPLOYER_RATE', 'value' => 4.2, 'label' => ['fr' => 'Pension, part patronale %', 'en' => 'Pension, employer %']],
        ['code' => 'FAMILY_RATE', 'value' => 7, 'label' => ['fr' => 'Prestations familiales % (7 régime général, 5,65 agricole, 3,7 enseignement privé)', 'en' => 'Family benefits % (7 general, 5.65 agriculture, 3.7 private education)']],
        ['code' => 'ACCIDENT_RATE', 'value' => 1.75, 'label' => ['fr' => 'Accidents du travail % (1,75, 2,5 ou 5 selon le risque)', 'en' => 'Work accidents % (1.75, 2.5 or 5 by risk)']],
        ['code' => 'PROFESSIONAL_ALLOWANCE', 'value' => 30, 'label' => ['fr' => 'IRPP : abattement pour frais professionnels %', 'en' => 'IRPP: professional expenses allowance %']],
        ['code' => 'ANNUAL_ALLOWANCE', 'value' => 500000, 'label' => ['fr' => 'IRPP : abattement annuel', 'en' => 'IRPP: annual allowance']],
        ['code' => 'IRPP_EXEMPTION', 'value' => 62000, 'label' => ['fr' => 'IRPP : salaire mensuel en dessous duquel il n\'est pas dû', 'en' => 'IRPP: monthly salary below which it is not due']],
        ['code' => 'CAC_RATE', 'value' => 10, 'label' => ['fr' => 'Centimes additionnels communaux % de l\'IRPP', 'en' => 'Council surtax % of IRPP']],
        ['code' => 'CFC_EMPLOYEE_RATE', 'value' => 1, 'label' => ['fr' => 'Crédit foncier, part salariale %', 'en' => 'Housing fund (CFC), employee %']],
        ['code' => 'CFC_EMPLOYER_RATE', 'value' => 1.5, 'label' => ['fr' => 'Crédit foncier, part patronale %', 'en' => 'Housing fund (CFC), employer %']],
        ['code' => 'FNE_RATE', 'value' => 1, 'label' => ['fr' => 'Fonds national de l\'emploi %', 'en' => 'National employment fund (FNE) %']],
        ...$leave['parameters'],
        ...$exit['parameters'],
    ],

    'rules' => [
        // ── Gains ───────────────────────────────────────────────────────
        ['code' => 'BASE', 'sequence' => 10, 'method' => 'fixed', 'amount' => 'BASE_SALARY', 'name' => ['fr' => 'Salaire de base', 'en' => 'Base salary']] + $earning,
        ['code' => 'HOUSING', 'sequence' => 20, 'method' => 'fixed', 'amount' => 'HOUSING', 'name' => ['fr' => 'Indemnité de logement', 'en' => 'Housing allowance']] + $earning,
        ['code' => 'TRANSPORT', 'sequence' => 25, 'method' => 'fixed', 'amount' => 'TRANSPORT', 'name' => ['fr' => 'Indemnité de transport', 'en' => 'Transport allowance']] + $earning,
        ['code' => 'ALLOWANCE', 'sequence' => 30, 'method' => 'fixed', 'amount' => 'OTHER_ALLOWANCE', 'name' => ['fr' => 'Autres indemnités', 'en' => 'Other allowances']] + $earning,
        ['code' => 'BONUS', 'sequence' => 40, 'method' => 'input', 'name' => ['fr' => 'Prime imposable', 'en' => 'Taxable bonus']] + $earning,
        ['code' => 'OVERTIME', 'sequence' => 41, 'method' => 'input', 'name' => ['fr' => 'Heures supplémentaires', 'en' => 'Overtime']] + $earning,
        ['code' => 'EXEMPT', 'sequence' => 45, 'method' => 'input', 'taxable' => false, 'contributable' => false, 'name' => ['fr' => 'Indemnité non imposable', 'en' => 'Non-taxable allowance']] + $earning,

        // ── Retenues salariales ─────────────────────────────────────────
        ['code' => 'CNSS_PENSION', 'sequence' => 100, 'kind' => 'deduction', 'method' => 'rate', 'base' => $cnssBase, 'rate' => 'PENSION_EMPLOYEE_RATE', 'category' => 'social', 'organization' => 'CNSS', 'declarationLine' => 'pension', 'creditAccount' => '431', 'name' => ['fr' => 'CNSS pension vieillesse', 'en' => 'CNSS pension']],
        ['code' => 'IRPP_BASE', 'sequence' => 105, 'kind' => 'info', 'method' => 'formula', 'printed' => false,
            'amount' => 'max(0, TAXABLE * 12 * (100 - PROFESSIONAL_ALLOWANCE) / 100 - CNSS_PENSION * 12 - ANNUAL_ALLOWANCE)',
            'name' => ['fr' => 'Revenu annuel imposable', 'en' => 'Annual taxable income']],
        ['code' => 'IRPP_ANNUAL', 'sequence' => 106, 'kind' => 'info', 'method' => 'scale', 'base' => 'IRPP_BASE', 'printed' => false,
            'scale' => [[2000000, 10], [3000000, 15], [5000000, 25], [null, 35]],
            'name' => ['fr' => 'IRPP annuel (barème)', 'en' => 'Annual IRPP (scale)']],
        ['code' => 'IRPP', 'sequence' => 110, 'kind' => 'deduction', 'method' => 'formula', 'amount' => 'IRPP_ANNUAL / 12', 'conditionExpr' => 'TAXABLE >= IRPP_EXEMPTION', 'category' => 'tax', 'organization' => 'DGI', 'declarationLine' => 'income_tax', 'creditAccount' => '447', 'name' => ['fr' => 'IRPP', 'en' => 'Income tax (IRPP)']],
        ['code' => 'CAC', 'sequence' => 111, 'kind' => 'deduction', 'method' => 'rate', 'base' => 'IRPP', 'rate' => 'CAC_RATE', 'conditionExpr' => 'TAXABLE >= IRPP_EXEMPTION', 'category' => 'tax', 'organization' => 'DGI', 'declarationLine' => 'income_tax', 'creditAccount' => '447', 'name' => ['fr' => 'Centimes additionnels communaux', 'en' => 'Council surtax (CAC)']],
        ['code' => 'CFC', 'sequence' => 115, 'kind' => 'deduction', 'method' => 'rate', 'base' => 'TAXABLE', 'rate' => 'CFC_EMPLOYEE_RATE', 'category' => 'tax', 'organization' => 'DGI', 'declarationLine' => 'cfc', 'creditAccount' => '447', 'name' => ['fr' => 'Crédit foncier (part salariale)', 'en' => 'Housing fund (employee)']],
        ['code' => 'RAV', 'sequence' => 120, 'kind' => 'deduction', 'method' => 'formula', 'amount' => $rav, 'category' => 'tax', 'organization' => 'DGI', 'declarationLine' => 'rav', 'creditAccount' => '447', 'name' => ['fr' => 'Redevance audiovisuelle', 'en' => 'Audiovisual levy (RAV)']],
        ['code' => 'TDL', 'sequence' => 125, 'kind' => 'deduction', 'method' => 'formula', 'amount' => "{$tdl} / 12", 'category' => 'tax', 'organization' => 'Commune', 'declarationLine' => 'tdl', 'creditAccount' => '447', 'name' => ['fr' => 'Taxe de développement local', 'en' => 'Local development tax (TDL)']],
        ['code' => 'DEDUCTION', 'sequence' => 140, 'kind' => 'deduction', 'method' => 'input', 'category' => 'other', 'creditAccount' => '421', 'name' => ['fr' => 'Retenue', 'en' => 'Deduction']],
        ['code' => 'ADVANCE', 'sequence' => 145, 'kind' => 'deduction', 'method' => 'input', 'category' => 'other', 'creditAccount' => '421', 'name' => ['fr' => 'Remboursement d\'avance', 'en' => 'Advance repayment']],

        // ── Charges patronales ──────────────────────────────────────────
        ['code' => 'ER_PENSION', 'sequence' => 200, 'base' => 'CNSS_PENSION_BASE', 'rate' => 'PENSION_EMPLOYER_RATE', 'declarationLine' => 'pension', 'name' => ['fr' => 'CNSS pension (patronale)', 'en' => 'CNSS pension (employer)']] + $employerSocial,
        ['code' => 'ER_FAMILY', 'sequence' => 210, 'base' => $cnssBase, 'rate' => 'FAMILY_RATE', 'declarationLine' => 'family', 'name' => ['fr' => 'Prestations familiales', 'en' => 'Family benefits']] + $employerSocial,
        ['code' => 'ER_ACCIDENT', 'sequence' => 220, 'base' => 'CONTRIBUTABLE', 'rate' => 'ACCIDENT_RATE', 'declarationLine' => 'accident', 'name' => ['fr' => 'Accidents du travail', 'en' => 'Work accidents']] + $employerSocial,
        ['code' => 'ER_CFC', 'sequence' => 250, 'rate' => 'CFC_EMPLOYER_RATE', 'declarationLine' => 'cfc', 'name' => ['fr' => 'Crédit foncier (patronale)', 'en' => 'Housing fund (employer)']] + $employerTax,
        ['code' => 'ER_FNE', 'sequence' => 260, 'rate' => 'FNE_RATE', 'declarationLine' => 'fne', 'name' => ['fr' => 'Fonds national de l\'emploi', 'en' => 'National employment fund']] + $employerTax,

        // ── Congés payés ────────────────────────────────────────────────
        ...$leave['rules'],

        // ── Solde de tout compte ────────────────────────────────────────
        ...$exit['rules'],
    ],

    'declarationLines' => [
        'pension' => ['fr' => 'Pensions vieillesse', 'en' => 'Pension'],
        'family' => ['fr' => 'Prestations familiales', 'en' => 'Family benefits'],
        'accident' => ['fr' => 'Accidents du travail', 'en' => 'Work accidents'],
        'income_tax' => ['fr' => 'IRPP et CAC retenus', 'en' => 'IRPP and CAC withheld'],
        'cfc' => ['fr' => 'Crédit foncier', 'en' => 'Housing fund'],
        'fne' => ['fr' => 'Fonds national de l\'emploi', 'en' => 'National employment fund'],
        'rav' => ['fr' => 'Redevance audiovisuelle', 'en' => 'Audiovisual levy'],
        'tdl' => ['fr' => 'Taxe de développement local', 'en' => 'Local development tax'],
    ],
];
