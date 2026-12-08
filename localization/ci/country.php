<?php

/*
 * Pack pays : Côte d'Ivoire.
 *
 * Le pays de la société (Administration → Sociétés) désigne ce pack. Il fixe :
 * - la devise et la langue des données de référence ;
 * - le référentiel comptable (plan, journaux, comptes par rôle) ;
 * - les taxes proposées à la création de la société ;
 * - le libellé des identifiants légaux imprimés sur les documents.
 * La paie est décrite à part, dans payroll.php.
 *
 * Tout reste modifiable par le client après coup : le pack ne fournit que le
 * point de départ, et le rejouer n'ajoute que ce qui manque.
 *
 * Sources : Code général des impôts (TVA 18 %, taux réduit 9 %), Acte uniforme
 * OHADA (RCCM), DGI (numéro de compte contribuable).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */

return [
    'code' => 'CI',
    'currency' => 'XOF',
    // Parité fixe du franc CFA avec l'euro (accords de coopération monétaire) :
    // taux proposé tant qu'aucun taux n'est saisi pour la date.
    'fixed_rates' => ['EUR' => 655.957],
    'language' => 'fr',
    'locale' => 'fr_CI',
    'framework' => 'syscohada',
    'phonePrefix' => '+225',

    // Identifiants légaux : champ générique de la société → libellé du pays.
    // `short` est la forme imprimée devant la valeur sur les documents.
    'legal' => [
        'tradeRegister' => [
            'label' => ['fr' => 'RCCM', 'en' => 'Trade register (RCCM)'],
            'short' => 'RCCM',
            'placeholder' => 'CI-ABJ-2024-B-12345',
        ],
        'taxId' => [
            'label' => ['fr' => 'N° de compte contribuable (NCC)', 'en' => 'Taxpayer account number (NCC)'],
            'short' => 'NCC',
            'placeholder' => '1234567A',
        ],
        'taxRegime' => [
            'label' => ['fr' => 'Régime d\'imposition', 'en' => 'Tax regime'],
            'placeholder' => ['fr' => 'Réel normal (RNI)', 'en' => 'Standard regime (RNI)'],
        ],
    ],

    // [libellé, taux, portée (sale|purchase|both), rôle ou numéro du compte]
    'taxes' => [
        [['fr' => 'TVA 18 % (ventes)', 'en' => 'VAT 18% (sales)'], 18.0, 'sale', 'vat_collected'],
        [['fr' => 'TVA 18 % (achats)', 'en' => 'VAT 18% (purchases)'], 18.0, 'purchase', 'vat_deductible'],
        [['fr' => 'TVA 9 % (ventes)', 'en' => 'VAT 9% (sales)'], 9.0, 'sale', 'vat_collected'],
        [['fr' => 'TVA 9 % (achats)', 'en' => 'VAT 9% (purchases)'], 9.0, 'purchase', 'vat_deductible'],
        [['fr' => 'Exonéré (0 %)', 'en' => 'Exempt (0%)'], 0.0, 'both', null],
    ],
];
