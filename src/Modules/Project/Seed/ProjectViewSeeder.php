<?php

declare(strict_types=1);

namespace App\Modules\Project\Seed;

use App\Core\View\DescriptorSeeder;
use App\Core\View\ViewKit;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Descripteurs du module Projets : projets, tâches (kanban déplaçable) et feuilles de temps.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class ProjectViewSeeder
{
    private const PROJECT_STATUS = ['planned' => 'neutral', 'active' => 'info', 'on_hold' => 'warning', 'completed' => 'success', 'cancelled' => 'danger'];
    private const TASK_STAGE = ['todo' => 'neutral', 'in_progress' => 'info', 'review' => 'warning', 'done' => 'success'];
    private const PRIORITY = ['low' => 'neutral', 'normal' => 'info', 'high' => 'warning', 'urgent' => 'danger'];

    public function run(EntityManagerInterface $em): void
    {
        DescriptorSeeder::views($em, 'project', array_merge(
            ViewKit::dashboard('Tableau de bord projets', '/api/project/dashboard', 'view_projects', [
                ['type' => 'kpi', 'path' => 'activeProjects', 'label' => 'Projets en cours', 'icon' => 'briefcase', 'route' => '/project/projects'],
                ['type' => 'kpi', 'path' => 'openTasks', 'label' => 'Tâches ouvertes', 'icon' => 'checklist', 'route' => '/project/tasks/kanban'],
                ['type' => 'kpi', 'path' => 'overdueTasks', 'label' => 'Tâches en retard', 'icon' => 'alert-triangle', 'route' => '/project/tasks', 'tone' => 'danger'],
                ['type' => 'kpi', 'path' => 'doneMonth', 'label' => 'Terminées ce mois', 'icon' => 'circle-check', 'tone' => 'success'],
                ['type' => 'kpi', 'path' => 'hoursMonth', 'label' => 'Heures saisies ce mois', 'icon' => 'clock', 'route' => '/project/timesheets'],
                ['type' => 'kpi', 'path' => 'budget', 'label' => 'Budget engagé', 'icon' => 'wallet', 'format' => 'compact'],
                ['type' => 'funnel', 'path' => 'tasksByStage', 'label' => 'Tâches par étape', 'route' => '/project/tasks/kanban', 'span' => 2],
                ['type' => 'donut', 'path' => 'projectsByStatus', 'label' => 'Projets par statut'],
                ['type' => 'bars', 'path' => 'hoursByProject', 'label' => 'Heures par projet', 'span' => 3],
            ]),
            $this->projects(),
            $this->tasks(),
            $this->timesheets(),
        ));
    }

    private function projects(): array
    {
        $endpoint = '/api/project/projects';

        return ViewKit::resource([
            'resource' => 'projects',
            'endpoint' => $endpoint,
            'perm' => 'projects',
            'title' => 'Projets',
            'new' => 'Nouveau projet',
            'edit' => 'Modifier le projet',
            'record' => 'Projet',
            'search' => 'Rechercher un projet…',
            'titleField' => 'name',
            'statusField' => 'status',
            'sort' => ['createdAt', 'desc'],
            'metrics' => ['endpoint' => $endpoint.'/stats', 'items' => [
                ['name' => 'active', 'label' => 'En cours', 'type' => 'number'],
                ['name' => 'planned', 'label' => 'Planifiés', 'type' => 'number'],
                ['name' => 'completed', 'label' => 'Terminés', 'type' => 'number'],
                ['name' => 'budget', 'label' => 'Budget engagé', 'type' => 'currency'],
            ]],
            'columns' => [
                ['name' => 'code', 'label' => 'Code', 'type' => 'text', 'sortable' => true, 'width' => '100px'],
                ['name' => 'name', 'label' => 'Projet', 'type' => 'text', 'sortable' => true, 'avatar' => true, 'colorField' => 'color'],
                ['name' => 'customer.name', 'label' => 'Client', 'type' => 'text'],
                ['name' => 'manager.name', 'label' => 'Responsable', 'type' => 'text'],
                ['name' => 'endDate', 'label' => 'Échéance', 'type' => 'date', 'sortable' => true],
                ['name' => 'progress', 'label' => 'Avancement', 'type' => 'progress'],
                ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'project_status', 'badgeMap' => self::PROJECT_STATUS],
            ],
            'filters' => [
                ['name' => 'status', 'label' => 'Statut', 'type' => 'select', 'enum' => 'project_status'],
                ['name' => 'customerId', 'label' => 'Client', 'type' => 'select', 'endpoint' => '/api/customers', 'labelKey' => 'name'],
            ],
            'form' => [
                ['label' => 'Projet', 'columns' => 2, 'fields' => [
                    ['name' => 'name', 'label' => 'Nom du projet', 'type' => 'text', 'required' => true, 'colspan' => 2],
                    ['name' => 'code', 'label' => 'Code', 'type' => 'text', 'hint' => 'Attribué automatiquement si laissé vide.'],
                    ['name' => 'status', 'label' => 'Statut', 'type' => 'select', 'enum' => 'project_status', 'default' => 'planned'],
                    ['name' => 'customerId', 'label' => 'Client', 'type' => 'relation', 'endpoint' => '/api/customers', 'labelKey' => 'name', 'display' => 'customer.name'],
                    ['name' => 'managerId', 'label' => 'Responsable', 'type' => 'relation', 'endpoint' => '/api/users', 'labelKey' => 'username', 'display' => 'manager.name'],
                    ['name' => 'color', 'label' => 'Couleur', 'type' => 'color'],
                ]],
                ['label' => 'Planning et budget', 'columns' => 2, 'fields' => [
                    ['name' => 'startDate', 'label' => 'Début', 'type' => 'date'],
                    ['name' => 'endDate', 'label' => 'Échéance', 'type' => 'date'],
                    ['name' => 'budget', 'label' => 'Budget', 'type' => 'number', 'min' => 0],
                    ['name' => 'currency', 'label' => 'Devise', 'type' => 'select', 'enum' => 'currency'],
                    ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'rows' => 4, 'colspan' => 2],
                ]],
            ],
            'detail' => [
                ['label' => 'Projet', 'columns' => 3, 'fields' => [
                    ['name' => 'code', 'label' => 'Code', 'type' => 'text'],
                    ['name' => 'customer.name', 'label' => 'Client', 'type' => 'text'],
                    ['name' => 'manager.name', 'label' => 'Responsable', 'type' => 'text'],
                    ['name' => 'startDate', 'label' => 'Début', 'type' => 'date'],
                    ['name' => 'endDate', 'label' => 'Échéance', 'type' => 'date'],
                    ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'project_status', 'badgeMap' => self::PROJECT_STATUS],
                ]],
                ['label' => 'Suivi', 'columns' => 4, 'fields' => [
                    ['name' => 'progress', 'label' => 'Avancement', 'type' => 'progress'],
                    ['name' => 'tasksCount', 'label' => 'Tâches', 'type' => 'number'],
                    ['name' => 'spentHours', 'label' => 'Heures passées', 'type' => 'number'],
                    ['name' => 'budget', 'label' => 'Budget', 'type' => 'currency'],
                ]],
                ['label' => 'Description', 'fields' => [['name' => 'description', 'label' => 'Description', 'type' => 'textarea']]],
            ],
            'cards' => [
                'titleField' => 'name',
                'subtitleField' => 'customer.name',
                'colorField' => 'color',
                'badge' => ['field' => 'status', 'enum' => 'project_status', 'badgeMap' => self::PROJECT_STATUS],
                'fields' => [
                    ['name' => 'progress', 'label' => 'Avancement', 'type' => 'progress'],
                    ['name' => 'manager.name', 'label' => 'Responsable', 'icon' => 'user'],
                    ['name' => 'endDate', 'label' => 'Échéance', 'icon' => 'calendar', 'type' => 'date'],
                    ['name' => 'tasksCount', 'label' => 'Tâches', 'icon' => 'checklist', 'type' => 'number'],
                ],
                'footerField' => 'code',
            ],
            // Planning : chaque projet de son début à son échéance, dans sa couleur.
            'calendar' => ['start' => 'startDate', 'end' => 'endDate', 'title' => 'name', 'color' => 'color', 'status' => 'status'],
            'related' => [
                ['label' => 'Tâches', 'type' => 'table', 'endpoint' => '/api/project/tasks?projectId={id}', 'route' => '/project/tasks/{itemId}', 'fields' => [
                    ['name' => 'title', 'label' => 'Tâche', 'type' => 'text'],
                    ['name' => 'assignee.name', 'label' => 'Assignée à', 'type' => 'text'],
                    ['name' => 'deadline', 'label' => 'Échéance', 'type' => 'date'],
                    ['name' => 'priority', 'label' => 'Priorité', 'type' => 'badge', 'enum' => 'project_task_priority', 'badgeMap' => self::PRIORITY],
                    ['name' => 'stage', 'label' => 'Étape', 'type' => 'badge', 'enum' => 'project_task_stage', 'badgeMap' => self::TASK_STAGE],
                ]],
            ],
        ]);
    }

    private function tasks(): array
    {
        $endpoint = '/api/project/tasks';

        return ViewKit::resource([
            'resource' => 'tasks',
            'endpoint' => $endpoint,
            'perm' => 'tasks',
            'title' => 'Tâches',
            'new' => 'Nouvelle tâche',
            'edit' => 'Modifier la tâche',
            'record' => 'Tâche',
            'search' => 'Rechercher une tâche…',
            'titleField' => 'title',
            'statusField' => 'stage',
            'sort' => ['deadline', 'asc'],
            'columns' => [
                ['name' => 'title', 'label' => 'Tâche', 'type' => 'text', 'sortable' => true],
                ['name' => 'project.name', 'label' => 'Projet', 'type' => 'text'],
                ['name' => 'assignee.name', 'label' => 'Assignée à', 'type' => 'text', 'avatar' => true, 'imageField' => 'assignee.photo'],
                ['name' => 'deadline', 'label' => 'Échéance', 'type' => 'date', 'sortable' => true, 'alertField' => 'overdue'],
                ['name' => 'priority', 'label' => 'Priorité', 'type' => 'badge', 'enum' => 'project_task_priority', 'badgeMap' => self::PRIORITY, 'sortable' => true],
                ['name' => 'spentHours', 'label' => 'Heures', 'type' => 'number'],
                ['name' => 'stage', 'label' => 'Étape', 'type' => 'badge', 'enum' => 'project_task_stage', 'badgeMap' => self::TASK_STAGE],
            ],
            'filters' => [
                ['name' => 'stage', 'label' => 'Étape', 'type' => 'select', 'enum' => 'project_task_stage'],
                ['name' => 'priority', 'label' => 'Priorité', 'type' => 'select', 'enum' => 'project_task_priority'],
                ['name' => 'projectId', 'label' => 'Projet', 'type' => 'select', 'endpoint' => '/api/project/projects', 'labelKey' => 'name'],
                ['name' => 'mine', 'label' => 'Mes tâches', 'type' => 'boolean'],
            ],
            'form' => [
                ['label' => 'Tâche', 'columns' => 2, 'fields' => [
                    ['name' => 'title', 'label' => 'Titre', 'type' => 'text', 'required' => true, 'colspan' => 2],
                    ['name' => 'projectId', 'label' => 'Projet', 'type' => 'relation', 'endpoint' => '/api/project/projects', 'labelKey' => 'name', 'display' => 'project.name', 'required' => true],
                    ['name' => 'assigneeId', 'label' => 'Assignée à', 'type' => 'relation', 'endpoint' => '/api/users', 'labelKey' => 'username', 'display' => 'assignee.name'],
                    ['name' => 'stage', 'label' => 'Étape', 'type' => 'select', 'enum' => 'project_task_stage', 'default' => 'todo'],
                    ['name' => 'priority', 'label' => 'Priorité', 'type' => 'select', 'enum' => 'project_task_priority', 'default' => 'normal'],
                    ['name' => 'deadline', 'label' => 'Échéance', 'type' => 'date'],
                    ['name' => 'estimatedHours', 'label' => 'Estimation (heures)', 'type' => 'number', 'min' => 0, 'step' => 0.25],
                    ['name' => 'tags', 'label' => 'Étiquettes', 'type' => 'text', 'placeholder' => 'design, client, urgent…', 'colspan' => 2],
                    ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'rows' => 5, 'colspan' => 2],
                ]],
            ],
            'detail' => [
                ['label' => 'Tâche', 'columns' => 3, 'fields' => [
                    ['name' => 'project.name', 'label' => 'Projet', 'type' => 'text'],
                    ['name' => 'assignee.name', 'label' => 'Assignée à', 'type' => 'text'],
                    ['name' => 'stage', 'label' => 'Étape', 'type' => 'badge', 'enum' => 'project_task_stage', 'badgeMap' => self::TASK_STAGE],
                    ['name' => 'priority', 'label' => 'Priorité', 'type' => 'badge', 'enum' => 'project_task_priority', 'badgeMap' => self::PRIORITY],
                    ['name' => 'deadline', 'label' => 'Échéance', 'type' => 'date'],
                    ['name' => 'completedAt', 'label' => 'Terminée le', 'type' => 'datetime'],
                    ['name' => 'estimatedHours', 'label' => 'Estimation (h)', 'type' => 'number'],
                    ['name' => 'spentHours', 'label' => 'Temps passé (h)', 'type' => 'number'],
                    ['name' => 'tags', 'label' => 'Étiquettes', 'type' => 'text'],
                ]],
                ['label' => 'Description', 'fields' => [['name' => 'description', 'label' => 'Description', 'type' => 'textarea']]],
            ],
            'related' => [
                ['label' => 'Temps passé', 'type' => 'table', 'endpoint' => '/api/project/timesheets?taskId={id}', 'fields' => [
                    ['name' => 'workDate', 'label' => 'Date', 'type' => 'date'],
                    ['name' => 'user.name', 'label' => 'Utilisateur', 'type' => 'text'],
                    ['name' => 'description', 'label' => 'Description', 'type' => 'text'],
                    ['name' => 'hours', 'label' => 'Heures', 'type' => 'number'],
                ]],
            ],
            'kanban' => [
                'groupBy' => 'stage',
                'groupEndpoint' => $endpoint.'/stages',
                'card' => ['title' => 'title', 'subtitle' => 'project.name', 'meta' => ['deadline'], 'badge' => ['field' => 'priority', 'enum' => 'project_task_priority', 'badgeMap' => self::PRIORITY], 'avatar' => 'assignee.name', 'avatarImage' => 'assignee.photo'],
                'movable' => true,
            ],
            // Échéancier : chaque tâche à sa date limite, les terminées masquées.
            'calendar' => ['start' => 'deadline', 'title' => 'title', 'color' => 'project.color', 'status' => 'stage', 'exclude' => ['done']],
        ]);
    }

    private function timesheets(): array
    {
        return ViewKit::resource([
            'resource' => 'timesheets',
            'endpoint' => '/api/project/timesheets',
            'perm' => 'timesheets',
            'title' => 'Feuilles de temps',
            'new' => 'Saisir du temps',
            'edit' => 'Modifier la saisie',
            'record' => 'Saisie de temps',
            'titleField' => 'task.name',
            'sort' => ['workDate', 'desc'],
            'columns' => [
                ['name' => 'workDate', 'label' => 'Date', 'type' => 'date', 'sortable' => true],
                ['name' => 'user.name', 'label' => 'Utilisateur', 'type' => 'text', 'avatar' => true, 'imageField' => 'user.photo'],
                ['name' => 'projectName', 'label' => 'Projet', 'type' => 'text'],
                ['name' => 'task.name', 'label' => 'Tâche', 'type' => 'text'],
                ['name' => 'description', 'label' => 'Description', 'type' => 'text'],
                ['name' => 'hours', 'label' => 'Heures', 'type' => 'number', 'sortable' => true],
            ],
            'filters' => [
                ['name' => 'from', 'label' => 'Du', 'type' => 'date'],
                ['name' => 'to', 'label' => 'Au', 'type' => 'date'],
                ['name' => 'userId', 'label' => 'Utilisateur', 'type' => 'select', 'endpoint' => '/api/users', 'labelKey' => 'username'],
            ],
            'form' => [
                ['label' => 'Saisie', 'columns' => 2, 'fields' => [
                    ['name' => 'taskId', 'label' => 'Tâche', 'type' => 'relation', 'endpoint' => '/api/project/tasks', 'labelKey' => 'title', 'display' => 'task.name', 'required' => true, 'colspan' => 2],
                    ['name' => 'workDate', 'label' => 'Date', 'type' => 'date', 'required' => true],
                    ['name' => 'hours', 'label' => 'Heures', 'type' => 'number', 'min' => 0.25, 'max' => 24, 'step' => 0.25, 'required' => true],
                    ['name' => 'userId', 'label' => 'Utilisateur', 'type' => 'relation', 'endpoint' => '/api/users', 'labelKey' => 'username', 'display' => 'user.name', 'hint' => 'Vous-même si laissé vide.'],
                    ['name' => 'description', 'label' => 'Description', 'type' => 'text', 'colspan' => 2],
                ]],
            ],
        ]);
    }
}
