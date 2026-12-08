<?php

declare(strict_types=1);

namespace App\Modules\CRM\Seed;

use App\Entity\Menu;
use App\Entity\Module;
use App\Shared\Enum\MenuType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Peuple les menus du module CRM.
 *
 * Chaque route déclarée ici doit correspondre à une ressource qui possède une
 * vue liste dans CRMViewSeeder : une entrée de menu sans vue mène à une page
 * introuvable, et l'utilisateur n'a aucun moyen de savoir que c'est le menu qui
 * ment, pas l'application qui est cassée. DescriptorContractTest vérifie cette
 * correspondance pour chaque entrée.
 *
 * Le regroupement suit le cycle commercial plutôt que le découpage technique :
 *
 *  [TOP_LEVEL] Pipeline
 *      Mes opportunités          → /crm/opportunities?filter=mine
 *      Toutes les opportunités   → /crm/opportunities
 *      Par étape (Kanban)        → /crm/opportunities/kanban
 *      Prospects                 → /crm/leads
 *      Activités                 → /crm/activities
 *
 *  [TOP_LEVEL] Clients
 *      Clients                   → /crm/customers
 *      Contacts                  → /crm/contacts
 *      Interactions              → /crm/interactions
 *
 *  [TOP_LEVEL] Ventes
 *      Devis                     → /crm/quotes
 *      Bons de commande          → /crm/sales-orders
 *
 *  [TOP_LEVEL] Catalogue
 *      Produits                  → /crm/products
 *      Catégories                → /crm/product-categories
 *
 *  [TOP_LEVEL] Marketing
 *      Campagnes                 → /crm/campaigns
 *      Modèles d'email           → /crm/email-templates
 *
 * Les sections « Analyses » (prévisions, performance, tableau de bord) et
 * « Configuration » (étapes, tags, équipes, droits, automatisations) restent
 * absentes : aucune de leurs routes n'a de vue. À rétablir avec leurs vues.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class CRMMenuSeeder
{
    /**
     * Arborescence du menu. Les permissions reprennent celles des applications
     * du manifeste : une entrée de menu et la tuile du lanceur qui ouvrent la
     * même ressource doivent se masquer ensemble.
     *
     * @var array<int, array{code: string, label: string, icon: string, permission?: string, route?: string, children?: array<int, array{code: string, label: string, route: string, permission: string}>}>
     */
    private const TREE = [
        ['code' => 'dashboard', 'label' => 'Tableau de bord', 'icon' => 'dashboard', 'route' => '/crm/dashboard', 'permission' => 'view_opportunities'],
        [
            'code' => 'pipeline',
            'label' => 'Pipeline',
            'icon' => 'trending',
            'children' => [
                ['code' => 'mine', 'label' => 'Mes opportunités', 'route' => '/crm/opportunities?filter=mine', 'permission' => 'view_opportunities'],
                ['code' => 'all', 'label' => 'Toutes les opportunités', 'route' => '/crm/opportunities', 'permission' => 'view_opportunities'],
                ['code' => 'kanban', 'label' => 'Par étape (Kanban)', 'route' => '/crm/opportunities/kanban', 'permission' => 'view_opportunities'],
                ['code' => 'leads', 'label' => 'Prospects', 'route' => '/crm/leads', 'permission' => 'view_leads'],
                ['code' => 'activities', 'label' => 'Activités', 'route' => '/crm/activities', 'permission' => 'view_activities'],
            ],
        ],
        [
            'code' => 'clients',
            'label' => 'Clients',
            'icon' => 'building',
            'children' => [
                ['code' => 'customers', 'label' => 'Clients', 'route' => '/crm/customers', 'permission' => 'view_customers'],
                ['code' => 'contacts', 'label' => 'Contacts', 'route' => '/crm/contacts', 'permission' => 'view_contacts'],
                ['code' => 'interactions', 'label' => 'Interactions', 'route' => '/crm/interactions', 'permission' => 'view_interactions'],
                ['code' => 'portal', 'label' => 'Portail client', 'route' => '/crm/portal-accesses', 'permission' => 'view_portal_accesses'],
            ],
        ],
        [
            'code' => 'sales',
            'label' => 'Ventes',
            'icon' => 'file',
            'children' => [
                ['code' => 'quotes', 'label' => 'Devis', 'route' => '/crm/quotes', 'permission' => 'view_quotes'],
                ['code' => 'orders', 'label' => 'Bons de commande', 'route' => '/crm/sales-orders', 'permission' => 'view_sales_orders'],
            ],
        ],
        [
            'code' => 'catalog',
            'label' => 'Catalogue',
            'icon' => 'package',
            'children' => [
                ['code' => 'products', 'label' => 'Produits', 'route' => '/crm/products', 'permission' => 'view_products'],
                ['code' => 'categories', 'label' => 'Catégories', 'route' => '/crm/product-categories', 'permission' => 'view_products'],
            ],
        ],
        [
            'code' => 'marketing',
            'label' => 'Marketing',
            'icon' => 'mail',
            'children' => [
                ['code' => 'campaigns', 'label' => 'Campagnes', 'route' => '/crm/campaigns', 'permission' => 'view_campaigns'],
                ['code' => 'templates', 'label' => "Modèles d'email", 'route' => '/crm/email-templates', 'permission' => 'view_campaigns'],
            ],
        ],
    ];

    public function run(EntityManagerInterface $em): void
    {
        $module = $em->getRepository(Module::class)->findOneBy(criteria: ['code' => 'crm']);

        if (!$module) {
            throw new \RuntimeException('Module CRM not found — run ModuleInstaller first.');
        }

        $repository = $em->getRepository(Menu::class);
        $position = 0;

        foreach (self::TREE as $branch) {
            $code = 'crm.'.$branch['code'];

            // Idempotence par entrée, et non par présence d'une seule entrée
            // sentinelle : ajouter une branche à l'arbre doit suffire à la voir
            // apparaître sur une base déjà peuplée.
            if ($existing = $repository->findOneBy(['code' => $code])) {
                // L'ordre suit l'arbre, y compris quand une branche est insérée devant.
                $existing->setPosition(position: $position);
                // Entrée ajoutée à une branche existante (« Portail client ») : créée à sa place.
                foreach ($branch['children'] ?? [] as $index => $child) {
                    $childCode = $code.'.'.$child['code'];
                    if (null !== ($known = $repository->findOneBy(['code' => $childCode]))) {
                        $known->setPosition(position: $index);
                        continue;
                    }
                    $existing->addChild(
                        child: (new Menu(code: $childCode, label: $child['label'], type: MenuType::DROPDOWN_ITEM))
                            ->setRoute(route: $child['route'])
                            ->setPosition(position: $index)
                            ->setModule(module: $module)
                            ->setRequiredPermission(permission: $child['permission'])
                    );
                }
                ++$position;
                continue;
            }

            $parent = new Menu(code: $code, label: $branch['label'], type: MenuType::TOP_LEVEL);
            $parent
                ->setIcon(icon: $branch['icon'])
                ->setPosition(position: $position)
                ->setModule(module: $module);

            if (isset($branch['route'])) {
                $parent->setRoute(route: $branch['route']);
            }

            if (isset($branch['permission'])) {
                $parent->setRequiredPermission(permission: $branch['permission']);
            }

            foreach ($branch['children'] ?? [] as $index => $child) {
                $parent->addChild(
                    child: (new Menu(
                        code: $code.'.'.$child['code'],
                        label: $child['label'],
                        type: MenuType::DROPDOWN_ITEM
                    ))
                        ->setRoute(route: $child['route'])
                        ->setPosition(position: $index)
                        ->setModule(module: $module)
                        ->setRequiredPermission(permission: $child['permission'])
                );
            }

            $em->persist(object: $parent);
            ++$position;
        }

        $em->flush();
    }
}
