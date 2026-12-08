<?php

declare(strict_types=1);

namespace App\Modules\Pos\Seed;

use App\Core\View\DescriptorSeeder;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Menus de la caisse : tableau de bord, sessions, encaissements, configuration.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class PosMenuSeeder
{
    public const TREE = [
        ['code' => 'dashboard', 'label' => 'Tableau de bord', 'icon' => 'dashboard', 'route' => '/pos/dashboard', 'permission' => 'view_pos_payments'],
        ['code' => 'sessions', 'label' => 'Sessions', 'icon' => 'cash-register', 'children' => [
            ['code' => 'open', 'label' => 'Sessions ouvertes', 'route' => '/pos/sessions?open=true', 'permission' => 'view_cash_sessions', 'icon' => 'lock-open'],
            ['code' => 'mine', 'label' => 'Mes sessions', 'route' => '/pos/sessions?mine=true', 'permission' => 'view_cash_sessions', 'icon' => 'user'],
            ['code' => 'to_post', 'label' => 'À comptabiliser', 'route' => '/pos/sessions?status=closed', 'permission' => 'view_cash_sessions', 'icon' => 'book'],
            ['code' => 'all', 'label' => 'Toutes les sessions', 'route' => '/pos/sessions', 'permission' => 'view_cash_sessions', 'icon' => 'list-check'],
        ]],
        ['code' => 'payments', 'label' => 'Encaissements', 'icon' => 'receipt', 'children' => [
            ['code' => 'today', 'label' => 'Encaissements du jour', 'route' => '/pos/payments?today=true', 'permission' => 'view_pos_payments', 'icon' => 'calendar'],
            ['code' => 'refunds', 'label' => 'Remboursements', 'route' => '/pos/payments?kind=refund', 'permission' => 'view_pos_payments', 'icon' => 'arrow-back-up'],
            ['code' => 'all', 'label' => 'Tous les encaissements', 'route' => '/pos/payments', 'permission' => 'view_pos_payments', 'icon' => 'list-check'],
        ]],
        ['code' => 'config', 'label' => 'Configuration', 'icon' => 'settings', 'children' => [
            ['code' => 'registers', 'label' => 'Caisses', 'route' => '/pos/registers', 'permission' => 'view_cash_registers', 'icon' => 'cash-register'],
        ]],
    ];

    public function run(EntityManagerInterface $em): void
    {
        DescriptorSeeder::menus($em, 'pos', self::TREE);
    }
}
