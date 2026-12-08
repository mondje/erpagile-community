<?php

/*
 * Module Achats : fournisseurs et bons de commande. La réception d'une
 * commande fait entrer les articles en stock (module Stock).
 */

return [
    'code' => 'purchase',
    'name' => 'Achats',
    'description' => 'Fournisseurs, bons de commande et réceptions',
    'version' => '1.2.1',
    'license' => 'LGPL-3.0-or-later',
    'icon' => 'shopping-cart',
    'route' => '/purchase',

    'module' => [
        'icon' => 'shopping-cart',
        'route' => '/purchase',
        'core' => false,
    ],

    // Gratuit : aucune licence, aucune limite.
    'pricing' => [
        'type' => 'free',
    ],

    'dependencies' => [
        ['code' => 'crm', 'version' => '^1.0'],
        ['code' => 'inventory', 'version' => '^1.0'],
    ],

    'install' => [
        'migrations' => true,
        'seeders' => true,
    ],

    'enums' => [
        'purchase_order_status' => App\Modules\Purchase\Domain\Enum\PurchaseOrderStatus::class,
    ],

    'apps' => [
        ['code' => 'purchase', 'label' => 'Achats', 'description' => 'Commandes fournisseurs et réceptions', 'icon' => 'shopping-cart', 'color' => '#9333EA', 'route' => '/purchase/orders', 'position' => 60, 'requiredPermission' => 'view_purchase_orders', 'requiredAccessLevel' => 'READ'],
        ['code' => 'suppliers', 'label' => 'Fournisseurs', 'description' => 'Annuaire et conditions des fournisseurs', 'icon' => 'truck', 'color' => '#A855F7', 'route' => '/purchase/suppliers', 'position' => 61, 'requiredPermission' => 'view_suppliers', 'requiredAccessLevel' => 'READ'],
    ],
];
