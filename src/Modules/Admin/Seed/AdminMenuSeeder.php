<?php

declare(strict_types=1);

namespace App\Modules\Admin\Seed;

use App\Core\View\DescriptorSeeder;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class AdminMenuSeeder
{
    public const TREE = [
        ['code' => 'organization', 'label' => 'Organisation', 'icon' => 'building', 'children' => [
            ['code' => 'companies', 'label' => 'Sociétés', 'route' => '/admin/companies', 'permission' => 'view_companies', 'icon' => 'building'],
            ['code' => 'apps', 'label' => 'Applications', 'route' => '/admin/apps', 'permission' => 'view_users', 'icon' => 'settings'],
            ['code' => 'import', 'label' => 'Import de données', 'route' => '/admin/import', 'permission' => 'create_imports', 'icon' => 'file-import'],
        ]],
        ['code' => 'access', 'label' => 'Accès', 'icon' => 'shield', 'children' => [
            ['code' => 'users', 'label' => 'Utilisateurs', 'route' => '/admin/users', 'permission' => 'view_users', 'icon' => 'users'],
            ['code' => 'audit', 'label' => 'Journal d\'audit', 'route' => '/admin/audit', 'permission' => 'manage_audit', 'icon' => 'history'],
        ]],
        ['code' => 'server', 'label' => 'Serveur', 'icon' => 'server', 'children' => [
            ['code' => 'devices', 'label' => 'Connecter un appareil', 'route' => '/admin/devices', 'permission' => 'view_users', 'icon' => 'device-mobile'],
            ['code' => 'maintenance', 'label' => 'Maintenance', 'route' => '/admin/maintenance', 'permission' => 'manage_maintenance', 'icon' => 'tool'],
            ['code' => 'schedule', 'label' => 'Tâches automatiques', 'route' => '/admin/schedule', 'permission' => 'manage_maintenance', 'icon' => 'clock'],
            ['code' => 'integrations', 'label' => 'API et webhooks', 'route' => '/admin/api', 'permission' => 'manage_integrations', 'icon' => 'api'],
        ]],
    ];

    public function run(EntityManagerInterface $em): void
    {
        DescriptorSeeder::menus($em, 'admin', self::TREE);
    }
}
