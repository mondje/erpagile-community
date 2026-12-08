<?php

/*
 * Solde de tout compte : paramètres et rubriques communs aux packs de paie.
 * À utiliser avec paid_leave.php (LEAVE_FIXED, LEAVE_DAY_DIVISOR).
 *
 *   $exit = (require __DIR__.'/../_shared/exit_settlement.php')([
 *       'minYears' => 1,                         // ancienneté ouvrant droit à l'indemnité de licenciement
 *       'tiers' => [[5, 30], [10, 35], [null, 40]], // % du salaire mensuel moyen par année, jusqu'à N ans
 *       'severanceAccount' => '6614',
 *       'leaveAccount' => '6613',
 *   ]);
 *
 * Rubriques, au mois de sortie (date de sortie du dossier du personnel) :
 * - EXIT_NOTICE_PAY : préavis non effectué payé = salaire fixe mensuel ×
 *   mois saisis sur la fiche de paie ;
 * - SEVERANCE : indemnité de licenciement (motif « licenciement », hors faute
 *   lourde) = salaire mensuel moyen des douze derniers bulletins × somme des
 *   pourcentages par année d'ancienneté (fractions d'année au prorata) ;
 *   non soumise à l'impôt ni aux cotisations, dans la limite légale : à
 *   confirmer localement ;
 * - LEAVE_SETTLED / LEAVE_SETTLEMENT_PAY : jours de congés restant dus,
 *   payés comme l'allocation de congés et retirés du compteur.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */

return static function (array $o): array {
    $earning = ['kind' => 'earning', 'taxable' => true, 'contributable' => true];

    $parameters = [
        ['code' => 'SEVERANCE_MIN_YEARS', 'value' => $o['minYears'], 'label' => ['fr' => 'Indemnité de licenciement : ancienneté minimale (ans)', 'en' => 'Severance: minimum service (years)']],
    ];
    $terms = [];
    $previous = '0';
    foreach (array_values($o['tiers']) as $i => [$upTo, $rate]) {
        $n = $i + 1;
        $parameters[] = ['code' => "SEVERANCE_RATE_{$n}", 'value' => $rate, 'label' => [
            'fr' => null === $upTo ? 'Indemnité de licenciement : % par année au-delà' : "Indemnité de licenciement : % par année jusqu'à {$upTo} ans",
            'en' => null === $upTo ? 'Severance: % per year beyond' : "Severance: % per year up to {$upTo} years",
        ]];
        if (null === $upTo) {
            $terms[] = "SEVERANCE_RATE_{$n} * max(0, EXIT_SENIORITY - {$previous})";
            break;
        }
        $parameters[] = ['code' => "SEVERANCE_UPTO_{$n}", 'value' => $upTo, 'label' => ['fr' => "Indemnité de licenciement : fin de la tranche {$n} (ans)", 'en' => "Severance: end of bracket {$n} (years)"]];
        $terms[] = "SEVERANCE_RATE_{$n} * max(0, min(EXIT_SENIORITY, SEVERANCE_UPTO_{$n}) - {$previous})";
        $previous = "SEVERANCE_UPTO_{$n}";
    }
    $average = '(REF_MONTHS > 0 ? REF_GROSS / REF_MONTHS : EXIT_MONTHLY_FIXED)';

    return [
        'parameters' => $parameters,
        'rules' => [
            ['code' => 'EXIT_NOTICE_PAY', 'sequence' => 37, 'method' => 'formula', 'conditionExpr' => 'EXIT and EXIT_NOTICE_MONTHS > 0',
                'amount' => 'EXIT_MONTHLY_FIXED * EXIT_NOTICE_MONTHS', 'debitAccount' => $o['severanceAccount'],
                'name' => ['fr' => 'Indemnité compensatrice de préavis ({EXIT_NOTICE_MONTHS} mois)', 'en' => 'Pay in lieu of notice ({EXIT_NOTICE_MONTHS} months)']] + $earning,
            ['code' => 'SEVERANCE', 'sequence' => 38, 'method' => 'formula', 'conditionExpr' => 'EXIT_DISMISSAL and EXIT_SENIORITY >= SEVERANCE_MIN_YEARS',
                'amount' => "{$average} * (".implode(' + ', $terms).') / 100',
                'taxable' => false, 'contributable' => false, 'debitAccount' => $o['severanceAccount'],
                'name' => ['fr' => 'Indemnité de licenciement ({EXIT_SENIORITY} ans)', 'en' => 'Severance pay ({EXIT_SENIORITY} years)'],
                'notes' => ['fr' => 'Salaire mensuel moyen des 12 derniers mois × % par année d\'ancienneté. Exonération fiscale et sociale à confirmer localement.', 'en' => '12-month average monthly pay × % per year of service. Tax and social exemption to be confirmed locally.']] + $earning,
            ['code' => 'LEAVE_SETTLED', 'sequence' => 99, 'kind' => 'info', 'method' => 'formula', 'printed' => false,
                'amount' => 'EXIT ? max(0, LEAVE_BALANCE + LEAVE_ACQUIRED - LEAVE_TAKEN) : 0',
                'name' => ['fr' => 'Congés restant dus au départ (jours)', 'en' => 'Leave days due on leaving']],
            ['code' => 'LEAVE_SETTLEMENT_PAY', 'sequence' => 99, 'method' => 'formula', 'conditionExpr' => 'LEAVE_SETTLED > 0',
                'amount' => 'max(LEAVE_REF_MONTHS > 0 ? LEAVE_REF_TAXABLE / LEAVE_REF_MONTHS : 0, LEAVE_FIXED) * LEAVE_SETTLED / LEAVE_DAY_DIVISOR',
                'debitAccount' => $o['leaveAccount'],
                'name' => ['fr' => 'Indemnité compensatrice de congés payés ({LEAVE_SETTLED} j)', 'en' => 'Pay in lieu of leave ({LEAVE_SETTLED} days)']] + $earning,
        ],
    ];
};
