<?php

/*
 * Pack pays : Guinée.
 *
 * - Référentiel comptable : SYSCOHADA révisé (OHADA).
 * - Registre du commerce : RCCM (Acte uniforme OHADA relatif au droit
 *   commercial général).
 * - Taux de TVA : source citée ci-dessous.
 * L'identifiant fiscal et son exemple sont à confirmer auprès de l'administration
 * fiscale du pays : le client peut en modifier le libellé sur sa fiche société.
 *
 * Source : PwC, VAT and indirect taxes in Africa (pwc.co.za/en/publications/vat-in-africa) — Guinea (taux unique 18 %).
 * Pas de pack de paie : le régime est créé vide, dans la devise du pays.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */

return [
    'code' => 'GN',
    'currency' => 'GNF',
    'language' => 'fr',
    'locale' => 'fr_GN',
    'framework' => 'syscohada',
    'phonePrefix' => '+224',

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
        [['fr' => 'Exonéré (0 %)', 'en' => 'Exempt (0%)'], 0.0, 'both', null],
    ],
];
