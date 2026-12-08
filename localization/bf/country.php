<?php

/*
 * Pack pays : Burkina Faso.
 *
 * - Référentiel comptable : SYSCOHADA révisé (OHADA).
 * - Registre du commerce : RCCM (Acte uniforme OHADA relatif au droit
 *   commercial général).
 * - Taux de TVA : source citée ci-dessous.
 * L'identifiant fiscal et son exemple sont à confirmer auprès de l'administration
 * fiscale du pays : le client peut en modifier le libellé sur sa fiche société.
 *
 * Source : PwC, VAT and indirect taxes in Africa (pwc.co.za/en/publications/vat-in-africa) — Burkina Faso.
 * Pas de pack de paie : le régime est créé vide, dans la devise du pays.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */

return [
    'code' => 'BF',
    'currency' => 'XOF',
    // Parité fixe du franc CFA avec l'euro (accords de coopération monétaire) :
    // taux proposé tant qu'aucun taux n'est saisi pour la date.
    'fixed_rates' => ['EUR' => 655.957],
    'language' => 'fr',
    'locale' => 'fr_BF',
    'framework' => 'syscohada',
    'phonePrefix' => '+226',

    'legal' => [
        'tradeRegister' => [
            'label' => ['fr' => 'RCCM', 'en' => 'Trade register (RCCM)'],
            'short' => 'RCCM',
        ],
        'taxId' => [
            'label' => ['fr' => 'Identifiant financier unique (IFU)', 'en' => 'Single financial ID (IFU)'],
            'short' => 'IFU',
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
        [['fr' => 'TVA 10 % hôtellerie et restauration (ventes)', 'en' => 'VAT 10% hotels and restaurants (sales)'], 10.0, 'sale', 'vat_collected'],
        [['fr' => 'TVA 10 % hôtellerie et restauration (achats)', 'en' => 'VAT 10% hotels and restaurants (purchases)'], 10.0, 'purchase', 'vat_deductible'],
        [['fr' => 'Exonéré (0 %)', 'en' => 'Exempt (0%)'], 0.0, 'both', null],
    ],
];
