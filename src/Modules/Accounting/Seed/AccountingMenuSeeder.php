<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Seed;

use App\Core\View\DescriptorSeeder;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class AccountingMenuSeeder
{
    public const TREE = [
        ['code' => 'dashboard', 'label' => 'Tableau de bord', 'icon' => 'dashboard', 'route' => '/accounting/dashboard', 'permission' => 'view_invoices'],
        ['code' => 'customers', 'label' => 'Clients', 'icon' => 'receipt', 'children' => [
            ['code' => 'invoices', 'label' => 'Factures clients', 'route' => '/accounting/customer-invoices', 'permission' => 'view_invoices', 'icon' => 'file-invoice'],
            ['code' => 'recurring', 'label' => 'Factures récurrentes', 'route' => '/accounting/recurring-invoices', 'permission' => 'view_recurring_invoices', 'icon' => 'calendar-repeat'],
            ['code' => 'customers', 'label' => 'Clients', 'route' => '/crm/customers', 'permission' => 'view_customers', 'icon' => 'building-store'],
        ]],
        ['code' => 'suppliers', 'label' => 'Fournisseurs', 'icon' => 'truck', 'children' => [
            ['code' => 'bills', 'label' => 'Factures fournisseurs', 'route' => '/accounting/supplier-bills', 'permission' => 'view_invoices', 'icon' => 'file-invoice'],
            ['code' => 'suppliers', 'label' => 'Fournisseurs', 'route' => '/purchase/suppliers', 'permission' => 'view_suppliers', 'icon' => 'truck'],
        ]],
        ['code' => 'treasury', 'label' => 'Trésorerie', 'icon' => 'cash', 'children' => [
            ['code' => 'payments', 'label' => 'Règlements', 'route' => '/accounting/payments', 'permission' => 'view_payments', 'icon' => 'cash'],
            ['code' => 'bank_reconciliation', 'label' => 'Rapprochement bancaire', 'route' => '/accounting/bank-reconciliation', 'permission' => 'view_bank_statements', 'icon' => 'building-bank'],
            ['code' => 'bank_statements', 'label' => 'Relevés bancaires', 'route' => '/accounting/bank-statements', 'permission' => 'view_bank_statements', 'icon' => 'file-text'],
            ['code' => 'bank_accounts', 'label' => 'Comptes bancaires', 'route' => '/accounting/bank-accounts', 'permission' => 'view_bank_accounts', 'icon' => 'credit-card'],
        ]],
        ['code' => 'ledger', 'label' => 'Comptabilité', 'icon' => 'book', 'children' => [
            ['code' => 'entries', 'label' => 'Écritures', 'route' => '/accounting/entries', 'permission' => 'view_journal_entries', 'icon' => 'notebook'],
            ['code' => 'balance', 'label' => 'Balance générale', 'route' => '/accounting/balance', 'permission' => 'view_accounts', 'icon' => 'scale'],
            ['code' => 'general_ledger', 'label' => 'Grand livre', 'route' => '/accounting/reports/general-ledger', 'permission' => 'view_journal_entries', 'icon' => 'book'],
            ['code' => 'reconciliation', 'label' => 'Lettrage', 'route' => '/accounting/reconciliation', 'permission' => 'view_journal_entries', 'icon' => 'link'],
            ['code' => 'fiscal_years', 'label' => 'Exercices et clôture', 'route' => '/accounting/fiscal-years', 'permission' => 'view_fiscal_years', 'icon' => 'calendar-check'],
        ]],
        ['code' => 'statements', 'label' => 'États financiers', 'icon' => 'file-bar-chart', 'children' => [
            ['code' => 'balance_sheet', 'label' => 'Bilan', 'route' => '/accounting/reports/balance-sheet', 'permission' => 'view_journal_entries', 'icon' => 'scale'],
            ['code' => 'income_statement', 'label' => 'Compte de résultat', 'route' => '/accounting/reports/income-statement', 'permission' => 'view_journal_entries', 'icon' => 'chart-line'],
            ['code' => 'vat_return', 'label' => 'Déclaration de TVA', 'route' => '/accounting/reports/vat', 'permission' => 'view_journal_entries', 'icon' => 'percentage'],
        ]],
        ['code' => 'analytic', 'label' => 'Analytique et budgets', 'icon' => 'chart-pie', 'children' => [
            ['code' => 'analytic_report', 'label' => 'Résultat analytique', 'route' => '/accounting/reports/analytic', 'permission' => 'view_analytic_accounts', 'icon' => 'chart-pie'],
            ['code' => 'budget_report', 'label' => 'Budgets : prévu et réalisé', 'route' => '/accounting/reports/budgets', 'permission' => 'view_budgets', 'icon' => 'chart-bar'],
            ['code' => 'budgets', 'label' => 'Budgets', 'route' => '/accounting/budgets', 'permission' => 'view_budgets', 'icon' => 'coins'],
            ['code' => 'analytic_accounts', 'label' => 'Comptes analytiques', 'route' => '/accounting/analytic-accounts', 'permission' => 'view_analytic_accounts', 'icon' => 'tags'],
            ['code' => 'analytic_plans', 'label' => 'Axes analytiques', 'route' => '/accounting/analytic-plans', 'permission' => 'view_analytic_plans', 'icon' => 'layers'],
        ]],
        ['code' => 'config', 'label' => 'Configuration', 'icon' => 'settings', 'children' => [
            ['code' => 'accounts', 'label' => 'Plan comptable', 'route' => '/accounting/accounts', 'permission' => 'view_accounts', 'icon' => 'list-numbers'],
            ['code' => 'journals', 'label' => 'Journaux', 'route' => '/accounting/journals', 'permission' => 'view_journals', 'icon' => 'books'],
            ['code' => 'taxes', 'label' => 'Taxes', 'route' => '/accounting/taxes', 'permission' => 'view_taxes', 'icon' => 'percentage'],
            ['code' => 'einvoice', 'label' => 'Facturation électronique', 'route' => '/accounting/einvoice-settings', 'permission' => 'view_einvoice_settings', 'icon' => 'shield-check'],
            ['code' => 'exchange_rates', 'label' => 'Taux de change', 'route' => '/accounting/exchange-rates', 'permission' => 'view_exchange_rates', 'icon' => 'arrows-exchange'],
        ]],
    ];

    public function run(EntityManagerInterface $em): void
    {
        DescriptorSeeder::menus($em, 'accounting', self::TREE);
    }
}
