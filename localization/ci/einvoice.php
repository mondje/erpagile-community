<?php

/*
 * Certification électronique des factures de Côte d'Ivoire : facture
 * normalisée électronique (FNE) de la Direction générale des impôts, par
 * interfaçage API (procédure DGI de mai 2025). L'URL de production et la clé
 * API sont remises par la DGI à l'entreprise après validation de ses
 * spécimens : elles se saisissent dans Comptabilité › Configuration ›
 * Facturation électronique.
 */
return [
    'provider' => 'fne',
    'name' => 'FNE — Direction générale des impôts',
    'testUrl' => 'http://54.247.95.108/ws',
    'portal' => 'https://fne.dgi.gouv.ci',
    // Taux de TVA de la ligne → code de taxe de la plateforme.
    'taxCodes' => ['18' => 'TVA', '9' => 'TVAB', '0' => 'TVAC'],
    // Exonération légale (TEE, RME) : choisie à la main dans les réglages, à la place de TVAC.
    'exemptCodes' => ['TVAC', 'TVAD'],
    // Mode de paiement de l'ERP → mode de la plateforme ; facture non soldée : `deferred`.
    'paymentMethods' => ['cash' => 'cash', 'card' => 'card', 'check' => 'check', 'mobile_money' => 'mobile-money', 'bank_transfer' => 'transfer', 'transfer' => 'transfer'],
    'currencies' => ['XOF', 'USD', 'EUR', 'JPY', 'CAD', 'GBP', 'AUD', 'CNH', 'CHF', 'HKD', 'NZD'],
    'templates' => ['B2B', 'B2C', 'B2G', 'B2F'],
];
