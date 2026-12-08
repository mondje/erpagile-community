<?php

/*
 * Pack pays : Congo.
 *
 * - Référentiel comptable : SYSCOHADA révisé (OHADA).
 * - Registre du commerce : RCCM (Acte uniforme OHADA relatif au droit
 *   commercial général).
 * - Taux de TVA : source citée ci-dessous.
 * L'identifiant fiscal et son exemple sont à confirmer auprès de l'administration
 * fiscale du pays : le client peut en modifier le libellé sur sa fiche société.
 *
 * Source : PwC Worldwide Tax Summaries (taxsummaries.pwc.com, quick chart VAT et « Corporate – Other taxes ») — Republic of Congo (TVA 18 % + surtaxe de 5 % de la TVA = 18,9 %, surtaxe non déductible ; taux réduit 5 %).
 * Pas de pack de paie : le régime est créé vide, dans la devise du pays.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */

return [
    'code' => 'CG',
    'currency' => 'XAF',
    // Parité fixe du franc CFA avec l'euro (accords de coopération monétaire) :
    // taux proposé tant qu'aucun taux n'est saisi pour la date.
    'fixed_rates' => ['EUR' => 655.957],
    'language' => 'fr',
    'locale' => 'fr_CG',
    'framework' => 'syscohada',
    'phonePrefix' => '+242',

    'legal' => [
        'tradeRegister' => [
            'label' => ['fr' => 'RCCM', 'en' => 'Trade register (RCCM)'],
            'short' => 'RCCM',
        ],
        'taxId' => [
            'label' => ['fr' => 'Numéro d\'identification unique (NIU)', 'en' => 'Taxpayer ID (NIU)'],
            'short' => 'NIU',
        ],
        'taxRegime' => [
            'label' => ['fr' => 'Régime d\'imposition', 'en' => 'Tax regime'],
            'placeholder' => ['fr' => 'Réel normal', 'en' => 'Standard regime'],
        ],
    ],

    // [libellé, taux, portée (sale|purchase|both), rôle ou numéro du compte]
    'taxes' => [
        [['fr' => 'TVA 18,9 % (ventes, surtaxe comprise)', 'en' => 'VAT 18.9% (sales, surtax included)'], 18.9, 'sale', 'vat_collected'],
        // La surtaxe de 5 % de la TVA n'est pas déductible : seuls 18 % se récupèrent.
        [['fr' => 'TVA 18 % (achats, part déductible)', 'en' => 'VAT 18% (purchases, deductible part)'], 18.0, 'purchase', 'vat_deductible'],
        [['fr' => 'TVA 5 % taux réduit (ventes)', 'en' => 'VAT 5% reduced rate (sales)'], 5.0, 'sale', 'vat_collected'],
        [['fr' => 'TVA 5 % taux réduit (achats)', 'en' => 'VAT 5% reduced rate (purchases)'], 5.0, 'purchase', 'vat_deductible'],
        [['fr' => 'Exonéré (0 %)', 'en' => 'Exempt (0%)'], 0.0, 'both', null],
    ],
];
