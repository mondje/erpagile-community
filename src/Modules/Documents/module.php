<?php

/*
 * Module Documents (GED) : dossiers de la société, envoi de fichiers,
 * versions, étiquettes, recherche, aperçu, documents liés aux fiches,
 * liens de partage externes à durée limitée.
 */

return [
    'code' => 'documents',
    'name' => 'Documents',
    'description' => 'Gestion électronique des documents : dossiers, versions, recherche et partage',
    'version' => '1.0.1',
    'license' => 'LGPL-3.0-or-later',
    'icon' => 'folder',
    'route' => '/documents',

    'module' => [
        'icon' => 'folder',
        'route' => '/documents',
        'core' => false,
    ],

    'pricing' => [
        'type' => 'free',
    ],

    'dependencies' => [],

    'install' => [
        'migrations' => true,
        'seeders' => false,
    ],

    'apps' => [
        ['code' => 'documents', 'label' => 'Documents', 'description' => 'Dossiers, fichiers, versions et partage', 'icon' => 'folder', 'color' => '#4D7C0F', 'route' => '/documents', 'position' => 1, 'requiredPermission' => 'view_documents', 'requiredAccessLevel' => 'READ'],
    ],
];
