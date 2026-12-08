<?php

/*
 * Pack pays : France.
 *
 * - Référentiel comptable : plan comptable général (PCG, ANC n° 2014-03).
 * - TVA : 20 % (normal), 10 % (intermédiaire), 5,5 % (réduit), 2,1 %
 *   (particulier) — Code général des impôts, art. 278 et suivants.
 * - Identifiants imprimés sur les factures : SIREN et ville du greffe (RCS),
 *   numéro de TVA intracommunautaire (Code de commerce art. R123-237, CGI
 *   art. 242 nonies A de l'annexe II).
 * - Paie : non fournie (régime de paie à configurer, ou pack à venir).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */

return [
    'code' => 'FR',
    'currency' => 'EUR',
    'language' => 'fr',
    'locale' => 'fr_FR',
    'framework' => 'pcg',
    'phonePrefix' => '+33',

    'legal' => [
        'tradeRegister' => [
            'label' => ['fr' => 'SIREN et RCS', 'en' => 'SIREN and trade register (RCS)'],
            'short' => 'RCS',
            'placeholder' => 'Paris 123 456 789',
        ],
        'taxId' => [
            'label' => ['fr' => 'N° de TVA intracommunautaire', 'en' => 'EU VAT number'],
            'short' => 'TVA',
            'placeholder' => 'FR12 123456789',
        ],
        'taxRegime' => [
            'label' => ['fr' => 'Régime de TVA', 'en' => 'VAT regime'],
            'placeholder' => ['fr' => 'Réel normal', 'en' => 'Standard regime'],
        ],
    ],

    'taxes' => [
        [['fr' => 'TVA 20 % (ventes)', 'en' => 'VAT 20% (sales)'], 20.0, 'sale', 'vat_collected'],
        [['fr' => 'TVA 20 % (achats)', 'en' => 'VAT 20% (purchases)'], 20.0, 'purchase', 'vat_deductible'],
        [['fr' => 'TVA 10 % (ventes)', 'en' => 'VAT 10% (sales)'], 10.0, 'sale', 'vat_collected'],
        [['fr' => 'TVA 10 % (achats)', 'en' => 'VAT 10% (purchases)'], 10.0, 'purchase', 'vat_deductible'],
        [['fr' => 'TVA 5,5 % (ventes)', 'en' => 'VAT 5.5% (sales)'], 5.5, 'sale', 'vat_collected'],
        [['fr' => 'TVA 5,5 % (achats)', 'en' => 'VAT 5.5% (purchases)'], 5.5, 'purchase', 'vat_deductible'],
        [['fr' => 'TVA 2,1 % (ventes)', 'en' => 'VAT 2.1% (sales)'], 2.1, 'sale', 'vat_collected'],
        [['fr' => 'Exonéré ou autoliquidé (0 %)', 'en' => 'Exempt or reverse charge (0%)'], 0.0, 'both', null],
    ],
];
