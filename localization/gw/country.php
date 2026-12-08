<?php

/*
 * Pack pays : Guinée-Bissau.
 *
 * - Référentiel comptable : SYSCOHADA révisé (OHADA).
 * - Registre du commerce : RCCM (Acte uniforme OHADA relatif au droit
 *   commercial général).
 * - Taux de TVA : source citée ci-dessous.
 * L'identifiant fiscal et son exemple sont à confirmer auprès de l'administration
 * fiscale du pays : le client peut en modifier le libellé sur sa fiche société.
 *
 * Source : VATupdate, Guinea-Bissau VAT implementation (TVA en vigueur depuis le 1er janvier 2025 : 19 %, taux réduit 10 %).
 * Pas de pack de paie : le régime est créé vide, dans la devise du pays.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */

return [
    'code' => 'GW',
    'currency' => 'XOF',
    // Parité fixe du franc CFA avec l'euro (accords de coopération monétaire) :
    // taux proposé tant qu'aucun taux n'est saisi pour la date.
    'fixed_rates' => ['EUR' => 655.957],
    'language' => 'fr',
    'locale' => 'fr_GW',
    'framework' => 'syscohada',
    'phonePrefix' => '+245',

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
        [['fr' => 'TVA 19 % (ventes)', 'en' => 'VAT 19% (sales)'], 19.0, 'sale', 'vat_collected'],
        [['fr' => 'TVA 19 % (achats)', 'en' => 'VAT 19% (purchases)'], 19.0, 'purchase', 'vat_deductible'],
        [['fr' => 'TVA 10 % taux réduit (ventes)', 'en' => 'VAT 10% reduced rate (sales)'], 10.0, 'sale', 'vat_collected'],
        [['fr' => 'TVA 10 % taux réduit (achats)', 'en' => 'VAT 10% reduced rate (purchases)'], 10.0, 'purchase', 'vat_deductible'],
        [['fr' => 'Exonéré (0 %)', 'en' => 'Exempt (0%)'], 0.0, 'both', null],
    ],
];
