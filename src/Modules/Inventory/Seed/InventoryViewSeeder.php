<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Seed;

use App\Core\View\DescriptorSeeder;
use App\Core\View\ViewKit;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Descripteurs du module Stock.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class InventoryViewSeeder
{
    private const MOVE_TYPES = ['receipt' => 'success', 'delivery' => 'info', 'internal' => 'accent', 'adjustment' => 'warning'];
    private const MOVE_STATUS = ['draft' => 'neutral', 'done' => 'success', 'cancelled' => 'danger'];
    private const COUNT_STATUS = ['draft' => 'warning', 'validated' => 'success', 'cancelled' => 'danger'];

    public function run(EntityManagerInterface $em): void
    {
        // Fiche commande client du CRM : « Expédier » sort le stock.
        DescriptorSeeder::extendActionGroup($em, 'crm', 'sales-orders', 'inventory.ship', [
            'label' => 'Expédier (sortie de stock)', 'type' => 'action', 'permission' => 'create_stock_moves', 'method' => 'POST',
            'endpoint' => '/api/inventory/sales-orders/{id}/ship', 'icon' => 'package', 'variant' => 'primary',
            'confirm' => 'Expédier la commande ? Les articles sortent du stock de l\'entrepôt principal.',
            'visibleWhen' => ['status' => ['confirmed', 'processing']],
        ], '/api/sales-orders/{id}/ship');

        $moves = '/api/inventory/moves';
        $counts = '/api/inventory/counts';

        DescriptorSeeder::views($em, 'inventory', ViewKit::dashboard('Tableau de bord du stock', '/api/inventory/dashboard', 'view_stock_moves', [
            ['type' => 'kpi', 'path' => 'stockValue', 'label' => 'Valeur du stock', 'icon' => 'coin', 'format' => 'compact', 'route' => '/inventory/stock'],
            ['type' => 'kpi', 'path' => 'productsInStock', 'label' => 'Articles en stock', 'icon' => 'packages', 'route' => '/inventory/stock'],
            ['type' => 'kpi', 'path' => 'outOfStock', 'label' => 'Articles en rupture', 'icon' => 'alert-triangle', 'tone' => 'danger', 'route' => '/inventory/stock'],
            ['type' => 'kpi', 'path' => 'toValidate', 'label' => 'Mouvements à valider', 'icon' => 'clock', 'route' => '/inventory/moves'],
            ['type' => 'columns', 'path' => 'inByMonth', 'label' => 'Entrées en valeur (6 mois)', 'span' => 2],
            ['type' => 'columns', 'path' => 'outByMonth', 'label' => 'Sorties en valeur (6 mois)', 'span' => 2],
            ['type' => 'bars', 'path' => 'valueByWarehouse', 'label' => 'Valeur par entrepôt', 'span' => 2],
            ['type' => 'donut', 'path' => 'movesByType', 'label' => 'Mouvements par type (6 mois)', 'span' => 2],
        ]));

        DescriptorSeeder::views($em, 'inventory', array_merge(
            [[
                'resource' => 'stock',
                'type' => 'list',
                'title' => 'État du stock',
                'endpoint' => '/api/inventory/stock',
                'schema' => [
                    'readOnly' => true,
                    'metrics' => ['endpoint' => '/api/inventory/stock/summary', 'items' => [
                        ['name' => 'products', 'label' => 'Articles en stock', 'type' => 'number'],
                        ['name' => 'quantity', 'label' => 'Quantité totale', 'type' => 'number'],
                        ['name' => 'value', 'label' => 'Valeur du stock', 'type' => 'currency', 'hint' => 'Au coût moyen d\'entrée'],
                        ['name' => 'lowStock', 'label' => 'En rupture', 'type' => 'number'],
                    ]],
                    'columns' => [
                        ['name' => 'product.name', 'label' => 'Article', 'type' => 'text', 'avatar' => true],
                        ['name' => 'product.sku', 'label' => 'Référence', 'type' => 'text'],
                        ['name' => 'warehouse.name', 'label' => 'Entrepôt', 'type' => 'text'],
                        ['name' => 'quantity', 'label' => 'Disponible', 'type' => 'number', 'emphasis' => true],
                        ['name' => 'averageCost', 'label' => 'Coût moyen', 'type' => 'currency'],
                        ['name' => 'value', 'label' => 'Valeur', 'type' => 'currency'],
                    ],
                ],
                'filters' => [
                    ['name' => 'q', 'label' => 'Article ou référence', 'type' => 'search'],
                    ['name' => 'warehouseId', 'label' => 'Entrepôt', 'type' => 'select', 'endpoint' => '/api/inventory/warehouses', 'labelKey' => 'name'],
                    ['name' => 'positive', 'label' => 'Uniquement en stock', 'type' => 'select', 'options' => ['true' => 'Oui']],
                ],
                'actions' => [['label' => 'Exporter', 'type' => 'export', 'permission' => 'view_stock_moves', 'icon' => 'download']],
                'permission' => 'view_stock_moves',
            ]],
            ViewKit::resource([
                'resource' => 'moves',
                'endpoint' => $moves,
                'perm' => 'stock_moves',
                'editableWhen' => ['status' => ['draft']],
                'title' => 'Mouvements de stock',
                'new' => 'Nouveau mouvement',
                'edit' => 'Modifier le mouvement',
                'record' => 'Mouvement de stock',
                'titleField' => 'reference',
                'statusField' => 'status',
                'sort' => ['moveDate', 'desc'],
                'metrics' => ['endpoint' => '/api/inventory/stock/summary', 'items' => [
                    ['name' => 'products', 'label' => 'Articles en stock', 'type' => 'number'],
                    ['name' => 'value', 'label' => 'Valeur du stock', 'type' => 'currency'],
                    ['name' => 'lowStock', 'label' => 'En rupture', 'type' => 'number'],
                ]],
                'columns' => [
                    ['name' => 'reference', 'label' => 'Référence', 'type' => 'text', 'sortable' => true],
                    ['name' => 'moveDate', 'label' => 'Date', 'type' => 'date', 'sortable' => true],
                    ['name' => 'type', 'label' => 'Type', 'type' => 'badge', 'enum' => 'inventory_move_type', 'badgeMap' => self::MOVE_TYPES],
                    ['name' => 'product.name', 'label' => 'Article', 'type' => 'text'],
                    ['name' => 'warehouse.name', 'label' => 'Entrepôt', 'type' => 'text'],
                    ['name' => 'destinationWarehouse.name', 'label' => 'Vers', 'type' => 'text'],
                    ['name' => 'quantity', 'label' => 'Quantité', 'type' => 'number', 'sortable' => true],
                    ['name' => 'origin', 'label' => 'Origine', 'type' => 'text'],
                    ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'inventory_move_status', 'badgeMap' => self::MOVE_STATUS],
                ],
                'filters' => [
                    ['name' => 'type', 'label' => 'Type', 'type' => 'select', 'enum' => 'inventory_move_type'],
                    ['name' => 'status', 'label' => 'Statut', 'type' => 'select', 'enum' => 'inventory_move_status'],
                    ['name' => 'warehouseId', 'label' => 'Entrepôt', 'type' => 'select', 'endpoint' => '/api/inventory/warehouses', 'labelKey' => 'name'],
                    ['name' => 'productId', 'label' => 'Article', 'type' => 'select', 'endpoint' => '/api/products', 'labelKey' => 'name'],
                ],
                'form' => [
                    ['label' => 'Mouvement', 'columns' => 2, 'fields' => [
                        ['name' => 'type', 'label' => 'Type', 'type' => 'select', 'enum' => 'inventory_move_type', 'required' => true],
                        ['name' => 'moveDate', 'label' => 'Date', 'type' => 'date', 'required' => true],
                        ['name' => 'productId', 'label' => 'Article', 'type' => 'relation', 'endpoint' => '/api/products', 'labelKey' => 'name', 'required' => true, 'colspan' => 2],
                        ['name' => 'warehouseId', 'label' => 'Entrepôt', 'type' => 'relation', 'endpoint' => '/api/inventory/warehouses?active=true', 'labelKey' => 'name', 'required' => true],
                        ['name' => 'destinationWarehouseId', 'label' => 'Entrepôt de destination', 'type' => 'relation', 'endpoint' => '/api/inventory/warehouses?active=true', 'labelKey' => 'name', 'hint' => 'Transferts uniquement.', 'visibleWhen' => ['type' => ['internal']]],
                        ['name' => 'quantity', 'label' => 'Quantité', 'type' => 'number', 'step' => 0.001, 'required' => true, 'hint' => 'Ajustement : négatif pour une perte.'],
                        ['name' => 'unitCost', 'label' => 'Coût unitaire', 'type' => 'number', 'min' => 0, 'step' => 0.01],
                        ['name' => 'origin', 'label' => 'Document d\'origine', 'type' => 'text'],
                        ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'rows' => 3, 'colspan' => 2],
                    ]],
                ],
                'transitions' => [
                    ['visibleWhen' => ['status' => ['draft']]] + ViewKit::transition($moves, 'validate', 'Valider le mouvement', 'stock_moves', 'Valider ce mouvement ? Il ne pourra plus être modifié.', 'primary'),
                    ['visibleWhen' => ['status' => ['draft']]] + ViewKit::transition($moves, 'cancel', 'Annuler', 'stock_moves', 'Annuler ce mouvement ?', 'danger'),
                ],
            ]),
            ViewKit::resource([
                'resource' => 'counts',
                'endpoint' => $counts,
                'perm' => 'stock_counts',
                'editableWhen' => ['status' => ['draft']],
                'title' => 'Inventaires physiques',
                'new' => 'Nouvel inventaire',
                'edit' => 'Modifier l\'inventaire',
                'record' => 'Inventaire physique',
                'titleField' => 'reference',
                'statusField' => 'status',
                'sort' => ['countDate', 'desc'],
                'columns' => [
                    ['name' => 'reference', 'label' => 'Référence', 'type' => 'text', 'sortable' => true],
                    ['name' => 'countDate', 'label' => 'Date', 'type' => 'date', 'sortable' => true],
                    ['name' => 'warehouse.name', 'label' => 'Entrepôt', 'type' => 'text'],
                    ['name' => 'linesCount', 'label' => 'Articles', 'type' => 'number'],
                    ['name' => 'countedCount', 'label' => 'Comptés', 'type' => 'number'],
                    ['name' => 'gapCount', 'label' => 'Écarts', 'type' => 'number'],
                    ['name' => 'gapValue', 'label' => 'Valeur des écarts', 'type' => 'currency'],
                    ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'inventory_count_status', 'badgeMap' => self::COUNT_STATUS],
                ],
                'filters' => [
                    ['name' => 'status', 'label' => 'Statut', 'type' => 'select', 'enum' => 'inventory_count_status'],
                    ['name' => 'warehouseId', 'label' => 'Entrepôt', 'type' => 'select', 'endpoint' => '/api/inventory/warehouses', 'labelKey' => 'name'],
                ],
                'form' => [
                    ['label' => 'Inventaire', 'columns' => 2, 'fields' => [
                        ['name' => 'warehouseId', 'label' => 'Entrepôt', 'type' => 'relation', 'endpoint' => '/api/inventory/warehouses?active=true', 'labelKey' => 'name', 'display' => 'warehouse.name', 'required' => true],
                        ['name' => 'countDate', 'label' => 'Date du comptage', 'type' => 'date', 'required' => true],
                        ['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea', 'rows' => 3, 'colspan' => 2],
                    ]],
                ],
                'detail' => [
                    ['label' => 'Inventaire', 'columns' => 3, 'fields' => [
                        ['name' => 'warehouse.name', 'label' => 'Entrepôt', 'type' => 'text'],
                        ['name' => 'countDate', 'label' => 'Date du comptage', 'type' => 'date'],
                        ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'inventory_count_status', 'badgeMap' => self::COUNT_STATUS],
                        ['name' => 'countedCount', 'label' => 'Articles comptés', 'type' => 'number'],
                        ['name' => 'gapCount', 'label' => 'Écarts', 'type' => 'number'],
                        ['name' => 'gapValue', 'label' => 'Valeur des écarts', 'type' => 'currency'],
                    ]],
                    ['label' => 'Articles', 'type' => 'collection', 'source' => 'lines', 'createEndpoint' => $counts.'/{id}/lines', 'itemEndpoint' => $counts.'/lines/{itemId}', 'editableWhen' => ['status' => ['draft']], 'fields' => [
                        ['name' => 'productId', 'label' => 'Article', 'type' => 'relation', 'endpoint' => '/api/products', 'labelKey' => 'name', 'display' => 'product.name', 'required' => true],
                        ['name' => 'counted', 'label' => 'Quantité comptée', 'type' => 'number', 'min' => 0, 'step' => 0.001, 'hint' => 'Vide : article pas encore compté, laissé tel quel.'],
                        ['name' => 'notes', 'label' => 'Remarque', 'type' => 'text'],
                    ], 'readOnlyFields' => [
                        ['name' => 'expected', 'label' => 'Stock calculé', 'type' => 'number'],
                        ['name' => 'difference', 'label' => 'Écart', 'type' => 'number'],
                        ['name' => 'gapValue', 'label' => 'Valeur de l\'écart', 'type' => 'currency'],
                    ]],
                    ['label' => 'Notes', 'fields' => [['name' => 'notes', 'label' => 'Notes', 'type' => 'textarea']]],
                ],
                'transitions' => [
                    ['visibleWhen' => ['status' => ['draft']]] + ViewKit::transition($counts, 'fill', 'Ajouter les articles en stock', 'stock_counts'),
                    ['visibleWhen' => ['status' => ['draft']], 'permission' => 'validate_stock_counts'] + ViewKit::transition($counts, 'validate', 'Valider l\'inventaire', 'stock_counts', 'Valider l\'inventaire ? Chaque écart devient un ajustement de stock ; les articles non comptés restent tels quels.', 'primary'),
                    ['visibleWhen' => ['status' => ['draft']]] + ViewKit::transition($counts, 'cancel', 'Annuler', 'stock_counts', 'Annuler cet inventaire ?', 'danger'),
                ],
            ]),
            ViewKit::resource([
                'resource' => 'warehouses',
                'endpoint' => '/api/inventory/warehouses',
                'perm' => 'warehouses',
                'title' => 'Entrepôts',
                'new' => 'Nouvel entrepôt',
                'edit' => 'Modifier l\'entrepôt',
                'record' => 'Entrepôt',
                'titleField' => 'name',
                'sort' => ['name', 'asc'],
                'columns' => [
                    ['name' => 'code', 'label' => 'Code', 'type' => 'text', 'sortable' => true, 'width' => '100px'],
                    ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'sortable' => true, 'avatar' => true],
                    ['name' => 'city', 'label' => 'Ville', 'type' => 'text'],
                    ['name' => 'manager', 'label' => 'Responsable', 'type' => 'text'],
                    ['name' => 'isDefault', 'label' => 'Par défaut', 'type' => 'boolean'],
                    ['name' => 'active', 'label' => 'Actif', 'type' => 'boolean'],
                ],
                'form' => [
                    ['label' => 'Entrepôt', 'columns' => 2, 'fields' => [
                        ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'required' => true],
                        ['name' => 'code', 'label' => 'Code', 'type' => 'text', 'required' => true],
                        ['name' => 'address', 'label' => 'Adresse', 'type' => 'text'],
                        ['name' => 'city', 'label' => 'Ville', 'type' => 'text'],
                        ['name' => 'manager', 'label' => 'Responsable', 'type' => 'text'],
                        ['name' => 'isDefault', 'label' => 'Entrepôt par défaut', 'type' => 'boolean'],
                        ['name' => 'active', 'label' => 'Actif', 'type' => 'boolean'],
                    ]],
                ],
                'related' => [
                    ['label' => 'Stock de l\'entrepôt', 'type' => 'table', 'endpoint' => '/api/inventory/stock?warehouseId={id}', 'limit' => 50, 'fields' => [
                        ['name' => 'product.name', 'label' => 'Article', 'type' => 'text'],
                        ['name' => 'product.sku', 'label' => 'Référence', 'type' => 'text'],
                        ['name' => 'quantity', 'label' => 'Disponible', 'type' => 'number'],
                        ['name' => 'value', 'label' => 'Valeur', 'type' => 'currency'],
                    ]],
                ],
            ]),
        ));
    }
}
