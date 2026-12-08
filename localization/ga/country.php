<?php

/*
 * Pack pays : Gabon.
 *
 * - Référentiel comptable : SYSCOHADA révisé (OHADA).
 * - Registre du commerce : RCCM (Acte uniforme OHADA relatif au droit
 *   commercial général).
 * - Taux de TVA : source citée ci-dessous.
 * L'identifiant fiscal et son exemple sont à confirmer auprès de l'administration
 * fiscale du pays : le client peut en modifier le libellé sur sa fiche société.
 *
 * Source : PwC Worldwide Tax Summaries (taxsummaries.pwc.com, quick chart VAT et « Corporate – Other taxes ») — Gabon (18 %, taux réduits 10 % et 5 %).
 * Pas de pack de paie : le régime est créé vide, dans la devise du pays.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */

return [
    'code' => 'GA',
    'currency' => 'XAF',
    // Parité fixe du franc CFA avec l'euro (accords de coopération monétaire) :
    // taux proposé tant qu'aucun taux n'est saisi pour la date.
    'fixed_rates' => ['EUR' => 655.957],
    'language' => 'fr',
    'locale' => 'fr_GA',
    'framework' => 'syscohada',
    'phonePrefix' => '+241',

    'legal' => [
        'tradeRegister' => [
            'label' => ['fr' => 'RCCM', 'en' => 'Trade register (RCCM)'],
            'short' => 'RCCM',
        ],
        'taxId' => [
            'label' => ['fr' => 'Numéro d\'identification fiscale (NIF)', 'en' => 'Tax ID (NIF)'],
            'short' => 'NIF',
        ],
        'taxRegime' => [
            'label' => ['fr' => 'Régime d\'imposition', 'en' => 'Tax regime'],
            'placeholder' => ['fr' => 'Réel normal', 'en' => 'Standard regime'],
        ],
    ],

    // [libellé, taux, portée (sale|purchase|both), rôle ou numéro du compte]
    'taxes' => [
        [['fr' => 'TVA 18 % (ventes)', 'en' => 'VAT 18% (sales)'], 18.0, 'sale', 'vat_collected'],
        [['fr' => 'TVA 18 % (achats)', 'en' => 'VAT 18% (purchases)'], 18.0, 'purchase', 'vat_deductible'],
        [['fr' => 'TVA 10 % taux réduit (ventes)', 'en' => 'VAT 10% reduced rate (sales)'], 10.0, 'sale', 'vat_collected'],
        [['fr' => 'TVA 10 % taux réduit (achats)', 'en' => 'VAT 10% reduced rate (purchases)'], 10.0, 'purchase', 'vat_deductible'],
        [['fr' => 'TVA 5 % taux réduit (ventes)', 'en' => 'VAT 5% reduced rate (sales)'], 5.0, 'sale', 'vat_collected'],
        [['fr' => 'TVA 5 % taux réduit (achats)', 'en' => 'VAT 5% reduced rate (purchases)'], 5.0, 'purchase', 'vat_deductible'],
        [['fr' => 'Exonéré (0 %)', 'en' => 'Exempt (0%)'], 0.0, 'both', null],
    ],
];
