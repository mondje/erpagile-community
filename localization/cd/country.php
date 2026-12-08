<?php

/*
 * Pack pays : République démocratique du Congo.
 *
 * - Référentiel comptable : SYSCOHADA révisé (OHADA).
 * - Registre du commerce : RCCM (Acte uniforme OHADA relatif au droit
 *   commercial général).
 * - Taux de TVA : source citée ci-dessous.
 * L'identifiant fiscal et son exemple sont à confirmer auprès de l'administration
 * fiscale du pays : le client peut en modifier le libellé sur sa fiche société.
 *
 * Source : PwC Worldwide Tax Summaries (taxsummaries.pwc.com, quick chart VAT et « Corporate – Other taxes ») — DR Congo (16 %, taux réduit 1 % sur certains biens de première nécessité).
 * Pas de pack de paie : le régime est créé vide, dans la devise du pays.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */

return [
    'code' => 'CD',
    'currency' => 'CDF',
    'language' => 'fr',
    'locale' => 'fr_CD',
    'framework' => 'syscohada',
    'phonePrefix' => '+243',

    'legal' => [
        'tradeRegister' => [
            'label' => ['fr' => 'RCCM', 'en' => 'Trade register (RCCM)'],
            'short' => 'RCCM',
        ],
        'taxId' => [
            'label' => ['fr' => 'Numéro impôt (NIF)', 'en' => 'Tax number (NIF)'],
            'short' => 'NIF',
        ],
        'taxRegime' => [
            'label' => ['fr' => 'Régime d\'imposition', 'en' => 'Tax regime'],
            'placeholder' => ['fr' => 'Réel normal', 'en' => 'Standard regime'],
        ],
    ],

    // [libellé, taux, portée (sale|purchase|both), rôle ou numéro du compte]
    'taxes' => [
        [['fr' => 'TVA 16 % (ventes)', 'en' => 'VAT 16% (sales)'], 16.0, 'sale', 'vat_collected'],
        [['fr' => 'TVA 16 % (achats)', 'en' => 'VAT 16% (purchases)'], 16.0, 'purchase', 'vat_deductible'],
        [['fr' => 'TVA 1 % première nécessité (ventes)', 'en' => 'VAT 1% essential goods (sales)'], 1.0, 'sale', 'vat_collected'],
        [['fr' => 'TVA 1 % première nécessité (achats)', 'en' => 'VAT 1% essential goods (purchases)'], 1.0, 'purchase', 'vat_deductible'],
        [['fr' => 'Exonéré (0 %)', 'en' => 'Exempt (0%)'], 0.0, 'both', null],
    ],
];
