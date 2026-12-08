<?php

/*
 * Pack pays : Union des Comores.
 *
 * - Devise : franc comorien (KMF), arrimé à l'euro par l'accord de coopération
 *   monétaire avec la France : 1 € = 491,96775 KMF depuis 1999 (Banque centrale
 *   des Comores). Ce taux est proposé tant qu'aucun cours n'est saisi.
 * - Référentiel comptable : SYSCOHADA révisé (les Comores sont membres de
 *   l'OHADA).
 * - Registre du commerce : RCCM (Acte uniforme OHADA relatif au droit
 *   commercial général).
 * - Fiscalité indirecte : taxe sur la consommation (TC), perçue par l'AGID
 *   (Administration générale des impôts et des domaines). Son taux n'a pas pu
 *   être vérifié sur une source officielle accessible : le pack ne fournit que
 *   le taux zéro, et le client crée sa taxe TC (Comptabilité › Configuration ›
 *   Taxes) au taux de son activité.
 * L'identifiant fiscal et son exemple sont à confirmer auprès de l'AGID : le
 * client peut en modifier le libellé sur sa fiche société.
 *
 * Sources : Banque centrale des Comores (parité fixe avec l'euro), OHADA
 * (États membres), eRegulations Comores (impôts : TC, IS, IRPP, perçus par
 * l'AGID).
 * Pas de pack de paie : le régime est créé vide, dans la devise du pays.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */

return [
    'code' => 'KM',
    'currency' => 'KMF',
    'fixed_rates' => ['EUR' => 491.96775],
    'language' => 'fr',
    'locale' => 'fr_KM',
    'framework' => 'syscohada',
    'phonePrefix' => '+269',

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
        [['fr' => 'Exonéré (0 %)', 'en' => 'Exempt (0%)'], 0.0, 'both', null],
    ],
];
