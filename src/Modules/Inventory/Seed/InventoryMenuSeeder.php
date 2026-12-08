<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Seed;

use App\Core\View\DescriptorSeeder;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class InventoryMenuSeeder
{
    public const TREE = [
        ['code' => 'dashboard', 'label' => 'Tableau de bord', 'icon' => 'dashboard', 'route' => '/inventory/dashboard', 'permission' => 'view_stock_moves'],
        ['code' => 'operations', 'label' => 'Opérations', 'icon' => 'arrows-exchange', 'children' => [
            ['code' => 'stock', 'label' => 'État du stock', 'route' => '/inventory/stock', 'permission' => 'view_stock_moves', 'icon' => 'packages'],
            ['code' => 'moves', 'label' => 'Mouvements de stock', 'route' => '/inventory/moves', 'permission' => 'view_stock_moves', 'icon' => 'arrows-exchange'],
            ['code' => 'counts', 'label' => 'Inventaires physiques', 'route' => '/inventory/counts', 'permission' => 'view_stock_counts', 'icon' => 'clipboard-check'],
        ]],
        ['code' => 'config', 'label' => 'Configuration', 'icon' => 'settings', 'children' => [
            ['code' => 'warehouses', 'label' => 'Entrepôts', 'route' => '/inventory/warehouses', 'permission' => 'view_warehouses', 'icon' => 'building-warehouse'],
            ['code' => 'products', 'label' => 'Articles', 'route' => '/crm/products', 'permission' => 'view_products', 'icon' => 'package'],
        ]],
    ];

    public function run(EntityManagerInterface $em): void
    {
        DescriptorSeeder::menus($em, 'inventory', self::TREE);
    }
}
