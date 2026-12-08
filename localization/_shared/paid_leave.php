<?php

/*
 * Congés payés : paramètres et rubriques communs aux packs de paie.
 *
 * Chaque pack l'appelle avec ses propres règles :
 *   $leave = (require __DIR__.'/../_shared/paid_leave.php')([
 *       'daysPerMonth' => 2.2,          // jours acquis par mois de service effectif
 *       'weekDays' => 6,                // unité de décompte : 5 ouvrés, 6 ouvrables, 7 calendaires
 *       'divisor' => 26,                // jours de cette unité dans un mois
 *       'fixed' => ['BASE', 'HOUSING'], // rubriques de salaire fixe suspendues pendant le congé
 *       'unit' => ['fr' => 'jours ouvrables', 'en' => 'working days'],
 *       'payAccount' => '6613',         // compte de l'allocation (congés payés)
 *   ]);
 *
 * Mécanisme (le moteur ne connaît que des variables) :
 * - LEAVE_ACQUIRED : jours acquis ce mois = jours par mois × présence ;
 * - pendant un congé, le salaire fixe des jours d'absence est retiré
 *   (LEAVE_ABSENCE) et remplacé par l'allocation de congé (LEAVE_PAY) :
 *   jours × la plus forte des deux bases, salaire fixe du mois ou moyenne
 *   mensuelle du brut imposable des douze derniers bulletins, ÷ le diviseur.
 *   L'allocation n'est ainsi jamais inférieure au salaire habituel.
 * Variables fournies par la paie : LEAVE_TAKEN (jours de congés payés
 * approuvés tombant dans la période, comptés dans l'unité du pays),
 * LEAVE_REF_TAXABLE et LEAVE_REF_MONTHS (brut imposable et nombre des
 * bulletins validés des douze mois précédents), LEAVE_BALANCE (solde avant
 * le bulletin).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */

return static function (array $o): array {
    $fixed = implode(' + ', $o['fixed']);
    $earning = ['kind' => 'earning', 'taxable' => true, 'contributable' => true, 'debitAccount' => '661'];
    $unitFr = $o['unit']['fr'];
    $unitEn = $o['unit']['en'];

    return [
        'parameters' => [
            ['code' => 'LEAVE_DAYS_PER_MONTH', 'value' => $o['daysPerMonth'], 'label' => ['fr' => "Congés payés : jours acquis par mois ({$unitFr})", 'en' => "Paid leave: days earned per month ({$unitEn})"]],
            ['code' => 'LEAVE_WEEK_DAYS', 'value' => $o['weekDays'], 'label' => ['fr' => 'Congés payés : jours décomptés par semaine (5 ouvrés, 6 ouvrables, 7 calendaires)', 'en' => 'Paid leave: days counted per week (5, 6 or 7)']],
            ['code' => 'LEAVE_DAY_DIVISOR', 'value' => $o['divisor'], 'label' => ['fr' => 'Congés payés : jours par mois pour la valeur d\'un jour', 'en' => 'Paid leave: days per month for the daily value']],
        ],
        'rules' => [
            ['code' => 'LEAVE_FIXED', 'sequence' => 34, 'kind' => 'info', 'method' => 'formula', 'printed' => false, 'amount' => $fixed,
                'name' => ['fr' => 'Salaire fixe du mois (congés)', 'en' => 'Monthly fixed pay (leave)']],
            ['code' => 'LEAVE_ABSENCE', 'sequence' => 35, 'method' => 'formula', 'conditionExpr' => 'LEAVE_TAKEN > 0',
                'amount' => '-LEAVE_FIXED * LEAVE_TAKEN / LEAVE_DAY_DIVISOR',
                'name' => ['fr' => 'Absence pour congés payés ({LEAVE_TAKEN} j)', 'en' => 'Paid leave absence ({LEAVE_TAKEN} days)']] + $earning,
            ['code' => 'LEAVE_PAY', 'sequence' => 36, 'method' => 'formula', 'conditionExpr' => 'LEAVE_TAKEN > 0',
                'amount' => 'max(LEAVE_REF_MONTHS > 0 ? LEAVE_REF_TAXABLE / LEAVE_REF_MONTHS : 0, LEAVE_FIXED) * LEAVE_TAKEN / LEAVE_DAY_DIVISOR',
                'name' => ['fr' => 'Allocation de congés payés ({LEAVE_TAKEN} j)', 'en' => 'Paid leave allowance ({LEAVE_TAKEN} days)'],
                'notes' => ['fr' => 'Jours de congé × la plus forte des deux bases (salaire fixe du mois, moyenne du brut imposable des 12 derniers bulletins) ÷ jours par mois.', 'en' => 'Leave days × the higher of the monthly fixed pay and the 12-month average taxable gross ÷ days per month.'],
                'debitAccount' => $o['payAccount'] ?? '661'] + $earning,
            ['code' => 'LEAVE_ACQUIRED', 'sequence' => 99, 'kind' => 'info', 'method' => 'formula', 'printed' => false,
                'amount' => 'LEAVE_DAYS_PER_MONTH * PRESENCE',
                'name' => ['fr' => 'Congés payés acquis ce mois', 'en' => 'Paid leave earned this month']],
        ],
    ];
};
