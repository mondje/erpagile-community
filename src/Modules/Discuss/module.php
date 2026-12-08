<?php

/*
 * Module Discussion : canaux publics et privés, messages directs (à deux ou en
 * petit groupe), mentions, réponses, réactions, documents, images et notes
 * vocales, non-lus et recherche. Comme Odoo Discussion : vos conversations,
 * notes vocales et documents au même endroit.
 *
 * Gratuit et ouvert à tout utilisateur actif (`access: all`) : les droits
 * tiennent à l'appartenance aux conversations, pas au niveau d'accès au module.
 */

return [
    'code' => 'discuss',
    'name' => 'Discussion',
    'description' => 'Canaux, messages directs, notes vocales et documents au même endroit',
    'version' => '1.1.1',
    'license' => 'LGPL-3.0-or-later',
    'icon' => 'message',
    'route' => '/discuss',
    'access' => 'all',

    'module' => [
        'icon' => 'message',
        'route' => '/discuss',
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
        ['code' => 'discuss', 'label' => 'Discussion', 'description' => 'Conversations, notes vocales et documents de l\'équipe', 'icon' => 'message', 'color' => '#0E7490', 'route' => '/discuss', 'position' => 1],
    ],
];
