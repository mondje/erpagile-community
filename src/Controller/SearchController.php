<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Recherche globale (« Aller à… », Ctrl K) : les fiches les plus utiles de
 * chaque module installé — clients, devis, factures, employés, tickets… —
 * que l'utilisateur a le droit de lire, dans sa société active. Cinq résultats
 * au plus par nature, deux caractères au moins.
 *
 * Une source n'existe que si son module est installé (classe présente) ; le
 * droit `view_<ressource>` est vérifié pour chacune.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class SearchController extends AbstractController
{
    private const PER_SOURCE = 5;

    /**
     * module, entité, ressource du droit, libellé (ui.en.json), icône, champs cherchés, titre, sous-titre, route (`{id}`, `{type}` pour les factures).
     *
     * @var list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: list<string>, 6: string, 7: ?string, 8: string}>
     */
    private const SOURCES = [
        ['crm', 'App\Modules\CRM\Domain\Entity\Customer', 'customers', 'Clients', 'building-store', ['name', 'email', 'phone'], 'name', 'email', '/crm/customers/{id}'],
        ['crm', 'App\Modules\CRM\Domain\Entity\Opportunity', 'opportunities', 'Opportunités', 'target', ['title'], 'title', null, '/crm/opportunities/{id}'],
        ['crm', 'App\Modules\CRM\Domain\Entity\Quote', 'quotes', 'Devis', 'file-text', ['quoteNumber', 'subject'], 'quoteNumber', 'subject', '/crm/quotes/{id}'],
        ['crm', 'App\Modules\CRM\Domain\Entity\SalesOrder', 'sales_orders', 'Bons de commande', 'shopping-cart', ['orderNumber', 'subject'], 'orderNumber', 'subject', '/crm/sales-orders/{id}'],
        ['crm', 'App\Modules\CRM\Domain\Entity\Product', 'products', 'Produits', 'package', ['name', 'sku', 'barcode'], 'name', 'sku', '/crm/products/{id}'],
        ['accounting', 'App\Modules\Accounting\Domain\Entity\Invoice', 'invoices', 'Factures', 'file-invoice', ['number', 'reference'], 'number', 'reference', '/accounting/{type}/{id}'],
        ['purchase', 'App\Modules\Purchase\Domain\Entity\Supplier', 'suppliers', 'Fournisseurs', 'truck', ['name', 'email'], 'name', 'email', '/purchase/suppliers/{id}'],
        ['purchase', 'App\Modules\Purchase\Domain\Entity\PurchaseOrder', 'purchase_orders', 'Commandes fournisseurs', 'shopping-bag', ['reference'], 'reference', null, '/purchase/orders/{id}'],
        ['hr', 'App\Modules\HR\Domain\Entity\Employee', 'employees', 'Employés', 'users', ['firstName', 'lastName', 'employeeNumber', 'jobTitle'], 'firstName lastName', 'jobTitle', '/hr/employees/{id}'],
        ['project', 'App\Modules\Project\Domain\Entity\Project', 'projects', 'Projets', 'folder-kanban', ['name', 'code'], 'name', 'code', '/project/projects/{id}'],
        ['helpdesk', 'App\Modules\Helpdesk\Domain\Entity\Ticket', 'helpdesk_tickets', 'Tickets SAV', 'lifebuoy', ['number', 'subject', 'contactName'], 'number', 'subject', '/helpdesk/tickets/{id}'],
        ['estate', 'App\Modules\Estate\Domain\Entity\Tenant', 'tenants', 'Locataires', 'users', ['name', 'email', 'phone'], 'name', 'email', '/estate/tenants/{id}'],
        ['estate', 'App\Modules\Estate\Domain\Entity\Lease', 'leases', 'Baux', 'contract', ['number'], 'number', null, '/estate/leases/{id}'],
        ['hotel', 'App\Modules\Hotel\Domain\Entity\Guest', 'guests', 'Clients de l\'hôtel', 'users', ['firstName', 'lastName', 'phone'], 'firstName lastName', 'phone', '/hotel/guests/{id}'],
        ['hotel', 'App\Modules\Hotel\Domain\Entity\Reservation', 'reservations', 'Réservations', 'bed-double', ['number'], 'number', null, '/hotel/reservations/{id}'],
        ['pharmacy', 'App\Modules\Pharmacy\Domain\Entity\Patient', 'patients', 'Patients', 'users', ['name', 'policyNumber', 'phone'], 'name', 'policyNumber', '/pharmacy/patients/{id}'],
        ['maintenance', 'App\Modules\Maintenance\Domain\Entity\Equipment', 'equipment', 'Équipements', 'tool', ['code', 'name', 'serialNumber'], 'name', 'code', '/maintenance/equipment/{id}'],
        ['manufacturing', 'App\Modules\Manufacturing\Domain\Entity\ManufacturingOrder', 'manufacturing_orders', 'Ordres de fabrication', 'building-factory', ['number'], 'number', null, '/manufacturing/orders/{id}'],
    ];

    #[Route(path: '/api/search', name: 'global_search', methods: ['GET'])]
    public function search(Request $request, EntityManagerInterface $em, Connection $db, \App\Core\View\UiTranslator $ui): Response
    {
        $user = $this->getUserOrThrow();
        $q = trim((string) $request->query->get('q', ''));
        if (mb_strlen($q) < 2) {
            return $this->json(['groups' => []]);
        }
        $company = $this->resolveCompanyOrThrow($request, $em);
        $installed = array_flip($db->fetchFirstColumn('SELECT code FROM modules WHERE installed = true'));
        $like = '%'.mb_strtolower(addcslashes($q, '%_\\')).'%';
        $locale = $request->getLocale();
        $groups = [];

        foreach (self::SOURCES as [$module, $class, $resource, $label, $icon, $fields, $title, $subtitle, $route]) {
            if (!isset($installed[$module]) || !class_exists($class) || !$this->readable($user, $resource, $module)) {
                continue;
            }
            $qb = $em->createQueryBuilder()->select('e')->from($class, 'e')->setMaxResults(self::PER_SOURCE);
            $or = [];
            foreach ($fields as $field) {
                $or[] = sprintf('LOWER(COALESCE(e.%s, \'\')) LIKE :q', $field);
            }
            $qb->where(implode(' OR ', $or))->setParameter('q', $like);
            if ($em->getClassMetadata($class)->hasAssociation('company')) {
                $qb->andWhere('e.company = :company')->setParameter('company', $company);
            }
            $items = [];
            foreach ($qb->getQuery()->getResult() as $entity) {
                $read = static fn (string $path): string => trim(implode(' ', array_map(static function (string $f) use ($entity) {
                    $getter = 'get'.ucfirst($f);

                    return method_exists($entity, $getter) ? (string) ($entity->{$getter}() ?? '') : '';
                }, explode(' ', $path))));
                $type = method_exists($entity, 'isSupplierSide') ? ($entity->isSupplierSide() ? 'supplier-bills' : 'customer-invoices') : '';
                $items[] = [
                    'id' => (string) $entity->getId(),
                    'title' => $read($title) ?: (string) $ui->text('Sans titre', $locale),
                    'subtitle' => null === $subtitle ? null : ($read($subtitle) ?: null),
                    'route' => strtr($route, ['{id}' => (string) $entity->getId(), '{type}' => $type]),
                ];
            }
            if ([] !== $items) {
                $groups[] = ['code' => $module.'.'.$resource, 'label' => (string) $ui->text($label, $locale), 'icon' => $icon, 'items' => $items];
            }
        }

        return $this->json(['groups' => $groups]);
    }

    private function readable(User $user, string $resource, string $module): bool
    {
        return $user->isAdmin() || $user->hasPermission('view_'.$resource, $module);
    }
}
