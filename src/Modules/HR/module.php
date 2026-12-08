<?php

/*
 * Module Ressources humaines.
 *
 * Chaque application du lanceur ouvre une ressource qui a une vue liste dans
 * HRViewSeeder (sinon GET /api/apps la masque) et figure dans HRMenuSeeder.
 * Les couleurs sont celles des tuiles : le frontend ne connaît aucun module et
 * n'en invente donc aucune.
 */

return [
    'code' => 'hr',
    'name' => 'Ressources humaines',
    'description' => 'Employés, congés, recrutement, notes de frais et présences',
    'version' => '2.2.3',
    'license' => 'LicenseRef-ERPAgile-Freemium',
    'icon' => 'users',
    'route' => '/hr',

    'module' => [
        'icon' => 'users',
        'route' => '/hr',
        'core' => false,
    ],

    // Freemium : tout le module est ouvert pendant les 30 jours d'essai ; ensuite,
    // sans abonnement, seules les applications marquées `premium` passent en
    // lecture seule (écritures sur leurs chemins `api` refusées), les autres
    // restent gratuites. Le prix est fixé par le Marketplace.
    'pricing' => [
        'type' => 'freemium',
        'trialDays' => 30,
    ],

    'dependencies' => [],

    'install' => [
        'migrations' => true,
        'seeders' => true,
    ],

    // Énumérations citées par les descripteurs (clé `enum`), traduites dans
    // translations/enums.{locale}.yaml.
    'enums' => [
        'hr_contract_type' => App\Modules\HR\Domain\Enum\ContractType::class,
        'hr_employee_status' => App\Modules\HR\Domain\Enum\EmployeeStatus::class,
        'hr_leave_status' => App\Modules\HR\Domain\Enum\LeaveStatus::class,
        'hr_job_status' => App\Modules\HR\Domain\Enum\JobStatus::class,
        'hr_applicant_stage' => App\Modules\HR\Domain\Enum\ApplicantStage::class,
        'hr_expense_status' => App\Modules\HR\Domain\Enum\ExpenseStatus::class,
        'hr_expense_category' => App\Modules\HR\Domain\Enum\ExpenseCategory::class,
    ],

    'apps' => [
        ['code' => 'employees', 'label' => 'Employés', 'description' => 'Dossiers du personnel, postes et contrats', 'icon' => 'users', 'color' => '#14B8A6', 'route' => '/hr/employees', 'position' => 30, 'requiredPermission' => 'view_employees', 'requiredAccessLevel' => 'READ'],
        ['code' => 'departments', 'label' => 'Départements', 'description' => 'Organisation et responsables', 'icon' => 'sitemap', 'color' => '#6366F1', 'route' => '/hr/departments', 'position' => 31, 'requiredPermission' => 'view_departments', 'requiredAccessLevel' => 'READ'],
        ['code' => 'leaves', 'label' => 'Congés', 'description' => 'Demandes d\'absence et validations', 'icon' => 'beach', 'color' => '#F59E0B', 'route' => '/hr/leaves', 'position' => 32, 'requiredPermission' => 'view_leaves', 'requiredAccessLevel' => 'READ'],
        ['code' => 'recruitment', 'premium' => true, 'api' => ['/api/hr/jobs', '/api/hr/applicants'], 'label' => 'Recrutement', 'description' => 'Postes ouverts et candidatures', 'icon' => 'user-search', 'color' => '#8B5CF6', 'route' => '/hr/jobs', 'position' => 33, 'requiredPermission' => 'view_jobs', 'requiredAccessLevel' => 'READ'],
        ['code' => 'expenses', 'premium' => true, 'api' => ['/api/hr/expenses'], 'label' => 'Notes de frais', 'description' => 'Dépenses des collaborateurs et remboursements', 'icon' => 'receipt', 'color' => '#EF4444', 'route' => '/hr/expenses', 'position' => 34, 'requiredPermission' => 'view_expenses', 'requiredAccessLevel' => 'READ'],
        ['code' => 'attendances', 'premium' => true, 'api' => ['/api/hr/attendances'], 'label' => 'Présences', 'description' => 'Pointages et heures travaillées', 'icon' => 'clock', 'color' => '#0EA5E9', 'route' => '/hr/attendances', 'position' => 35, 'requiredPermission' => 'view_attendances', 'requiredAccessLevel' => 'READ'],
    ],
];
