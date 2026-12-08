<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Seed;

use App\Core\View\DescriptorSeeder;
use App\Core\View\ViewKit;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Descripteurs du module Comptabilité.
 *
 * Les factures clients et fournisseurs sont deux ressources du point de vue de
 * l'écran (« customer-invoices », « supplier-bills ») servies par le même
 * endpoint, filtré par `side`.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class AccountingViewSeeder
{
    private const RECURRING_STATUS = ['draft' => 'neutral', 'active' => 'success', 'paused' => 'warning', 'ended' => 'danger'];
    private const INVOICE_STATUS = ['draft' => 'neutral', 'posted' => 'info', 'paid' => 'success', 'cancelled' => 'danger'];
    private const ACCOUNT_TYPES = ['asset' => 'info', 'liability' => 'warning', 'equity' => 'accent', 'income' => 'success', 'expense' => 'danger'];

    public function run(EntityManagerInterface $em): void
    {
        // Fiche commande client du CRM : facturer la commande.
        DescriptorSeeder::extendActionGroup($em, 'crm', 'sales-orders', 'accounting.invoice', [
            'label' => 'Créer la facture', 'type' => 'action', 'permission' => 'create_invoices', 'method' => 'POST',
            'endpoint' => '/api/accounting/invoices/from-sales-order/{id}', 'icon' => 'file-invoice', 'variant' => 'primary',
            'resultRoute' => '/accounting/customer-invoices/{resultId}',
            'visibleWhen' => ['status' => ['confirmed', 'processing', 'shipped', 'delivered']],
        ]);

        DescriptorSeeder::views($em, 'accounting', array_merge(
            ViewKit::dashboard('Tableau de bord financier', '/api/accounting/dashboard', 'view_invoices', [
                ['type' => 'kpi', 'path' => 'revenueMonth', 'label' => 'Chiffre d\'affaires du mois (HT)', 'icon' => 'chart-line', 'format' => 'compact', 'route' => '/accounting/customer-invoices'],
                ['type' => 'kpi', 'path' => 'collectedMonth', 'label' => 'Encaissé ce mois', 'icon' => 'cash', 'format' => 'compact', 'route' => '/accounting/payments', 'tone' => 'success'],
                ['type' => 'kpi', 'path' => 'receivable', 'label' => 'Reste à encaisser', 'icon' => 'piggy-bank', 'format' => 'compact', 'route' => '/accounting/customer-invoices'],
                ['type' => 'kpi', 'path' => 'payable', 'label' => 'Reste à payer', 'icon' => 'receipt', 'format' => 'compact', 'route' => '/accounting/supplier-bills'],
                ['type' => 'kpi', 'path' => 'overdue', 'label' => 'Factures en retard', 'icon' => 'alert-triangle', 'route' => '/accounting/customer-invoices?overdue=true', 'tone' => 'danger'],
                ['type' => 'kpi', 'path' => 'drafts', 'label' => 'Brouillons à comptabiliser', 'icon' => 'file-clock', 'route' => '/accounting/customer-invoices', 'tone' => 'warning'],
                ['type' => 'columns', 'path' => 'revenueByMonth', 'label' => 'Chiffre d\'affaires (6 mois, HT)', 'format' => 'compact', 'span' => 2],
                ['type' => 'donut', 'path' => 'invoicesByStatus', 'label' => 'Factures clients par statut'],
                ['type' => 'bars', 'path' => 'topCustomers', 'label' => 'Meilleurs clients', 'format' => 'compact', 'span' => 3],
            ]),
            $this->invoices('customer-invoices', 'customer'),
            $this->invoices('supplier-bills', 'supplier'),
            $this->recurringInvoices(),
            $this->einvoiceSettings(),
            $this->payments(),
            $this->entries(),
            $this->fiscalYears(),
            $this->balance(),
            $this->reports(),
            $this->accounts(),
            $this->journals(),
            $this->taxes(),
            $this->exchangeRates(),
            $this->bankAccounts(),
            $this->bankStatements(),
            $this->analyticPlans(),
            $this->analyticAccounts(),
            $this->budgets(),
        ));
    }

    private function invoices(string $resource, string $side): array
    {
        $customer = 'customer' === $side;
        $endpoint = '/api/accounting/invoices';
        $partnerField = $customer
            ? ['name' => 'customerId', 'label' => 'Client', 'type' => 'relation', 'endpoint' => '/api/customers', 'labelKey' => 'name', 'display' => 'customer.name', 'required' => true, 'colspan' => 2]
            : ['name' => 'supplierId', 'label' => 'Fournisseur', 'type' => 'relation', 'endpoint' => '/api/purchase/suppliers', 'labelKey' => 'name', 'display' => 'supplier.name', 'required' => true, 'colspan' => 2];
        $types = $customer ? ['customer_invoice', 'customer_refund'] : ['supplier_bill', 'supplier_refund'];

        return ViewKit::resource([
            'resource' => $resource,
            'endpoint' => $endpoint,
            'query' => ['side' => $side],
            'perm' => 'invoices',
            'pdf' => true,
            'editableWhen' => ['status' => ['draft', 'cancelled']],
            'title' => $customer ? 'Factures clients' : 'Factures fournisseurs',
            'new' => $customer ? 'Nouvelle facture client' : 'Nouvelle facture fournisseur',
            'edit' => 'Modifier la facture',
            'record' => $customer ? 'Facture client' : 'Facture fournisseur',
            'titleField' => 'number',
            'statusField' => 'status',
            'sort' => ['invoiceDate', 'desc'],
            'metrics' => ['endpoint' => $endpoint.'/stats', 'items' => $customer ? [
                ['name' => 'invoiced', 'label' => 'Facturé', 'type' => 'currency'],
                ['name' => 'receivable', 'label' => 'Reste à encaisser', 'type' => 'currency'],
                ['name' => 'overdue', 'label' => 'Factures en retard', 'type' => 'number'],
                ['name' => 'drafts', 'label' => 'Brouillons', 'type' => 'number'],
            ] : [
                ['name' => 'billed', 'label' => 'Facturé par les fournisseurs', 'type' => 'currency'],
                ['name' => 'payable', 'label' => 'Reste à payer', 'type' => 'currency'],
                ['name' => 'overdue', 'label' => 'Factures en retard', 'type' => 'number'],
                ['name' => 'drafts', 'label' => 'Brouillons', 'type' => 'number'],
            ]],
            'columns' => [
                ['name' => 'number', 'label' => 'Numéro', 'type' => 'text', 'sortable' => true, 'placeholder' => 'Brouillon'],
                ['name' => 'partnerName', 'label' => $customer ? 'Client' : 'Fournisseur', 'type' => 'text', 'avatar' => true],
                ['name' => 'invoiceDate', 'label' => 'Date', 'type' => 'date', 'sortable' => true],
                ['name' => 'dueDate', 'label' => 'Échéance', 'type' => 'date', 'sortable' => true, 'alertField' => 'overdue'],
                ['name' => 'type', 'label' => 'Type', 'type' => 'select', 'enum' => 'accounting_invoice_type'],
                ['name' => 'total', 'label' => 'Total TTC', 'type' => 'currency', 'sortable' => true, 'currencyField' => 'currency'],
                ['name' => 'amountDue', 'label' => 'Reste dû', 'type' => 'currency', 'currencyField' => 'currency'],
                ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'accounting_invoice_status', 'badgeMap' => self::INVOICE_STATUS],
            ],
            'filters' => [
                ['name' => 'status', 'label' => 'Statut', 'type' => 'select', 'enum' => 'accounting_invoice_status'],
                $customer
                    ? ['name' => 'customerId', 'label' => 'Client', 'type' => 'select', 'endpoint' => '/api/customers', 'labelKey' => 'name']
                    : ['name' => 'supplierId', 'label' => 'Fournisseur', 'type' => 'select', 'endpoint' => '/api/purchase/suppliers', 'labelKey' => 'name'],
                ['name' => 'overdue', 'label' => 'Échéance', 'type' => 'select', 'options' => ['true' => 'En retard']],
            ],
            'form' => [
                ['label' => 'Facture', 'columns' => 2, 'fields' => [
                    ['name' => 'type', 'label' => 'Type', 'type' => 'select', 'enum' => 'accounting_invoice_type', 'enumOnly' => $types, 'required' => true, 'default' => $types[0]],
                    ['name' => 'currency', 'label' => 'Devise', 'type' => 'select', 'enum' => 'currency'],
                    $partnerField,
                    ['name' => 'invoiceDate', 'label' => 'Date de facture', 'type' => 'date', 'required' => true],
                    ['name' => 'dueDate', 'label' => 'Échéance', 'type' => 'date', 'hint' => 'Calculée selon les conditions de paiement si laissée vide.'],
                    ['name' => 'reference', 'label' => $customer ? 'Référence client (bon de commande)' : 'N° de facture du fournisseur', 'type' => 'text', 'colspan' => 2],
                    ['name' => 'notes', 'label' => 'Conditions / notes', 'type' => 'textarea', 'rows' => 3, 'colspan' => 2],
                ]],
            ],
            'detail' => [
                ['label' => 'Facture', 'columns' => 3, 'fields' => [
                    ['name' => 'partnerName', 'label' => $customer ? 'Client' : 'Fournisseur', 'type' => 'text'],
                    ['name' => 'type', 'label' => 'Type', 'type' => 'select', 'enum' => 'accounting_invoice_type'],
                    ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'accounting_invoice_status', 'badgeMap' => self::INVOICE_STATUS],
                    ['name' => 'invoiceDate', 'label' => 'Date', 'type' => 'date'],
                    ['name' => 'dueDate', 'label' => 'Échéance', 'type' => 'date'],
                    ['name' => 'reference', 'label' => 'Référence', 'type' => 'text'],
                    ['name' => 'currency', 'label' => 'Devise', 'type' => 'text'],
                    ['name' => 'sentAt', 'label' => 'Envoyée le', 'type' => 'datetime'],
                    ['name' => 'reminderCount', 'label' => 'Relances', 'type' => 'number'],
                    ['name' => 'lastReminderAt', 'label' => 'Dernière relance', 'type' => 'datetime'],
                    ['name' => 'exchangeRate', 'label' => 'Cours appliqué', 'type' => 'number', 'hint' => 'Devise de la société pour une unité de la devise de la facture, au jour de la comptabilisation.'],
                    ...($customer ? [
                        ['name' => 'certificationReference', 'label' => 'Numéro de certification', 'type' => 'text', 'placeholder' => '—'],
                        ['name' => 'certifiedAt', 'label' => 'Certifiée le', 'type' => 'datetime'],
                        ['name' => 'certificationError', 'label' => 'Certification refusée', 'type' => 'text', 'colspan' => 3, 'placeholder' => '—'],
                    ] : []),
                ]],
                ['label' => 'Lignes', 'type' => 'collection', 'source' => 'lines', 'createEndpoint' => $endpoint.'/{id}/lines', 'itemEndpoint' => $endpoint.'/lines/{itemId}', 'editableWhen' => ['status' => ['draft']], 'fields' => [
                    ['name' => 'productId', 'label' => 'Article', 'type' => 'relation', 'endpoint' => '/api/products', 'labelKey' => 'name', 'display' => 'product.name', 'fill' => ['description' => 'name', 'unitPrice' => 'price']],
                    ['name' => 'description', 'label' => 'Désignation', 'type' => 'text', 'required' => true],
                    ['name' => 'quantity', 'label' => 'Qté', 'type' => 'number', 'min' => 0, 'step' => 0.001, 'required' => true],
                    ['name' => 'unitPrice', 'label' => 'Prix unitaire HT', 'type' => 'number', 'min' => 0, 'step' => 0.01, 'required' => true],
                    ['name' => 'discount', 'label' => 'Remise %', 'type' => 'number', 'min' => 0, 'max' => 100],
                    ['name' => 'taxRate', 'label' => 'TVA %', 'type' => 'number', 'min' => 0, 'max' => 100],
                    ['name' => 'analyticAccountId', 'label' => 'Analytique', 'type' => 'relation', 'endpoint' => '/api/accounting/analytic-accounts?active=true', 'labelKey' => 'label', 'display' => 'analyticAccount.name'],
                ], 'readOnlyFields' => [
                    ['name' => 'subtotal', 'label' => 'Total HT', 'type' => 'currency'],
                    ['name' => 'total', 'label' => 'Total TTC', 'type' => 'currency'],
                ]],
                ['label' => 'Totaux', 'type' => 'totals', 'fields' => [
                    ['name' => 'subtotal', 'label' => 'Total HT', 'type' => 'currency'],
                    ['name' => 'taxAmount', 'label' => 'TVA', 'type' => 'currency'],
                    ['name' => 'total', 'label' => 'Total TTC', 'type' => 'currency', 'emphasis' => true],
                    ['name' => 'amountPaid', 'label' => 'Déjà réglé', 'type' => 'currency'],
                    ['name' => 'amountDue', 'label' => 'Reste dû', 'type' => 'currency', 'emphasis' => true],
                ]],
                ['label' => 'Règlements', 'type' => 'table', 'endpoint' => '/api/accounting/payments?invoiceId={id}', 'fields' => [
                    ['name' => 'paymentDate', 'label' => 'Date', 'type' => 'date'],
                    ['name' => 'method', 'label' => 'Mode', 'type' => 'select', 'enum' => 'accounting_payment_method'],
                    ['name' => 'journal.name', 'label' => 'Journal', 'type' => 'text'],
                    ['name' => 'reference', 'label' => 'Référence', 'type' => 'text'],
                    ['name' => 'amount', 'label' => 'Montant', 'type' => 'currency'],
                ]],
                ['label' => 'Notes', 'fields' => [['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea']]],
            ],
            'transitions' => [
                ['permission' => 'post_invoices', 'visibleWhen' => ['status' => ['draft']]] + ViewKit::transition($endpoint, 'post', 'Comptabiliser', 'invoices', 'Comptabiliser cette facture ? Elle sera numérotée et ne pourra plus être modifiée.', 'primary'),
                // Certification électronique (pays qui la prévoient) : refaite à la main après un refus.
                ...($customer ? [['permission' => 'post_invoices', 'icon' => 'shield-check', 'successMessage' => 'Facture certifiée.', 'visibleWhen' => ['status' => ['posted', 'paid'], 'certifiable' => [true]]]
                    + ViewKit::transition($endpoint, 'certify', 'Certifier la facture', 'invoices', 'Envoyer la facture à la plateforme de certification électronique ? Elle recevra son numéro de certification et son QR code.')] : []),
                ['label' => 'Enregistrer un règlement', 'type' => 'link', 'route' => '/accounting/payments/new?invoiceId={id}', 'permission' => 'create_payments', 'variant' => 'primary', 'visibleWhen' => ['status' => ['posted']]],
                // Envoi au client seulement : une facture fournisseur se reçoit.
                ...($customer ? [['visibleWhen' => ['status' => ['posted', 'paid']], 'icon' => 'mail', 'successMessage' => 'Facture envoyée.'] + ViewKit::transition($endpoint, 'send', 'Envoyer par email', 'invoices', 'Envoyer la facture (PDF joint) à l\'adresse email du client ?')] : []),
                // Relance d'une facture échue : reste dû et échéance rappelés, PDF joint.
                ...($customer ? [[
                    'visibleWhen' => ['status' => ['posted'], 'overdue' => [true]], 'icon' => 'bell', 'successMessage' => 'Relance envoyée.',
                    'fields' => [
                        ['name' => 'to', 'label' => 'Adresse email', 'type' => 'email', 'placeholder' => 'Celle du client si vide'],
                        ['name' => 'message', 'label' => 'Message', 'type' => 'textarea', 'rows' => 3, 'placeholder' => 'Ajouté au courrier de relance (facultatif)'],
                    ],
                ] + ViewKit::transition($endpoint, 'remind', 'Relancer le client', 'invoices')] : []),
                ['visibleWhen' => ['status' => ['draft']]] + ViewKit::transition($endpoint, 'cancel', 'Annuler', 'invoices', 'Annuler ce brouillon de facture ?', 'danger'),
                ['visibleWhen' => ['status' => ['cancelled']]] + ViewKit::transition($endpoint, 'reset', 'Remettre en brouillon', 'invoices'),
            ],
        ]);
    }

    private function payments(): array
    {
        return ViewKit::resource([
            'resource' => 'payments',
            'endpoint' => '/api/accounting/payments',
            'perm' => 'payments',
            'title' => 'Règlements',
            'new' => 'Nouveau règlement',
            'record' => 'Règlement',
            'titleField' => 'invoice.name',
            'editable' => false,
            'sort' => ['paymentDate', 'desc'],
            'columns' => [
                ['name' => 'paymentDate', 'label' => 'Date', 'type' => 'date', 'sortable' => true],
                ['name' => 'invoice.name', 'label' => 'Facture', 'type' => 'text'],
                ['name' => 'invoice.partner', 'label' => 'Tiers', 'type' => 'text', 'avatar' => true],
                ['name' => 'method', 'label' => 'Mode', 'type' => 'select', 'enum' => 'accounting_payment_method'],
                ['name' => 'journal.name', 'label' => 'Journal', 'type' => 'text'],
                ['name' => 'reference', 'label' => 'Référence', 'type' => 'text'],
                ['name' => 'amount', 'label' => 'Montant', 'type' => 'currency', 'sortable' => true],
            ],
            'filters' => [
                ['name' => 'method', 'label' => 'Mode', 'type' => 'select', 'enum' => 'accounting_payment_method'],
                ['name' => 'journalId', 'label' => 'Journal', 'type' => 'select', 'endpoint' => '/api/accounting/journals', 'labelKey' => 'name'],
            ],
            'form' => [
                ['label' => 'Règlement', 'columns' => 2, 'fields' => [
                    ['name' => 'invoiceId', 'label' => 'Facture', 'type' => 'relation', 'endpoint' => '/api/accounting/invoices?status=posted', 'labelKey' => 'number', 'display' => 'invoice.name', 'required' => true, 'colspan' => 2, 'fill' => ['amount' => 'amountDue']],
                    ['name' => 'paymentDate', 'label' => 'Date', 'type' => 'date', 'required' => true],
                    ['name' => 'amount', 'label' => 'Montant', 'type' => 'number', 'min' => 0.01, 'step' => 0.01, 'required' => true],
                    ['name' => 'journalId', 'label' => 'Journal de trésorerie', 'type' => 'relation', 'endpoint' => '/api/accounting/journals?active=true', 'labelKey' => 'name', 'display' => 'journal.name', 'required' => true],
                    ['name' => 'method', 'label' => 'Mode de paiement', 'type' => 'select', 'enum' => 'accounting_payment_method', 'required' => true],
                    ['name' => 'reference', 'label' => 'Référence (chèque, virement…)', 'type' => 'text', 'colspan' => 2],
                ]],
            ],
            'detail' => [
                ['label' => 'Règlement', 'columns' => 2, 'fields' => [
                    ['name' => 'invoice.name', 'label' => 'Facture', 'type' => 'text'],
                    ['name' => 'invoice.partner', 'label' => 'Tiers', 'type' => 'text'],
                    ['name' => 'paymentDate', 'label' => 'Date', 'type' => 'date'],
                    ['name' => 'amount', 'label' => 'Montant', 'type' => 'currency'],
                    ['name' => 'method', 'label' => 'Mode', 'type' => 'select', 'enum' => 'accounting_payment_method'],
                    ['name' => 'journal.name', 'label' => 'Journal', 'type' => 'text'],
                    ['name' => 'reference', 'label' => 'Référence', 'type' => 'text'],
                    ['name' => 'entry.name', 'label' => 'Écriture', 'type' => 'text'],
                ]],
            ],
        ]);
    }

    private function entries(): array
    {
        $endpoint = '/api/accounting/entries';

        return ViewKit::resource([
            'resource' => 'entries',
            'endpoint' => $endpoint,
            'perm' => 'journal_entries',
            'editableWhen' => ['status' => ['draft']],
            'title' => 'Écritures comptables',
            'new' => 'Nouvelle écriture',
            'edit' => 'Modifier l\'écriture',
            'record' => 'Écriture',
            'titleField' => 'reference',
            'statusField' => 'status',
            'sort' => ['entryDate', 'desc'],
            'columns' => [
                ['name' => 'reference', 'label' => 'Pièce', 'type' => 'text', 'sortable' => true],
                ['name' => 'entryDate', 'label' => 'Date', 'type' => 'date', 'sortable' => true],
                ['name' => 'journal.name', 'label' => 'Journal', 'type' => 'text'],
                ['name' => 'label', 'label' => 'Libellé', 'type' => 'text'],
                ['name' => 'totalDebit', 'label' => 'Débit', 'type' => 'currency', 'sortable' => true],
                ['name' => 'totalCredit', 'label' => 'Crédit', 'type' => 'currency'],
                ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'accounting_entry_status', 'badgeMap' => ['draft' => 'neutral', 'posted' => 'success']],
            ],
            'filters' => [
                ['name' => 'journalId', 'label' => 'Journal', 'type' => 'select', 'endpoint' => '/api/accounting/journals', 'labelKey' => 'name'],
                ['name' => 'status', 'label' => 'Statut', 'type' => 'select', 'enum' => 'accounting_entry_status'],
                ['name' => 'from', 'label' => 'Du', 'type' => 'date'],
                ['name' => 'to', 'label' => 'Au', 'type' => 'date'],
            ],
            'form' => [
                ['label' => 'Écriture', 'columns' => 2, 'fields' => [
                    ['name' => 'journalId', 'label' => 'Journal', 'type' => 'relation', 'endpoint' => '/api/accounting/journals?active=true', 'labelKey' => 'name', 'display' => 'journal.name', 'required' => true],
                    ['name' => 'entryDate', 'label' => 'Date', 'type' => 'date', 'required' => true],
                    ['name' => 'label', 'label' => 'Libellé', 'type' => 'text', 'required' => true, 'colspan' => 2],
                    ['name' => 'sourceDocument', 'label' => 'Pièce justificative', 'type' => 'text', 'colspan' => 2],
                ]],
            ],
            'detail' => [
                ['label' => 'Écriture', 'columns' => 3, 'fields' => [
                    ['name' => 'journal.name', 'label' => 'Journal', 'type' => 'text'],
                    ['name' => 'entryDate', 'label' => 'Date', 'type' => 'date'],
                    ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'accounting_entry_status', 'badgeMap' => ['draft' => 'neutral', 'posted' => 'success']],
                    ['name' => 'label', 'label' => 'Libellé', 'type' => 'text'],
                    ['name' => 'sourceDocument', 'label' => 'Pièce', 'type' => 'text'],
                    ['name' => 'balanced', 'label' => 'Équilibrée', 'type' => 'boolean'],
                ]],
                ['label' => 'Lignes', 'type' => 'collection', 'source' => 'lines', 'createEndpoint' => $endpoint.'/{id}/lines', 'itemEndpoint' => $endpoint.'/lines/{itemId}', 'editableWhen' => ['status' => ['draft']], 'fields' => [
                    ['name' => 'accountId', 'label' => 'Compte', 'type' => 'relation', 'endpoint' => '/api/accounting/accounts?active=true', 'labelKey' => 'label', 'display' => 'account.name', 'required' => true],
                    ['name' => 'label', 'label' => 'Libellé', 'type' => 'text'],
                    ['name' => 'partner', 'label' => 'Tiers', 'type' => 'text'],
                    ['name' => 'debit', 'label' => 'Débit', 'type' => 'number', 'min' => 0, 'step' => 0.01],
                    ['name' => 'credit', 'label' => 'Crédit', 'type' => 'number', 'min' => 0, 'step' => 0.01],
                    ['name' => 'analyticAccountId', 'label' => 'Analytique', 'type' => 'relation', 'endpoint' => '/api/accounting/analytic-accounts?active=true', 'labelKey' => 'label', 'display' => 'analyticAccount.name'],
                ]],
                ['label' => 'Totaux', 'type' => 'totals', 'fields' => [
                    ['name' => 'totalDebit', 'label' => 'Total débit', 'type' => 'currency'],
                    ['name' => 'totalCredit', 'label' => 'Total crédit', 'type' => 'currency'],
                ]],
            ],
            'transitions' => [
                ['permission' => 'post_journal_entries', 'visibleWhen' => ['status' => ['draft']]] + ViewKit::transition($endpoint, 'post', 'Valider l\'écriture', 'journal_entries', 'Valider cette écriture ? Elle ne pourra plus être modifiée.', 'primary'),
            ],
        ]);
    }

    private function fiscalYears(): array
    {
        $endpoint = '/api/accounting/fiscal-years';
        $status = ['open' => 'success', 'closed' => 'neutral'];

        return ViewKit::resource([
            'resource' => 'fiscal-years',
            'endpoint' => $endpoint,
            'perm' => 'fiscal_years',
            'editableWhen' => ['status' => ['open']],
            'title' => 'Exercices comptables',
            'new' => 'Nouvel exercice',
            'edit' => 'Modifier l\'exercice',
            'record' => 'Exercice',
            'titleField' => 'name',
            'statusField' => 'status',
            'sort' => ['startDate', 'desc'],
            'columns' => [
                ['name' => 'name', 'label' => 'Exercice', 'type' => 'text', 'sortable' => true],
                ['name' => 'startDate', 'label' => 'Début', 'type' => 'date', 'sortable' => true],
                ['name' => 'endDate', 'label' => 'Fin', 'type' => 'date'],
                ['name' => 'lockedUntil', 'label' => 'Verrouillé jusqu\'au', 'type' => 'date', 'placeholder' => '—'],
                ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'accounting_fiscal_year_status', 'badgeMap' => $status],
            ],
            'filters' => [['name' => 'status', 'label' => 'Statut', 'type' => 'select', 'enum' => 'accounting_fiscal_year_status']],
            'form' => [
                ['label' => 'Exercice', 'columns' => 2, 'fields' => [
                    ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'required' => true, 'colspan' => 2],
                    ['name' => 'startDate', 'label' => 'Premier jour', 'type' => 'date', 'required' => true],
                    ['name' => 'endDate', 'label' => 'Dernier jour', 'type' => 'date', 'required' => true],
                    ['name' => 'lockedUntil', 'label' => 'Verrouiller jusqu\'au', 'type' => 'date', 'hint' => 'Aucune écriture ne pourra plus être validée jusqu\'à cette date incluse (périodes déclarées).', 'colspan' => 2],
                ]],
            ],
            'detail' => [
                ['label' => 'Exercice', 'columns' => 3, 'fields' => [
                    ['name' => 'startDate', 'label' => 'Premier jour', 'type' => 'date'],
                    ['name' => 'endDate', 'label' => 'Dernier jour', 'type' => 'date'],
                    ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'accounting_fiscal_year_status', 'badgeMap' => $status],
                    ['name' => 'lockedUntil', 'label' => 'Verrouillé jusqu\'au', 'type' => 'date'],
                    ['name' => 'closedAt', 'label' => 'Clôturé le', 'type' => 'datetime'],
                    ['name' => 'closingEntry.name', 'label' => 'Écriture de clôture', 'type' => 'text'],
                    ['name' => 'openingEntry.name', 'label' => 'À-nouveaux', 'type' => 'text'],
                ]],
            ],
            'transitions' => [
                ['permission' => 'manage_fiscal_years', 'visibleWhen' => ['status' => ['open']]] + ViewKit::transition($endpoint, 'close', 'Clôturer l\'exercice', 'fiscal_years', 'Clôturer cet exercice ? Les comptes de résultat seront soldés, les à-nouveaux passés sur l\'exercice suivant, et plus aucune écriture ne pourra être datée de cet exercice. Cette opération est définitive.', 'primary'),
            ],
        ]);
    }

    /**
     * États financiers SYSCOHADA, servis par /api/accounting/reports/* (vue « report ») :
     * période, chiffres clés, postes hiérarchisés, contrôles et impression PDF.
     */
    private function reports(): array
    {
        $report = static fn (string $resource, string $title, array $config) => [
            'resource' => $resource,
            'type' => 'report',
            'title' => $title,
            'endpoint' => '/api/accounting/reports/'.$resource,
            'schema' => ['report' => $config + ['pdf' => true]],
            'permission' => 'view_journal_entries',
        ];

        return [
            $report('balance-sheet', 'Bilan', ['period' => 'date', 'defaultPeriod' => 'year']),
            $report('income-statement', 'Compte de résultat', ['period' => 'range', 'defaultPeriod' => 'year']),
            $report('general-ledger', 'Grand livre', ['period' => 'range', 'defaultPeriod' => 'month', 'accountFilter' => true]),
            $report('vat', 'Déclaration de TVA', ['period' => 'range', 'defaultPeriod' => 'month']),
            ['permission' => 'view_analytic_accounts'] + $report('analytic', 'Résultat analytique', ['period' => 'range', 'defaultPeriod' => 'year']),
            ['permission' => 'view_budgets'] + $report('budgets', 'Budgets : prévu et réalisé', ['period' => 'date', 'defaultPeriod' => 'year']),
        ];
    }

    private function balance(): array
    {
        return [[
            'resource' => 'balance',
            'type' => 'list',
            'title' => 'Balance générale',
            'endpoint' => '/api/accounting/balance',
            'schema' => [
                'readOnly' => true,
                'footerTotals' => ['debit', 'credit', 'balance'],
                'columns' => [
                    ['name' => 'code', 'label' => 'Compte', 'type' => 'text', 'width' => '110px'],
                    ['name' => 'name', 'label' => 'Intitulé', 'type' => 'text'],
                    ['name' => 'type', 'label' => 'Nature', 'type' => 'badge', 'enum' => 'accounting_account_type', 'badgeMap' => self::ACCOUNT_TYPES],
                    ['name' => 'debit', 'label' => 'Débit', 'type' => 'currency'],
                    ['name' => 'credit', 'label' => 'Crédit', 'type' => 'currency'],
                    ['name' => 'balance', 'label' => 'Solde', 'type' => 'currency', 'emphasis' => true],
                ],
            ],
            'filters' => [
                ['name' => 'q', 'label' => 'Compte ou intitulé', 'type' => 'search'],
                ['name' => 'from', 'label' => 'Du', 'type' => 'date'],
                ['name' => 'to', 'label' => 'Au', 'type' => 'date'],
            ],
            'actions' => [['label' => 'Exporter', 'type' => 'export', 'permission' => 'view_journal_entries', 'icon' => 'download']],
            'permission' => 'view_journal_entries',
        ]];
    }

    private function accounts(): array
    {
        return ViewKit::resource([
            'resource' => 'accounts',
            'endpoint' => '/api/accounting/accounts',
            'perm' => 'accounts',
            'title' => 'Plan comptable',
            'new' => 'Nouveau compte',
            'record' => 'Compte',
            'titleField' => 'label',
            'sort' => ['code', 'asc'],
            'columns' => [
                ['name' => 'code', 'label' => 'Numéro', 'type' => 'text', 'sortable' => true, 'width' => '110px'],
                ['name' => 'name', 'label' => 'Intitulé', 'type' => 'text', 'sortable' => true],
                ['name' => 'type', 'label' => 'Nature', 'type' => 'badge', 'enum' => 'accounting_account_type', 'badgeMap' => self::ACCOUNT_TYPES],
                ['name' => 'reconcilable', 'label' => 'Lettrable', 'type' => 'boolean'],
                ['name' => 'active', 'label' => 'Actif', 'type' => 'boolean'],
            ],
            'filters' => [['name' => 'type', 'label' => 'Nature', 'type' => 'select', 'enum' => 'accounting_account_type']],
            'form' => [
                ['label' => 'Compte', 'columns' => 2, 'fields' => [
                    ['name' => 'code', 'label' => 'Numéro de compte', 'type' => 'text', 'required' => true],
                    ['name' => 'type', 'label' => 'Nature', 'type' => 'select', 'enum' => 'accounting_account_type', 'required' => true],
                    ['name' => 'name', 'label' => 'Intitulé', 'type' => 'text', 'required' => true, 'colspan' => 2],
                    ['name' => 'reconcilable', 'label' => 'Compte lettrable (tiers)', 'type' => 'boolean'],
                    ['name' => 'active', 'label' => 'Actif', 'type' => 'boolean'],
                ]],
            ],
        ]);
    }

    private function journals(): array
    {
        return ViewKit::resource([
            'resource' => 'journals',
            'endpoint' => '/api/accounting/journals',
            'perm' => 'journals',
            'title' => 'Journaux',
            'new' => 'Nouveau journal',
            'record' => 'Journal',
            'titleField' => 'name',
            'sort' => ['code', 'asc'],
            'columns' => [
                ['name' => 'code', 'label' => 'Code', 'type' => 'text', 'sortable' => true, 'width' => '90px'],
                ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'sortable' => true],
                ['name' => 'type', 'label' => 'Type', 'type' => 'select', 'enum' => 'accounting_journal_type'],
                ['name' => 'defaultAccount.name', 'label' => 'Compte par défaut', 'type' => 'text'],
                ['name' => 'active', 'label' => 'Actif', 'type' => 'boolean'],
            ],
            'form' => [
                ['label' => 'Journal', 'columns' => 2, 'fields' => [
                    ['name' => 'code', 'label' => 'Code', 'type' => 'text', 'required' => true],
                    ['name' => 'type', 'label' => 'Type', 'type' => 'select', 'enum' => 'accounting_journal_type', 'required' => true],
                    ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'required' => true, 'colspan' => 2],
                    ['name' => 'defaultAccountId', 'label' => 'Compte par défaut', 'type' => 'relation', 'endpoint' => '/api/accounting/accounts?active=true', 'labelKey' => 'label', 'display' => 'defaultAccount.name', 'hint' => 'Trésorerie pour banque/caisse ; produits ou charges pour ventes/achats.', 'colspan' => 2],
                    ['name' => 'active', 'label' => 'Actif', 'type' => 'boolean'],
                ]],
            ],
        ]);
    }

    private function taxes(): array
    {
        return ViewKit::resource([
            'resource' => 'taxes',
            'endpoint' => '/api/accounting/taxes',
            'perm' => 'taxes',
            'title' => 'Taxes',
            'new' => 'Nouvelle taxe',
            'record' => 'Taxe',
            'titleField' => 'name',
            'sort' => ['name', 'asc'],
            'columns' => [
                ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'sortable' => true],
                ['name' => 'rate', 'label' => 'Taux (%)', 'type' => 'number', 'sortable' => true],
                ['name' => 'scope', 'label' => 'Usage', 'type' => 'select', 'enum' => 'accounting_tax_scope'],
                ['name' => 'account.name', 'label' => 'Compte', 'type' => 'text'],
                ['name' => 'active', 'label' => 'Active', 'type' => 'boolean'],
            ],
            'form' => [
                ['label' => 'Taxe', 'columns' => 2, 'fields' => [
                    ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'required' => true],
                    ['name' => 'rate', 'label' => 'Taux (%)', 'type' => 'number', 'min' => 0, 'max' => 100, 'step' => 0.01, 'required' => true],
                    ['name' => 'scope', 'label' => 'Usage', 'type' => 'select', 'enum' => 'accounting_tax_scope', 'required' => true],
                    ['name' => 'accountId', 'label' => 'Compte de taxe', 'type' => 'relation', 'endpoint' => '/api/accounting/accounts?active=true', 'labelKey' => 'label', 'display' => 'account.name'],
                    ['name' => 'active', 'label' => 'Active', 'type' => 'boolean'],
                ]],
            ],
        ]);
    }

    private function exchangeRates(): array
    {
        return ViewKit::resource([
            'resource' => 'exchange-rates',
            'endpoint' => '/api/accounting/exchange-rates',
            'perm' => 'exchange_rates',
            'title' => 'Taux de change',
            'new' => 'Nouveau cours',
            'edit' => 'Modifier le cours',
            'record' => 'Cours de change',
            'titleField' => 'currency',
            'sort' => ['rateDate', 'desc'],
            'columns' => [
                ['name' => 'rateDate', 'label' => 'Date', 'type' => 'date', 'sortable' => true],
                ['name' => 'currency', 'label' => 'Devise', 'type' => 'text', 'sortable' => true],
                ['name' => 'rate', 'label' => 'Cours', 'type' => 'number', 'sortable' => true],
                ['name' => 'source', 'label' => 'Source', 'type' => 'text'],
            ],
            'filters' => [
                ['name' => 'currency', 'label' => 'Devise', 'type' => 'select', 'enum' => 'currency'],
                ['name' => 'from', 'label' => 'Du', 'type' => 'date'],
                ['name' => 'to', 'label' => 'Au', 'type' => 'date'],
            ],
            'form' => [
                ['label' => 'Cours', 'columns' => 2, 'fields' => [
                    ['name' => 'currency', 'label' => 'Devise étrangère', 'type' => 'select', 'enum' => 'currency', 'foreign' => true, 'required' => true],
                    ['name' => 'rateDate', 'label' => 'Date', 'type' => 'date', 'required' => true],
                    ['name' => 'rate', 'label' => 'Cours', 'type' => 'number', 'min' => 0, 'step' => 0.000001, 'required' => true, 'hint' => 'Combien vaut une unité de la devise étrangère dans la devise de la société. Le cours d\'une date vaut jusqu\'au cours suivant.', 'colspan' => 2],
                    ['name' => 'source', 'label' => 'Source', 'type' => 'text', 'hint' => 'Banque centrale, banque de la société…', 'colspan' => 2],
                ]],
            ],
        ]);
    }

    private function bankAccounts(): array
    {
        return ViewKit::resource([
            'resource' => 'bank-accounts',
            'endpoint' => '/api/accounting/bank-accounts',
            'perm' => 'bank_accounts',
            'title' => 'Comptes bancaires',
            'new' => 'Nouveau compte bancaire',
            'edit' => 'Modifier le compte bancaire',
            'record' => 'Compte bancaire',
            'titleField' => 'name',
            'sort' => ['name', 'asc'],
            'columns' => [
                ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'sortable' => true, 'subtitleField' => 'bankName'],
                ['name' => 'accountNumber', 'label' => 'Numéro (RIB, IBAN, Mobile Money)', 'type' => 'text'],
                ['name' => 'journal.name', 'label' => 'Journal', 'type' => 'text'],
                ['name' => 'ledgerAccountLabel', 'label' => 'Compte comptable', 'type' => 'text'],
                ['name' => 'currency', 'label' => 'Devise', 'type' => 'text'],
                ['name' => 'active', 'label' => 'Actif', 'type' => 'boolean'],
            ],
            'filters' => [
                ['name' => 'active', 'label' => 'Actif', 'type' => 'select', 'options' => ['true' => 'Oui', 'false' => 'Non']],
            ],
            'form' => [
                ['label' => 'Compte', 'columns' => 2, 'fields' => [
                    ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'required' => true, 'placeholder' => 'Compte courant SGCI'],
                    ['name' => 'bankName', 'label' => 'Banque ou opérateur', 'type' => 'text'],
                    ['name' => 'accountNumber', 'label' => 'Numéro (RIB, IBAN, Mobile Money)', 'type' => 'text', 'colspan' => 2],
                    ['name' => 'journalId', 'label' => 'Journal de trésorerie', 'type' => 'relation', 'endpoint' => '/api/accounting/journals?active=true', 'labelKey' => 'name', 'display' => 'journal.name', 'required' => true, 'hint' => 'Journal de la banque ou de la caisse : son compte par défaut porte le solde comptable de ce compte.'],
                    ['name' => 'currency', 'label' => 'Devise', 'type' => 'select', 'enum' => 'currency'],
                    ['name' => 'active', 'label' => 'Actif', 'type' => 'boolean', 'default' => true],
                    ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'colspan' => 2],
                ]],
            ],
            'detail' => [
                ['label' => 'Compte', 'columns' => 3, 'fields' => [
                    ['name' => 'bankName', 'label' => 'Banque ou opérateur', 'type' => 'text'],
                    ['name' => 'accountNumber', 'label' => 'Numéro', 'type' => 'text'],
                    ['name' => 'currency', 'label' => 'Devise', 'type' => 'text'],
                    ['name' => 'journal.name', 'label' => 'Journal', 'type' => 'text'],
                    ['name' => 'ledgerAccountLabel', 'label' => 'Compte comptable', 'type' => 'text'],
                    ['name' => 'active', 'label' => 'Actif', 'type' => 'boolean'],
                    ['name' => 'notes', 'label' => 'Notes', 'type' => 'text'],
                ]],
            ],
            'transitions' => [
                ['label' => 'Nouveau relevé', 'type' => 'link', 'route' => '/accounting/bank-statements/new?bankAccountId={id}', 'permission' => 'create_bank_statements', 'variant' => 'primary', 'icon' => 'plus'],
                ['label' => 'Rapprochement bancaire', 'type' => 'link', 'route' => '/accounting/bank-reconciliation', 'permission' => 'view_bank_statements', 'icon' => 'link'],
            ],
        ]);
    }

    private function bankStatements(): array
    {
        $endpoint = '/api/accounting/bank-statements';
        $status = ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'accounting_bank_statement_status', 'badgeMap' => ['open' => 'warning', 'closed' => 'success']];

        return ViewKit::resource([
            'resource' => 'bank-statements',
            'endpoint' => $endpoint,
            'perm' => 'bank_statements',
            'editableWhen' => ['status' => ['open']],
            'title' => 'Relevés bancaires',
            'new' => 'Nouveau relevé',
            'edit' => 'Modifier le relevé',
            'record' => 'Relevé bancaire',
            'titleField' => 'reference',
            'statusField' => 'status',
            'sort' => ['statementDate', 'desc'],
            'columns' => [
                ['name' => 'reference', 'label' => 'Relevé', 'type' => 'text', 'sortable' => true],
                ['name' => 'bankAccount.name', 'label' => 'Compte', 'type' => 'text'],
                ['name' => 'statementDate', 'label' => 'Date', 'type' => 'date', 'sortable' => true],
                ['name' => 'openingBalance', 'label' => 'Solde de départ', 'type' => 'currency'],
                ['name' => 'closingBalance', 'label' => 'Solde de fin', 'type' => 'currency'],
                ['name' => 'unmatchedCount', 'label' => 'À rapprocher', 'type' => 'number'],
                ['name' => 'progress', 'label' => 'Rapproché', 'type' => 'progress'],
                $status,
            ],
            'filters' => [
                ['name' => 'bankAccountId', 'label' => 'Compte', 'type' => 'select', 'endpoint' => '/api/accounting/bank-accounts', 'labelKey' => 'name'],
                ['name' => 'status', 'label' => 'Statut', 'type' => 'select', 'enum' => 'accounting_bank_statement_status'],
                ['name' => 'from', 'label' => 'Du', 'type' => 'date'],
                ['name' => 'to', 'label' => 'Au', 'type' => 'date'],
            ],
            'form' => [
                ['label' => 'Relevé', 'columns' => 2, 'fields' => [
                    ['name' => 'bankAccountId', 'label' => 'Compte bancaire', 'type' => 'relation', 'endpoint' => '/api/accounting/bank-accounts?active=true', 'labelKey' => 'label', 'display' => 'bankAccount.name', 'required' => true, 'colspan' => 2],
                    ['name' => 'periodStart', 'label' => 'Du', 'type' => 'date'],
                    ['name' => 'statementDate', 'label' => 'Au (date du relevé)', 'type' => 'date', 'required' => true],
                    ['name' => 'openingBalance', 'label' => 'Solde de départ', 'type' => 'currency', 'hint' => 'Laissé vide : solde de fin du relevé précédent.'],
                    ['name' => 'closingBalance', 'label' => 'Solde de fin', 'type' => 'currency', 'hint' => 'Tel qu\'imprimé par la banque ; repris du fichier importé s\'il le donne.'],
                ]],
            ],
            'detail' => [
                ['label' => 'Relevé', 'columns' => 3, 'fields' => [
                    ['name' => 'bankAccount.name', 'label' => 'Compte', 'type' => 'text'],
                    ['name' => 'periodStart', 'label' => 'Du', 'type' => 'date'],
                    ['name' => 'statementDate', 'label' => 'Au', 'type' => 'date'],
                    $status,
                    ['name' => 'unmatchedCount', 'label' => 'Lignes à rapprocher', 'type' => 'number'],
                    ['name' => 'progress', 'label' => 'Rapproché', 'type' => 'progress'],
                ]],
                ['label' => 'Mouvements', 'type' => 'collection', 'source' => 'lineList', 'createEndpoint' => $endpoint.'/{id}/lines', 'itemEndpoint' => $endpoint.'/lines/{itemId}', 'editableWhen' => ['status' => ['open']], 'fields' => [
                    ['name' => 'lineDate', 'label' => 'Date', 'type' => 'date', 'required' => true],
                    ['name' => 'label', 'label' => 'Libellé', 'type' => 'text', 'required' => true],
                    ['name' => 'reference', 'label' => 'Référence', 'type' => 'text'],
                    ['name' => 'partner', 'label' => 'Tiers', 'type' => 'text'],
                    ['name' => 'amount', 'label' => 'Montant (+ entrée, − sortie)', 'type' => 'number', 'step' => 0.01, 'required' => true],
                    ['name' => 'status', 'label' => 'État', 'type' => 'badge', 'enum' => 'accounting_bank_line_status', 'readOnly' => true, 'badgeMap' => ['unmatched' => 'warning', 'matched' => 'success', 'ignored' => 'neutral']],
                ]],
                ['label' => 'Soldes', 'type' => 'totals', 'fields' => [
                    ['name' => 'openingBalance', 'label' => 'Solde de départ', 'type' => 'currency'],
                    ['name' => 'movements', 'label' => 'Mouvements', 'type' => 'currency'],
                    ['name' => 'closingBalance', 'label' => 'Solde de fin annoncé', 'type' => 'currency'],
                    ['name' => 'difference', 'label' => 'Écart', 'type' => 'currency'],
                ]],
            ],
            'transitions' => [
                ['label' => 'Rapprocher', 'type' => 'link', 'route' => '/accounting/bank-reconciliation?statement={id}', 'permission' => 'view_bank_statements', 'variant' => 'primary', 'icon' => 'link'],
                ['permission' => 'validate_bank_statements', 'visibleWhen' => ['status' => ['open']]] + ViewKit::transition($endpoint, 'close', 'Clôturer le relevé', 'bank_statements', 'Clôturer ce relevé ? Ses lignes et rapprochements ne pourront plus être modifiés.'),
                ['permission' => 'validate_bank_statements', 'visibleWhen' => ['status' => ['closed']]] + ViewKit::transition($endpoint, 'reopen', 'Rouvrir le relevé', 'bank_statements'),
            ],
        ]);
    }

    private function analyticPlans(): array
    {
        return ViewKit::resource([
            'resource' => 'analytic-plans',
            'endpoint' => '/api/accounting/analytic-plans',
            'perm' => 'analytic_plans',
            'title' => 'Axes analytiques',
            'new' => 'Nouvel axe',
            'record' => 'Axe analytique',
            'titleField' => 'name',
            'sort' => ['name', 'asc'],
            'columns' => [
                ['name' => 'name', 'label' => 'Axe', 'type' => 'text', 'sortable' => true],
                ['name' => 'description', 'label' => 'Description', 'type' => 'text'],
            ],
            'form' => [
                ['label' => 'Axe analytique', 'columns' => 1, 'fields' => [
                    ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'required' => true, 'placeholder' => 'Projets, Agences, Chantiers…'],
                    ['name' => 'description', 'label' => 'Description', 'type' => 'text'],
                ]],
            ],
        ]);
    }

    private function analyticAccounts(): array
    {
        return ViewKit::resource([
            'resource' => 'analytic-accounts',
            'endpoint' => '/api/accounting/analytic-accounts',
            'perm' => 'analytic_accounts',
            'title' => 'Comptes analytiques',
            'new' => 'Nouveau compte analytique',
            'record' => 'Compte analytique',
            'titleField' => 'label',
            'sort' => ['code', 'asc'],
            'columns' => [
                ['name' => 'code', 'label' => 'Code', 'type' => 'text', 'sortable' => true, 'width' => '130px'],
                ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'sortable' => true],
                ['name' => 'plan.name', 'label' => 'Axe', 'type' => 'text'],
                ['name' => 'active', 'label' => 'Actif', 'type' => 'boolean'],
            ],
            'filters' => [
                ['name' => 'planId', 'label' => 'Axe', 'type' => 'select', 'endpoint' => '/api/accounting/analytic-plans', 'labelKey' => 'name'],
                ['name' => 'active', 'label' => 'Actif', 'type' => 'boolean'],
            ],
            'form' => [
                ['label' => 'Compte analytique', 'columns' => 2, 'fields' => [
                    ['name' => 'planId', 'label' => 'Axe', 'type' => 'relation', 'endpoint' => '/api/accounting/analytic-plans', 'labelKey' => 'name', 'display' => 'plan.name', 'required' => true, 'colspan' => 2],
                    ['name' => 'code', 'label' => 'Code', 'type' => 'text', 'required' => true, 'placeholder' => 'PRJ-PLATEAU'],
                    ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'required' => true],
                    ['name' => 'active', 'label' => 'Actif', 'type' => 'boolean', 'default' => true],
                ]],
            ],
        ]);
    }

    private function budgets(): array
    {
        $endpoint = '/api/accounting/budgets';

        return ViewKit::resource([
            'resource' => 'budgets',
            'endpoint' => $endpoint,
            'perm' => 'budgets',
            'title' => 'Budgets',
            'new' => 'Nouveau budget',
            'edit' => 'Modifier le budget',
            'record' => 'Budget',
            'titleField' => 'name',
            'sort' => ['dateFrom', 'desc'],
            'columns' => [
                ['name' => 'name', 'label' => 'Budget', 'type' => 'text', 'sortable' => true],
                ['name' => 'dateFrom', 'label' => 'Du', 'type' => 'date', 'sortable' => true],
                ['name' => 'dateTo', 'label' => 'Au', 'type' => 'date', 'sortable' => true],
                ['name' => 'analyticAccount.name', 'label' => 'Compte analytique', 'type' => 'text', 'placeholder' => 'Toute la société'],
                ['name' => 'totalPlanned', 'label' => 'Montant prévu', 'type' => 'currency', 'emphasis' => true],
            ],
            'filters' => [
                ['name' => 'analyticAccountId', 'label' => 'Compte analytique', 'type' => 'select', 'endpoint' => '/api/accounting/analytic-accounts', 'labelKey' => 'label'],
            ],
            'form' => [
                ['label' => 'Budget', 'columns' => 2, 'fields' => [
                    ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'required' => true, 'colspan' => 2, 'placeholder' => 'Budget 2027, Chantier du Plateau…'],
                    ['name' => 'dateFrom', 'label' => 'Du', 'type' => 'date', 'required' => true],
                    ['name' => 'dateTo', 'label' => 'Au', 'type' => 'date', 'required' => true],
                    ['name' => 'analyticAccountId', 'label' => 'Compte analytique', 'type' => 'relation', 'endpoint' => '/api/accounting/analytic-accounts?active=true', 'labelKey' => 'label', 'display' => 'analyticAccount.name', 'colspan' => 2, 'hint' => 'Vide : budget de toute la société.'],
                    ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'colspan' => 2],
                ]],
            ],
            'detail' => [
                ['label' => 'Budget', 'columns' => 3, 'fields' => [
                    ['name' => 'dateFrom', 'label' => 'Du', 'type' => 'date'],
                    ['name' => 'dateTo', 'label' => 'Au', 'type' => 'date'],
                    ['name' => 'analyticAccount.name', 'label' => 'Compte analytique', 'type' => 'text', 'placeholder' => 'Toute la société'],
                    ['name' => 'notes', 'label' => 'Notes', 'type' => 'text', 'colspan' => 3],
                ]],
                ['label' => 'Montants prévus', 'type' => 'collection', 'source' => 'lines', 'createEndpoint' => $endpoint.'/{id}/lines', 'itemEndpoint' => $endpoint.'/lines/{itemId}', 'fields' => [
                    ['name' => 'accountId', 'label' => 'Compte', 'type' => 'relation', 'endpoint' => '/api/accounting/accounts?active=true', 'labelKey' => 'label', 'display' => 'account.name', 'required' => true],
                    ['name' => 'amount', 'label' => 'Montant prévu', 'type' => 'number', 'min' => 0, 'step' => 0.01, 'required' => true],
                    ['name' => 'note', 'label' => 'Note', 'type' => 'text'],
                ]],
                ['label' => 'Totaux', 'type' => 'totals', 'fields' => [
                    ['name' => 'totalPlanned', 'label' => 'Total prévu', 'type' => 'currency', 'emphasis' => true],
                ]],
            ],
            'transitions' => [
                ['type' => 'link', 'route' => '/accounting/reports/budgets', 'label' => 'Voir le réalisé', 'icon' => 'chart-bar', 'variant' => 'secondary'],
            ],
        ]);
    }

    /** Contrats de facturation récurrente : une facture à chaque échéance. */
    private function recurringInvoices(): array
    {
        $endpoint = '/api/accounting/recurring-invoices';
        $perm = 'recurring_invoices';
        $live = ['status' => ['draft', 'active', 'paused']];

        return ViewKit::resource([
            'resource' => 'recurring-invoices',
            'endpoint' => $endpoint,
            'perm' => $perm,
            'editableWhen' => $live,
            'deletableWhen' => ['status' => ['draft']],
            'title' => 'Factures récurrentes',
            'new' => 'Nouveau contrat',
            'edit' => 'Modifier le contrat',
            'record' => 'Contrat de facturation récurrente',
            'titleField' => 'name',
            'statusField' => 'status',
            'sort' => ['nextDate', 'asc'],
            'columns' => [
                ['name' => 'number', 'label' => 'Numéro', 'type' => 'text', 'sortable' => true],
                ['name' => 'name', 'label' => 'Contrat', 'type' => 'text', 'sortable' => true, 'subtitleField' => 'customer.name'],
                ['name' => 'frequency', 'label' => 'Rythme', 'type' => 'select', 'enum' => 'accounting_recurring_frequency'],
                ['name' => 'total', 'label' => 'Montant TTC', 'type' => 'currency', 'sortable' => true, 'currencyField' => 'currency', 'emphasis' => true],
                ['name' => 'nextDate', 'label' => 'Prochaine facture', 'type' => 'date', 'sortable' => true, 'placeholder' => '—'],
                ['name' => 'lastInvoiceNumber', 'label' => 'Dernière facture', 'type' => 'text', 'placeholder' => '—'],
                ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'accounting_recurring_status', 'badgeMap' => self::RECURRING_STATUS],
            ],
            'filters' => [
                ['name' => 'status', 'label' => 'Statut', 'type' => 'select', 'enum' => 'accounting_recurring_status'],
                ['name' => 'frequency', 'label' => 'Rythme', 'type' => 'select', 'enum' => 'accounting_recurring_frequency'],
                ['name' => 'customerId', 'label' => 'Client', 'type' => 'select', 'endpoint' => '/api/customers', 'labelKey' => 'name'],
                ['name' => 'due', 'label' => 'Échéance', 'type' => 'select', 'options' => ['true' => 'À facturer']],
            ],
            'form' => [
                ['label' => 'Contrat', 'columns' => 2, 'fields' => [
                    ['name' => 'name', 'label' => 'Intitulé', 'type' => 'text', 'required' => true, 'colspan' => 2, 'placeholder' => 'Maintenance informatique, location de matériel, abonnement…'],
                    ['name' => 'customerId', 'label' => 'Client', 'type' => 'relation', 'endpoint' => '/api/customers', 'labelKey' => 'name', 'display' => 'customer.name', 'required' => true],
                    ['name' => 'currency', 'label' => 'Devise', 'type' => 'select', 'enum' => 'currency'],
                    ['name' => 'reference', 'label' => 'Référence client', 'type' => 'text', 'hint' => 'Reprise sur chaque facture (bon de commande, n° de contrat).'],
                ]],
                ['label' => 'Échéances', 'columns' => 2, 'fields' => [
                    ['name' => 'frequency', 'label' => 'Rythme', 'type' => 'select', 'enum' => 'accounting_recurring_frequency', 'required' => true, 'default' => 'monthly'],
                    ['name' => 'intervalCount', 'label' => 'Tous les', 'type' => 'number', 'min' => 1, 'max' => 12, 'step' => 1, 'default' => 1, 'hint' => '2 avec « Mensuel » : tous les deux mois.'],
                    ['name' => 'startDate', 'label' => 'Première facture le', 'type' => 'date', 'required' => true, 'hint' => 'Les suivantes tombent le même jour du mois.'],
                    ['name' => 'endDate', 'label' => 'Fin du contrat', 'type' => 'date', 'hint' => 'Vide : sans fin.'],
                    ['name' => 'dueDays', 'label' => 'Échéance de paiement (jours)', 'type' => 'number', 'min' => 0, 'max' => 365, 'step' => 1, 'default' => 30],
                ]],
                ['label' => 'Automatismes', 'columns' => 2, 'fields' => [
                    ['name' => 'autoPost', 'label' => 'Comptabiliser chaque facture', 'type' => 'boolean', 'default' => true],
                    ['name' => 'autoSend', 'label' => 'Envoyer chaque facture au client par email', 'type' => 'boolean', 'visibleWhen' => ['autoPost' => [true]]],
                    ['name' => 'notes', 'label' => 'Conditions / notes', 'type' => 'textarea', 'rows' => 3, 'colspan' => 2, 'hint' => 'Imprimées sur chaque facture, suivies de la période facturée.'],
                ]],
            ],
            'detail' => [
                ['label' => 'Contrat', 'columns' => 3, 'fields' => [
                    ['name' => 'number', 'label' => 'Numéro', 'type' => 'text'],
                    ['name' => 'customer.name', 'label' => 'Client', 'type' => 'text'],
                    ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'accounting_recurring_status', 'badgeMap' => self::RECURRING_STATUS],
                    ['name' => 'frequency', 'label' => 'Rythme', 'type' => 'select', 'enum' => 'accounting_recurring_frequency'],
                    ['name' => 'reference', 'label' => 'Référence client', 'type' => 'text'],
                    ['name' => 'startDate', 'label' => 'Première facture', 'type' => 'date'],
                    ['name' => 'endDate', 'label' => 'Fin du contrat', 'type' => 'date', 'placeholder' => 'Sans fin'],
                    ['name' => 'nextDate', 'label' => 'Prochaine facture', 'type' => 'date', 'placeholder' => '—'],
                    ['name' => 'occurrences', 'label' => 'Factures émises', 'type' => 'number'],
                    ['name' => 'lastInvoiceNumber', 'label' => 'Dernière facture', 'type' => 'text', 'placeholder' => '—'],
                    ['name' => 'lastInvoiceDate', 'label' => 'Émise le', 'type' => 'date'],
                    ['name' => 'autoPost', 'label' => 'Comptabilisation automatique', 'type' => 'boolean'],
                    ['name' => 'autoSend', 'label' => 'Envoi automatique', 'type' => 'boolean'],
                    ['name' => 'dueDays', 'label' => 'Échéance de paiement (jours)', 'type' => 'number'],
                    ['name' => 'lastError', 'label' => 'Dernier incident', 'type' => 'text', 'colspan' => 3, 'placeholder' => '—'],
                ]],
                ['label' => 'Lignes facturées à chaque échéance', 'type' => 'collection', 'source' => 'lines', 'createEndpoint' => $endpoint.'/{id}/lines', 'itemEndpoint' => $endpoint.'/lines/{itemId}', 'editableWhen' => $live, 'fields' => [
                    ['name' => 'productId', 'label' => 'Article', 'type' => 'relation', 'endpoint' => '/api/products', 'labelKey' => 'name', 'display' => 'product.name', 'fill' => ['description' => 'name', 'unitPrice' => 'price']],
                    ['name' => 'description', 'label' => 'Désignation', 'type' => 'text', 'required' => true],
                    ['name' => 'quantity', 'label' => 'Qté', 'type' => 'number', 'min' => 0, 'step' => 0.001, 'required' => true],
                    ['name' => 'unitPrice', 'label' => 'Prix unitaire HT', 'type' => 'number', 'min' => 0, 'step' => 0.01, 'required' => true],
                    ['name' => 'discount', 'label' => 'Remise %', 'type' => 'number', 'min' => 0, 'max' => 100],
                    ['name' => 'taxRate', 'label' => 'TVA %', 'type' => 'number', 'min' => 0, 'max' => 100],
                    ['name' => 'analyticAccountId', 'label' => 'Analytique', 'type' => 'relation', 'endpoint' => '/api/accounting/analytic-accounts?active=true', 'labelKey' => 'label', 'display' => 'analyticAccount.name'],
                ], 'readOnlyFields' => [
                    ['name' => 'subtotal', 'label' => 'Total HT', 'type' => 'currency'],
                    ['name' => 'total', 'label' => 'Total TTC', 'type' => 'currency'],
                ]],
                ['label' => 'Totaux par facture', 'type' => 'totals', 'fields' => [
                    ['name' => 'subtotal', 'label' => 'Total HT', 'type' => 'currency'],
                    ['name' => 'taxAmount', 'label' => 'TVA', 'type' => 'currency'],
                    ['name' => 'total', 'label' => 'Total TTC', 'type' => 'currency', 'emphasis' => true],
                ]],
                ['label' => 'Factures émises', 'type' => 'table', 'endpoint' => '/api/accounting/invoices?recurringId={id}&sort=invoiceDate&order=desc', 'fields' => [
                    ['name' => 'number', 'label' => 'Numéro', 'type' => 'text', 'placeholder' => 'Brouillon'],
                    ['name' => 'invoiceDate', 'label' => 'Date', 'type' => 'date'],
                    ['name' => 'dueDate', 'label' => 'Échéance', 'type' => 'date'],
                    ['name' => 'total', 'label' => 'Total TTC', 'type' => 'currency'],
                    ['name' => 'amountDue', 'label' => 'Reste dû', 'type' => 'currency'],
                    ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'accounting_invoice_status', 'badgeMap' => self::INVOICE_STATUS],
                ]],
            ],
            'transitions' => [
                ['permission' => 'manage_recurring_invoices', 'visibleWhen' => ['status' => ['draft', 'paused']], 'icon' => 'player-play'] + ViewKit::transition($endpoint, 'activate', 'Activer', $perm, 'Activer ce contrat ? Les factures seront émises automatiquement à chaque échéance.', 'primary'),
                ['permission' => 'create_invoices', 'visibleWhen' => ['status' => ['active']], 'icon' => 'file-invoice', 'resultRoute' => '/accounting/customer-invoices/{resultId}'] + ViewKit::transition($endpoint, 'generate', 'Facturer maintenant', $perm, 'Émettre maintenant les factures des échéances arrivées (ou la prochaine, en avance) ?', 'primary'),
                ['label' => 'Voir les factures', 'type' => 'link', 'route' => '/accounting/customer-invoices?recurringId={id}', 'icon' => 'file-invoice', 'variant' => 'secondary', 'permission' => 'view_invoices'],
                ['permission' => 'manage_recurring_invoices', 'visibleWhen' => ['status' => ['active']], 'icon' => 'clock-pause'] + ViewKit::transition($endpoint, 'pause', 'Suspendre', $perm, 'Suspendre ce contrat ? Aucune facture ne sera émise jusqu\'à sa reprise.'),
                ['permission' => 'manage_recurring_invoices', 'visibleWhen' => $live] + ViewKit::transition($endpoint, 'end', 'Terminer', $perm, 'Terminer ce contrat ? Plus aucune facture ne sera émise.', 'danger'),
            ],
        ]);
    }

    /** Réglages de la certification électronique des factures (pays qui la prévoient). */
    private function einvoiceSettings(): array
    {
        $templates = ['B2C' => 'Particuliers (B2C)', 'B2B' => 'Entreprises (B2B)', 'B2G' => 'Administrations (B2G)', 'B2F' => 'Clients à l\'étranger (B2F)'];

        return ViewKit::resource([
            'resource' => 'einvoice-settings',
            'endpoint' => '/api/accounting/einvoice-settings',
            'perm' => 'einvoice_settings',
            'creatable' => false,
            'deletable' => false,
            'title' => 'Facturation électronique',
            'new' => 'Nouveaux réglages',
            'edit' => 'Régler la facturation électronique',
            'record' => 'Facturation électronique',
            'titleField' => 'label',
            'columns' => [
                ['name' => 'label', 'label' => 'Plateforme', 'type' => 'text'],
                ['name' => 'enabled', 'label' => 'Active', 'type' => 'boolean'],
                ['name' => 'autoCertify', 'label' => 'À la comptabilisation', 'type' => 'boolean'],
                ['name' => 'pointOfSale', 'label' => 'Point de vente', 'type' => 'text', 'placeholder' => '—'],
                ['name' => 'stickerBalance', 'label' => 'Stickers restants', 'type' => 'number', 'placeholder' => '—'],
            ],
            'form' => [
                ['label' => 'Plateforme', 'columns' => 2, 'fields' => [
                    ['name' => 'apiUrl', 'label' => 'Adresse de la plateforme', 'type' => 'text', 'colspan' => 2, 'hint' => 'Adresse de test au départ ; remplacez-la par l\'adresse de production remise par l\'administration fiscale après validation de vos spécimens.'],
                    ['name' => 'apiKey', 'label' => 'Clé API', 'type' => 'password', 'colspan' => 2, 'placeholder' => 'Laisser vide pour garder la clé enregistrée', 'hint' => 'Visible dans votre espace entreprise de la plateforme (onglet Paramétrage). Elle est chiffrée et n\'est jamais réaffichée.'],
                    ['name' => 'pointOfSale', 'label' => 'Point de vente', 'type' => 'text', 'hint' => 'Tel que déclaré sur la plateforme.'],
                    ['name' => 'establishment', 'label' => 'Établissement', 'type' => 'text', 'hint' => 'Tel que déclaré sur la plateforme.'],
                ]],
                ['label' => 'Factures', 'columns' => 2, 'fields' => [
                    ['name' => 'defaultTemplate', 'label' => 'Clients sans identifiant fiscal', 'type' => 'select', 'options' => $templates, 'hint' => 'Un client qui a un identifiant fiscal est facturé en B2B ; une facture en devise étrangère en B2F.'],
                    ['name' => 'exemptCode', 'label' => 'Lignes à TVA 0 %', 'type' => 'select', 'options' => ['TVAC' => 'Exonération conventionnelle (TVAC)', 'TVAD' => 'Exonération légale (TVAD)']],
                    ['name' => 'commercialMessage', 'label' => 'Message commercial', 'type' => 'text', 'colspan' => 2],
                    ['name' => 'footer', 'label' => 'Pied de facture', 'type' => 'text', 'colspan' => 2],
                ]],
                ['label' => 'Activation', 'columns' => 2, 'fields' => [
                    ['name' => 'enabled', 'label' => 'Certifier les factures clients', 'type' => 'boolean'],
                    ['name' => 'autoCertify', 'label' => 'Dès la comptabilisation', 'type' => 'boolean', 'default' => true, 'hint' => 'Sinon, bouton « Certifier la facture » sur chaque facture comptabilisée.'],
                ]],
            ],
            'detail' => [
                ['label' => 'Plateforme', 'columns' => 3, 'fields' => [
                    ['name' => 'apiUrl', 'label' => 'Adresse de la plateforme', 'type' => 'text', 'colspan' => 2],
                    ['name' => 'hasApiKey', 'label' => 'Clé API enregistrée', 'type' => 'boolean'],
                    ['name' => 'pointOfSale', 'label' => 'Point de vente', 'type' => 'text'],
                    ['name' => 'establishment', 'label' => 'Établissement', 'type' => 'text'],
                    ['name' => 'defaultTemplate', 'label' => 'Clients sans identifiant fiscal', 'type' => 'text'],
                    ['name' => 'enabled', 'label' => 'Active', 'type' => 'boolean'],
                    ['name' => 'autoCertify', 'label' => 'Dès la comptabilisation', 'type' => 'boolean'],
                    ['name' => 'stickerBalance', 'label' => 'Stickers restants', 'type' => 'number', 'placeholder' => '—'],
                    ['name' => 'lastWarning', 'label' => 'Dernier avertissement de la plateforme', 'type' => 'text', 'colspan' => 3, 'placeholder' => '—'],
                ]],
            ],
        ]);
    }
}
