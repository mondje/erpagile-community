<?php

/*
 * Module Projets : projets clients ou internes, tâches suivies en kanban et
 * feuilles de temps. L'avancement d'un projet se calcule sur ses tâches.
 */

return [
    'code' => 'project',
    'name' => 'Projets',
    'description' => 'Projets, tâches en kanban et feuilles de temps',
    'version' => '1.1.3',
    'license' => 'LGPL-3.0-or-later',
    'icon' => 'briefcase',
    'route' => '/project',

    'module' => [
        'icon' => 'briefcase',
        'route' => '/project',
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
        'project_status' => App\Modules\Project\Domain\Enum\ProjectStatus::class,
        'project_task_stage' => App\Modules\Project\Domain\Enum\TaskStage::class,
        'project_task_priority' => App\Modules\Project\Domain\Enum\TaskPriority::class,
    ],

    'apps' => [
        ['code' => 'projects', 'label' => 'Projets', 'description' => 'Suivi des projets et de leur avancement', 'icon' => 'briefcase', 'color' => '#EA580C', 'route' => '/project/projects', 'position' => 40, 'requiredPermission' => 'view_projects', 'requiredAccessLevel' => 'READ'],
        ['code' => 'tasks', 'label' => 'Tâches', 'description' => 'Tableau kanban des tâches de l\'équipe', 'icon' => 'checklist', 'color' => '#F97316', 'route' => '/project/tasks/kanban', 'position' => 41, 'requiredPermission' => 'view_tasks', 'requiredAccessLevel' => 'READ'],
        ['code' => 'timesheets', 'label' => 'Feuilles de temps', 'description' => 'Temps passé par projet et par tâche', 'icon' => 'clock', 'color' => '#FB923C', 'route' => '/project/timesheets', 'position' => 42, 'requiredPermission' => 'view_timesheets', 'requiredAccessLevel' => 'READ'],
    ],
];
