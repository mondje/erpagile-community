<?php

/*
 * Module Stock : entrepôts, mouvements et état du stock des articles du catalogue.
 * Les articles sont ceux du catalogue du CRM : un même article se vend, s'achète
 * et se stocke.
 */

return [
    'code' => 'inventory',
    'name' => 'Stock',
    'description' => 'Entrepôts, mouvements de stock et valorisation',
    'version' => '1.3.1',
    'license' => 'LGPL-3.0-or-later',
    'icon' => 'building-warehouse',
    'route' => '/inventory',

    'module' => [
        'icon' => 'building-warehouse',
        'route' => '/inventory',
        'core' => false,
    ],

    // Gratuit : aucune licence, aucune limite.
    'pricing' => [
        'type' => 'free',
    ],

    'dependencies' => [
        ['code' => 'crm', 'version' => '^1.0'],
    ],

    'install' => [
        'migrations' => true,
        'seeders' => true,
    ],

    'enums' => [
        'inventory_move_type' => App\Modules\Inventory\Domain\Enum\MoveType::class,
        'inventory_move_status' => App\Modules\Inventory\Domain\Enum\MoveStatus::class,
        'inventory_count_status' => App\Modules\Inventory\Domain\Enum\CountStatus::class,
    ],

    'apps' => [
        ['code' => 'inventory', 'label' => 'Inventaire', 'description' => 'Mouvements et état du stock', 'icon' => 'building-warehouse', 'color' => '#0891B2', 'route' => '/inventory/moves', 'position' => 50, 'requiredPermission' => 'view_stock_moves', 'requiredAccessLevel' => 'READ'],
    ],
];
