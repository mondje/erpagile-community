<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Seed;

use App\Core\View\DescriptorSeeder;
use App\Core\View\ViewKit;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Descripteurs du module Achats.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class PurchaseViewSeeder
{
    private const STATUS = ['draft' => 'neutral', 'sent' => 'info', 'confirmed' => 'accent', 'received' => 'success', 'cancelled' => 'danger'];

    public function run(EntityManagerInterface $em): void
    {
        $orders = '/api/purchase/orders';
        $lineFields = [
            ['name' => 'productId', 'label' => 'Article', 'type' => 'relation', 'endpoint' => '/api/products', 'labelKey' => 'name', 'display' => 'product.name', 'fill' => ['description' => 'name', 'unitPrice' => 'price']],
            ['name' => 'description', 'label' => 'Désignation', 'type' => 'text', 'required' => true],
            ['name' => 'quantity', 'label' => 'Quantité', 'type' => 'number', 'min' => 0, 'step' => 0.001, 'required' => true],
            ['name' => 'unitPrice', 'label' => 'Prix unitaire HT', 'type' => 'number', 'min' => 0, 'step' => 0.01, 'required' => true],
            ['name' => 'taxRate', 'label' => 'TVA (%)', 'type' => 'number', 'min' => 0, 'max' => 100, 'step' => 0.01],
        ];

        DescriptorSeeder::views($em, 'purchase', array_merge(
            ViewKit::dashboard('Tableau de bord achats & stock', '/api/purchase/dashboard', 'view_purchase_orders', [
                ['type' => 'kpi', 'path' => 'toReceive', 'label' => 'Commandes à réceptionner', 'icon' => 'package', 'route' => '/purchase/orders/kanban', 'tone' => 'warning'],
                ['type' => 'kpi', 'path' => 'late', 'label' => 'Livraisons en retard', 'icon' => 'alert-triangle', 'route' => '/purchase/orders', 'tone' => 'danger'],
                ['type' => 'kpi', 'path' => 'spendMonth', 'label' => 'Achats du mois (HT)', 'icon' => 'shopping-cart', 'format' => 'compact'],
                ['type' => 'kpi', 'path' => 'committed', 'label' => 'Engagé non reçu (TTC)', 'icon' => 'file-clock', 'format' => 'compact'],
                ['type' => 'kpi', 'path' => 'stockValue', 'label' => 'Valeur du stock', 'icon' => 'building-warehouse', 'format' => 'compact', 'route' => '/inventory/stock'],
                ['type' => 'kpi', 'path' => 'suppliers', 'label' => 'Fournisseurs actifs', 'icon' => 'truck', 'route' => '/purchase/suppliers'],
                ['type' => 'columns', 'path' => 'spendByMonth', 'label' => 'Achats (6 mois, HT)', 'format' => 'compact', 'span' => 2],
                ['type' => 'funnel', 'path' => 'ordersByStatus', 'label' => 'Commandes par statut', 'route' => '/purchase/orders/kanban'],
                ['type' => 'bars', 'path' => 'topSuppliers', 'label' => 'Principaux fournisseurs', 'format' => 'compact', 'span' => 3],
            ]),
            ViewKit::resource([
                'resource' => 'orders',
                'endpoint' => $orders,
                'perm' => 'purchase_orders',
                'pdf' => true,
                'editableWhen' => ['status' => ['draft', 'sent', 'cancelled']],
                'title' => 'Bons de commande',
                'new' => 'Nouvelle commande fournisseur',
                'edit' => 'Modifier la commande',
                'record' => 'Bon de commande',
                'titleField' => 'reference',
                'statusField' => 'status',
                'sort' => ['orderDate', 'desc'],
                'metrics' => ['endpoint' => $orders.'/stats', 'items' => [
                    ['name' => 'draft', 'label' => 'En préparation', 'type' => 'number'],
                    ['name' => 'toReceive', 'label' => 'À réceptionner', 'type' => 'number'],
                    ['name' => 'toReceiveAmount', 'label' => 'Montant à recevoir', 'type' => 'currency'],
                    ['name' => 'receivedAmount', 'label' => 'Montant reçu', 'type' => 'currency'],
                ]],
                'columns' => [
                    ['name' => 'reference', 'label' => 'Référence', 'type' => 'text', 'sortable' => true],
                    ['name' => 'supplier.name', 'label' => 'Fournisseur', 'type' => 'text', 'avatar' => true],
                    ['name' => 'orderDate', 'label' => 'Date', 'type' => 'date', 'sortable' => true],
                    ['name' => 'expectedDate', 'label' => 'Livraison prévue', 'type' => 'date', 'sortable' => true],
                    ['name' => 'linesCount', 'label' => 'Lignes', 'type' => 'number'],
                    ['name' => 'total', 'label' => 'Total TTC', 'type' => 'currency', 'sortable' => true, 'currencyField' => 'currency'],
                    ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'purchase_order_status', 'badgeMap' => self::STATUS],
                ],
                'filters' => [
                    ['name' => 'status', 'label' => 'Statut', 'type' => 'select', 'enum' => 'purchase_order_status'],
                    ['name' => 'supplierId', 'label' => 'Fournisseur', 'type' => 'select', 'endpoint' => '/api/purchase/suppliers', 'labelKey' => 'name'],
                    ['name' => 'from', 'label' => 'Depuis', 'type' => 'date'],
                ],
                'form' => [
                    ['label' => 'Commande', 'columns' => 2, 'fields' => [
                        ['name' => 'supplierId', 'label' => 'Fournisseur', 'type' => 'relation', 'endpoint' => '/api/purchase/suppliers?active=true', 'labelKey' => 'name', 'display' => 'supplier.name', 'required' => true, 'colspan' => 2],
                        ['name' => 'orderDate', 'label' => 'Date de commande', 'type' => 'date', 'required' => true],
                        ['name' => 'expectedDate', 'label' => 'Livraison prévue', 'type' => 'date'],
                        ['name' => 'warehouseId', 'label' => 'Entrepôt de réception', 'type' => 'relation', 'endpoint' => '/api/inventory/warehouses?active=true', 'labelKey' => 'name', 'display' => 'warehouse.name'],
                        ['name' => 'currency', 'label' => 'Devise', 'type' => 'select', 'enum' => 'currency'],
                        ['name' => 'supplierReference', 'label' => 'Référence fournisseur', 'type' => 'text'],
                        ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'rows' => 3, 'colspan' => 2],
                    ]],
                ],
                'detail' => [
                    ['label' => 'Commande', 'columns' => 3, 'fields' => [
                        ['name' => 'supplier.name', 'label' => 'Fournisseur', 'type' => 'text'],
                        ['name' => 'orderDate', 'label' => 'Date', 'type' => 'date'],
                        ['name' => 'expectedDate', 'label' => 'Livraison prévue', 'type' => 'date'],
                        ['name' => 'warehouse.name', 'label' => 'Entrepôt', 'type' => 'text'],
                        ['name' => 'supplierReference', 'label' => 'Réf. fournisseur', 'type' => 'text'],
                        ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'purchase_order_status', 'badgeMap' => self::STATUS],
                    ]],
                    ['label' => 'Lignes', 'type' => 'collection', 'source' => 'lines', 'createEndpoint' => $orders.'/{id}/lines', 'itemEndpoint' => $orders.'/lines/{itemId}', 'editableWhen' => ['status' => ['draft', 'sent']], 'fields' => $lineFields, 'readOnlyFields' => [
                        ['name' => 'subtotal', 'label' => 'Total HT', 'type' => 'currency'],
                        ['name' => 'total', 'label' => 'Total TTC', 'type' => 'currency'],
                    ]],
                    ['label' => 'Totaux', 'type' => 'totals', 'fields' => [
                        ['name' => 'subtotal', 'label' => 'Total HT', 'type' => 'currency'],
                        ['name' => 'taxAmount', 'label' => 'TVA', 'type' => 'currency'],
                        ['name' => 'total', 'label' => 'Total TTC', 'type' => 'currency', 'emphasis' => true],
                    ]],
                    ['label' => 'Notes', 'fields' => [['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea']]],
                ],
                'transitions' => [
                    ['visibleWhen' => ['status' => ['draft']]] + ViewKit::transition($orders, 'send', 'Marquer comme envoyée', 'purchase_orders'),
                    ['visibleWhen' => ['status' => ['draft', 'sent']]] + ViewKit::transition($orders, 'confirm', 'Confirmer la commande', 'purchase_orders', null, 'primary'),
                    ['visibleWhen' => ['status' => ['confirmed']]] + ViewKit::transition($orders, 'receive', 'Réceptionner', 'purchase_orders', 'Réceptionner la totalité de la commande ? Les articles entreront en stock.', 'primary'),
                    ['visibleWhen' => ['status' => ['draft', 'sent', 'confirmed']]] + ViewKit::transition($orders, 'cancel', 'Annuler', 'purchase_orders', 'Annuler cette commande ?', 'danger'),
                    ['visibleWhen' => ['status' => ['cancelled']]] + ViewKit::transition($orders, 'reset', 'Remettre en brouillon', 'purchase_orders'),
                ],
                // Déposer une commande dans une colonne déclenche la transition
                // (envoi, confirmation, réception en stock, annulation).
                'kanban' => ['groupBy' => 'status', 'enum' => 'purchase_order_status', 'card' => ['title' => 'reference', 'subtitle' => 'supplier.name', 'meta' => ['total', 'expectedDate']],
                    'movable' => true,
                    'moves' => [
                        'draft' => '/api/purchase/orders/{id}/reset',
                        'sent' => '/api/purchase/orders/{id}/send',
                        'confirmed' => '/api/purchase/orders/{id}/confirm',
                        'received' => '/api/purchase/orders/{id}/receive',
                        'cancelled' => '/api/purchase/orders/{id}/cancel',
                    ],
                ],
            ]),
            ViewKit::resource([
                'resource' => 'suppliers',
                'endpoint' => '/api/purchase/suppliers',
                'perm' => 'suppliers',
                'title' => 'Fournisseurs',
                'new' => 'Nouveau fournisseur',
                'edit' => 'Modifier le fournisseur',
                'record' => 'Fournisseur',
                'titleField' => 'name',
                'sort' => ['name', 'asc'],
                'columns' => [
                    ['name' => 'name', 'label' => 'Raison sociale', 'type' => 'text', 'sortable' => true, 'avatar' => true],
                    ['name' => 'contactName', 'label' => 'Contact', 'type' => 'text'],
                    ['name' => 'email', 'label' => 'Email', 'type' => 'text'],
                    ['name' => 'phone', 'label' => 'Téléphone', 'type' => 'text'],
                    ['name' => 'city', 'label' => 'Ville', 'type' => 'text', 'sortable' => true],
                    ['name' => 'paymentTermDays', 'label' => 'Paiement (jours)', 'type' => 'number'],
                    ['name' => 'active', 'label' => 'Actif', 'type' => 'boolean'],
                ],
                'filters' => [['name' => 'active', 'label' => 'Statut', 'type' => 'select', 'options' => ['true' => 'Actifs', 'false' => 'Archivés']]],
                'form' => [
                    ['label' => 'Identité', 'columns' => 2, 'fields' => [
                        ['name' => 'name', 'label' => 'Raison sociale', 'type' => 'text', 'required' => true, 'colspan' => 2],
                        ['name' => 'contactName', 'label' => 'Interlocuteur', 'type' => 'text'],
                        ['name' => 'email', 'label' => 'Email', 'type' => 'text'],
                        ['name' => 'phone', 'label' => 'Téléphone', 'type' => 'text'],
                        ['name' => 'website', 'label' => 'Site web', 'type' => 'text'],
                        ['name' => 'taxId', 'label' => 'Identifiant fiscal', 'type' => 'text', 'legal' => 'taxId'],
                        ['name' => 'active', 'label' => 'Actif', 'type' => 'boolean'],
                    ]],
                    ['label' => 'Adresse', 'columns' => 3, 'fields' => [
                        ['name' => 'address', 'label' => 'Adresse', 'type' => 'text'],
                        ['name' => 'city', 'label' => 'Ville', 'type' => 'text'],
                        ['name' => 'country', 'label' => 'Pays', 'type' => 'text'],
                    ]],
                    ['label' => 'Conditions', 'columns' => 2, 'fields' => [
                        ['name' => 'paymentTermDays', 'label' => 'Délai de paiement (jours)', 'type' => 'number', 'min' => 0, 'max' => 365],
                        ['name' => 'currency', 'label' => 'Devise', 'type' => 'select', 'enum' => 'currency'],
                        ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'rows' => 3, 'colspan' => 2],
                    ]],
                ],
                'related' => [
                    ['label' => 'Commandes', 'type' => 'table', 'endpoint' => $orders.'?supplierId={id}', 'limit' => 20, 'fields' => [
                        ['name' => 'reference', 'label' => 'Référence', 'type' => 'text'],
                        ['name' => 'orderDate', 'label' => 'Date', 'type' => 'date'],
                        ['name' => 'total', 'label' => 'Total TTC', 'type' => 'currency'],
                        ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'purchase_order_status', 'badgeMap' => self::STATUS],
                    ]],
                ],
            ]),
        ));
    }
}
