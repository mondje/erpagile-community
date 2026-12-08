<?php

/*
 * Pack pays : Sénégal.
 *
 * - TVA : 18 % (taux normal), 10 % pour les prestations d'hébergement et de
 *   restauration des établissements de tourisme agréés.
 * - Identifiants : RCCM (Acte uniforme OHADA) et NINEA (numéro
 *   d'identification national des entreprises et associations, DGID / ANSD).
 * - Référentiel comptable : SYSCOHADA révisé.
 *
 * Sources : PwC Tax Summaries, Senegal — Other taxes (TVA 18 %, 10 % tourisme).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */

return [
    'code' => 'SN',
    'currency' => 'XOF',
    // Parité fixe du franc CFA avec l'euro (accords de coopération monétaire) :
    // taux proposé tant qu'aucun taux n'est saisi pour la date.
    'fixed_rates' => ['EUR' => 655.957],
    'language' => 'fr',
    'locale' => 'fr_SN',
    'framework' => 'syscohada',
    'phonePrefix' => '+221',

    'legal' => [
        'tradeRegister' => [
            'label' => ['fr' => 'RCCM', 'en' => 'Trade register (RCCM)'],
            'short' => 'RCCM',
            'placeholder' => 'SN-DKR-2024-B-12345',
        ],
        'taxId' => [
            'label' => ['fr' => 'NINEA', 'en' => 'Business ID (NINEA)'],
            'short' => 'NINEA',
            'placeholder' => '007654321 2G3',
        ],
        'taxRegime' => [
            'label' => ['fr' => 'Régime d\'imposition', 'en' => 'Tax regime'],
            'placeholder' => ['fr' => 'Réel normal', 'en' => 'Standard regime'],
        ],
    ],

    'taxes' => [
        [['fr' => 'TVA 18 % (ventes)', 'en' => 'VAT 18% (sales)'], 18.0, 'sale', 'vat_collected'],
        [['fr' => 'TVA 18 % (achats)', 'en' => 'VAT 18% (purchases)'], 18.0, 'purchase', 'vat_deductible'],
        [['fr' => 'TVA 10 % tourisme (ventes)', 'en' => 'VAT 10% tourism (sales)'], 10.0, 'sale', 'vat_collected'],
        [['fr' => 'TVA 10 % tourisme (achats)', 'en' => 'VAT 10% tourism (purchases)'], 10.0, 'purchase', 'vat_deductible'],
        [['fr' => 'Exonéré (0 %)', 'en' => 'Exempt (0%)'], 0.0, 'both', null],
    ],
];
