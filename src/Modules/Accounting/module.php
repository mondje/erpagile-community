<?php

/*
 * Module Comptabilité : facturation clients et fournisseurs, règlements,
 * écritures en partie double, balance générale et états financiers (référentiel du pays : SYSCOHADA révisé…).
 * Comptabiliser une facture ou un règlement génère son écriture équilibrée.
 */

return [
    'code' => 'accounting',
    'name' => 'Comptabilité',
    'description' => 'Facturation, règlements, écritures, balance et états financiers selon le référentiel du pays',
    'version' => '1.6.2',
    'license' => 'LicenseRef-ERPAgile-Freemium',
    'icon' => 'calculator',
    'route' => '/accounting',

    'module' => [
        'icon' => 'calculator',
        'route' => '/accounting',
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

    'dependencies' => [
        ['code' => 'crm', 'version' => '^1.0'],
        ['code' => 'purchase', 'version' => '^1.0'],
    ],

    'install' => [
        'migrations' => true,
        'seeders' => true,
    ],

    'enums' => [
        'accounting_account_type' => App\Modules\Accounting\Domain\Enum\AccountType::class,
        'accounting_journal_type' => App\Modules\Accounting\Domain\Enum\JournalType::class,
        'accounting_invoice_type' => App\Modules\Accounting\Domain\Enum\InvoiceType::class,
        'accounting_invoice_status' => App\Modules\Accounting\Domain\Enum\InvoiceStatus::class,
        'accounting_entry_status' => App\Modules\Accounting\Domain\Enum\EntryStatus::class,
        'accounting_fiscal_year_status' => App\Modules\Accounting\Domain\Enum\FiscalYearStatus::class,
        'accounting_payment_method' => App\Modules\Accounting\Domain\Enum\PaymentMethod::class,
        'accounting_tax_scope' => App\Modules\Accounting\Domain\Enum\TaxScope::class,
        'accounting_bank_statement_status' => App\Modules\Accounting\Domain\Enum\BankStatementStatus::class,
        'accounting_bank_line_status' => App\Modules\Accounting\Domain\Enum\BankLineStatus::class,
        'accounting_recurring_frequency' => App\Modules\Accounting\Domain\Enum\RecurringFrequency::class,
        'accounting_recurring_status' => App\Modules\Accounting\Domain\Enum\RecurringStatus::class,
    ],

    'apps' => [
        ['code' => 'invoicing', 'label' => 'Facturation', 'description' => 'Factures clients, avoirs et encaissements', 'icon' => 'file-invoice', 'color' => '#059669', 'route' => '/accounting/customer-invoices', 'position' => 70, 'requiredPermission' => 'view_invoices', 'requiredAccessLevel' => 'READ'],
        ['code' => 'bills', 'label' => 'Factures fournisseurs', 'description' => 'Factures d\'achat et décaissements', 'icon' => 'receipt', 'color' => '#10B981', 'route' => '/accounting/supplier-bills', 'position' => 71, 'requiredPermission' => 'view_invoices', 'requiredAccessLevel' => 'READ'],
        ['code' => 'bank', 'premium' => true, 'api' => ['/api/accounting/bank-accounts', '/api/accounting/bank-statements'], 'label' => 'Banque', 'description' => 'Comptes bancaires, relevés et rapprochement bancaire', 'icon' => 'building-bank', 'color' => '#0F766E', 'route' => '/accounting/bank-reconciliation', 'position' => 73, 'requiredPermission' => 'view_bank_statements', 'requiredAccessLevel' => 'READ'],
        ['code' => 'analytic', 'premium' => true, 'api' => ['/api/accounting/analytic-plans', '/api/accounting/analytic-accounts', '/api/accounting/budgets'], 'label' => 'Analytique et budgets', 'description' => 'Résultats par projet ou agence, budgets et réalisé', 'icon' => 'chart-pie', 'color' => '#065F46', 'route' => '/accounting/analytic-accounts', 'position' => 74, 'requiredPermission' => 'view_analytic_accounts', 'requiredAccessLevel' => 'READ'],
        ['code' => 'accounting', 'premium' => true, 'api' => ['/api/accounting/entries', '/api/accounting/accounts', '/api/accounting/journals', '/api/accounting/fiscal-years', '/api/accounting/reconciliation'], 'label' => 'Comptabilité', 'description' => 'Écritures, journaux et balance générale', 'icon' => 'calculator', 'color' => '#047857', 'route' => '/accounting/entries', 'position' => 72, 'requiredPermission' => 'view_journal_entries', 'requiredAccessLevel' => 'READ'],
    ],
];
