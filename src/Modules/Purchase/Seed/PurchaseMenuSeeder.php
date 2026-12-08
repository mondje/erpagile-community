<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Seed;

use App\Core\View\DescriptorSeeder;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class PurchaseMenuSeeder
{
    public const TREE = [
        ['code' => 'dashboard', 'label' => 'Tableau de bord', 'icon' => 'dashboard', 'route' => '/purchase/dashboard', 'permission' => 'view_purchase_orders'],
        ['code' => 'orders', 'label' => 'Commandes', 'icon' => 'shopping-cart', 'children' => [
            ['code' => 'list', 'label' => 'Bons de commande', 'route' => '/purchase/orders', 'permission' => 'view_purchase_orders', 'icon' => 'file-invoice'],
            ['code' => 'board', 'label' => 'Suivi des commandes', 'route' => '/purchase/orders/kanban', 'permission' => 'view_purchase_orders', 'icon' => 'layout-kanban'],
        ]],
        ['code' => 'suppliers', 'label' => 'Fournisseurs', 'icon' => 'truck', 'children' => [
            ['code' => 'list', 'label' => 'Fournisseurs', 'route' => '/purchase/suppliers', 'permission' => 'view_suppliers', 'icon' => 'truck'],
            ['code' => 'products', 'label' => 'Articles', 'route' => '/crm/products', 'permission' => 'view_products', 'icon' => 'package'],
        ]],
    ];

    public function run(EntityManagerInterface $em): void
    {
        DescriptorSeeder::menus($em, 'purchase', self::TREE);
    }
}
