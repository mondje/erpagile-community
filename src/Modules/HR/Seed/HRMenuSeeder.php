<?php

declare(strict_types=1);

namespace App\Modules\HR\Seed;

use App\Core\View\DescriptorSeeder;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Menu du module RH. Chaque route mène à une ressource déclarée dans HRViewSeeder.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class HRMenuSeeder
{
    public const TREE = [
        ['code' => 'dashboard', 'label' => 'Tableau de bord', 'icon' => 'dashboard', 'route' => '/hr/dashboard', 'permission' => 'view_employees'],
        ['code' => 'employees', 'label' => 'Employés', 'icon' => 'users', 'children' => [
            ['code' => 'list', 'label' => 'Tous les employés', 'route' => '/hr/employees', 'permission' => 'view_employees', 'icon' => 'users'],
            ['code' => 'cards', 'label' => 'Trombinoscope', 'route' => '/hr/employees/cards', 'permission' => 'view_employees', 'icon' => 'layout-grid'],
            ['code' => 'orgchart', 'label' => 'Organigramme', 'route' => '/hr/employees/orgchart', 'permission' => 'view_employees', 'icon' => 'hierarchy'],
            ['code' => 'kanban', 'label' => 'Par statut', 'route' => '/hr/employees/kanban', 'permission' => 'view_employees', 'icon' => 'layout-kanban'],
            ['code' => 'departments', 'label' => 'Départements', 'route' => '/hr/departments', 'permission' => 'view_departments', 'icon' => 'building'],
        ]],
        ['code' => 'leaves', 'label' => 'Congés', 'icon' => 'beach', 'children' => [
            ['code' => 'requests', 'label' => 'Demandes de congés', 'route' => '/hr/leaves', 'permission' => 'view_leaves', 'icon' => 'calendar'],
            ['code' => 'board', 'label' => 'Suivi des demandes', 'route' => '/hr/leaves/kanban', 'permission' => 'view_leaves', 'icon' => 'layout-kanban'],
            ['code' => 'calendar', 'label' => 'Calendrier des absences', 'route' => '/hr/leaves/calendar', 'permission' => 'view_leaves', 'icon' => 'calendar-month'],
        ]],
        ['code' => 'recruitment', 'label' => 'Recrutement', 'icon' => 'user-search', 'children' => [
            ['code' => 'jobs', 'label' => 'Postes à pourvoir', 'route' => '/hr/jobs', 'permission' => 'view_jobs', 'icon' => 'briefcase'],
            ['code' => 'pipeline', 'label' => 'Pipeline des candidatures', 'route' => '/hr/applicants/kanban', 'permission' => 'view_applicants', 'icon' => 'layout-kanban'],
            ['code' => 'applicants', 'label' => 'Toutes les candidatures', 'route' => '/hr/applicants', 'permission' => 'view_applicants', 'icon' => 'id-badge'],
        ]],
        ['code' => 'activity', 'label' => 'Suivi', 'icon' => 'clock', 'children' => [
            ['code' => 'attendances', 'label' => 'Présences', 'route' => '/hr/attendances', 'permission' => 'view_attendances', 'icon' => 'clock'],
            ['code' => 'expenses', 'label' => 'Notes de frais', 'route' => '/hr/expenses', 'permission' => 'view_expenses', 'icon' => 'receipt'],
        ]],
        ['code' => 'config', 'label' => 'Configuration', 'icon' => 'settings', 'children' => [
            ['code' => 'leave_types', 'label' => 'Types d\'absence', 'route' => '/hr/leave-types', 'permission' => 'view_leave_types', 'icon' => 'tags'],
        ]],
    ];

    public function run(EntityManagerInterface $em): void
    {
        DescriptorSeeder::menus($em, 'hr', self::TREE);
    }
}
