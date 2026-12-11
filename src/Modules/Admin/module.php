<?php

/*
 * Module d'administration de l'instance.
 *
 * Les sociétés, les utilisateurs et les modules sont administrés par des
 * contrôleurs du noyau, mais aucun module ne les exposait au lanceur : il était
 * donc impossible de créer une société depuis l'écran, alors que
 * POST /api/companies/create existe depuis toujours.
 *
 * `core => true` distingue ce module des modules métier. C'est ce drapeau qui
 * permet au lanceur de présenter une section « Administration » séparée :
 * la question restée ouverte n'était pas l'absence de signal — Module::$isCore
 * existait — mais l'absence d'applications à y ranger.
 */

return [
    'code' => 'admin',
    'name' => 'Administration',
    'version' => '1.3.2',
    'license' => 'LGPL-3.0-or-later',
    'icon' => 'shield',
    'route' => '/admin',

    'module' => [
        'icon' => 'shield',
        'route' => '/admin',
        'core' => true,
    ],

    'dependencies' => [
    ],

    'install' => [
        'migrations' => false,
        'seeders' => true,
    ],

    'enums' => [
        'audit_action' => App\Shared\Enum\AuditAction::class,
    ],

    'apps' => [
        ['code' => 'audit', 'label' => 'Journal d\'audit', 'description' => 'Qui a fait quoi, quand, et ce qui a changé', 'icon' => 'history', 'color' => '#334155', 'route' => '/admin/audit', 'position' => 93, 'requiredPermission' => 'manage_audit', 'requiredAccessLevel' => 'ADMIN'],
        ['code' => 'companies', 'label' => 'Sociétés', 'description' => 'Sociétés et établissements de l\'instance', 'icon' => 'building', 'color' => '#475569', 'route' => '/admin/companies', 'position' => 90, 'requiredPermission' => 'view_companies', 'requiredAccessLevel' => 'ADMIN'],
        ['code' => 'apps', 'label' => 'Gérer les applications', 'description' => 'Installer, mettre à jour, retirer', 'icon' => 'settings', 'color' => '#475569', 'route' => '/admin/apps', 'position' => 92, 'requiredPermission' => 'view_users', 'requiredAccessLevel' => 'ADMIN'],
        ['code' => 'devices', 'label' => 'Connecter un appareil', 'description' => 'QR code pour relier téléphones et postes au serveur', 'icon' => 'device-mobile', 'color' => '#475569', 'route' => '/admin/devices', 'position' => 94, 'requiredPermission' => 'view_users', 'requiredAccessLevel' => 'ADMIN'],
        ['code' => 'import', 'label' => 'Import de données', 'description' => 'Reprendre clients, articles, stocks et soldes depuis Excel', 'icon' => 'file-import', 'color' => '#475569', 'route' => '/admin/import', 'position' => 96, 'requiredPermission' => 'create_imports', 'requiredAccessLevel' => 'WRITE'],
        ['code' => 'maintenance', 'label' => 'Maintenance', 'description' => 'Mises à jour, migrations, sauvegardes en un clic', 'icon' => 'tool', 'color' => '#334155', 'route' => '/admin/maintenance', 'position' => 95, 'requiredPermission' => 'manage_maintenance', 'requiredAccessLevel' => 'ADMIN'],
        ['code' => 'users', 'label' => 'Utilisateurs', 'description' => 'Comptes d\'accès et profils', 'icon' => 'user-shield', 'color' => '#334155', 'route' => '/admin/users', 'position' => 91, 'requiredPermission' => 'view_users', 'requiredAccessLevel' => 'ADMIN'],
    ],
];
