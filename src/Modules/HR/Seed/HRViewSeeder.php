<?php

declare(strict_types=1);

namespace App\Modules\HR\Seed;

use App\Core\View\DescriptorSeeder;
use App\Core\View\ViewKit;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Descripteurs de vues du module RH.
 *
 * Chaque ressource déclarée ici correspond à un contrôleur de
 * src/Modules/HR/UI/Controller (ou du noyau pour les départements) : les
 * colonnes et les champs nomment des attributs réellement sérialisés, ce que
 * vérifie DescriptorContractTest.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class HRViewSeeder
{
    private const CONTRACT_BADGES = ['permanent' => 'success', 'fixed_term' => 'info', 'internship' => 'accent', 'apprenticeship' => 'accent', 'freelance' => 'neutral'];
    private const EMPLOYEE_BADGES = ['active' => 'success', 'on_leave' => 'info', 'suspended' => 'warning', 'terminated' => 'neutral'];
    private const LEAVE_BADGES = ['draft' => 'neutral', 'submitted' => 'warning', 'approved' => 'success', 'refused' => 'danger', 'cancelled' => 'neutral'];
    private const EXPENSE_BADGES = ['draft' => 'neutral', 'submitted' => 'warning', 'approved' => 'info', 'refused' => 'danger', 'paid' => 'success'];
    private const STAGE_BADGES = ['new' => 'info', 'screening' => 'accent', 'interview' => 'warning', 'offer' => 'warning', 'hired' => 'success', 'refused' => 'neutral'];
    private const JOB_BADGES = ['open' => 'success', 'on_hold' => 'warning', 'closed' => 'neutral'];

    public function run(EntityManagerInterface $em): void
    {
        DescriptorSeeder::views($em, 'hr', array_merge(
            $this->dashboard(),
            $this->employees(),
            $this->departments(),
            $this->leaves(),
            $this->leaveTypes(),
            $this->jobs(),
            $this->applicants(),
            $this->expenses(),
            $this->attendances(),
        ));
    }

    private function dashboard(): array
    {
        return ViewKit::dashboard('Tableau de bord RH', '/api/hr/dashboard', 'view_employees', [
            ['type' => 'kpi', 'path' => 'headcount', 'label' => 'Effectif', 'icon' => 'users', 'route' => '/hr/employees'],
            ['type' => 'kpi', 'path' => 'hiresThisMonth', 'label' => 'Embauches du mois', 'icon' => 'user-plus', 'route' => '/hr/employees'],
            ['type' => 'kpi', 'path' => 'absentToday', 'label' => 'Absents aujourd\'hui', 'icon' => 'plane', 'route' => '/hr/leaves/calendar'],
            ['type' => 'kpi', 'path' => 'leavesPending', 'label' => 'Congés à valider', 'icon' => 'clock', 'route' => '/hr/leaves/kanban', 'tone' => 'warning'],
            ['type' => 'kpi', 'path' => 'openJobs', 'label' => 'Postes ouverts', 'icon' => 'briefcase', 'route' => '/hr/jobs'],
            ['type' => 'kpi', 'path' => 'applicantsActive', 'label' => 'Candidats en cours', 'icon' => 'user-search', 'route' => '/hr/applicants/kanban'],
            ['type' => 'kpi', 'path' => 'payroll', 'label' => 'Masse salariale mensuelle', 'icon' => 'wallet', 'format' => 'compact'],
            ['type' => 'kpi', 'path' => 'expensesPending', 'label' => 'Notes de frais à valider', 'icon' => 'receipt', 'format' => 'compact', 'route' => '/hr/expenses', 'tone' => 'warning'],
            ['type' => 'bars', 'path' => 'byDepartment', 'label' => 'Effectif par département', 'emptyLabel' => 'Sans département', 'span' => 2],
            ['type' => 'donut', 'path' => 'byContract', 'label' => 'Répartition des contrats'],
            ['type' => 'funnel', 'path' => 'recruitment', 'label' => 'Pipeline de recrutement', 'route' => '/hr/applicants/kanban', 'span' => 3],
        ]);
    }

    private function employees(): array
    {
        $employee = ['name' => 'managerId', 'label' => 'Manager', 'type' => 'relation', 'endpoint' => '/api/hr/employees', 'labelKey' => 'fullName', 'display' => 'manager.name'];

        return ViewKit::resource([
            'resource' => 'employees',
            'endpoint' => '/api/hr/employees',
            'perm' => 'employees',
            'title' => 'Employés',
            'new' => 'Nouvel employé',
            'edit' => 'Modifier l\'employé',
            'record' => 'Fiche employé',
            'search' => 'Nom, matricule, email, poste…',
            'titleField' => 'fullName',
            'statusField' => 'status',
            'image' => 'photo',
            'sort' => ['lastName', 'asc'],
            'cards' => [
                'imageField' => 'photo',
                'titleField' => 'fullName',
                'subtitleField' => 'jobTitle',
                'badge' => ['field' => 'status', 'enum' => 'hr_employee_status', 'badgeMap' => self::EMPLOYEE_BADGES],
                'fields' => [
                    ['name' => 'department.name', 'icon' => 'building'],
                    ['name' => 'workEmail', 'icon' => 'mail'],
                    ['name' => 'workPhone', 'icon' => 'phone'],
                    ['name' => 'manager.name', 'icon' => 'user', 'label' => 'Manager'],
                ],
                'footerField' => 'employeeNumber',
            ],
            'orgchart' => [
                'label' => 'Organigramme',
                'endpoint' => '/api/hr/employees/org-chart',
                'parentField' => 'managerId',
                'titleField' => 'name',
                'subtitleField' => 'jobTitle',
                'imageField' => 'photo',
                'groupField' => 'department.name',
                'highlight' => ['field' => 'departmentHead', 'label' => 'Responsable du département'],
                'filters' => [
                    ['name' => 'departmentId', 'label' => 'Département', 'type' => 'select', 'endpoint' => '/api/departments', 'labelKey' => 'name'],
                ],
            ],
            'metrics' => [
                'endpoint' => '/api/hr/employees/stats',
                'items' => [
                    ['name' => 'total', 'label' => 'Effectif total', 'type' => 'number'],
                    ['name' => 'active', 'label' => 'En poste', 'type' => 'number'],
                    ['name' => 'onLeave', 'label' => 'En congé', 'type' => 'number'],
                    ['name' => 'hiredThisYear', 'label' => 'Embauches de l\'année', 'type' => 'number'],
                ],
            ],
            'columns' => [
                ['name' => 'employeeNumber', 'label' => 'Matricule', 'type' => 'text', 'sortable' => true, 'width' => '110px'],
                ['name' => 'fullName', 'label' => 'Nom', 'type' => 'text', 'avatar' => true, 'imageField' => 'photo', 'subtitleField' => 'jobTitle'],
                ['name' => 'jobTitle', 'label' => 'Poste', 'type' => 'text', 'sortable' => true],
                ['name' => 'department.name', 'label' => 'Département', 'type' => 'text'],
                ['name' => 'workEmail', 'label' => 'Email', 'type' => 'text'],
                ['name' => 'contractType', 'label' => 'Contrat', 'type' => 'badge', 'enum' => 'hr_contract_type', 'badgeMap' => self::CONTRACT_BADGES],
                ['name' => 'hireDate', 'label' => 'Embauche', 'type' => 'date', 'sortable' => true],
                ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'hr_employee_status', 'badgeMap' => self::EMPLOYEE_BADGES],
            ],
            'filters' => [
                ['name' => 'status', 'label' => 'Statut', 'type' => 'select', 'enum' => 'hr_employee_status'],
                ['name' => 'contractType', 'label' => 'Contrat', 'type' => 'select', 'enum' => 'hr_contract_type'],
                ['name' => 'departmentId', 'label' => 'Département', 'type' => 'select', 'endpoint' => '/api/departments', 'labelKey' => 'name'],
            ],
            'form' => [
                ['label' => 'Identité', 'columns' => 2, 'fields' => [
                    ['name' => 'photo', 'label' => 'Photo', 'type' => 'image', 'hint' => 'PNG ou JPEG, 2 Mo au plus ; une photo au format portrait rend mieux.'],
                    ['name' => 'firstName', 'label' => 'Prénom', 'type' => 'text', 'required' => true],
                    ['name' => 'lastName', 'label' => 'Nom', 'type' => 'text', 'required' => true],
                    ['name' => 'gender', 'label' => 'Genre', 'type' => 'select', 'enum' => 'gender_type'],
                    ['name' => 'birthDate', 'label' => 'Date de naissance', 'type' => 'date'],
                    ['name' => 'nationality', 'label' => 'Nationalité', 'type' => 'text'],
                ]],
                ['label' => 'Poste', 'columns' => 2, 'fields' => [
                    ['name' => 'jobTitle', 'label' => 'Intitulé du poste', 'type' => 'text'],
                    ['name' => 'departmentId', 'label' => 'Département', 'type' => 'relation', 'endpoint' => '/api/departments', 'labelKey' => 'name'],
                    $employee,
                    ['name' => 'status', 'label' => 'Statut', 'type' => 'select', 'enum' => 'hr_employee_status'],
                    ['name' => 'userId', 'label' => 'Compte utilisateur', 'type' => 'relation', 'endpoint' => '/api/users', 'labelKey' => 'email', 'display' => 'user.name', 'hint' => 'Facultatif : relie l\'employé à son accès ERP.'],
                ]],
                ['label' => 'Contrat & rémunération', 'columns' => 2, 'fields' => [
                    ['name' => 'contractType', 'label' => 'Type de contrat', 'type' => 'select', 'enum' => 'hr_contract_type', 'required' => true],
                    ['name' => 'hireDate', 'label' => 'Date d\'embauche', 'type' => 'date'],
                    ['name' => 'endDate', 'label' => 'Fin de contrat', 'type' => 'date'],
                    ['name' => 'annualLeaveDays', 'label' => 'Droits à congés (jours/an)', 'type' => 'number', 'min' => 0, 'step' => 0.5],
                    ['name' => 'salary', 'label' => 'Salaire mensuel brut', 'type' => 'number', 'min' => 0, 'step' => 0.01],
                    ['name' => 'currency', 'label' => 'Devise', 'type' => 'select', 'enum' => 'currency'],
                ]],
                ['label' => 'Coordonnées', 'columns' => 2, 'fields' => [
                    ['name' => 'workEmail', 'label' => 'Email professionnel', 'type' => 'text'],
                    ['name' => 'workPhone', 'label' => 'Téléphone professionnel', 'type' => 'text'],
                    ['name' => 'mobilePhone', 'label' => 'Mobile', 'type' => 'text'],
                    ['name' => 'address', 'label' => 'Adresse', 'type' => 'text'],
                    ['name' => 'city', 'label' => 'Ville', 'type' => 'text'],
                    ['name' => 'country', 'label' => 'Pays', 'type' => 'text'],
                    ['name' => 'emergencyContactName', 'label' => 'Contact d\'urgence', 'type' => 'text'],
                    ['name' => 'emergencyContactPhone', 'label' => 'Téléphone d\'urgence', 'type' => 'text'],
                ]],
                ['label' => 'Notes', 'fields' => [
                    ['name' => 'notes', 'label' => 'Notes internes', 'type' => 'textarea', 'rows' => 4],
                ]],
            ],
            'detail' => [
                ['label' => 'Poste', 'columns' => 2, 'fields' => [
                    ['name' => 'employeeNumber', 'label' => 'Matricule', 'type' => 'text'],
                    ['name' => 'jobTitle', 'label' => 'Poste', 'type' => 'text'],
                    ['name' => 'department.name', 'label' => 'Département', 'type' => 'text'],
                    ['name' => 'manager.name', 'label' => 'Manager', 'type' => 'text'],
                    ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'hr_employee_status', 'badgeMap' => self::EMPLOYEE_BADGES],
                    ['name' => 'user.name', 'label' => 'Compte utilisateur', 'type' => 'text'],
                ]],
                ['label' => 'Contrat', 'columns' => 2, 'fields' => [
                    ['name' => 'contractType', 'label' => 'Type de contrat', 'type' => 'badge', 'enum' => 'hr_contract_type', 'badgeMap' => self::CONTRACT_BADGES],
                    ['name' => 'hireDate', 'label' => 'Embauche', 'type' => 'date'],
                    ['name' => 'endDate', 'label' => 'Fin de contrat', 'type' => 'date'],
                    ['name' => 'salary', 'label' => 'Salaire mensuel brut', 'type' => 'currency'],
                    ['name' => 'currency', 'label' => 'Devise', 'type' => 'text'],
                    ['name' => 'annualLeaveDays', 'label' => 'Droits à congés', 'type' => 'number'],
                ]],
                ['label' => 'Coordonnées', 'columns' => 2, 'fields' => [
                    ['name' => 'workEmail', 'label' => 'Email professionnel', 'type' => 'text'],
                    ['name' => 'workPhone', 'label' => 'Téléphone professionnel', 'type' => 'text'],
                    ['name' => 'mobilePhone', 'label' => 'Mobile', 'type' => 'text'],
                    ['name' => 'city', 'label' => 'Ville', 'type' => 'text'],
                    ['name' => 'country', 'label' => 'Pays', 'type' => 'text'],
                    ['name' => 'emergencyContactName', 'label' => 'Contact d\'urgence', 'type' => 'text'],
                    ['name' => 'emergencyContactPhone', 'label' => 'Téléphone d\'urgence', 'type' => 'text'],
                ]],
                ['label' => 'Solde de congés', 'type' => 'stats', 'endpoint' => '/api/hr/employees/{id}/leave-balance', 'fields' => [
                    ['name' => 'allowance', 'label' => 'Droits annuels', 'type' => 'number'],
                    ['name' => 'taken', 'label' => 'Pris', 'type' => 'number'],
                    ['name' => 'pending', 'label' => 'En attente', 'type' => 'number'],
                    ['name' => 'remaining', 'label' => 'Restant', 'type' => 'number'],
                ]],
                ['label' => 'Congés', 'type' => 'table', 'endpoint' => '/api/hr/leaves?employeeId={id}', 'limit' => 10, 'fields' => [
                    ['name' => 'leaveType.name', 'label' => 'Type', 'type' => 'text'],
                    ['name' => 'startDate', 'label' => 'Du', 'type' => 'date'],
                    ['name' => 'endDate', 'label' => 'Au', 'type' => 'date'],
                    ['name' => 'days', 'label' => 'Jours', 'type' => 'number'],
                    ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'hr_leave_status', 'badgeMap' => self::LEAVE_BADGES],
                ]],
                ['label' => 'Notes de frais', 'type' => 'table', 'endpoint' => '/api/hr/expenses?employeeId={id}', 'limit' => 10, 'fields' => [
                    ['name' => 'title', 'label' => 'Objet', 'type' => 'text'],
                    ['name' => 'expenseDate', 'label' => 'Date', 'type' => 'date'],
                    ['name' => 'amount', 'label' => 'Montant', 'type' => 'currency'],
                    ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'hr_expense_status', 'badgeMap' => self::EXPENSE_BADGES],
                ]],
                ['label' => 'Notes', 'fields' => [['name' => 'notes', 'label' => 'Notes internes', 'type' => 'textarea']]],
            ],
            'kanban' => [
                'groupBy' => 'status',
                'enum' => 'hr_employee_status',
                // Glisser un dossier change son statut (PATCH status).
                'movable' => true,
                'card' => ['title' => 'fullName', 'subtitle' => 'jobTitle', 'meta' => ['department.name', 'workEmail'], 'badge' => ['field' => 'contractType', 'enum' => 'hr_contract_type']],
            ],
        ]);
    }

    private function departments(): array
    {
        return ViewKit::resource([
            'resource' => 'departments',
            'endpoint' => '/api/departments',
            'perm' => 'departments',
            'title' => 'Départements',
            'new' => 'Nouveau département',
            'edit' => 'Modifier le département',
            'record' => 'Département',
            'titleField' => 'name',
            'sort' => ['name', 'asc'],
            'columns' => [
                ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'sortable' => true],
                ['name' => 'description', 'label' => 'Description', 'type' => 'text'],
                ['name' => 'manager.username', 'label' => 'Responsable', 'type' => 'text'],
                ['name' => 'createdAt', 'label' => 'Créé le', 'type' => 'datetime', 'sortable' => true],
            ],
            'form' => [
                ['label' => 'Département', 'columns' => 2, 'fields' => [
                    ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'required' => true],
                    ['name' => 'managerId', 'label' => 'Responsable', 'type' => 'relation', 'endpoint' => '/api/users', 'labelKey' => 'username', 'display' => 'manager.username', 'required' => true],
                    ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'rows' => 3, 'colspan' => 2],
                ]],
            ],
            'related' => [
                ['label' => 'Employés du département', 'type' => 'table', 'endpoint' => '/api/hr/employees?departmentId={id}', 'limit' => 25, 'fields' => [
                    ['name' => 'employeeNumber', 'label' => 'Matricule', 'type' => 'text'],
                    ['name' => 'fullName', 'label' => 'Nom', 'type' => 'text'],
                    ['name' => 'jobTitle', 'label' => 'Poste', 'type' => 'text'],
                    ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'hr_employee_status', 'badgeMap' => self::EMPLOYEE_BADGES],
                ]],
            ],
        ]);
    }

    private function leaves(): array
    {
        $endpoint = '/api/hr/leaves';

        return ViewKit::resource([
            'resource' => 'leaves',
            'endpoint' => $endpoint,
            'perm' => 'leaves',
            'editableWhen' => ['status' => ['draft', 'refused', 'cancelled']],
            'title' => 'Congés',
            'new' => 'Nouvelle demande de congé',
            'edit' => 'Modifier la demande',
            'record' => 'Demande de congé',
            'titleField' => 'title',
            'statusField' => 'status',
            'sort' => ['startDate', 'desc'],
            'metrics' => [
                'endpoint' => $endpoint.'/stats',
                'items' => [
                    ['name' => 'submitted', 'label' => 'À valider', 'type' => 'number'],
                    ['name' => 'onLeaveToday', 'label' => 'Absents aujourd\'hui', 'type' => 'number'],
                    ['name' => 'approved', 'label' => 'Demandes approuvées', 'type' => 'number'],
                    ['name' => 'approvedDays', 'label' => 'Jours accordés', 'type' => 'number'],
                ],
            ],
            'columns' => [
                ['name' => 'employee.name', 'label' => 'Employé', 'type' => 'text', 'avatar' => true, 'imageField' => 'employee.photo'],
                ['name' => 'leaveType.name', 'label' => 'Type', 'type' => 'text'],
                ['name' => 'startDate', 'label' => 'Du', 'type' => 'date', 'sortable' => true],
                ['name' => 'endDate', 'label' => 'Au', 'type' => 'date', 'sortable' => true],
                ['name' => 'days', 'label' => 'Jours', 'type' => 'number', 'sortable' => true],
                ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'hr_leave_status', 'badgeMap' => self::LEAVE_BADGES],
            ],
            'filters' => [
                ['name' => 'status', 'label' => 'Statut', 'type' => 'select', 'enum' => 'hr_leave_status'],
                ['name' => 'employeeId', 'label' => 'Employé', 'type' => 'select', 'endpoint' => '/api/hr/employees', 'labelKey' => 'fullName'],
                ['name' => 'leaveTypeId', 'label' => 'Type', 'type' => 'select', 'endpoint' => '/api/hr/leave-types', 'labelKey' => 'name'],
                ['name' => 'from', 'label' => 'À partir du', 'type' => 'date'],
            ],
            'form' => [
                ['label' => 'Demande', 'columns' => 2, 'fields' => [
                    ['name' => 'employeeId', 'label' => 'Employé', 'type' => 'relation', 'endpoint' => '/api/hr/employees', 'labelKey' => 'fullName', 'required' => true],
                    ['name' => 'leaveTypeId', 'label' => 'Type d\'absence', 'type' => 'relation', 'endpoint' => '/api/hr/leave-types?active=true', 'labelKey' => 'name', 'required' => true],
                    ['name' => 'startDate', 'label' => 'Du', 'type' => 'date', 'required' => true],
                    ['name' => 'endDate', 'label' => 'Au (inclus)', 'type' => 'date', 'required' => true],
                    ['name' => 'halfDay', 'label' => 'Demi-journée', 'type' => 'boolean', 'hint' => 'Pour une absence d\'une demi-journée sur un seul jour.'],
                    ['name' => 'reason', 'label' => 'Motif', 'type' => 'textarea', 'rows' => 3, 'colspan' => 2],
                ]],
            ],
            'detail' => [
                ['label' => 'Demande', 'columns' => 2, 'fields' => [
                    ['name' => 'employee.name', 'label' => 'Employé', 'type' => 'text'],
                    ['name' => 'leaveType.name', 'label' => 'Type', 'type' => 'text'],
                    ['name' => 'startDate', 'label' => 'Du', 'type' => 'date'],
                    ['name' => 'endDate', 'label' => 'Au', 'type' => 'date'],
                    ['name' => 'days', 'label' => 'Jours ouvrés', 'type' => 'number'],
                    ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'hr_leave_status', 'badgeMap' => self::LEAVE_BADGES],
                    ['name' => 'reason', 'label' => 'Motif', 'type' => 'textarea'],
                ]],
                ['label' => 'Décision', 'columns' => 2, 'fields' => [
                    ['name' => 'decidedBy.name', 'label' => 'Décidé par', 'type' => 'text'],
                    ['name' => 'decidedAt', 'label' => 'Le', 'type' => 'datetime'],
                    ['name' => 'decisionComment', 'label' => 'Commentaire', 'type' => 'textarea'],
                ]],
            ],
            'transitions' => [
                ['visibleWhen' => ['status' => ['draft']]] + ViewKit::transition($endpoint, 'submit', 'Soumettre', 'leaves', null, 'primary'),
                ['permission' => 'approve_leaves', 'visibleWhen' => ['status' => ['submitted']]] + ViewKit::transition($endpoint, 'approve', 'Approuver', 'leaves', null, 'primary'),
                ['permission' => 'approve_leaves', 'visibleWhen' => ['status' => ['submitted']]] + ViewKit::transition($endpoint, 'refuse', 'Refuser', 'leaves', 'Refuser cette demande de congé ?', 'danger'),
                ['visibleWhen' => ['status' => ['draft', 'submitted', 'approved']]] + ViewKit::transition($endpoint, 'cancel', 'Annuler la demande', 'leaves', 'Annuler cette demande ?'),
                ['visibleWhen' => ['status' => ['refused', 'cancelled']]] + ViewKit::transition($endpoint, 'reset', 'Remettre en brouillon', 'leaves'),
            ],
            'kanban' => [
                'groupBy' => 'status',
                'enum' => 'hr_leave_status',
                'card' => ['title' => 'employee.name', 'subtitle' => 'leaveType.name', 'meta' => ['days', 'startDate']],
                // Le statut d'un congé suit son circuit de validation : déposer une
                // carte dans une colonne déclenche la transition correspondante
                // (droits et contrôles compris), jamais une écriture directe.
                'movable' => true,
                'moves' => [
                    'draft' => $endpoint.'/{id}/reset',
                    'submitted' => $endpoint.'/{id}/submit',
                    'approved' => $endpoint.'/{id}/approve',
                    'refused' => $endpoint.'/{id}/refuse',
                    'cancelled' => $endpoint.'/{id}/cancel',
                ],
            ],
            'calendar' => ['start' => 'startDate', 'end' => 'endDate', 'title' => 'title', 'color' => 'leaveType.color', 'status' => 'status', 'exclude' => ['refused', 'cancelled']],
        ]);
    }

    private function leaveTypes(): array
    {
        return ViewKit::resource([
            'resource' => 'leave-types',
            'endpoint' => '/api/hr/leave-types',
            'perm' => 'leave_types',
            'title' => 'Types d\'absence',
            'new' => 'Nouveau type d\'absence',
            'record' => 'Type d\'absence',
            'titleField' => 'name',
            'sort' => ['name', 'asc'],
            'columns' => [
                ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'sortable' => true, 'colorField' => 'color'],
                ['name' => 'code', 'label' => 'Code', 'type' => 'text', 'sortable' => true],
                ['name' => 'paid', 'label' => 'Rémunéré', 'type' => 'boolean'],
                ['name' => 'deductsFromBalance', 'label' => 'Décompté du solde', 'type' => 'boolean'],
                ['name' => 'requiresApproval', 'label' => 'Approbation', 'type' => 'boolean'],
                ['name' => 'active', 'label' => 'Actif', 'type' => 'boolean'],
            ],
            'form' => [
                ['label' => 'Type d\'absence', 'columns' => 2, 'fields' => [
                    ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'required' => true],
                    ['name' => 'code', 'label' => 'Code', 'type' => 'text', 'required' => true],
                    ['name' => 'color', 'label' => 'Couleur', 'type' => 'color'],
                    ['name' => 'maxDaysPerRequest', 'label' => 'Durée maximale par demande (jours)', 'type' => 'number', 'min' => 0, 'step' => 0.5],
                    ['name' => 'paid', 'label' => 'Rémunéré', 'type' => 'boolean'],
                    ['name' => 'deductsFromBalance', 'label' => 'Décompté du solde annuel', 'type' => 'boolean'],
                    ['name' => 'requiresApproval', 'label' => 'Soumis à approbation', 'type' => 'boolean'],
                    ['name' => 'active', 'label' => 'Actif', 'type' => 'boolean'],
                ]],
            ],
        ]);
    }

    private function jobs(): array
    {
        return ViewKit::resource([
            'resource' => 'jobs',
            'endpoint' => '/api/hr/jobs',
            'perm' => 'jobs',
            'title' => 'Postes à pourvoir',
            'new' => 'Nouveau poste',
            'edit' => 'Modifier le poste',
            'record' => 'Poste',
            'titleField' => 'title',
            'statusField' => 'status',
            'columns' => [
                ['name' => 'title', 'label' => 'Poste', 'type' => 'text', 'sortable' => true],
                ['name' => 'department.name', 'label' => 'Département', 'type' => 'text'],
                ['name' => 'location', 'label' => 'Lieu', 'type' => 'text'],
                ['name' => 'contractType', 'label' => 'Contrat', 'type' => 'badge', 'enum' => 'hr_contract_type', 'badgeMap' => self::CONTRACT_BADGES],
                ['name' => 'openings', 'label' => 'Postes', 'type' => 'number', 'sortable' => true],
                ['name' => 'applicantsCount', 'label' => 'Candidatures', 'type' => 'number'],
                ['name' => 'deadline', 'label' => 'Date limite', 'type' => 'date', 'sortable' => true],
                ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'hr_job_status', 'badgeMap' => self::JOB_BADGES],
            ],
            'filters' => [
                ['name' => 'status', 'label' => 'Statut', 'type' => 'select', 'enum' => 'hr_job_status'],
                ['name' => 'departmentId', 'label' => 'Département', 'type' => 'select', 'endpoint' => '/api/departments', 'labelKey' => 'name'],
            ],
            'form' => [
                ['label' => 'Poste', 'columns' => 2, 'fields' => [
                    ['name' => 'title', 'label' => 'Intitulé', 'type' => 'text', 'required' => true, 'colspan' => 2],
                    ['name' => 'departmentId', 'label' => 'Département', 'type' => 'relation', 'endpoint' => '/api/departments', 'labelKey' => 'name'],
                    ['name' => 'location', 'label' => 'Lieu', 'type' => 'text'],
                    ['name' => 'contractType', 'label' => 'Contrat', 'type' => 'select', 'enum' => 'hr_contract_type', 'required' => true],
                    ['name' => 'openings', 'label' => 'Nombre de postes', 'type' => 'number', 'min' => 1],
                    ['name' => 'status', 'label' => 'Statut', 'type' => 'select', 'enum' => 'hr_job_status'],
                    ['name' => 'deadline', 'label' => 'Date limite de candidature', 'type' => 'date'],
                ]],
                ['label' => 'Rémunération', 'columns' => 3, 'fields' => [
                    ['name' => 'salaryMin', 'label' => 'Salaire minimum', 'type' => 'number', 'min' => 0],
                    ['name' => 'salaryMax', 'label' => 'Salaire maximum', 'type' => 'number', 'min' => 0],
                    ['name' => 'currency', 'label' => 'Devise', 'type' => 'select', 'enum' => 'currency'],
                ]],
                ['label' => 'Description', 'fields' => [
                    ['name' => 'description', 'label' => 'Missions', 'type' => 'textarea', 'rows' => 5],
                    ['name' => 'requirements', 'label' => 'Profil recherché', 'type' => 'textarea', 'rows' => 4],
                ]],
            ],
            // Offres en cartes : poste, lieu, candidatures reçues et date limite d'un coup d'œil.
            'cards' => [
                'titleField' => 'title',
                'subtitleField' => 'department.name',
                'badge' => ['field' => 'status', 'enum' => 'hr_job_status', 'badgeMap' => self::JOB_BADGES],
                'fields' => [
                    ['name' => 'location', 'label' => 'Lieu', 'icon' => 'building'],
                    ['name' => 'openings', 'label' => 'Postes', 'icon' => 'users', 'type' => 'number'],
                    ['name' => 'applicantsCount', 'label' => 'Candidatures', 'icon' => 'user-search', 'type' => 'number'],
                    ['name' => 'deadline', 'label' => 'Date limite', 'icon' => 'calendar', 'type' => 'date'],
                ],
            ],
            'related' => [
                ['label' => 'Candidatures', 'type' => 'table', 'endpoint' => '/api/hr/applicants?jobPositionId={id}', 'limit' => 25, 'fields' => [
                    ['name' => 'fullName', 'label' => 'Candidat', 'type' => 'text'],
                    ['name' => 'email', 'label' => 'Email', 'type' => 'text'],
                    ['name' => 'rating', 'label' => 'Évaluation', 'type' => 'rating'],
                    ['name' => 'stage', 'label' => 'Étape', 'type' => 'badge', 'enum' => 'hr_applicant_stage', 'badgeMap' => self::STAGE_BADGES],
                ]],
            ],
        ]);
    }

    private function applicants(): array
    {
        $endpoint = '/api/hr/applicants';

        return ViewKit::resource([
            'resource' => 'applicants',
            'endpoint' => $endpoint,
            'perm' => 'applicants',
            'title' => 'Candidatures',
            'new' => 'Nouvelle candidature',
            'edit' => 'Modifier la candidature',
            'record' => 'Candidature',
            'titleField' => 'fullName',
            'statusField' => 'stage',
            'columns' => [
                ['name' => 'fullName', 'label' => 'Candidat', 'type' => 'text', 'avatar' => true],
                ['name' => 'jobPosition.name', 'label' => 'Poste', 'type' => 'text'],
                ['name' => 'email', 'label' => 'Email', 'type' => 'text'],
                ['name' => 'source', 'label' => 'Source', 'type' => 'text'],
                ['name' => 'rating', 'label' => 'Évaluation', 'type' => 'rating', 'sortable' => true],
                ['name' => 'stage', 'label' => 'Étape', 'type' => 'badge', 'enum' => 'hr_applicant_stage', 'badgeMap' => self::STAGE_BADGES],
                ['name' => 'createdAt', 'label' => 'Reçue le', 'type' => 'date', 'sortable' => true],
            ],
            'filters' => [
                ['name' => 'stage', 'label' => 'Étape', 'type' => 'select', 'enum' => 'hr_applicant_stage'],
                ['name' => 'jobPositionId', 'label' => 'Poste', 'type' => 'select', 'endpoint' => '/api/hr/jobs', 'labelKey' => 'title'],
            ],
            'form' => [
                ['label' => 'Candidat', 'columns' => 2, 'fields' => [
                    ['name' => 'firstName', 'label' => 'Prénom', 'type' => 'text', 'required' => true],
                    ['name' => 'lastName', 'label' => 'Nom', 'type' => 'text', 'required' => true],
                    ['name' => 'email', 'label' => 'Email', 'type' => 'text'],
                    ['name' => 'phone', 'label' => 'Téléphone', 'type' => 'text'],
                    ['name' => 'linkedinUrl', 'label' => 'Profil LinkedIn', 'type' => 'text'],
                    ['name' => 'source', 'label' => 'Source', 'type' => 'text', 'placeholder' => 'Site carrière, cooptation, cabinet…'],
                ]],
                ['label' => 'Candidature', 'columns' => 2, 'fields' => [
                    ['name' => 'jobPositionId', 'label' => 'Poste', 'type' => 'relation', 'endpoint' => '/api/hr/jobs', 'labelKey' => 'title', 'display' => 'jobPosition.name', 'required' => true],
                    ['name' => 'stage', 'label' => 'Étape', 'type' => 'select', 'enum' => 'hr_applicant_stage', 'exclude' => ['hired']],
                    ['name' => 'rating', 'label' => 'Évaluation (0 à 5)', 'type' => 'range', 'min' => 0, 'max' => 5],
                    ['name' => 'expectedSalary', 'label' => 'Prétentions salariales', 'type' => 'number', 'min' => 0],
                    ['name' => 'availabilityDate', 'label' => 'Disponibilité', 'type' => 'date'],
                    ['name' => 'notes', 'label' => 'Notes d\'entretien', 'type' => 'textarea', 'rows' => 4, 'colspan' => 2],
                ]],
            ],
            'detail' => [
                ['label' => 'Candidat', 'columns' => 2, 'fields' => [
                    ['name' => 'email', 'label' => 'Email', 'type' => 'text'],
                    ['name' => 'phone', 'label' => 'Téléphone', 'type' => 'text'],
                    ['name' => 'linkedinUrl', 'label' => 'LinkedIn', 'type' => 'url'],
                    ['name' => 'source', 'label' => 'Source', 'type' => 'text'],
                ]],
                ['label' => 'Candidature', 'columns' => 2, 'fields' => [
                    ['name' => 'jobPosition.name', 'label' => 'Poste', 'type' => 'text'],
                    ['name' => 'stage', 'label' => 'Étape', 'type' => 'badge', 'enum' => 'hr_applicant_stage', 'badgeMap' => self::STAGE_BADGES],
                    ['name' => 'rating', 'label' => 'Évaluation', 'type' => 'rating'],
                    ['name' => 'expectedSalary', 'label' => 'Prétentions', 'type' => 'currency'],
                    ['name' => 'availabilityDate', 'label' => 'Disponibilité', 'type' => 'date'],
                    ['name' => 'employee.name', 'label' => 'Dossier employé', 'type' => 'text'],
                    ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea'],
                ]],
            ],
            'transitions' => [
                ['permission' => 'create_employees', 'visibleWhen' => ['stage' => ['new', 'screening', 'interview', 'offer']]] + ViewKit::transition($endpoint, 'hire', 'Embaucher', 'applicants', 'Créer le dossier employé de ce candidat ?', 'primary'),
                ['visibleWhen' => ['stage' => ['new', 'screening', 'interview', 'offer']]] + ViewKit::transition($endpoint, 'refuse', 'Refuser la candidature', 'applicants', 'Refuser cette candidature ?', 'danger'),
            ],
            'kanban' => [
                'groupBy' => 'stage',
                'groupEndpoint' => $endpoint.'/stages',
                'card' => ['title' => 'fullName', 'subtitle' => 'jobPosition.name', 'meta' => ['expectedSalary', 'source'], 'rating' => 'rating'],
                'movable' => true,
            ],
        ]);
    }

    private function expenses(): array
    {
        $endpoint = '/api/hr/expenses';

        return ViewKit::resource([
            'resource' => 'expenses',
            'endpoint' => $endpoint,
            'perm' => 'expenses',
            'editableWhen' => ['status' => ['draft', 'refused']],
            'title' => 'Notes de frais',
            'new' => 'Nouvelle note de frais',
            'edit' => 'Modifier la note de frais',
            'record' => 'Note de frais',
            'titleField' => 'title',
            'statusField' => 'status',
            'sort' => ['expenseDate', 'desc'],
            'metrics' => [
                'endpoint' => $endpoint.'/stats',
                'items' => [
                    ['name' => 'submittedCount', 'label' => 'À valider', 'type' => 'number'],
                    ['name' => 'submittedAmount', 'label' => 'Montant à valider', 'type' => 'currency'],
                    ['name' => 'approvedAmount', 'label' => 'À rembourser', 'type' => 'currency'],
                    ['name' => 'paidAmount', 'label' => 'Remboursé', 'type' => 'currency'],
                ],
            ],
            'columns' => [
                ['name' => 'expenseDate', 'label' => 'Date', 'type' => 'date', 'sortable' => true],
                ['name' => 'employee.name', 'label' => 'Employé', 'type' => 'text', 'avatar' => true, 'imageField' => 'employee.photo'],
                ['name' => 'title', 'label' => 'Objet', 'type' => 'text', 'sortable' => true],
                ['name' => 'category', 'label' => 'Catégorie', 'type' => 'select', 'enum' => 'hr_expense_category'],
                ['name' => 'amount', 'label' => 'Montant', 'type' => 'currency', 'sortable' => true, 'currencyField' => 'currency'],
                ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'hr_expense_status', 'badgeMap' => self::EXPENSE_BADGES],
            ],
            'filters' => [
                ['name' => 'status', 'label' => 'Statut', 'type' => 'select', 'enum' => 'hr_expense_status'],
                ['name' => 'category', 'label' => 'Catégorie', 'type' => 'select', 'enum' => 'hr_expense_category'],
                ['name' => 'employeeId', 'label' => 'Employé', 'type' => 'select', 'endpoint' => '/api/hr/employees', 'labelKey' => 'fullName'],
            ],
            'form' => [
                ['label' => 'Dépense', 'columns' => 2, 'fields' => [
                    ['name' => 'employeeId', 'label' => 'Employé', 'type' => 'relation', 'endpoint' => '/api/hr/employees', 'labelKey' => 'fullName', 'required' => true],
                    ['name' => 'expenseDate', 'label' => 'Date de la dépense', 'type' => 'date', 'required' => true],
                    ['name' => 'title', 'label' => 'Objet', 'type' => 'text', 'required' => true, 'colspan' => 2],
                    ['name' => 'category', 'label' => 'Catégorie', 'type' => 'select', 'enum' => 'hr_expense_category'],
                    ['name' => 'amount', 'label' => 'Montant', 'type' => 'number', 'min' => 0, 'step' => 0.01, 'required' => true],
                    ['name' => 'currency', 'label' => 'Devise', 'type' => 'select', 'enum' => 'currency'],
                    ['name' => 'description', 'label' => 'Détails', 'type' => 'textarea', 'rows' => 3, 'colspan' => 2],
                ]],
            ],
            'detail' => [
                ['label' => 'Dépense', 'columns' => 2, 'fields' => [
                    ['name' => 'employee.name', 'label' => 'Employé', 'type' => 'text'],
                    ['name' => 'expenseDate', 'label' => 'Date', 'type' => 'date'],
                    ['name' => 'category', 'label' => 'Catégorie', 'type' => 'select', 'enum' => 'hr_expense_category'],
                    ['name' => 'amount', 'label' => 'Montant', 'type' => 'currency'],
                    ['name' => 'currency', 'label' => 'Devise', 'type' => 'text'],
                    ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'hr_expense_status', 'badgeMap' => self::EXPENSE_BADGES],
                    ['name' => 'description', 'label' => 'Détails', 'type' => 'textarea'],
                ]],
                ['label' => 'Suivi', 'columns' => 3, 'fields' => [
                    ['name' => 'decidedBy.name', 'label' => 'Décidé par', 'type' => 'text'],
                    ['name' => 'decidedAt', 'label' => 'Le', 'type' => 'datetime'],
                    ['name' => 'paidAt', 'label' => 'Remboursé le', 'type' => 'datetime'],
                ]],
            ],
            'transitions' => [
                ['visibleWhen' => ['status' => ['draft', 'refused']]] + ViewKit::transition($endpoint, 'submit', 'Soumettre', 'expenses', null, 'primary'),
                ['permission' => 'approve_expenses', 'visibleWhen' => ['status' => ['submitted']]] + ViewKit::transition($endpoint, 'approve', 'Approuver', 'expenses', null, 'primary'),
                ['permission' => 'approve_expenses', 'visibleWhen' => ['status' => ['submitted']]] + ViewKit::transition($endpoint, 'refuse', 'Refuser', 'expenses', 'Refuser cette note de frais ?', 'danger'),
                ['permission' => 'approve_expenses', 'visibleWhen' => ['status' => ['approved']]] + ViewKit::transition($endpoint, 'pay', 'Marquer comme remboursée', 'expenses', null, 'primary'),
            ],
        ]);
    }

    private function attendances(): array
    {
        return ViewKit::resource([
            'resource' => 'attendances',
            'endpoint' => '/api/hr/attendances',
            'perm' => 'attendances',
            'title' => 'Présences',
            'new' => 'Nouveau pointage',
            'record' => 'Pointage',
            'titleField' => 'employee.name',
            'sort' => ['workDate', 'desc'],
            'columns' => [
                ['name' => 'workDate', 'label' => 'Jour', 'type' => 'date', 'sortable' => true],
                ['name' => 'employee.name', 'label' => 'Employé', 'type' => 'text', 'avatar' => true, 'imageField' => 'employee.photo'],
                ['name' => 'checkIn', 'label' => 'Arrivée', 'type' => 'time'],
                ['name' => 'checkOut', 'label' => 'Départ', 'type' => 'time'],
                ['name' => 'workedHours', 'label' => 'Heures', 'type' => 'number', 'sortable' => true],
                ['name' => 'note', 'label' => 'Note', 'type' => 'text'],
            ],
            'filters' => [
                ['name' => 'employeeId', 'label' => 'Employé', 'type' => 'select', 'endpoint' => '/api/hr/employees', 'labelKey' => 'fullName'],
                ['name' => 'from', 'label' => 'Du', 'type' => 'date'],
                ['name' => 'to', 'label' => 'Au', 'type' => 'date'],
            ],
            'form' => [
                ['label' => 'Pointage', 'columns' => 2, 'fields' => [
                    ['name' => 'employeeId', 'label' => 'Employé', 'type' => 'relation', 'endpoint' => '/api/hr/employees', 'labelKey' => 'fullName', 'required' => true, 'colspan' => 2],
                    ['name' => 'checkIn', 'label' => 'Arrivée', 'type' => 'datetime', 'required' => true],
                    ['name' => 'checkOut', 'label' => 'Départ', 'type' => 'datetime'],
                    ['name' => 'note', 'label' => 'Note', 'type' => 'text', 'colspan' => 2],
                ]],
            ],
        ]);
    }
}
