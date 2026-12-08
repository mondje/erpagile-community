<?php

return [
    'code' => 'crm',
    'name' => 'CRM',
    'description' => 'Prospects, contacts, clients, pipeline d\'opportunités, devis, commandes et catalogue',
    'version_code' => '2026.04.09',
    'version' => '1.4.2',
    'license' => 'LicenseRef-ERPAgile-Freemium',

    'distribution' => [
        'checksum' => 'sha256...',
    ],

    'author' => [
        'name' => 'ERP Agile',
        'email' => 'contact@erp-agile.com',
        'website' => 'https://erp-agile.com',
        'logo' => '/assets/authors/erp-agile.png',
    ],

    'module' => [
        'icon' => 'fa-handshake',
        'route' => '/crm',
        'core' => false,
    ],

    // Freemium : tout le module est ouvert pendant les 30 jours d'essai ; ensuite,
    // sans abonnement, seules les applications marquées `premium` passent en
    // lecture seule (écritures sur leurs chemins `api` refusées), les autres
    // restent gratuites. Le prix est fixé par le Marketplace.
    'pricing' => [
        'type' => 'freemium',
        'trialDays' => 30,
    ],

    // Aucune dépendance : le CRM s'appuie sur les sociétés et les comptes du
    // noyau, pas sur le dossier du personnel du module RH.
    'dependencies' => [],

    'compatibility' => [
        'erp_version' => '^1.0',
        'php' => '^8.2',
    ],

    'install' => [
        'migrations' => true,
        'seeders' => true,
    ],

    'enums' => [
        'product_unit' => App\Modules\CRM\Domain\Enum\ProductUnit::class,
    ],

    'assets' => [
        'logo' => '/modules/crm/logo.png',
        'cover' => '/modules/crm/cover.png',
    ],
    // Chaque application doit avoir une vue LISTE dans CRMViewSeeder, sinon
    // GET /api/apps la masque et son ouverture mènerait à une page introuvable.
    // Le lanceur ne montre que les points d'entrée du cycle commercial ; les
    // ressources secondaires (prospects, commandes, catégories, modèles
    // d'email, interactions) restent accessibles par le menu du module.
    'apps' => [
        ['code' => 'opportunities', 'label' => 'CRM', 'description' => 'Pipeline commercial et opportunités', 'icon' => 'trending-up', 'color' => '#4F46E5', 'route' => '/crm/opportunities', 'position' => 10, 'requiredPermission' => 'view_opportunities', 'requiredAccessLevel' => 'READ'],
        ['code' => 'contacts', 'label' => 'Contacts', 'description' => 'Interlocuteurs de vos clients', 'icon' => 'address-book', 'color' => '#0D9488', 'route' => '/crm/contacts', 'position' => 11, 'requiredPermission' => 'view_contacts', 'requiredAccessLevel' => 'READ'],
        ['code' => 'customers', 'label' => 'Clients', 'description' => 'Comptes clients et vue 360°', 'icon' => 'building-store', 'color' => '#2563EB', 'route' => '/crm/customers', 'position' => 12, 'requiredPermission' => 'view_customers', 'requiredAccessLevel' => 'READ'],
        ['code' => 'quotes', 'premium' => true, 'api' => ['/api/quotes', '/api/sales-orders'], 'label' => 'Ventes', 'description' => 'Devis et bons de commande', 'icon' => 'chart-line', 'color' => '#EA580C', 'route' => '/crm/quotes', 'position' => 13, 'requiredPermission' => 'view_quotes', 'requiredAccessLevel' => 'READ'],
        ['code' => 'products', 'label' => 'Produits', 'description' => 'Catalogue, prix et catégories', 'icon' => 'package', 'color' => '#CA8A04', 'route' => '/crm/products', 'position' => 14, 'requiredPermission' => 'view_products', 'requiredAccessLevel' => 'READ'],
        ['code' => 'campaigns', 'premium' => true, 'api' => ['/api/campaigns', '/api/crm/email-templates'], 'label' => 'Marketing', 'description' => 'Campagnes et modèles d\'email', 'icon' => 'speakerphone', 'color' => '#DB2777', 'route' => '/crm/campaigns', 'position' => 15, 'requiredPermission' => 'view_campaigns', 'requiredAccessLevel' => 'READ'],
        ['code' => 'activities', 'label' => 'Activités', 'description' => 'Appels, rendez-vous et tâches', 'icon' => 'checklist', 'color' => '#7C3AED', 'route' => '/crm/activities', 'position' => 16, 'requiredPermission' => 'view_activities', 'requiredAccessLevel' => 'READ'],
    ],
];
