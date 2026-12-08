<?php

/*
 * Pack pays : Cameroun.
 *
 * - Référentiel comptable : SYSCOHADA révisé (OHADA).
 * - Registre du commerce : RCCM (Acte uniforme OHADA relatif au droit
 *   commercial général).
 * - Taux de TVA : source citée ci-dessous.
 * L'identifiant fiscal et son exemple sont à confirmer auprès de l'administration
 * fiscale du pays : le client peut en modifier le libellé sur sa fiche société.
 *
 * Source : PwC Worldwide Tax Summaries (taxsummaries.pwc.com, quick chart VAT et « Corporate – Other taxes ») — Cameroun (TVA 17,5 % + 10 % de centimes additionnels communaux = 19,25 % ; taux réduit 10 % depuis 2026).
 * Pas de pack de paie : le régime est créé vide, dans la devise du pays.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */

return [
    'code' => 'CM',
    'currency' => 'XAF',
    // Parité fixe du franc CFA avec l'euro (accords de coopération monétaire) :
    // taux proposé tant qu'aucun taux n'est saisi pour la date.
    'fixed_rates' => ['EUR' => 655.957],
    'language' => 'fr',
    'locale' => 'fr_CM',
    'framework' => 'syscohada',
    'phonePrefix' => '+237',

    'legal' => [
        'tradeRegister' => [
            'label' => ['fr' => 'RCCM', 'en' => 'Trade register (RCCM)'],
            'short' => 'RCCM',
        ],
        'taxId' => [
            'label' => ['fr' => 'Numéro d\'identifiant unique (NIU)', 'en' => 'Taxpayer ID (NIU)'],
            'short' => 'NIU',
        ],
        'taxRegime' => [
            'label' => ['fr' => 'Régime d\'imposition', 'en' => 'Tax regime'],
            'placeholder' => ['fr' => 'Réel normal', 'en' => 'Standard regime'],
        ],
    ],

    // [libellé, taux, portée (sale|purchase|both), rôle ou numéro du compte]
    'taxes' => [
        [['fr' => 'TVA 19,25 % (ventes)', 'en' => 'VAT 19.25% (sales)'], 19.25, 'sale', 'vat_collected'],
        [['fr' => 'TVA 19,25 % (achats)', 'en' => 'VAT 19.25% (purchases)'], 19.25, 'purchase', 'vat_deductible'],
        [['fr' => 'TVA 10 % logement social (ventes)', 'en' => 'VAT 10% social housing (sales)'], 10.0, 'sale', 'vat_collected'],
        [['fr' => 'TVA 10 % logement social (achats)', 'en' => 'VAT 10% social housing (purchases)'], 10.0, 'purchase', 'vat_deductible'],
        [['fr' => 'Exonéré (0 %)', 'en' => 'Exempt (0%)'], 0.0, 'both', null],
    ],
];
