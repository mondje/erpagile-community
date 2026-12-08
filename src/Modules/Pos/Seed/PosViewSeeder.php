<?php

declare(strict_types=1);

namespace App\Modules\Pos\Seed;

use App\Core\View\DescriptorSeeder;
use App\Core\View\ViewKit;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Descripteurs de la caisse : tableau de bord, sessions (ouverture, mouvements,
 * fermeture avec comptage, rapports X et Z, comptabilisation), encaissements
 * (vente au comptoir, remboursement, ticket), caisses.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class PosViewSeeder
{
    public const SESSION_STATUS = ['open' => 'success', 'closed' => 'warning', 'posted' => 'neutral'];
    public const KIND = ['sale' => 'success', 'refund' => 'danger'];

    public function run(EntityManagerInterface $em): void
    {
        DescriptorSeeder::views($em, 'pos', array_merge(
            $this->dashboard(),
            $this->sessions(),
            $this->payments(),
            $this->registers(),
        ));
    }

    private function dashboard(): array
    {
        return ViewKit::dashboard('Tableau de bord de la caisse', '/api/pos/dashboard', 'view_pos_payments', [
            ['type' => 'kpi', 'path' => 'salesToday', 'label' => 'Ventes du jour', 'icon' => 'cash-register', 'format' => 'compact', 'route' => '/pos/payments?today=true'],
            ['type' => 'kpi', 'path' => 'paymentsToday', 'label' => 'Encaissements du jour', 'icon' => 'receipt'],
            ['type' => 'kpi', 'path' => 'averageTicketToday', 'label' => 'Ticket moyen du jour', 'icon' => 'coin', 'format' => 'compact'],
            ['type' => 'kpi', 'path' => 'openSessions', 'label' => 'Sessions ouvertes', 'icon' => 'lock-open', 'route' => '/pos/sessions?open=true'],
            ['type' => 'kpi', 'path' => 'salesMonth', 'label' => 'Ventes du mois', 'icon' => 'chart-line', 'format' => 'compact'],
            ['type' => 'kpi', 'path' => 'refundsMonth', 'label' => 'Remboursements du mois', 'icon' => 'arrow-back-up', 'format' => 'compact', 'route' => '/pos/payments?kind=refund', 'tone' => 'warning'],
            ['type' => 'kpi', 'path' => 'cashDifferenceMonth', 'label' => 'Écarts de caisse du mois', 'icon' => 'scale', 'format' => 'compact', 'tone' => 'danger'],
            ['type' => 'kpi', 'path' => 'toPost', 'label' => 'Sessions à comptabiliser', 'icon' => 'book', 'route' => '/pos/sessions?status=closed'],
            ['type' => 'columns', 'path' => 'daily', 'label' => 'Ventes des 14 derniers jours', 'format' => 'compact', 'span' => 2],
            ['type' => 'donut', 'path' => 'byMethod', 'label' => 'Modes d\'encaissement (30 jours)'],
            ['type' => 'columns', 'path' => 'byHour', 'label' => 'Ventes par heure (30 jours)', 'format' => 'compact', 'span' => 2],
            ['type' => 'donut', 'path' => 'bySource', 'label' => 'Ventes par activité (30 jours)'],
            ['type' => 'columns', 'path' => 'monthly', 'label' => 'Ventes (6 mois)', 'format' => 'compact', 'span' => 2],
            ['type' => 'bars', 'path' => 'byRegister', 'label' => 'Ventes par caisse (30 jours)', 'format' => 'compact'],
        ]);
    }

    private function sessions(): array
    {
        $endpoint = '/api/pos/sessions';
        $perm = 'cash_sessions';
        $open = ['status' => ['open']];

        return ViewKit::resource([
            'resource' => 'sessions',
            'endpoint' => $endpoint,
            'perm' => $perm,
            'title' => 'Sessions de caisse',
            'new' => 'Ouvrir une session',
            'edit' => 'Modifier la session',
            'record' => 'Session de caisse',
            'search' => 'Numéro de session…',
            'titleField' => 'label',
            'statusField' => 'status',
            'sort' => ['openedAt', 'desc'],
            'editableWhen' => $open,
            'deletableWhen' => ['status' => ['open']],
            'documents' => [
                ['label' => 'Rapport de caisse (X / Z)', 'endpoint' => $endpoint.'/{id}/report', 'icon' => 'receipt'],
            ],
            'columns' => [
                ['name' => 'number', 'label' => 'Session', 'type' => 'text', 'sortable' => true, 'width' => '140px', 'subtitleField' => 'registerName'],
                ['name' => 'cashierName', 'label' => 'Caissier', 'type' => 'text', 'avatar' => true, 'imageField' => 'cashierPhoto'],
                ['name' => 'openedAt', 'label' => 'Ouverture', 'type' => 'datetime', 'sortable' => true],
                ['name' => 'closedAt', 'label' => 'Fermeture', 'type' => 'datetime', 'sortable' => true, 'placeholder' => 'En cours'],
                ['name' => 'paymentsCount', 'label' => 'Encaissements', 'type' => 'number'],
                ['name' => 'netSales', 'label' => 'Ventes nettes', 'type' => 'currency', 'currencyField' => 'currency', 'emphasis' => true],
                ['name' => 'difference', 'label' => 'Écart', 'type' => 'currency', 'currencyField' => 'currency', 'sortable' => true],
                ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'pos_session_status', 'badgeMap' => self::SESSION_STATUS],
            ],
            'filters' => [
                ['name' => 'status', 'label' => 'Statut', 'type' => 'select', 'enum' => 'pos_session_status'],
                ['name' => 'registerId', 'label' => 'Caisse', 'type' => 'select', 'endpoint' => '/api/pos/registers', 'labelKey' => 'name'],
                ['name' => 'from', 'label' => 'Ouverte du', 'type' => 'date'],
                ['name' => 'to', 'label' => 'Ouverte au', 'type' => 'date'],
                ['name' => 'mine', 'label' => 'Mes sessions', 'type' => 'boolean'],
            ],
            'footerTotals' => ['netSales', 'difference'],
            'form' => [
                ['label' => 'Ouverture de caisse', 'columns' => 2, 'fields' => [
                    ['name' => 'registerId', 'label' => 'Caisse', 'type' => 'relation', 'endpoint' => '/api/pos/registers?active=true', 'labelKey' => 'name', 'display' => 'register.name', 'required' => true, 'createOnly' => true],
                    ['name' => 'openingFloat', 'label' => 'Fond de caisse compté', 'type' => 'number', 'min' => 0, 'createOnly' => true, 'hint' => 'Laissez vide pour reprendre le fond habituel de la caisse.'],
                    ['name' => 'openingNotes', 'label' => 'Note d\'ouverture', 'type' => 'text', 'colspan' => 2, 'placeholder' => 'Pièces et billets remis, remarque…'],
                ]],
            ],
            'detail' => [
                ['label' => 'Session', 'columns' => 3, 'fields' => [
                    ['name' => 'registerName', 'label' => 'Caisse', 'type' => 'text'],
                    ['name' => 'cashierName', 'label' => 'Caissier', 'type' => 'text'],
                    ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'pos_session_status', 'badgeMap' => self::SESSION_STATUS],
                    ['name' => 'openedAt', 'label' => 'Ouverture', 'type' => 'datetime'],
                    ['name' => 'closedAt', 'label' => 'Fermeture', 'type' => 'datetime'],
                    ['name' => 'closedBy', 'label' => 'Fermée par', 'type' => 'text'],
                    ['name' => 'paymentsCount', 'label' => 'Encaissements', 'type' => 'number'],
                    ['name' => 'averageTicket', 'label' => 'Ticket moyen', 'type' => 'currency'],
                    ['name' => 'journalReference', 'label' => 'Écriture comptable', 'type' => 'text'],
                ]],
                ['label' => 'Par mode d\'encaissement', 'type' => 'collection', 'source' => 'byMethod', 'fields' => [
                    ['name' => 'method', 'label' => 'Mode', 'type' => 'select', 'enum' => 'pos_payment_method'],
                ], 'readOnlyFields' => [
                    ['name' => 'count', 'label' => 'Encaissements', 'type' => 'number'],
                    ['name' => 'amount', 'label' => 'Montant net', 'type' => 'currency'],
                ]],
                ['label' => 'Mouvements d\'espèces', 'type' => 'collection', 'source' => 'movements', 'createEndpoint' => $endpoint.'/{id}/lines', 'itemEndpoint' => $endpoint.'/lines/{itemId}', 'editableWhen' => $open, 'fields' => [
                    ['name' => 'type', 'label' => 'Mouvement', 'type' => 'select', 'enum' => 'pos_movement_type', 'default' => 'withdrawal'],
                    ['name' => 'amount', 'label' => 'Montant', 'type' => 'number', 'min' => 0, 'required' => true],
                    ['name' => 'reason', 'label' => 'Motif', 'type' => 'text', 'required' => true, 'placeholder' => 'Remise en banque, achat de glace…'],
                ], 'readOnlyFields' => [
                    ['name' => 'movedAt', 'label' => 'Heure', 'type' => 'datetime'],
                    ['name' => 'cashierName', 'label' => 'Par', 'type' => 'text'],
                ]],
                ['label' => 'Encaissements', 'type' => 'collection', 'source' => 'payments', 'fields' => [
                    ['name' => 'number', 'label' => 'Ticket', 'type' => 'text'],
                    ['name' => 'label', 'label' => 'Libellé', 'type' => 'text'],
                    ['name' => 'method', 'label' => 'Mode', 'type' => 'select', 'enum' => 'pos_payment_method'],
                    ['name' => 'kind', 'label' => 'Nature', 'type' => 'select', 'enum' => 'pos_payment_kind'],
                ], 'readOnlyFields' => [
                    ['name' => 'paidAt', 'label' => 'Heure', 'type' => 'datetime'],
                    ['name' => 'signedAmount', 'label' => 'Montant', 'type' => 'currency'],
                ]],
                ['label' => 'Tiroir-caisse', 'type' => 'totals', 'fields' => [
                    ['name' => 'openingFloat', 'label' => 'Fond de caisse', 'type' => 'currency'],
                    ['name' => 'cashSales', 'label' => 'Espèces encaissées (nettes)', 'type' => 'currency'],
                    ['name' => 'cashIn', 'label' => 'Apports', 'type' => 'currency'],
                    ['name' => 'cashOut', 'label' => 'Retraits et dépenses', 'type' => 'currency'],
                    ['name' => 'expectedCashNow', 'label' => 'Espèces attendues', 'type' => 'currency', 'emphasis' => true],
                    ['name' => 'countedCash', 'label' => 'Espèces comptées', 'type' => 'currency'],
                    ['name' => 'difference', 'label' => 'Écart de caisse', 'type' => 'currency', 'emphasis' => true],
                ]],
                ['label' => 'Ventes', 'type' => 'totals', 'fields' => [
                    ['name' => 'totalSales', 'label' => 'Ventes encaissées', 'type' => 'currency'],
                    ['name' => 'totalRefunds', 'label' => 'Remboursements', 'type' => 'currency'],
                    ['name' => 'netSales', 'label' => 'Ventes nettes', 'type' => 'currency', 'emphasis' => true],
                ]],
                ['label' => 'Notes', 'fields' => [
                    ['name' => 'openingNotes', 'label' => 'Note d\'ouverture', 'type' => 'text'],
                    ['name' => 'closingNotes', 'label' => 'Note de fermeture', 'type' => 'textarea'],
                ]],
            ],
            'transitions' => [
                ['visibleWhen' => $open, 'icon' => 'lock', 'fields' => [
                    ['name' => 'countedCash', 'label' => 'Espèces comptées dans le tiroir', 'type' => 'number', 'min' => 0, 'required' => true, 'hint' => 'Comptez les billets et les pièces, fond de caisse compris.'],
                    ['name' => 'closingNotes', 'label' => 'Note de fermeture', 'type' => 'textarea', 'rows' => 2],
                ]] + ViewKit::transition($endpoint, 'close', 'Fermer la caisse', $perm, null, 'primary'),
                ['visibleWhen' => ['status' => ['closed']], 'permission' => 'manage_cash_sessions'] + ViewKit::transition($endpoint, 'reopen', 'Rouvrir la session', $perm, 'Rouvrir cette session ? Le comptage sera à refaire.'),
                ['visibleWhen' => ['status' => ['closed']], 'permission' => 'post_cash_sessions', 'icon' => 'book'] + ViewKit::transition($endpoint, 'post', 'Comptabiliser', $perm, 'Écrire les ventes de cette session dans le journal de caisse ?', 'primary'),
            ],
        ]);
    }

    private function payments(): array
    {
        $endpoint = '/api/pos/payments';

        return ViewKit::resource([
            'resource' => 'payments',
            'endpoint' => $endpoint,
            'perm' => 'pos_payments',
            'title' => 'Encaissements',
            'new' => 'Vente au comptoir',
            'edit' => 'Corriger l\'encaissement',
            'record' => 'Encaissement',
            'search' => 'Ticket, libellé, pièce, référence…',
            'titleField' => 'number',
            'statusField' => 'kind',
            'sort' => ['paidAt', 'desc'],
            'deletable' => false,
            'documents' => [
                ['label' => 'Ticket', 'endpoint' => $endpoint.'/{id}/receipt', 'icon' => 'receipt'],
            ],
            'columns' => [
                ['name' => 'number', 'label' => 'Ticket', 'type' => 'text', 'sortable' => true, 'width' => '130px'],
                ['name' => 'paidAt', 'label' => 'Heure', 'type' => 'datetime', 'sortable' => true],
                ['name' => 'label', 'label' => 'Libellé', 'type' => 'text', 'subtitleField' => 'sourceNumber'],
                ['name' => 'registerName', 'label' => 'Caisse', 'type' => 'text'],
                ['name' => 'cashierName', 'label' => 'Caissier', 'type' => 'text', 'avatar' => true, 'imageField' => 'cashierPhoto'],
                ['name' => 'method', 'label' => 'Mode', 'type' => 'badge', 'enum' => 'pos_payment_method'],
                ['name' => 'source', 'label' => 'Activité', 'type' => 'badge', 'enum' => 'pos_payment_source'],
                ['name' => 'signedAmount', 'label' => 'Montant', 'type' => 'currency', 'currencyField' => 'currency', 'emphasis' => true],
                ['name' => 'kind', 'label' => 'Nature', 'type' => 'badge', 'enum' => 'pos_payment_kind', 'badgeMap' => self::KIND],
            ],
            'filters' => [
                ['name' => 'method', 'label' => 'Mode', 'type' => 'select', 'enum' => 'pos_payment_method'],
                ['name' => 'kind', 'label' => 'Nature', 'type' => 'select', 'enum' => 'pos_payment_kind'],
                ['name' => 'source', 'label' => 'Activité', 'type' => 'select', 'enum' => 'pos_payment_source'],
                ['name' => 'registerId', 'label' => 'Caisse', 'type' => 'select', 'endpoint' => '/api/pos/registers', 'labelKey' => 'name'],
                ['name' => 'from', 'label' => 'Du', 'type' => 'date'],
                ['name' => 'to', 'label' => 'Au', 'type' => 'date'],
            ],
            'footerTotals' => ['signedAmount'],
            'form' => [
                ['label' => 'Vente au comptoir', 'columns' => 2, 'fields' => [
                    ['name' => 'label', 'label' => 'Libellé', 'type' => 'text', 'required' => true, 'colspan' => 2, 'placeholder' => 'Vente diverse, boisson, accès…'],
                    ['name' => 'amount', 'label' => 'Montant TTC', 'type' => 'number', 'min' => 0, 'required' => true, 'createOnly' => true],
                    ['name' => 'method', 'label' => 'Mode', 'type' => 'select', 'enum' => 'pos_payment_method', 'default' => 'cash', 'createOnly' => true],
                    ['name' => 'tendered', 'label' => 'Montant remis par le client', 'type' => 'number', 'min' => 0, 'createOnly' => true, 'visibleWhen' => ['method' => ['cash']], 'hint' => 'La monnaie à rendre est calculée.'],
                    ['name' => 'taxAmount', 'label' => 'Dont TVA', 'type' => 'number', 'min' => 0, 'default' => 0, 'createOnly' => true],
                    ['name' => 'sessionId', 'label' => 'Session', 'type' => 'relation', 'endpoint' => '/api/pos/sessions?open=true', 'labelKey' => 'label', 'display' => 'session.number', 'createOnly' => true, 'hint' => 'Laissez vide pour encaisser dans votre session ouverte.'],
                    ['name' => 'reference', 'label' => 'Référence (carte, transaction)', 'type' => 'text'],
                ]],
            ],
            'detail' => [
                ['label' => 'Encaissement', 'columns' => 3, 'fields' => [
                    ['name' => 'paidAt', 'label' => 'Heure', 'type' => 'datetime'],
                    ['name' => 'kind', 'label' => 'Nature', 'type' => 'badge', 'enum' => 'pos_payment_kind', 'badgeMap' => self::KIND],
                    ['name' => 'method', 'label' => 'Mode', 'type' => 'badge', 'enum' => 'pos_payment_method'],
                    ['name' => 'signedAmount', 'label' => 'Montant', 'type' => 'currency'],
                    ['name' => 'taxAmount', 'label' => 'Dont TVA', 'type' => 'currency'],
                    ['name' => 'tendered', 'label' => 'Remis par le client', 'type' => 'currency'],
                    ['name' => 'changeGiven', 'label' => 'Monnaie rendue', 'type' => 'currency'],
                    ['name' => 'registerName', 'label' => 'Caisse', 'type' => 'text'],
                    ['name' => 'session.number', 'label' => 'Session', 'type' => 'text'],
                    ['name' => 'cashierName', 'label' => 'Caissier', 'type' => 'text'],
                    ['name' => 'source', 'label' => 'Activité', 'type' => 'badge', 'enum' => 'pos_payment_source'],
                    ['name' => 'sourceNumber', 'label' => 'Pièce d\'origine', 'type' => 'text'],
                    ['name' => 'reference', 'label' => 'Référence', 'type' => 'text'],
                    ['name' => 'refundOf.number', 'label' => 'Remboursement du ticket', 'type' => 'text'],
                ]],
            ],
            'transitions' => [
                ['visibleWhen' => ['kind' => ['sale']], 'permission' => 'approve_refunds', 'icon' => 'arrow-back-up', 'fields' => [
                    ['name' => 'amount', 'label' => 'Montant à rembourser', 'type' => 'number', 'min' => 0, 'from' => 'amount', 'hint' => 'Le remboursement est enregistré dans votre session ouverte.'],
                    ['name' => 'method', 'label' => 'Mode', 'type' => 'select', 'enum' => 'pos_payment_method', 'from' => 'method'],
                    ['name' => 'reason', 'label' => 'Motif', 'type' => 'text', 'required' => true],
                ]] + ViewKit::transition($endpoint, 'refund', 'Rembourser', 'pos_payments', null, 'danger'),
            ],
        ]);
    }

    private function registers(): array
    {
        return ViewKit::resource([
            'resource' => 'registers',
            'endpoint' => '/api/pos/registers',
            'perm' => 'cash_registers',
            'title' => 'Caisses',
            'new' => 'Nouvelle caisse',
            'edit' => 'Modifier la caisse',
            'record' => 'Caisse',
            'titleField' => 'name',
            'sort' => ['name', 'asc'],
            'columns' => [
                ['name' => 'name', 'label' => 'Caisse', 'type' => 'text', 'sortable' => true, 'avatar' => true, 'colorField' => 'color', 'subtitleField' => 'code'],
                ['name' => 'location', 'label' => 'Emplacement', 'type' => 'text', 'sortable' => true],
                ['name' => 'defaultFloat', 'label' => 'Fond de caisse habituel', 'type' => 'currency'],
                ['name' => 'currentSession.cashier', 'label' => 'Ouverte par', 'type' => 'text', 'placeholder' => 'Fermée'],
                ['name' => 'isOpen', 'label' => 'Ouverte', 'type' => 'boolean'],
                ['name' => 'active', 'label' => 'En service', 'type' => 'boolean'],
            ],
            'form' => [
                ['label' => 'Caisse', 'columns' => 2, 'fields' => [
                    ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'required' => true, 'placeholder' => 'Bar, comptoir, réception…'],
                    ['name' => 'code', 'label' => 'Code', 'type' => 'text', 'required' => true, 'placeholder' => 'BAR'],
                    ['name' => 'location', 'label' => 'Emplacement', 'type' => 'text'],
                    ['name' => 'defaultFloat', 'label' => 'Fond de caisse habituel', 'type' => 'number', 'min' => 0, 'default' => 0],
                    ['name' => 'color', 'label' => 'Couleur', 'type' => 'color'],
                    ['name' => 'active', 'label' => 'En service', 'type' => 'boolean', 'default' => true],
                ]],
                ['label' => 'Tickets', 'columns' => 2, 'fields' => [
                    ['name' => 'paperWidth', 'label' => 'Largeur du rouleau', 'type' => 'select', 'options' => ['80' => '80 mm', '58' => '58 mm'], 'default' => '80'],
                    ['name' => 'receiptHeader', 'label' => 'En-tête des tickets', 'type' => 'textarea', 'rows' => 3, 'colspan' => 2, 'hint' => 'Laissez vide pour imprimer l\'adresse de la société.'],
                    ['name' => 'receiptFooter', 'label' => 'Pied des tickets', 'type' => 'textarea', 'rows' => 2, 'colspan' => 2, 'placeholder' => 'Merci de votre visite, à bientôt !'],
                ]],
            ],
            'detail' => [
                ['label' => 'Caisse', 'columns' => 3, 'fields' => [
                    ['name' => 'code', 'label' => 'Code', 'type' => 'text'],
                    ['name' => 'location', 'label' => 'Emplacement', 'type' => 'text'],
                    ['name' => 'defaultFloat', 'label' => 'Fond de caisse habituel', 'type' => 'currency'],
                    ['name' => 'isOpen', 'label' => 'Ouverte', 'type' => 'boolean'],
                    ['name' => 'currentSession.number', 'label' => 'Session en cours', 'type' => 'text'],
                    ['name' => 'currentSession.cashier', 'label' => 'Ouverte par', 'type' => 'text'],
                    ['name' => 'paperWidth', 'label' => 'Largeur du rouleau (mm)', 'type' => 'number'],
                    ['name' => 'active', 'label' => 'En service', 'type' => 'boolean'],
                ]],
                ['label' => 'Tickets', 'fields' => [
                    ['name' => 'receiptHeader', 'label' => 'En-tête des tickets', 'type' => 'textarea'],
                    ['name' => 'receiptFooter', 'label' => 'Pied des tickets', 'type' => 'textarea'],
                ]],
            ],
            'related' => [
                ['label' => 'Sessions', 'type' => 'table', 'endpoint' => '/api/pos/sessions?registerId={id}', 'route' => '/pos/sessions/{itemId}', 'fields' => [
                    ['name' => 'number', 'label' => 'Session', 'type' => 'text'],
                    ['name' => 'cashierName', 'label' => 'Caissier', 'type' => 'text'],
                    ['name' => 'openedAt', 'label' => 'Ouverture', 'type' => 'datetime'],
                    ['name' => 'netSales', 'label' => 'Ventes nettes', 'type' => 'currency'],
                    ['name' => 'difference', 'label' => 'Écart', 'type' => 'currency'],
                    ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'pos_session_status', 'badgeMap' => self::SESSION_STATUS],
                ]],
            ],
        ]);
    }
}
