<?php

/*
 * Module Caisse : postes d'encaissement, sessions (ouverture avec fond de caisse,
 * fermeture avec comptage et écart), encaissements par mode, remboursements,
 * mouvements d'espèces, tickets 58/80 mm, rapports X et Z, comptabilisation
 * des ventes du jour. Socle commun des modules qui vendent au comptoir
 * (Restaurant, Billetterie).
 *
 * Gratuit : la caisse sert à tous les modules de vente.
 */

return [
    'code' => 'pos',
    'name' => 'Caisse',
    'description' => 'Caisses, sessions, encaissements, tickets et rapports Z, socle des ventes au comptoir',
    'version' => '1.0.3',
    'license' => 'LGPL-3.0-or-later',
    'icon' => 'cash-register',
    'route' => '/pos',

    'module' => [
        'icon' => 'cash-register',
        'route' => '/pos',
        'core' => false,
    ],

    'pricing' => [
        'type' => 'free',
    ],

    'dependencies' => [],

    'install' => [
        'migrations' => true,
        'seeders' => true,
    ],

    'enums' => [
        'pos_session_status' => App\Modules\Pos\Domain\Enum\SessionStatus::class,
        'pos_payment_method' => App\Modules\Pos\Domain\Enum\PaymentMethod::class,
        'pos_payment_kind' => App\Modules\Pos\Domain\Enum\PaymentKind::class,
        'pos_movement_type' => App\Modules\Pos\Domain\Enum\MovementType::class,
        'pos_payment_source' => App\Modules\Pos\Domain\Enum\PaymentSource::class,
    ],

    'apps' => [
        ['code' => 'cash_desk', 'label' => 'Caisse', 'description' => 'Sessions de caisse, encaissements, tickets et rapports Z', 'icon' => 'cash-register', 'color' => '#0F766E', 'route' => '/pos/sessions', 'position' => 70, 'requiredPermission' => 'view_cash_sessions', 'requiredAccessLevel' => 'READ'],
    ],
];
