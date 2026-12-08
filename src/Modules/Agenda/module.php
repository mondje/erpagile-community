<?php

/*
 * Module Agenda : agenda partagé de l'équipe. Réunions et rendez-vous avec
 * participants et réponses, répétition, événements privés affichés
 * « Occupé », agendas des collègues côte à côte, conflits signalés, lien
 * vers une fiche, export iCalendar, activités planifiées des fiches.
 *
 * Gratuit et ouvert à tout utilisateur actif (`access: all`) : les droits
 * tiennent à l'organisation et à la participation, pas au niveau d'accès.
 */

return [
    'code' => 'agenda',
    'name' => 'Agenda',
    'description' => 'Agenda partagé : réunions, rendez-vous et disponibilités de l\'équipe',
    'version' => '1.0.1',
    'license' => 'LGPL-3.0-or-later',
    'icon' => 'calendar',
    'route' => '/agenda',
    'access' => 'all',

    'module' => [
        'icon' => 'calendar',
        'route' => '/agenda',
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
        ['code' => 'agenda', 'label' => 'Agenda', 'description' => 'Réunions, rendez-vous et disponibilités de l\'équipe', 'icon' => 'calendar', 'color' => '#BE123C', 'route' => '/agenda', 'position' => 1],
    ],
];
