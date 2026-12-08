<?php

declare(strict_types=1);

namespace App\Modules\Project\Seed;

use App\Core\View\DescriptorSeeder;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class ProjectMenuSeeder
{
    public const TREE = [
        ['code' => 'dashboard', 'label' => 'Tableau de bord', 'icon' => 'dashboard', 'route' => '/project/dashboard', 'permission' => 'view_projects'],
        ['code' => 'projects', 'label' => 'Projets', 'icon' => 'briefcase', 'children' => [
            ['code' => 'list', 'label' => 'Tous les projets', 'route' => '/project/projects', 'permission' => 'view_projects', 'icon' => 'briefcase'],
            ['code' => 'cards', 'label' => 'Portefeuille de projets', 'route' => '/project/projects/cards', 'permission' => 'view_projects', 'icon' => 'layout-grid'],
            ['code' => 'planning', 'label' => 'Planning des projets', 'route' => '/project/projects/calendar', 'permission' => 'view_projects', 'icon' => 'calendar-month'],
        ]],
        ['code' => 'tasks', 'label' => 'Tâches', 'icon' => 'checklist', 'children' => [
            ['code' => 'board', 'label' => 'Tableau des tâches', 'route' => '/project/tasks/kanban', 'permission' => 'view_tasks', 'icon' => 'layout-kanban'],
            ['code' => 'list', 'label' => 'Liste des tâches', 'route' => '/project/tasks', 'permission' => 'view_tasks', 'icon' => 'list-check'],
            ['code' => 'calendar', 'label' => 'Échéancier des tâches', 'route' => '/project/tasks/calendar', 'permission' => 'view_tasks', 'icon' => 'calendar-month'],
        ]],
        ['code' => 'time', 'label' => 'Temps', 'icon' => 'clock', 'children' => [
            ['code' => 'timesheets', 'label' => 'Feuilles de temps', 'route' => '/project/timesheets', 'permission' => 'view_timesheets', 'icon' => 'clock'],
        ]],
    ];

    public function run(EntityManagerInterface $em): void
    {
        DescriptorSeeder::menus($em, 'project', self::TREE);
    }
}
