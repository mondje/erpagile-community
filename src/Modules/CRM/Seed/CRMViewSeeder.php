<?php

declare(strict_types=1);

namespace App\Modules\CRM\Seed;

use App\Entity\Module;
use App\Entity\ModuleView;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Peuple les vues du module CRM.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class CRMViewSeeder
{
    public function run(EntityManagerInterface $em): void
    {
        $this->seed($em);
        self::addCustomerTaxId($em);
        \App\Core\View\DescriptorSeeder::views($em, 'crm', self::portalViews());
        // Fiche client : ouvrir l'accès au portail.
        \App\Core\View\DescriptorSeeder::extendActionGroup($em, 'crm', 'customers', 'crm.portal', [
            'label' => 'Ouvrir l\'espace client', 'type' => 'link', 'route' => '/crm/portal-accesses/new?customerId={id}',
            'permission' => 'create_portal_accesses', 'icon' => 'door-enter', 'variant' => 'secondary',
        ]);
    }

    /**
     * Identifiant fiscal du client (libellé du pays de la société : NCC, SIREN…) :
     * formulaire et fiche, sur une base neuve comme sur une base déjà peuplée.
     */
    private static function addCustomerTaxId(EntityManagerInterface $em): void
    {
        $module = $em->getRepository(Module::class)->findOneBy(['code' => 'crm']);
        $form = $module ? $em->getRepository(ModuleView::class)->findOneBy(['module' => $module, 'viewType' => 'form', 'resource' => 'customers']) : null;
        if ($form) {
            $schema = $form->getSchema() ?? [];
            if (isset($schema['sections'][0]['fields']) && !in_array('taxId', array_column($schema['sections'][0]['fields'], 'name'), true)) {
                $schema['sections'][0]['fields'][] = ['name' => 'taxId', 'label' => 'Identifiant fiscal', 'type' => 'text', 'legal' => 'taxId', 'hint' => 'Exigé pour certifier les factures d\'une entreprise cliente (facturation électronique).'];
                $form->setSchema($schema);
            }
        }
        $detail = $module ? $em->getRepository(ModuleView::class)->findOneBy(['module' => $module, 'viewType' => 'details', 'resource' => 'customers']) : null;
        if ($detail) {
            $schema = $detail->getSchema() ?? [];
            foreach ($schema['sections'] ?? [] as $i => $section) {
                $names = array_column($section['fields'] ?? [], 'name');
                if (in_array('customer.website', $names, true) && !in_array('customer.taxId', $names, true)) {
                    $schema['sections'][$i]['fields'][] = ['name' => 'customer.taxId', 'label' => 'Identifiant fiscal', 'type' => 'text', 'legal' => 'taxId'];
                    $detail->setSchema($schema);
                    break;
                }
            }
        }
        $em->flush();
    }

    /** Accès au portail client : qui peut se connecter, invitation, dernière connexion. */
    private static function portalViews(): array
    {
        $endpoint = '/api/crm/portal-accesses';

        return \App\Core\View\ViewKit::resource([
            'resource' => 'portal-accesses',
            'endpoint' => $endpoint,
            'perm' => 'portal_accesses',
            'title' => 'Accès au portail client',
            'new' => 'Nouvel accès',
            'edit' => 'Modifier l\'accès',
            'record' => 'Accès au portail client',
            'titleField' => 'email',
            'sort' => ['createdAt', 'desc'],
            'columns' => [
                ['name' => 'email', 'label' => 'Adresse email', 'type' => 'text', 'sortable' => true, 'subtitleField' => 'name'],
                ['name' => 'customer.name', 'label' => 'Client', 'type' => 'text', 'avatar' => true],
                ['name' => 'enabled', 'label' => 'Ouvert', 'type' => 'boolean'],
                ['name' => 'invitedAt', 'label' => 'Invité le', 'type' => 'datetime', 'sortable' => true, 'placeholder' => '—'],
                ['name' => 'lastLoginAt', 'label' => 'Dernière connexion', 'type' => 'datetime', 'sortable' => true, 'placeholder' => 'Jamais'],
            ],
            'filters' => [
                ['name' => 'customerId', 'label' => 'Client', 'type' => 'select', 'endpoint' => '/api/customers', 'labelKey' => 'name'],
                ['name' => 'enabled', 'label' => 'État', 'type' => 'select', 'options' => ['true' => 'Ouvert', 'false' => 'Fermé']],
            ],
            'form' => [
                ['label' => 'Accès', 'columns' => 2, 'fields' => [
                    ['name' => 'customerId', 'label' => 'Client', 'type' => 'relation', 'endpoint' => '/api/customers', 'labelKey' => 'name', 'display' => 'customer.name', 'required' => true, 'colspan' => 2, 'fill' => ['email' => 'email', 'name' => 'name']],
                    ['name' => 'email', 'label' => 'Adresse email', 'type' => 'email', 'required' => true, 'hint' => 'Le lien de connexion y est envoyé : aucun mot de passe.'],
                    ['name' => 'name', 'label' => 'Nom de la personne', 'type' => 'text'],
                    ['name' => 'enabled', 'label' => 'Accès ouvert', 'type' => 'boolean', 'default' => true, 'hint' => 'Fermer l\'accès déconnecte aussitôt la personne.'],
                ]],
            ],
            'detail' => [
                ['label' => 'Accès', 'columns' => 3, 'fields' => [
                    ['name' => 'customer.name', 'label' => 'Client', 'type' => 'text'],
                    ['name' => 'name', 'label' => 'Nom de la personne', 'type' => 'text'],
                    ['name' => 'enabled', 'label' => 'Accès ouvert', 'type' => 'boolean'],
                    ['name' => 'invitedAt', 'label' => 'Invité le', 'type' => 'datetime', 'placeholder' => '—'],
                    ['name' => 'lastLoginAt', 'label' => 'Dernière connexion', 'type' => 'datetime', 'placeholder' => 'Jamais'],
                ]],
            ],
            'transitions' => [
                ['permission' => 'manage_portal_accesses', 'icon' => 'mail', 'successMessage' => 'Invitation envoyée.', 'visibleWhen' => ['enabled' => [true]]]
                + \App\Core\View\ViewKit::transition($endpoint, 'invite', 'Inviter par email', 'portal_accesses', 'Envoyer à cette adresse un lien de connexion à l\'espace client (valable 7 jours) ?', 'primary'),
            ],
        ]);
    }

    private function seed(EntityManagerInterface $em): void
    {
        $module = $em->getRepository(Module::class)->findOneBy(['code' => 'crm']);

        if (!$module) {
            throw new \RuntimeException('Module CRM not found — run ModuleInstaller first.');
        }

        // Tableau de bord : upsert idempotent, publié même sur une base déjà peuplée.
        \App\Core\View\DescriptorSeeder::views($em, 'crm', \App\Core\View\ViewKit::dashboard('Tableau de bord commercial', '/api/crm/dashboard', 'view_opportunities', [
            ['type' => 'kpi', 'path' => 'pipelineValue', 'label' => 'Valeur du pipeline', 'icon' => 'trending-up', 'format' => 'compact', 'route' => '/crm/opportunities/kanban'],
            ['type' => 'kpi', 'path' => 'openOpportunities', 'label' => 'Opportunités ouvertes', 'icon' => 'target', 'route' => '/crm/opportunities'],
            ['type' => 'kpi', 'path' => 'wonMonth', 'label' => 'Gagné ce mois', 'icon' => 'circle-check', 'format' => 'compact', 'tone' => 'success'],
            ['type' => 'kpi', 'path' => 'newLeads', 'label' => 'Prospects à traiter', 'icon' => 'user-search', 'route' => '/crm/leads', 'tone' => 'warning'],
            ['type' => 'kpi', 'path' => 'customers', 'label' => 'Clients', 'icon' => 'building-store', 'route' => '/crm/customers'],
            ['type' => 'kpi', 'path' => 'quotesSent', 'label' => 'Devis en attente', 'icon' => 'file-text', 'route' => '/crm/quotes'],
            ['type' => 'funnel', 'path' => 'pipelineByStage', 'label' => 'Pipeline par étape (valeur)', 'route' => '/crm/opportunities/kanban', 'span' => 2],
            ['type' => 'donut', 'path' => 'leadsByStatus', 'label' => 'Prospects par statut'],
            ['type' => 'columns', 'path' => 'wonByMonth', 'label' => 'Affaires gagnées (6 mois)', 'format' => 'compact', 'span' => 3],
        ]));

        // Idempotence: We don't duplicate if it's already populated
        $existing = $em->getRepository(ModuleView::class)->findOneBy([
            'module' => $module,
            'viewType' => 'list',
        ]);
        if ($existing) {
            self::patchExisting($em, $module);
            \App\Core\View\DescriptorSeeder::views($em, 'crm', self::contactViews());

            return;
        }

        // ── Liste des opportunités ────────────────────────────────────────
        $listView = new ModuleView();
        $listView
            ->setModule($module)
            ->setViewType('list')
            ->setResource('opportunities')
            ->setTitle('Opportunités')
            ->setEndpoint('/api/crm/opportunities')
            ->setSchema([
                // Bande de chiffres clés au-dessus du tableau. Les valeurs ne
                // viennent pas des lignes affichées mais de leur propre endpoint :
                // une liste est paginée, et compter ce qui tient sur la page
                // donnerait « 10 opportunités » quelle qu'en soit la vraie
                // quantité. Chaque entrée nomme un chemin dans la réponse.
                'metrics' => [
                    'endpoint' => '/api/crm/opportunities/pipeline/summary',
                    'items' => [
                        ['name' => 'count.open', 'label' => 'Ouvertes', 'type' => 'number'],
                        ['name' => 'total_estimated_value', 'label' => 'Valeur du pipeline', 'type' => 'currency'],
                        ['name' => 'total_forecasted_value', 'label' => 'Valeur pondérée', 'type' => 'currency'],
                        ['name' => 'count.won', 'label' => 'Gagnées', 'type' => 'number'],
                    ],
                ],
                // Colonnes alignées sur la réponse réelle de /api/crm/opportunities :
                // estimatedValue (et non amount), contact.lastName (pas de fullName
                // sérialisé), et pas de expectedClosingDate exposée.
                'columns' => [
                    ['name' => 'title', 'label' => 'Titre', 'type' => 'text', 'sortable' => true],
                    ['name' => 'estimatedValue', 'label' => 'Montant', 'type' => 'currency', 'sortable' => true],
                    ['name' => 'stage', 'label' => 'Étape', 'type' => 'badge', 'sortable' => true, 'enum' => 'opportunity_stage',
                        'badgeMap' => [
                            'prospecting' => 'info',
                            'qualification' => 'accent',
                            'proposal' => 'warning',
                            'negotiation' => 'warning',
                            'won' => 'success',
                            'lost' => 'neutral',
                        ]],
                    ['name' => 'probability', 'label' => 'Probabilité', 'type' => 'progress', 'sortable' => false],
                    ['name' => 'contact.lastName', 'label' => 'Contact', 'type' => 'relation'],
                    ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'sortable' => true,
                        'enum' => 'opportunity_status', 'badgeMap' => ['open' => 'info', 'won' => 'success', 'lost' => 'neutral']],
                    ['name' => 'createdAt', 'label' => 'Créé le', 'type' => 'datetime', 'sortable' => true],
                ],
            ])
            ->setFilters([
                ['name' => 'stage', 'label' => 'Étape', 'type' => 'select', 'enum' => 'opportunity_stage'],
                ['name' => 'probability_min', 'label' => 'Probabilité minimale', 'type' => 'number', 'min' => 0, 'max' => 100],
                ['name' => 'amount_min', 'label' => 'Montant minimum', 'type' => 'number'],
                ['name' => 'amount_max', 'label' => 'Montant maximum', 'type' => 'number'],
                ['name' => 'date_from', 'label' => 'Date de début', 'type' => 'date'],
                ['name' => 'date_to', 'label' => 'Date de fin', 'type' => 'date'],
            ])
            ->setActions([
                ['label' => 'Nouvelle opportunité', 'type' => 'create', 'permission' => 'create_opportunities', 'icon' => 'ti-plus'],
                ['label' => 'Exporter', 'type' => 'export', 'permission' => 'export_opportunities', 'icon' => 'ti-download'],
            ])
            ->setDefaultSort(['field' => 'createdAt', 'direction' => 'desc'])
            ->setRequiredPermission('view_opportunities');

        $em->persist($listView);

        // ── Formulaire d'opportunité ─────────────────────────────────────
        $formView = new ModuleView();
        $formView
            ->setModule($module)
            ->setViewType('form')
            ->setResource('opportunities')
            ->setTitle('Nouvelle opportunité')
            ->setEndpoint('/api/crm/opportunities')
            ->setSchema([
                'sections' => [
                    ['label' => 'Informations générales',
                        'columns' => 2,
                        'fields' => [
                            ['name' => 'title', 'label' => 'Titre', 'type' => 'text', 'required' => true, 'colspan' => 2],
                            // Le validateur exige un client et l'entité un montant estimé
                            // et un statut : sans eux la création renvoyait une 400.
                            ['name' => 'customerId', 'label' => 'Client', 'type' => 'relation', 'endpoint' => '/api/customers', 'labelKey' => 'name', 'required' => true],
                            ['name' => 'contactId', 'label' => 'Contact', 'type' => 'relation', 'endpoint' => '/api/contacts', 'labelKey' => 'lastName', 'required' => true],
                            ['name' => 'estimatedValue', 'label' => 'Montant estimé', 'type' => 'number', 'min' => 0, 'step' => 0.01, 'required' => true],
                            ['name' => 'currency', 'label' => 'Devise', 'type' => 'select', 'enum' => 'currency'],
                            ['name' => 'stage', 'label' => 'Étape', 'type' => 'select', 'enum' => 'opportunity_stage', 'required' => true, 'default' => 'prospecting'],
                            ['name' => 'status', 'label' => 'Statut', 'type' => 'select', 'enum' => 'opportunity_status', 'required' => true],
                            ['name' => 'probability', 'label' => 'Probabilité de succès (%)', 'type' => 'range', 'min' => 0, 'max' => 100],
                            ['name' => 'expectedClosingDate', 'label' => 'Date de clôture prévue', 'type' => 'date'],
                        ],
                    ],
                    ['label' => 'Description',
                        'fields' => [
                            ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'colspan' => 2, 'rows' => 4],
                        ],
                    ],
                ],
            ])
            ->setFilters([]) // Forms don't typically have filters
            ->setActions([
                ['label' => 'Sauvegarder', 'type' => 'save', 'icon' => 'ti-save'],
                ['label' => 'Annuler', 'type' => 'cancel', 'icon' => 'ti-close'],
            ])
            ->setRequiredPermission('create_opportunities');

        $em->persist($formView);

        // ── Vue Kanban des opportunités ──────────────────────────────────
        $kanbanView = new ModuleView();
        $kanbanView
            ->setModule($module)
            ->setViewType('kanban')
            ->setResource('opportunities')
            ->setTitle('Pipeline Kanban')
            ->setEndpoint('/api/crm/opportunities')
            // Les chemins de carte doivent exister dans la réponse de l'endpoint :
            // l'API expose estimatedValue et probability (pas amount/expectedClosingDate),
            // et le contact est sérialisé sans fullName.
            ->setSchema([
                'kanban' => [
                    'groupBy' => 'stage',
                    'groupEndpoint' => '/api/crm/opportunities/stages',
                    'card' => [
                        'title' => 'title',
                        'subtitle' => 'contact.lastName',
                        'meta' => ['estimatedValue', 'probability'],
                        'badge' => 'stage',
                    ],
                    // Glisser une carte change son étape (PATCH stage) ; la probabilité suit.
                    'movable' => true,
                ],
            ])
            ->setFilters([
                ['name' => 'probability_min', 'label' => 'Probabilité minimale', 'type' => 'number', 'min' => 0, 'max' => 100],
                ['name' => 'amount_min', 'label' => 'Montant minimum', 'type' => 'number'],
                ['name' => 'amount_max', 'label' => 'Montant maximum', 'type' => 'number'],
            ])
            ->setActions([
                ['label' => 'Nouvelle opportunité', 'type' => 'create', 'permission' => 'create_opportunities', 'icon' => 'ti-plus'],
            ])
            ->setRequiredPermission('view_opportunities');

        $em->persist($kanbanView);

        // ── Liste des contacts ───────────────────────────────────────────
        $contactsListView = new ModuleView();
        $contactsListView
            ->setModule($module)
            ->setViewType('list')
            ->setResource('contacts')
            ->setTitle('Contacts')
            ->setEndpoint('/api/contacts')
            ->setSchema([
                // Colonnes alignées sur les champs réels de Contact : le poste est
                // 'position', et le contact n'a pas d'employeur propre — il est
                // rattaché à un client.
                'columns' => [
                    ['name' => 'fullName', 'label' => 'Nom complet', 'type' => 'text', 'sortable' => true],
                    ['name' => 'email', 'label' => 'Email', 'type' => 'text', 'sortable' => true],
                    ['name' => 'phone', 'label' => 'Téléphone', 'type' => 'text', 'sortable' => false],
                    ['name' => 'position', 'label' => 'Poste', 'type' => 'text', 'sortable' => false],
                    ['name' => 'customer.name', 'label' => 'Client', 'type' => 'relation'],
                    ['name' => 'createdAt', 'label' => 'Créé le', 'type' => 'datetime', 'sortable' => true],
                ],
            ])
            ->setFilters([
                ['name' => 'jobTitle', 'label' => 'Poste', 'type' => 'text'],
                ['name' => 'email', 'label' => 'Email contient', 'type' => 'text'],
                ['name' => 'createdFrom', 'label' => 'Créé depuis', 'type' => 'date'],
                ['name' => 'createdTo', 'label' => 'Créé jusqu\'au', 'type' => 'date'],
            ])
            ->setActions([
                ['label' => 'Nouveau contact', 'type' => 'create', 'permission' => 'create_contacts', 'icon' => 'ti-plus'],
                ['label' => 'Exporter', 'type' => 'export', 'permission' => 'export_contacts', 'icon' => 'ti-download'],
            ])
            ->setDefaultSort(['field' => 'createdAt', 'direction' => 'desc'])
            ->setRequiredPermission('view_contacts');

        $em->persist($contactsListView);

        // ── Formulaire de contact ────────────────────────────────────────
        $contactFormView = new ModuleView();
        $contactFormView
            ->setModule($module)
            ->setViewType('form')
            ->setResource('contacts')
            ->setTitle('Nouveau contact')
            ->setEndpoint('/api/contacts')
            ->setSchema([
                'sections' => [
                    ['label' => 'Informations personnelles',
                        'columns' => 2,
                        'fields' => [
                            // crm_contacts.customer_id est NOT NULL : sans ce champ,
                            // la création échouait côté base.
                            ['name' => 'customerId', 'label' => 'Client', 'type' => 'relation', 'endpoint' => '/api/customers', 'labelKey' => 'name', 'required' => true, 'colspan' => 2],
                            ['name' => 'firstName', 'label' => 'Prénom', 'type' => 'text', 'required' => true],
                            ['name' => 'lastName', 'label' => 'Nom', 'type' => 'text', 'required' => true],
                            ['name' => 'email', 'label' => 'Email', 'type' => 'text', 'required' => true],
                            ['name' => 'phone', 'label' => 'Téléphone', 'type' => 'text'],
                            ['name' => 'position', 'label' => 'Poste', 'type' => 'text', 'colspan' => 2],
                        ],
                    ],
                ],
            ])
            ->setFilters([])
            ->setActions([
                ['label' => 'Sauvegarder', 'type' => 'save', 'icon' => 'ti-save'],
                ['label' => 'Annuler', 'type' => 'cancel', 'icon' => 'ti-close'],
            ])
            ->setRequiredPermission('create_contacts');

        $em->persist($contactFormView);

        // ── Customer 360° View ─────────────────────────────────────────────
        $customer360View = new ModuleView();
        $customer360View
            ->setModule($module)
            ->setViewType('details')
            ->setResource('customers')
            ->setTitle('Vue 360° du client')
            ->setEndpoint('/api/customers/{id}/360')
            ->setSchema([
                // Distinct de l'endpoint racine : celui-ci sert la fiche 360
                // enrichie (stats, interactions…), qui n'existe qu'en GET. Une
                // opération d'écriture sur l'enregistrement lui-même — la
                // suppression depuis cette fiche — doit viser l'URL REST
                // canonique, /api/customers/{id}, seule à accepter DELETE.
                // Sans cette distinction, DetailView réutilisait l'endpoint de
                // la vue 360 pour le DELETE et recevait 405 : aucune route
                // DELETE n'existe sur .../360.
                'recordEndpoint' => '/api/customers/{id}',
                'sections' => [
                    // /api/customers/{id}/360 répond { customer, interactions,
                    // opportunities, leads, stats } : les champs du client sont
                    // sous `customer`, pas à la racine. Sans ce préfixe, les
                    // onze champs s'affichent vides.
                    ['label' => 'Informations du client',
                        'fields' => [
                            ['name' => 'customer.name', 'label' => 'Nom', 'type' => 'text'],
                            ['name' => 'customer.email', 'label' => 'Email', 'type' => 'email'],
                            ['name' => 'customer.phone', 'label' => 'Téléphone', 'type' => 'tel'],
                            ['name' => 'customer.phone2', 'label' => 'Téléphone 2', 'type' => 'tel'],
                            ['name' => 'customer.type', 'label' => 'Type', 'type' => 'badge', 'enum' => 'customer_type', 'badgeMap' => ['individual' => 'neutral', 'company' => 'accent']],
                            ['name' => 'customer.website', 'label' => 'Site web', 'type' => 'url'],
                            ['name' => 'customer.address', 'label' => 'Adresse', 'type' => 'textarea', 'rows' => 2],
                            ['name' => 'customer.address2', 'label' => 'Adresse complémentaire', 'type' => 'textarea', 'rows' => 2],
                            ['name' => 'customer.logo', 'label' => 'Logo', 'type' => 'image'],
                            ['name' => 'customer.createdAt', 'label' => 'Créé le', 'type' => 'datetime'],
                            ['name' => 'customer.updatedAt', 'label' => 'Mis à jour le', 'type' => 'datetime'],
                        ],
                    ],
                    ['label' => 'Statistiques',
                        'fields' => [
                            ['name' => 'stats.totalInteractions', 'label' => 'Total interactions', 'type' => 'number'],
                            ['name' => 'stats.totalOpportunities', 'label' => 'Total opportunités', 'type' => 'number'],
                            ['name' => 'stats.openOpportunities', 'label' => 'Opportunités ouvertes', 'type' => 'number'],
                            ['name' => 'stats.wonOpportunities', 'label' => 'Opportunités gagnées', 'type' => 'number'],
                            ['name' => 'stats.totalLeads', 'label' => 'Total leads', 'type' => 'number'],
                            ['name' => 'stats.totalEstimatedValue', 'label' => 'Valeur estimée totale', 'type' => 'currency'],
                            ['name' => 'stats.totalForecastedValue', 'label' => 'Valeur prévisionnelle totale', 'type' => 'currency'],
                            ['name' => 'stats.lastInteractionDate', 'label' => 'Dernière interaction', 'type' => 'datetime'],
                        ],
                    ],
                    ['label' => 'Répartition des interactions',
                        'type' => 'chart',
                        'chartType' => 'pie',
                        'data' => [
                            ['name' => 'stats.interactionBreakdown.call', 'label' => 'Appels', 'type' => 'number'],
                            ['name' => 'stats.interactionBreakdown.email', 'label' => 'Emails', 'type' => 'number'],
                            ['name' => 'stats.interactionBreakdown.meeting', 'label' => 'Réunions', 'type' => 'number'],
                            ['name' => 'stats.interactionBreakdown.note', 'label' => 'Notes', 'type' => 'number'],
                            ['name' => 'stats.interactionBreakdown.task', 'label' => 'Tâches', 'type' => 'number'],
                        ],
                    ],
                    ['label' => 'Interactions récentes',
                        'type' => 'timeline',
                        'endpoint' => '/api/customers/{id}/interactions',
                        'limit' => 10,
                        'fields' => [
                            ['name' => 'type', 'label' => 'Type', 'type' => 'badge', 'enum' => 'interaction_type', 'badgeMap' => [
                                'call' => 'info',
                                'email' => 'success',
                                'meeting' => 'warning',
                                'note' => 'neutral',
                                'task' => 'accent',
                            ]],
                            ['name' => 'title', 'label' => 'Titre', 'type' => 'text'],
                            ['name' => 'description', 'label' => 'Description', 'type' => 'text'],
                            ['name' => 'interactionDate', 'label' => 'Date', 'type' => 'datetime'],
                            ['name' => 'duration', 'label' => 'Durée', 'type' => 'text'],
                            ['name' => 'outcome', 'label' => 'Résultat', 'type' => 'text'],
                        ],
                    ],
                    ['label' => 'Prochaines interactions',
                        'type' => 'table',
                        'endpoint' => '/api/customers/{id}/interactions/upcoming',
                        'fields' => [
                            ['name' => 'type', 'label' => 'Type', 'type' => 'badge', 'enum' => 'interaction_type', 'badgeMap' => [
                                'call' => 'info',
                                'email' => 'success',
                                'meeting' => 'warning',
                                'note' => 'neutral',
                                'task' => 'accent',
                            ]],
                            ['name' => 'title', 'label' => 'Titre', 'type' => 'text'],
                            ['name' => 'description', 'label' => 'Description', 'type' => 'text'],
                            ['name' => 'interactionDate', 'label' => 'Date', 'type' => 'datetime'],
                            ['name' => 'duration', 'label' => 'Durée', 'type' => 'text'],
                            ['name' => 'outcome', 'label' => 'Résultat', 'type' => 'text'],
                        ],
                    ],
                ],
            ])
            ->setFilters([]) // No filters needed for the 360° view
            ->setActions([
                ['label' => 'Nouvelle interaction', 'type' => 'create', 'permission' => 'create_interactions', 'icon' => 'ti-plus'],
                ['label' => 'Éditer', 'type' => 'edit', 'permission' => 'update_customers', 'icon' => 'ti-edit'],
                ['label' => 'Supprimer', 'type' => 'delete', 'permission' => 'delete_customers', 'icon' => 'ti-trash'],
            ])
            ->setRequiredPermission('view_customers');

        $em->persist($customer360View);

        // ── Liste des campagnes ────────────────────────────────────────
        $campaignsListView = new ModuleView();
        $campaignsListView
            ->setModule($module)
            ->setViewType('list')
            ->setResource('campaigns')
            ->setTitle('Campagnes')
            ->setEndpoint('/api/campaigns')
            ->setSchema([
                'columns' => [
                    ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'sortable' => true],
                    ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'sortable' => true,
                        'enum' => 'campaign_status', 'badgeMap' => ['draft' => 'neutral', 'active' => 'success', 'paused' => 'warning', 'completed' => 'info']],
                    ['name' => 'startDate', 'label' => 'Date de début', 'type' => 'date', 'sortable' => true],
                    ['name' => 'endDate', 'label' => 'Date de fin', 'type' => 'date', 'sortable' => true],
                    ['name' => 'emailTemplate.name', 'label' => 'Modèle d\'email', 'type' => 'relation'],
                    ['name' => 'targetContacts', 'label' => 'Contacts cibles', 'type' => 'relation-count'],
                    ['name' => 'createdAt', 'label' => 'Créé le', 'type' => 'datetime', 'sortable' => true],
                ],
            ])
            ->setFilters([
                ['name' => 'status', 'label' => 'Statut', 'type' => 'select', 'enum' => 'campaign_status'],
                ['name' => 'date_from', 'label' => 'Date de début', 'type' => 'date'],
                ['name' => 'date_to', 'label' => 'Date de fin', 'type' => 'date'],
            ])
            ->setActions([
                ['label' => 'Nouvelle campagne', 'type' => 'create', 'permission' => 'create_campaigns', 'icon' => 'ti-plus'],
                ['label' => 'Exporter', 'type' => 'export', 'permission' => 'export_campaigns', 'icon' => 'ti-download'],
            ])
            ->setDefaultSort(['field' => 'createdAt', 'direction' => 'desc'])
            ->setRequiredPermission('view_campaigns');

        $em->persist($campaignsListView);

        // ── Formulaire de campagne ─────────────────────────────────────
        $campaignFormView = new ModuleView();
        $campaignFormView
            ->setModule($module)
            ->setViewType('form')
            ->setResource('campaigns')
            ->setTitle('Nouvelle campagne')
            ->setEndpoint('/api/campaigns')
            ->setSchema([
                'sections' => [
                    ['label' => 'Informations générales',
                        'columns' => 2,
                        'fields' => [
                            ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'required' => true, 'colspan' => 2],
                            ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'colspan' => 2, 'rows' => 3],
                            ['name' => 'startDate', 'label' => 'Date de début', 'type' => 'date', 'required' => true],
                            ['name' => 'endDate', 'label' => 'Date de fin', 'type' => 'date'],
                            ['name' => 'emailTemplateId', 'label' => 'Modèle d\'email', 'type' => 'relation', 'endpoint' => '/api/crm/email-templates', 'labelKey' => 'name', 'required' => true],
                        ],
                    ],
                    ['label' => 'Contacts cibles',
                        'type' => 'relation',
                        'endpoint' => '/api/contacts',
                        'labelKey' => 'fullName',
                        'multiple' => true,
                    ],
                ],
            ])
            ->setFilters([]) // Forms don't typically have filters
            ->setActions([
                ['label' => 'Sauvegarder', 'type' => 'save', 'icon' => 'ti-save'],
                ['label' => 'Annuler', 'type' => 'cancel', 'icon' => 'ti-close'],
            ])
            ->setRequiredPermission('create_campaigns');

        $em->persist($campaignFormView);

        // ── Détails de campagne ────────────────────────────────────────
        $campaignDetailsView = new ModuleView();
        $campaignDetailsView
            ->setModule($module)
            ->setViewType('details')
            ->setResource('campaigns')
            ->setTitle('Détails de la campagne')
            ->setEndpoint('/api/campaigns/{id}')
            ->setSchema([
                'sections' => [
                    ['label' => 'Informations générales',
                        'fields' => [
                            ['name' => 'name', 'label' => 'Nom', 'type' => 'text'],
                            ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'rows' => 3],
                            ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'campaign_status', 'badgeMap' => ['draft' => 'neutral', 'active' => 'success', 'paused' => 'warning', 'completed' => 'info']],
                            ['name' => 'startDate', 'label' => 'Date de début', 'type' => 'date'],
                            ['name' => 'endDate', 'label' => 'Date de fin', 'type' => 'date'],
                            ['name' => 'emailTemplate.name', 'label' => 'Modèle d\'email', 'type' => 'relation'],
                            ['name' => 'createdAt', 'label' => 'Créé le', 'type' => 'datetime'],
                            ['name' => 'updatedAt', 'label' => 'Mis à jour le', 'type' => 'datetime'],
                        ],
                    ],
                    // `source` lit les contacts réellement ciblés, présents dans
                    // la fiche. L'ancien endpoint /api/contacts listait tout
                    // l'annuaire comme s'il s'agissait des cibles de la campagne.
                    ['label' => 'Contacts cibles',
                        'type' => 'table',
                        'source' => 'targetContacts',
                        'fields' => [
                            ['name' => 'fullName', 'label' => 'Nom', 'type' => 'text'],
                            ['name' => 'email', 'label' => 'Email', 'type' => 'text'],
                            ['name' => 'phone', 'label' => 'Téléphone', 'type' => 'text'],
                            ['name' => 'position', 'label' => 'Poste', 'type' => 'text'],
                        ],
                    ],
                    ['label' => 'Actions',
                        'type' => 'action-group',
                        'actions' => [
                            ['label' => 'Envoyer campagne', 'type' => 'action', 'permission' => 'edit_campaigns', 'method' => 'POST', 'endpoint' => '/api/campaigns/{id}/send', 'confirm' => 'Envoyer cette campagne à ses contacts ?', 'icon' => 'ti-mail-send'],
                            ['label' => 'Pause', 'type' => 'action', 'permission' => 'edit_campaigns', 'method' => 'POST', 'endpoint' => '/api/campaigns/{id}/pause', 'icon' => 'ti-panel'],
                            ['label' => 'Reprendre', 'type' => 'action', 'permission' => 'edit_campaigns', 'method' => 'POST', 'endpoint' => '/api/campaigns/{id}/resume', 'icon' => 'ti-play'],
                            ['label' => 'Terminer', 'type' => 'action', 'permission' => 'edit_campaigns', 'method' => 'POST', 'endpoint' => '/api/campaigns/{id}/complete', 'icon' => 'ti-check-box'],
                        ],
                    ],
                ],
            ])
            ->setFilters([]) // Details views don't typically have filters
            ->setActions([
                ['label' => 'Éditer', 'type' => 'edit', 'permission' => 'update_campaigns', 'icon' => 'ti-edit'],
                ['label' => 'Supprimer', 'type' => 'delete', 'permission' => 'delete_campaigns', 'icon' => 'ti-trash'],
            ])
            ->setRequiredPermission('view_campaigns');

        $em->persist($campaignDetailsView);

        // ── Liste des modèles d'email ────────────────────────────────────
        $emailTemplatesListView = new ModuleView();
        $emailTemplatesListView
            ->setModule($module)
            ->setViewType('list')
            ->setResource('email-templates')
            ->setTitle('Modèles d\'email')
            ->setEndpoint('/api/crm/email-templates')
            ->setSchema([
                'columns' => [
                    ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'sortable' => true],
                    ['name' => 'subject', 'label' => 'Objet', 'type' => 'text', 'sortable' => true],
                    ['name' => 'createdAt', 'label' => 'Créé le', 'type' => 'datetime', 'sortable' => true],
                ],
            ])
            ->setFilters([
                ['name' => 'name', 'label' => 'Nom contient', 'type' => 'text'],
                ['name' => 'subject', 'label' => 'Objet contient', 'type' => 'text'],
                ['name' => 'date_from', 'label' => 'Date de début', 'type' => 'date'],
                ['name' => 'date_to', 'label' => 'Date de fin', 'type' => 'date'],
            ])
            ->setActions([
                ['label' => 'Nouveau modèle d\'email', 'type' => 'create', 'permission' => 'create_email_templates', 'icon' => 'ti-plus'],
            ])
            ->setDefaultSort(['field' => 'createdAt', 'direction' => 'desc'])
            ->setRequiredPermission('view_email_templates');

        $em->persist($emailTemplatesListView);

        // ── Formulaire de modèle d'email ─────────────────────────────────
        $emailTemplateFormView = new ModuleView();
        $emailTemplateFormView
            ->setModule($module)
            ->setViewType('form')
            ->setResource('email-templates')
            ->setTitle('Nouveau modèle d\'email')
            ->setEndpoint('/api/crm/email-templates')
            ->setSchema([
                'sections' => [
                    ['label' => 'Informations du modèle',
                        'columns' => 2,
                        'fields' => [
                            ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'required' => true, 'colspan' => 2],
                            ['name' => 'subject', 'label' => 'Objet', 'type' => 'text', 'required' => true, 'colspan' => 2],
                            ['name' => 'body', 'label' => 'Contenu', 'type' => 'textarea', 'colspan' => 2, 'rows' => 8, 'required' => true],
                        ],
                    ],
                ],
            ])
            ->setFilters([])
            ->setActions([])
            ->setRequiredPermission('create_email_templates');

        $em->persist($emailTemplateFormView);

        // ── Liste des catégories de produits ────────────────────────
        $productCategoriesListView = new ModuleView();
        $productCategoriesListView
            ->setModule($module)
            ->setViewType('list')
            ->setResource('product-categories')
            ->setTitle('Catégories de produits')
            ->setEndpoint('/api/products/categories')
            ->setSchema([
                'columns' => [
                    ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'sortable' => true],
                    ['name' => 'description', 'label' => 'Description', 'type' => 'text'],
                    ['name' => 'createdAt', 'label' => 'Créé le', 'type' => 'datetime', 'sortable' => true],
                ],
            ])
            ->setFilters([
                ['name' => 'name', 'label' => 'Nom contient', 'type' => 'text'],
                ['name' => 'description', 'label' => 'Description contient', 'type' => 'text'],
                ['name' => 'date_from', 'label' => 'Date de début', 'type' => 'date'],
                ['name' => 'date_to', 'label' => 'Date de fin', 'type' => 'date'],
            ])
            ->setActions([
                ['label' => 'Nouvelle catégorie', 'type' => 'create', 'permission' => 'create_product_categories', 'icon' => 'ti-plus'],
                ['label' => 'Exporter', 'type' => 'export', 'permission' => 'export_product_categories', 'icon' => 'ti-download'],
            ])
            ->setDefaultSort(['field' => 'createdAt', 'direction' => 'desc'])
            ->setRequiredPermission('view_product_categories');

        $em->persist($productCategoriesListView);

        // ── Formulaire de catégorie de produit ───────────────────────
        $productCategoryFormView = new ModuleView();
        $productCategoryFormView
            ->setModule($module)
            ->setViewType('form')
            ->setResource('product-categories')
            ->setTitle('Nouvelle catégorie de produit')
            ->setEndpoint('/api/products/categories')
            ->setSchema([
                'sections' => [
                    ['label' => 'Informations de la catégorie',
                        'columns' => 2,
                        'fields' => [
                            ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'required' => true, 'colspan' => 2],
                            ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'colspan' => 2, 'rows' => 3, 'required' => true],
                        ],
                    ],
                ],
            ])
            ->setFilters([]) // Forms don't typically have filters
            ->setActions([
                ['label' => 'Sauvegarder', 'type' => 'save', 'icon' => 'ti-save'],
                ['label' => 'Annuler', 'type' => 'cancel', 'icon' => 'ti-close'],
            ])
            ->setRequiredPermission('create_product_categories');

        $em->persist($productCategoryFormView);

        // ── Détails de catégorie de produit ────────────────────────
        $productCategoryDetailsView = new ModuleView();
        $productCategoryDetailsView
            ->setModule($module)
            ->setViewType('details')
            ->setResource('product-categories')
            ->setTitle('Détails de la catégorie de produit')
            ->setEndpoint('/api/products/categories/{id}')
            ->setSchema([
                'sections' => [
                    ['label' => 'Informations générales',
                        'fields' => [
                            ['name' => 'name', 'label' => 'Nom', 'type' => 'text'],
                            ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'rows' => 3],
                            ['name' => 'createdAt', 'label' => 'Créé le', 'type' => 'datetime'],
                            ['name' => 'updatedAt', 'label' => 'Mis à jour le', 'type' => 'datetime'],
                        ],
                    ],
                    // Filtré sur la catégorie affichée : sans ?categoryId, la
                    // section listait tout le catalogue. La collection products
                    // de ProductCategory n'est pas sérialisée (référence
                    // circulaire), d'où un endpoint et non une source.
                    ['label' => 'Produits dans cette catégorie',
                        'type' => 'table',
                        'endpoint' => '/api/products?categoryId={id}',
                        'fields' => [
                            ['name' => 'name', 'label' => 'Nom', 'type' => 'text'],
                            ['name' => 'sku', 'label' => 'Référence', 'type' => 'text'],
                            ['name' => 'price', 'label' => 'Prix', 'type' => 'currency'],
                            ['name' => 'currency', 'label' => 'Devise', 'type' => 'text'],
                        ],
                    ],
                ],
            ])
            ->setFilters([]) // Details views don't typically have filters
            ->setActions([
                ['label' => 'Éditer', 'type' => 'edit', 'permission' => 'update_product_categories', 'icon' => 'ti-edit'],
                ['label' => 'Supprimer', 'type' => 'delete', 'permission' => 'delete_product_categories', 'icon' => 'ti-trash'],
            ])
            ->setRequiredPermission('view_product_categories');

        $em->persist($productCategoryDetailsView);

        // ── Liste des produits ───────────────────────────────────────
        $productsListView = new ModuleView();
        $productsListView
            ->setModule($module)
            ->setViewType('list')
            ->setResource('products')
            ->setTitle('Produits')
            ->setEndpoint('/api/products')
            ->setSchema([
                'columns' => [
                    ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'sortable' => true],
                    ['name' => 'description', 'label' => 'Description', 'type' => 'text'],
                    ['name' => 'sku', 'label' => 'SKU', 'type' => 'text', 'sortable' => true],
                    ['name' => 'barcode', 'label' => 'Code-barres', 'type' => 'text'],
                    ['name' => 'price', 'label' => 'Prix', 'type' => 'currency', 'sortable' => true],
                    ['name' => 'currency', 'label' => 'Devise', 'type' => 'text'],
                    ['name' => 'category.name', 'label' => 'Catégorie', 'type' => 'relation'],
                    ['name' => 'createdAt', 'label' => 'Créé le', 'type' => 'datetime', 'sortable' => true],
                ],
            ])
            ->setFilters([
                ['name' => 'category', 'label' => 'Catégorie', 'type' => 'relation', 'endpoint' => '/api/products/categories'],
                ['name' => 'price_min', 'label' => 'Prix minimum', 'type' => 'number'],
                ['name' => 'price_max', 'label' => 'Prix maximum', 'type' => 'number'],
                ['name' => 'date_from', 'label' => 'Date de début', 'type' => 'date'],
                ['name' => 'date_to', 'label' => 'Date de fin', 'type' => 'date'],
            ])
            ->setActions([
                ['label' => 'Nouveau produit', 'type' => 'create', 'permission' => 'create_products', 'icon' => 'ti-plus'],
                ['label' => 'Exporter', 'type' => 'export', 'permission' => 'export_products', 'icon' => 'ti-download'],
            ])
            ->setDefaultSort(['field' => 'createdAt', 'direction' => 'desc'])
            ->setRequiredPermission('view_products');

        $em->persist($productsListView);

        // ── Formulaire de produit ────────────────────────────────────
        $productFormView = new ModuleView();
        $productFormView
            ->setModule($module)
            ->setViewType('form')
            ->setResource('products')
            ->setTitle('Nouveau produit')
            ->setEndpoint('/api/products')
            ->setSchema([
                'sections' => [
                    ['label' => 'Informations du produit',
                        'columns' => 2,
                        'fields' => [
                            ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'required' => true, 'colspan' => 2],
                            ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'colspan' => 2, 'rows' => 3],
                            ['name' => 'sku', 'label' => 'SKU', 'type' => 'text', 'required' => true],
                            ['name' => 'barcode', 'label' => 'Code-barres', 'type' => 'text'],
                            ['name' => 'price', 'label' => 'Prix', 'type' => 'number', 'min' => 0, 'step' => 0.01],
                            ['name' => 'currency', 'label' => 'Devise', 'type' => 'select', 'enum' => 'currency'],
                            ['name' => 'categoryId', 'label' => 'Catégorie', 'type' => 'relation', 'endpoint' => '/api/products/categories', 'labelKey' => 'name', 'required' => true],
                        ],
                    ],
                    ['label' => 'Vente au comptoir',
                        'columns' => 2,
                        'fields' => [
                            ['name' => 'unit', 'label' => 'Unité de vente', 'type' => 'select', 'enum' => 'product_unit', 'default' => 'unit'],
                            ['name' => 'taxRate', 'label' => 'TVA (%)', 'type' => 'number', 'min' => 0, 'max' => 100, 'step' => 0.01, 'placeholder' => 'Taux par défaut du point de vente'],
                            ['name' => 'weighed', 'label' => 'Vendu au poids', 'type' => 'boolean'],
                            ['name' => 'plu', 'label' => 'Code PLU (balance)', 'type' => 'text', 'visibleWhen' => ['weighed' => [true]]],
                        ],
                    ],
                ],
            ])
            ->setFilters([]) // Forms don't typically have filters
            ->setActions([
                ['label' => 'Sauvegarder', 'type' => 'save', 'icon' => 'ti-save'],
                ['label' => 'Annuler', 'type' => 'cancel', 'icon' => 'ti-close'],
            ])
            ->setRequiredPermission('create_products');

        $em->persist($productFormView);

        // ── Détails de produit ───────────────────────────────────────
        $productDetailsView = new ModuleView();
        $productDetailsView
            ->setModule($module)
            ->setViewType('details')
            ->setResource('products')
            ->setTitle('Détails du produit')
            ->setEndpoint('/api/products/{id}')
            ->setSchema([
                'sections' => [
                    ['label' => 'Informations générales',
                        'fields' => [
                            ['name' => 'name', 'label' => 'Nom', 'type' => 'text'],
                            ['name' => 'description', 'label' => 'Description', 'type' => 'text'],
                            ['name' => 'sku', 'label' => 'SKU', 'type' => 'text'],
                            ['name' => 'price', 'label' => 'Prix', 'type' => 'currency'],
                            ['name' => 'currency', 'label' => 'Devise', 'type' => 'text'],
                            ['name' => 'category.name', 'label' => 'Catégorie', 'type' => 'relation'],
                            ['name' => 'barcode', 'label' => 'Code-barres', 'type' => 'text'],
                            ['name' => 'unit', 'label' => 'Unité de vente', 'type' => 'badge', 'enum' => 'product_unit'],
                            ['name' => 'taxRate', 'label' => 'TVA (%)', 'type' => 'number'],
                            ['name' => 'weighed', 'label' => 'Vendu au poids', 'type' => 'boolean'],
                            ['name' => 'plu', 'label' => 'Code PLU (balance)', 'type' => 'text'],
                            ['name' => 'createdAt', 'label' => 'Créé le', 'type' => 'datetime'],
                            ['name' => 'updatedAt', 'label' => 'Mis à jour le', 'type' => 'datetime'],
                        ],
                    ],
                ],
            ])
            ->setFilters([]) // Details views don't typically have filters
            ->setActions([
                ['label' => 'Éditer', 'type' => 'edit', 'permission' => 'update_products', 'icon' => 'ti-edit'],
                ['label' => 'Supprimer', 'type' => 'delete', 'permission' => 'delete_products', 'icon' => 'ti-trash'],
            ])
            ->setRequiredPermission('view_products');

        $em->persist($productDetailsView);

        // ── Liste des devis ───────────────────────────────────────
        $quotesListView = new ModuleView();
        $quotesListView
            ->setModule($module)
            ->setViewType('list')
            ->setResource('quotes')
            ->setTitle('Devis')
            ->setEndpoint('/api/quotes')
            ->setSchema([
                'columns' => [
                    ['name' => 'quoteNumber', 'label' => 'Numéro de devis', 'type' => 'text', 'sortable' => true],
                    ['name' => 'subject', 'label' => 'Objet', 'type' => 'text', 'sortable' => true],
                    ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'sortable' => true,
                        'enum' => 'quote_status', 'badgeMap' => ['draft' => 'neutral', 'sent' => 'accent', 'accepted' => 'success', 'rejected' => 'danger', 'expired' => 'warning']],
                    ['name' => 'issueDate', 'label' => 'Date d\'émission', 'type' => 'date', 'sortable' => true],
                    ['name' => 'expiryDate', 'label' => 'Date d\'expiration', 'type' => 'date', 'sortable' => true],
                    ['name' => 'contact.fullName', 'label' => 'Contact', 'type' => 'relation'],
                    ['name' => 'customer.name', 'label' => 'Client', 'type' => 'relation'],
                    ['name' => 'total', 'label' => 'Total', 'type' => 'currency', 'sortable' => true],
                    ['name' => 'currency', 'label' => 'Devise', 'type' => 'text'],
                    ['name' => 'createdAt', 'label' => 'Créé le', 'type' => 'datetime', 'sortable' => true],
                ],
            ])
            ->setFilters([
                ['name' => 'status', 'label' => 'Statut', 'type' => 'select', 'enum' => 'quote_status'],
                ['name' => 'date_from', 'label' => 'Date de début', 'type' => 'date'],
                ['name' => 'date_to', 'label' => 'Date de fin', 'type' => 'date'],
                ['name' => 'amount_min', 'label' => 'Montant minimum', 'type' => 'number'],
                ['name' => 'amount_max', 'label' => 'Montant maximum', 'type' => 'number'],
            ])
            ->setActions([
                ['label' => 'Nouveau devis', 'type' => 'create', 'permission' => 'create_quotes', 'icon' => 'ti-plus'],
                ['label' => 'Exporter', 'type' => 'export', 'permission' => 'export_quotes', 'icon' => 'ti-download'],
            ])
            ->setDefaultSort(['field' => 'createdAt', 'direction' => 'desc'])
            ->setRequiredPermission('view_quotes');

        $em->persist($quotesListView);

        // ── Formulaire de devis ───────────────────────────────────
        $quoteFormView = new ModuleView();
        $quoteFormView
            ->setModule($module)
            ->setViewType('form')
            ->setResource('quotes')
            ->setTitle('Nouveau devis')
            ->setEndpoint('/api/quotes')
            ->setSchema([
                'sections' => [
                    ['label' => 'Informations générales',
                        'columns' => 2,
                        'fields' => [
                            ['name' => 'quoteNumber', 'label' => 'Numéro de devis', 'type' => 'text', 'required' => true, 'colspan' => 2],
                            ['name' => 'subject', 'label' => 'Objet', 'type' => 'text', 'required' => true],
                            ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'colspan' => 2, 'rows' => 3],
                            ['name' => 'issueDate', 'label' => 'Date d\'émission', 'type' => 'date', 'required' => true],
                            ['name' => 'expiryDate', 'label' => 'Date d\'expiration', 'type' => 'date'],
                            ['name' => 'contactId', 'label' => 'Contact', 'type' => 'relation', 'endpoint' => '/api/contacts', 'labelKey' => 'fullName', 'required' => true],
                            ['name' => 'customerId', 'label' => 'Client', 'type' => 'relation', 'endpoint' => '/api/customers', 'labelKey' => 'name'],
                            ['name' => 'currency', 'label' => 'Devise', 'type' => 'select', 'enum' => 'currency'],
                            self::ORDER_TAX_FIELD,
                        ],
                    ],
                    // Les lignes ne sont pas déclarées dans le formulaire : le moteur
                    // ne sait pas éditer une collection, et une section titrée mais
                    // vide laisse croire que la saisie est possible. Les lignes
                    // s'ajoutent via POST /api/quotes/{id}/items, et se lisent sur
                    // la fiche. À rétablir quand le moteur saura les éditer.
                ],
            ])
            ->setFilters([]) // Forms don't typically have filters
            ->setActions([
                ['label' => 'Sauvegarder', 'type' => 'save', 'icon' => 'ti-save'],
                ['label' => 'Annuler', 'type' => 'cancel', 'icon' => 'ti-close'],
            ])
            ->setRequiredPermission('create_quotes');

        $em->persist($quoteFormView);

        // ── Détails de devis ─────────────────────────────────────
        $quoteDetailsView = new ModuleView();
        $quoteDetailsView
            ->setModule($module)
            ->setViewType('details')
            ->setResource('quotes')
            ->setTitle('Détails du devis')
            ->setEndpoint('/api/quotes/{id}')
            ->setSchema([
                'sections' => [
                    ['label' => 'Informations générales',
                        'fields' => [
                            ['name' => 'quoteNumber', 'label' => 'Numéro de devis', 'type' => 'text'],
                            ['name' => 'subject', 'label' => 'Objet', 'type' => 'text'],
                            ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'rows' => 3],
                            ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'quote_status', 'badgeMap' => ['draft' => 'neutral', 'sent' => 'accent', 'accepted' => 'success', 'rejected' => 'danger', 'expired' => 'warning']],
                            ['name' => 'issueDate', 'label' => 'Date d\'émission', 'type' => 'date'],
                            ['name' => 'expiryDate', 'label' => 'Date d\'expiration', 'type' => 'date'],
                            ['name' => 'contact.fullName', 'label' => 'Contact', 'type' => 'relation'],
                            ['name' => 'customer.name', 'label' => 'Client', 'type' => 'relation'],
                            ['name' => 'currency', 'label' => 'Devise', 'type' => 'text'],
                            ['name' => 'subtotal', 'label' => 'Sous-total', 'type' => 'currency'],
                            ['name' => 'taxAmount', 'label' => 'Montant de la taxe', 'type' => 'currency'],
                            ['name' => 'total', 'label' => 'Total', 'type' => 'currency'],
                            ['name' => 'createdAt', 'label' => 'Créé le', 'type' => 'datetime'],
                            ['name' => 'updatedAt', 'label' => 'Mis à jour le', 'type' => 'datetime'],
                        ],
                    ],
                    // Lignes éditables sur place. Le formulaire ne peut pas s'en
                    // charger : il édite un objet plat, alors qu'une ligne existe
                    // par rapport à un parent déjà enregistré. Les lignes se lisent
                    // dans la fiche (`source`), s'ajoutent sur l'endpoint du parent
                    // et se modifient sur le leur — deux gabarits distincts.
                    // Le serveur recalcule les totaux à chaque mutation.
                    ['label' => 'Lignes du devis',
                        'type' => 'collection',
                        'source' => 'items',
                        'createEndpoint' => '/api/quotes/{id}/items',
                        'itemEndpoint' => '/api/quotes/items/{itemId}',
                        'fields' => [
                            ['name' => 'description', 'label' => 'Description', 'type' => 'text', 'required' => true],
                            ['name' => 'productId', 'label' => 'Produit', 'type' => 'relation', 'endpoint' => '/api/products', 'labelKey' => 'name'],
                            ['name' => 'quantity', 'label' => 'Quantité', 'type' => 'number', 'min' => 1, 'required' => true],
                            ['name' => 'unitPrice', 'label' => 'Prix unitaire', 'type' => 'number', 'min' => 0, 'step' => 0.01, 'required' => true],
                            ['name' => 'discount', 'label' => 'Remise (%)', 'type' => 'number', 'min' => 0, 'max' => 100],
                        ],
                        'readOnlyFields' => [
                            ['name' => 'total', 'label' => 'Total ligne', 'type' => 'currency'],
                        ],
                    ],
                    ['label' => 'Actions',
                        'type' => 'action-group',
                        'actions' => [
                            ['label' => 'Envoyer devis', 'type' => 'action', 'permission' => 'edit_quotes', 'method' => 'POST', 'endpoint' => '/api/quotes/{id}/send', 'icon' => 'ti-mail-send'],
                            ['label' => 'Accepter', 'type' => 'action', 'permission' => 'edit_quotes', 'method' => 'POST', 'endpoint' => '/api/quotes/{id}/accept', 'icon' => 'ti-check'],
                            ['label' => 'Refuser', 'type' => 'action', 'permission' => 'edit_quotes', 'method' => 'POST', 'endpoint' => '/api/quotes/{id}/reject', 'confirm' => 'Refuser ce devis ?', 'icon' => 'ti-close'],
                            ['label' => 'Marquer comme expiré', 'type' => 'action', 'permission' => 'edit_quotes', 'method' => 'POST', 'endpoint' => '/api/quotes/{id}/expire', 'icon' => 'ti-time'],
                            ['label' => 'Retourner au brouillon', 'type' => 'action', 'permission' => 'edit_quotes', 'method' => 'POST', 'endpoint' => '/api/quotes/{id}/draft', 'icon' => 'ti-back-left'],
                        ],
                    ],
                ],
            ])
            ->setFilters([]) // Details views don't typically have filters
            ->setActions([
                self::pdfAction('quotes'),
                ['label' => 'Éditer', 'type' => 'edit', 'permission' => 'update_quotes', 'icon' => 'ti-edit'],
                ['label' => 'Supprimer', 'type' => 'delete', 'permission' => 'delete_quotes', 'icon' => 'ti-trash'],
            ])
            ->setRequiredPermission('view_quotes');

        $em->persist($quoteDetailsView);

        // ── Liste des bons de commande ────────────────────────────
        $salesOrdersListView = new ModuleView();
        $salesOrdersListView
            ->setModule($module)
            ->setViewType('list')
            ->setResource('sales-orders')
            ->setTitle('Bons de commande')
            ->setEndpoint('/api/sales-orders')
            ->setSchema([
                'columns' => [
                    ['name' => 'orderNumber', 'label' => 'Numéro de commande', 'type' => 'text', 'sortable' => true],
                    ['name' => 'subject', 'label' => 'Objet', 'type' => 'text', 'sortable' => true],
                    ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'sortable' => true,
                        'enum' => 'sales_order_status', 'badgeMap' => ['draft' => 'neutral', 'confirmed' => 'accent', 'processing' => 'info', 'shipped' => 'info', 'delivered' => 'success', 'cancelled' => 'danger']],
                    ['name' => 'orderDate', 'label' => 'Date de commande', 'type' => 'date', 'sortable' => true],
                    ['name' => 'deliveryDate', 'label' => 'Date de livraison prévue', 'type' => 'date', 'sortable' => true],
                    ['name' => 'contact.fullName', 'label' => 'Contact', 'type' => 'relation'],
                    ['name' => 'customer.name', 'label' => 'Client', 'type' => 'relation'],
                    ['name' => 'total', 'label' => 'Total', 'type' => 'currency', 'sortable' => true],
                    ['name' => 'currency', 'label' => 'Devise', 'type' => 'text'],
                    ['name' => 'createdAt', 'label' => 'Créé le', 'type' => 'datetime', 'sortable' => true],
                ],
            ])
            ->setFilters([
                ['name' => 'status', 'label' => 'Statut', 'type' => 'select', 'enum' => 'sales_order_status'],
                ['name' => 'date_from', 'label' => 'Date de début', 'type' => 'date'],
                ['name' => 'date_to', 'label' => 'Date de fin', 'type' => 'date'],
                ['name' => 'amount_min', 'label' => 'Montant minimum', 'type' => 'number'],
                ['name' => 'amount_max', 'label' => 'Montant maximum', 'type' => 'number'],
            ])
            ->setActions([
                ['label' => 'Nouveau bon de commande', 'type' => 'create', 'permission' => 'create_sales_orders', 'icon' => 'ti-plus'],
                ['label' => 'Exporter', 'type' => 'export', 'permission' => 'export_sales_orders', 'icon' => 'ti-download'],
            ])
            ->setDefaultSort(['field' => 'createdAt', 'direction' => 'desc'])
            ->setRequiredPermission('view_sales_orders');

        $em->persist($salesOrdersListView);

        // ── Formulaire de bon de commande ───────────────────────
        $salesOrderFormView = new ModuleView();
        $salesOrderFormView
            ->setModule($module)
            ->setViewType('form')
            ->setResource('sales-orders')
            ->setTitle('Nouveau bon de commande')
            ->setEndpoint('/api/sales-orders')
            ->setSchema([
                'sections' => [
                    ['label' => 'Informations générales',
                        'columns' => 2,
                        'fields' => [
                            ['name' => 'orderNumber', 'label' => 'Numéro de commande', 'type' => 'text', 'required' => true, 'colspan' => 2],
                            ['name' => 'subject', 'label' => 'Objet', 'type' => 'text', 'required' => true],
                            ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'colspan' => 2, 'rows' => 3],
                            ['name' => 'orderDate', 'label' => 'Date de commande', 'type' => 'date', 'required' => true],
                            ['name' => 'deliveryDate', 'label' => 'Date de livraison prévue', 'type' => 'date'],
                            ['name' => 'contactId', 'label' => 'Contact', 'type' => 'relation', 'endpoint' => '/api/contacts', 'labelKey' => 'fullName', 'required' => true],
                            ['name' => 'customerId', 'label' => 'Client', 'type' => 'relation', 'endpoint' => '/api/customers', 'labelKey' => 'name'],
                            ['name' => 'currency', 'label' => 'Devise', 'type' => 'select', 'enum' => 'currency'],
                            self::ORDER_TAX_FIELD,
                        ],
                    ],
                    // Les lignes ne sont pas déclarées dans le formulaire : le moteur
                    // ne sait pas éditer une collection, et une section titrée mais
                    // vide laisse croire que la saisie est possible. Les lignes
                    // s'ajoutent via POST /api/sales-orders/{id}/items, et se lisent sur
                    // la fiche. À rétablir quand le moteur saura les éditer.
                ],
            ])
            ->setFilters([]) // Forms don't typically have filters
            ->setActions([
                ['label' => 'Sauvegarder', 'type' => 'save', 'icon' => 'ti-save'],
                ['label' => 'Annuler', 'type' => 'cancel', 'icon' => 'ti-close'],
            ])
            ->setRequiredPermission('create_sales_orders');

        $em->persist($salesOrderFormView);

        // ── Détails de bon de commande ────────────────────────
        $salesOrderDetailsView = new ModuleView();
        $salesOrderDetailsView
            ->setModule($module)
            ->setViewType('details')
            ->setResource('sales-orders')
            ->setTitle('Détails du bon de commande')
            ->setEndpoint('/api/sales-orders/{id}')
            ->setSchema([
                'sections' => [
                    ['label' => 'Informations générales',
                        'fields' => [
                            ['name' => 'orderNumber', 'label' => 'Numéro de commande', 'type' => 'text'],
                            ['name' => 'subject', 'label' => 'Objet', 'type' => 'text'],
                            ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'rows' => 3],
                            ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'sales_order_status', 'badgeMap' => ['draft' => 'neutral', 'confirmed' => 'accent', 'processing' => 'info', 'shipped' => 'info', 'delivered' => 'success', 'cancelled' => 'danger']],
                            ['name' => 'orderDate', 'label' => 'Date de commande', 'type' => 'date'],
                            ['name' => 'deliveryDate', 'label' => 'Date de livraison prévue', 'type' => 'date'],
                            ['name' => 'contact.fullName', 'label' => 'Contact', 'type' => 'relation'],
                            ['name' => 'customer.name', 'label' => 'Client', 'type' => 'relation'],
                            ['name' => 'currency', 'label' => 'Devise', 'type' => 'text'],
                            ['name' => 'subtotal', 'label' => 'Sous-total', 'type' => 'currency'],
                            ['name' => 'taxAmount', 'label' => 'Montant de la taxe', 'type' => 'currency'],
                            ['name' => 'total', 'label' => 'Total', 'type' => 'currency'],
                            ['name' => 'createdAt', 'label' => 'Créé le', 'type' => 'datetime'],
                            ['name' => 'updatedAt', 'label' => 'Mis à jour le', 'type' => 'datetime'],
                        ],
                    ],
                    // Lignes éditables sur place. Le formulaire ne peut pas s'en
                    // charger : il édite un objet plat, alors qu'une ligne existe
                    // par rapport à un parent déjà enregistré. Les lignes se lisent
                    // dans la fiche (`source`), s'ajoutent sur l'endpoint du parent
                    // et se modifient sur le leur — deux gabarits distincts.
                    // Le serveur recalcule les totaux à chaque mutation.
                    ['label' => 'Lignes du bon de commande',
                        'type' => 'collection',
                        'source' => 'items',
                        'createEndpoint' => '/api/sales-orders/{id}/items',
                        'itemEndpoint' => '/api/sales-orders/items/{itemId}',
                        'fields' => [
                            ['name' => 'description', 'label' => 'Description', 'type' => 'text', 'required' => true],
                            ['name' => 'productId', 'label' => 'Produit', 'type' => 'relation', 'endpoint' => '/api/products', 'labelKey' => 'name'],
                            ['name' => 'quantity', 'label' => 'Quantité', 'type' => 'number', 'min' => 1, 'required' => true],
                            ['name' => 'unitPrice', 'label' => 'Prix unitaire', 'type' => 'number', 'min' => 0, 'step' => 0.01, 'required' => true],
                            ['name' => 'discount', 'label' => 'Remise (%)', 'type' => 'number', 'min' => 0, 'max' => 100],
                        ],
                        'readOnlyFields' => [
                            ['name' => 'total', 'label' => 'Total ligne', 'type' => 'currency'],
                        ],
                    ],
                    ['label' => 'Actions',
                        'type' => 'action-group',
                        'actions' => [
                            ['label' => 'Confirmer', 'type' => 'action', 'permission' => 'edit_sales_orders', 'method' => 'POST', 'endpoint' => '/api/sales-orders/{id}/confirm', 'icon' => 'check-circle', 'variant' => 'primary', 'visibleWhen' => ['status' => ['draft']]],
                            ['label' => 'Traiter', 'type' => 'action', 'permission' => 'edit_sales_orders', 'method' => 'POST', 'endpoint' => '/api/sales-orders/{id}/process', 'icon' => 'clock', 'visibleWhen' => ['status' => ['confirmed']]],
                            ['label' => 'Expédier', 'type' => 'action', 'permission' => 'edit_sales_orders', 'method' => 'POST', 'endpoint' => '/api/sales-orders/{id}/ship', 'icon' => 'package', 'visibleWhen' => ['status' => ['confirmed', 'processing']]],
                            ['label' => 'Livrer', 'type' => 'action', 'permission' => 'edit_sales_orders', 'method' => 'POST', 'endpoint' => '/api/sales-orders/{id}/deliver', 'icon' => 'check-circle', 'visibleWhen' => ['status' => ['shipped']]],
                            ['label' => 'Annuler', 'type' => 'action', 'permission' => 'edit_sales_orders', 'method' => 'POST', 'endpoint' => '/api/sales-orders/{id}/cancel', 'confirm' => 'Annuler cette commande ?', 'icon' => 'x', 'variant' => 'danger', 'visibleWhen' => ['status' => ['draft', 'confirmed', 'processing']]],
                            ['label' => 'Retourner au brouillon', 'type' => 'action', 'permission' => 'edit_sales_orders', 'method' => 'POST', 'endpoint' => '/api/sales-orders/{id}/draft', 'icon' => 'pencil', 'visibleWhen' => ['status' => ['cancelled']]],
                        ],
                    ],
                ],
            ])
            ->setFilters([]) // Details views don't typically have filters
            ->setActions([
                self::pdfAction('sales-orders'),
                ['label' => 'Éditer', 'type' => 'edit', 'permission' => 'update_sales_orders', 'icon' => 'ti-edit'],
                ['label' => 'Supprimer', 'type' => 'delete', 'permission' => 'delete_sales_orders', 'icon' => 'ti-trash'],
            ])
            ->setRequiredPermission('view_sales_orders');

        $em->persist($salesOrderDetailsView);

        // ── Liste des clients ─────────────────────────────────────────────
        // La ressource n'avait qu'une fiche 360 : sans liste, aucune application
        // du lanceur ne pouvait l'ouvrir.
        $customersListView = new ModuleView();
        $customersListView
            ->setModule($module)
            ->setViewType('list')
            ->setResource('customers')
            ->setTitle('Clients')
            ->setEndpoint('/api/customers')
            ->setSchema([
                'columns' => [
                    ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'sortable' => true],
                    [
                        'name' => 'type', 'label' => 'Type', 'type' => 'badge', 'sortable' => true,
                        'enum' => 'customer_type',
                        'badgeMap' => ['company' => 'accent', 'individual' => 'info'],
                    ],
                    ['name' => 'email', 'label' => 'Email', 'type' => 'text', 'sortable' => true],
                    ['name' => 'phone', 'label' => 'Téléphone', 'type' => 'text', 'sortable' => false],
                    ['name' => 'website', 'label' => 'Site web', 'type' => 'text', 'sortable' => false],
                    ['name' => 'createdAt', 'label' => 'Client depuis', 'type' => 'datetime', 'sortable' => true],
                ],
            ])
            ->setFilters([
                ['name' => 'type', 'label' => 'Type', 'type' => 'select', 'enum' => 'customer_type'],
                ['name' => 'email', 'label' => 'Email contient', 'type' => 'text'],
            ])
            ->setActions([
                ['label' => 'Nouveau client', 'type' => 'create', 'permission' => 'create_customers', 'icon' => 'ti-plus'],
            ])
            ->setDefaultSort(['field' => 'createdAt', 'direction' => 'desc'])
            ->setRequiredPermission('view_customers');

        $em->persist($customersListView);

        // ── Formulaire client ─────────────────────────────────────────────
        $customerFormView = new ModuleView();
        $customerFormView
            ->setModule($module)
            ->setViewType('form')
            ->setResource('customers')
            ->setTitle('Nouveau client')
            ->setEndpoint('/api/customers')
            ->setSchema([
                'sections' => [
                    [
                        'label' => 'Identité',
                        'columns' => 2,
                        'fields' => [
                            ['name' => 'name', 'label' => 'Nom', 'type' => 'text', 'required' => true, 'colspan' => 2],
                            ['name' => 'type', 'label' => 'Type', 'type' => 'select', 'enum' => 'customer_type', 'required' => true],
                            ['name' => 'email', 'label' => 'Email', 'type' => 'text', 'required' => true],
                            ['name' => 'phone', 'label' => 'Téléphone', 'type' => 'text'],
                            ['name' => 'address', 'label' => 'Adresse', 'type' => 'textarea', 'colspan' => 2],
                        ],
                    ],
                ],
            ])
            ->setFilters([])
            ->setActions([])
            ->setRequiredPermission('create_customers');

        $em->persist($customerFormView);

        // ── Liste des prospects ───────────────────────────────────────────
        $leadsListView = new ModuleView();
        $leadsListView
            ->setModule($module)
            ->setViewType('list')
            ->setResource('leads')
            ->setTitle('Prospects')
            ->setEndpoint('/api/crm/leads')
            ->setSchema([
                'columns' => [
                    ['name' => 'lastName', 'label' => 'Nom', 'type' => 'text', 'sortable' => true],
                    ['name' => 'firstName', 'label' => 'Prénom', 'type' => 'text', 'sortable' => true],
                    ['name' => 'email', 'label' => 'Email', 'type' => 'text', 'sortable' => true],
                    ['name' => 'phone', 'label' => 'Téléphone', 'type' => 'text', 'sortable' => false],
                    ['name' => 'jobTitle', 'label' => 'Poste', 'type' => 'text', 'sortable' => false],
                    ['name' => 'source', 'label' => 'Source', 'type' => 'text', 'sortable' => true],
                    [
                        'name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'sortable' => true,
                        'enum' => 'lead_status',
                        'badgeMap' => [
                            'new' => 'info',
                            'contacted' => 'accent',
                            'qualified' => 'success',
                            'unqualified' => 'neutral',
                            'converted' => 'success',
                        ],
                    ],
                    ['name' => 'estimatedValue', 'label' => 'Valeur estimée', 'type' => 'currency', 'sortable' => true],
                    ['name' => 'createdAt', 'label' => 'Créé le', 'type' => 'datetime', 'sortable' => true],
                ],
            ])
            ->setFilters([
                ['name' => 'status', 'label' => 'Statut', 'type' => 'select', 'enum' => 'lead_status'],
                ['name' => 'source', 'label' => 'Source', 'type' => 'text'],
                ['name' => 'email', 'label' => 'Email contient', 'type' => 'text'],
            ])
            ->setActions([
                ['label' => 'Nouveau prospect', 'type' => 'create', 'permission' => 'create_leads', 'icon' => 'ti-plus'],
            ])
            ->setDefaultSort(['field' => 'createdAt', 'direction' => 'desc'])
            ->setRequiredPermission('view_leads');

        $em->persist($leadsListView);

        // ── Formulaire prospect ───────────────────────────────────────────
        $leadFormView = new ModuleView();
        $leadFormView
            ->setModule($module)
            ->setViewType('form')
            ->setResource('leads')
            ->setTitle('Nouveau prospect')
            ->setEndpoint('/api/crm/leads')
            ->setSchema([
                'sections' => [
                    [
                        'label' => 'Identité',
                        'columns' => 2,
                        'fields' => [
                            ['name' => 'firstName', 'label' => 'Prénom', 'type' => 'text', 'required' => true],
                            ['name' => 'lastName', 'label' => 'Nom', 'type' => 'text', 'required' => true],
                            ['name' => 'email', 'label' => 'Email', 'type' => 'text', 'required' => true],
                            ['name' => 'phone', 'label' => 'Téléphone', 'type' => 'text'],
                            ['name' => 'jobTitle', 'label' => 'Poste', 'type' => 'text'],
                            ['name' => 'website', 'label' => 'Site web', 'type' => 'text'],
                        ],
                    ],
                    [
                        'label' => 'Qualification',
                        'columns' => 2,
                        'fields' => [
                            ['name' => 'source', 'label' => 'Source', 'type' => 'text'],
                            ['name' => 'status', 'label' => 'Statut', 'type' => 'select', 'enum' => 'lead_status', 'required' => true],
                            ['name' => 'estimatedValue', 'label' => 'Valeur estimée', 'type' => 'number'],
                            ['name' => 'description', 'label' => 'Description', 'type' => 'textarea', 'colspan' => 2],
                        ],
                    ],
                ],
            ])
            ->setFilters([])
            ->setActions([])
            ->setRequiredPermission('create_leads');

        $em->persist($leadFormView);

        // ── Interactions client ────────────────────────────────────────────
        // La ressource avait un CRUD complet et aucune vue : on ne pouvait
        // consigner un appel ou une réunion que par appel direct à l'API, alors
        // que c'est le geste le plus fréquent d'un utilisateur de CRM. Les
        // rattachements sont exposés en scalaires (customerName, contactName) :
        // Customer et Contact sérialisent leurs interactions, donc renvoyer
        // l'objet parent refermerait le cycle.
        $interactionsListView = new ModuleView();
        $interactionsListView
            ->setModule($module)
            ->setViewType('list')
            ->setResource('interactions')
            ->setTitle('Interactions')
            ->setEndpoint('/api/crm/customer-interactions')
            ->setSchema([
                'columns' => [
                    ['name' => 'title', 'label' => 'Objet', 'type' => 'text', 'sortable' => true],
                    ['name' => 'type', 'label' => 'Type', 'type' => 'badge', 'sortable' => true, 'enum' => 'interaction_type',
                        'badgeMap' => [
                            'call' => 'info',
                            'email' => 'success',
                            'meeting' => 'warning',
                            'note' => 'neutral',
                            'task' => 'accent',
                        ]],
                    ['name' => 'customerName', 'label' => 'Client', 'type' => 'text'],
                    ['name' => 'contactName', 'label' => 'Contact', 'type' => 'text'],
                    ['name' => 'interactionDate', 'label' => 'Date', 'type' => 'datetime', 'sortable' => true],
                    ['name' => 'duration', 'label' => 'Durée', 'type' => 'text'],
                    ['name' => 'outcome', 'label' => 'Résultat', 'type' => 'text'],
                ],
            ])
            ->setFilters([
                ['name' => 'search', 'label' => 'Rechercher une interaction', 'type' => 'search'],
                ['name' => 'type', 'label' => 'Type', 'type' => 'select', 'enum' => 'interaction_type'],
            ])
            ->setActions([
                ['label' => 'Nouvelle interaction', 'type' => 'create', 'permission' => 'create_interactions', 'icon' => 'plus'],
                ['label' => 'Supprimer', 'type' => 'bulk-delete', 'permission' => 'delete_interactions', 'icon' => 'trash', 'variant' => 'danger'],
            ])
            ->setDefaultSort(['field' => 'interactionDate', 'direction' => 'desc'])
            ->setRequiredPermission('view_interactions');

        $em->persist($interactionsListView);

        $interactionFormView = new ModuleView();
        $interactionFormView
            ->setModule($module)
            ->setViewType('form')
            ->setResource('interactions')
            ->setTitle('Interaction')
            ->setEndpoint('/api/crm/customer-interactions')
            ->setSchema([
                'sections' => [
                    [
                        'label' => 'Rattachement',
                        'columns' => 2,
                        'fields' => [
                            ['name' => 'customerId', 'label' => 'Client', 'type' => 'relation', 'endpoint' => '/api/customers', 'labelKey' => 'name', 'required' => true],
                            ['name' => 'contactId', 'label' => 'Contact', 'type' => 'relation', 'endpoint' => '/api/contacts', 'labelKey' => 'fullName'],
                        ],
                    ],
                    [
                        'label' => 'Échange',
                        'columns' => 2,
                        'fields' => [
                            ['name' => 'type', 'label' => 'Type', 'type' => 'select', 'enum' => 'interaction_type', 'required' => true],
                            ['name' => 'interactionDate', 'label' => 'Date et heure', 'type' => 'datetime'],
                            ['name' => 'title', 'label' => 'Objet', 'type' => 'text', 'required' => true, 'colspan' => 2],
                            ['name' => 'description', 'label' => 'Compte rendu', 'type' => 'textarea', 'colspan' => 2, 'rows' => 4],
                            ['name' => 'duration', 'label' => 'Durée', 'type' => 'text', 'placeholder' => '30 min'],
                            ['name' => 'outcome', 'label' => 'Résultat', 'type' => 'text', 'placeholder' => 'Devis à envoyer'],
                        ],
                    ],
                ],
            ])
            ->setFilters([])
            ->setActions([
                ['label' => 'Sauvegarder', 'type' => 'save', 'icon' => 'check'],
                ['label' => 'Annuler', 'type' => 'cancel', 'icon' => 'x'],
            ])
            ->setRequiredPermission('create_interactions');

        $em->persist($interactionFormView);

        // ── Activités ──────────────────────────────────────────────────────
        // Deux relations obligatoires : le type et l'opportunité. Toutes deux
        // sont exposées en scalaires côté entité, Opportunity sérialisant ses
        // activités — renvoyer l'objet refermerait le cycle.
        $activitiesListView = new ModuleView();
        $activitiesListView
            ->setModule($module)
            ->setViewType('list')
            ->setResource('activities')
            ->setTitle('Activités')
            ->setEndpoint('/api/activities')
            ->setSchema([
                'columns' => [
                    ['name' => 'title', 'label' => 'Intitulé', 'type' => 'text', 'sortable' => true],
                    ['name' => 'activityTypeName', 'label' => 'Type', 'type' => 'text'],
                    ['name' => 'opportunityTitle', 'label' => 'Opportunité', 'type' => 'text'],
                    ['name' => 'assignedToName', 'label' => 'Assignée à', 'type' => 'text'],
                    ['name' => 'dueDate', 'label' => 'Échéance', 'type' => 'date', 'sortable' => true],
                    ['name' => 'done', 'label' => 'Terminée', 'type' => 'badge',
                        'options' => ['true' => 'Terminée', 'false' => 'À faire'],
                        'badgeMap' => ['true' => 'success', 'false' => 'warning']],
                ],
            ])
            ->setFilters([
                ['name' => 'search', 'label' => 'Rechercher une activité', 'type' => 'search'],
            ])
            ->setActions([
                ['label' => 'Nouvelle activité', 'type' => 'create', 'permission' => 'create_activities', 'icon' => 'plus'],
                ['label' => 'Supprimer', 'type' => 'bulk-delete', 'permission' => 'delete_activities', 'icon' => 'trash', 'variant' => 'danger'],
            ])
            ->setDefaultSort(['field' => 'dueDate', 'direction' => 'asc'])
            ->setRequiredPermission('view_activities');

        $em->persist($activitiesListView);

        $activityFormView = new ModuleView();
        $activityFormView
            ->setModule($module)
            ->setViewType('form')
            ->setResource('activities')
            ->setTitle('Activité')
            ->setEndpoint('/api/activities')
            ->setSchema([
                'sections' => [
                    [
                        'label' => 'Activité',
                        'columns' => 2,
                        'fields' => [
                            ['name' => 'title', 'label' => 'Intitulé', 'type' => 'text', 'required' => true, 'colspan' => 2],
                            ['name' => 'activityTypeId', 'label' => 'Type', 'type' => 'relation', 'endpoint' => '/api/activities-types', 'labelKey' => 'name', 'required' => true],
                            ['name' => 'opportunityId', 'label' => 'Opportunité', 'type' => 'relation', 'endpoint' => '/api/crm/opportunities', 'labelKey' => 'title', 'required' => true],
                            ['name' => 'dueDate', 'label' => 'Échéance', 'type' => 'date'],
                            ['name' => 'assignedToId', 'label' => 'Assignée à', 'type' => 'relation', 'endpoint' => '/api/users', 'labelKey' => 'username'],
                            ['name' => 'description', 'label' => 'Détail', 'type' => 'textarea', 'colspan' => 2, 'rows' => 3],
                            ['name' => 'done', 'label' => 'Terminée', 'type' => 'boolean'],
                        ],
                    ],
                ],
            ])
            ->setFilters([])
            ->setActions([
                ['label' => 'Sauvegarder', 'type' => 'save', 'icon' => 'check'],
                ['label' => 'Annuler', 'type' => 'cancel', 'icon' => 'x'],
            ])
            ->setRequiredPermission('create_activities');

        $em->persist($activityFormView);

        $em->flush();

        // Liste et cartes des contacts : upsert, la liste ci-dessus est remplacée.
        \App\Core\View\DescriptorSeeder::views($em, 'crm', self::contactViews());
        \App\Core\View\DescriptorSeeder::views($em, 'crm', [self::opportunityDetail()]);
    }

    /**
     * Fiche d'une opportunité : jusqu'ici dérivée de la liste, elle ne montrait
     * ni le client, ni la devise, ni la date de signature attendue, ni les
     * activités.
     *
     * @return array<string, mixed>
     */
    private static function opportunityDetail(): array
    {
        return [
            'resource' => 'opportunities',
            'type' => 'detail',
            'title' => 'Opportunité',
            'endpoint' => '/api/crm/opportunities',
            'permission' => 'view_opportunities',
            'schema' => [
                'titleField' => 'title',
                'statusField' => 'stage',
                'sections' => [
                    ['label' => 'Affaire', 'fields' => [
                        ['name' => 'customer.name', 'label' => 'Client', 'type' => 'text'],
                        ['name' => 'contact.fullName', 'label' => 'Contact', 'type' => 'text'],
                        ['name' => 'estimatedValue', 'label' => 'Montant', 'type' => 'currency', 'currencyField' => 'currency', 'emphasis' => true],
                        ['name' => 'probability', 'label' => 'Probabilité', 'type' => 'progress'],
                        ['name' => 'expectedClosingDate', 'label' => 'Signature attendue', 'type' => 'date'],
                        ['name' => 'status', 'label' => 'Statut', 'type' => 'badge', 'enum' => 'opportunity_status'],
                        ['name' => 'closedAt', 'label' => 'Clôturée le', 'type' => 'datetime'],
                        ['name' => 'createdAt', 'label' => 'Créée le', 'type' => 'datetime'],
                        ['name' => 'description', 'label' => 'Description', 'type' => 'textarea'],
                    ]],
                    ['label' => 'Activités', 'type' => 'table', 'source' => 'activities', 'fields' => [
                        ['name' => 'title', 'label' => 'Activité', 'type' => 'text'],
                        ['name' => 'activityTypeName', 'label' => 'Type', 'type' => 'text'],
                        ['name' => 'dueDate', 'label' => 'Échéance', 'type' => 'date'],
                        ['name' => 'assignedToName', 'label' => 'Responsable', 'type' => 'text'],
                        ['name' => 'done', 'label' => 'Faite', 'type' => 'boolean'],
                    ]],
                ],
            ],
            'actions' => [
                ['label' => 'Modifier', 'type' => 'edit', 'permission' => 'edit_opportunities', 'icon' => 'pencil'],
                ['label' => 'Supprimer', 'type' => 'delete', 'permission' => 'delete_opportunities', 'icon' => 'trash', 'variant' => 'danger', 'confirm' => 'Supprimer définitivement cet enregistrement ?'],
            ],
        ];
    }

    /**
     * Contacts en liste (filtres réellement servis par l'API) et en cartes de
     * visite : nom, poste, client, email, téléphone.
     *
     * @return list<array<string, mixed>>
     */
    private static function contactViews(): array
    {
        $create = ['label' => 'Nouveau contact', 'type' => 'create', 'permission' => 'create_contacts', 'icon' => 'plus', 'variant' => 'primary'];
        $filters = [
            ['name' => 'q', 'label' => 'Nom, email, téléphone, client…', 'type' => 'search'],
            ['name' => 'customerId', 'label' => 'Client', 'type' => 'select', 'endpoint' => '/api/customers', 'labelKey' => 'name'],
            ['name' => 'position', 'label' => 'Poste', 'type' => 'text'],
            ['name' => 'createdFrom', 'label' => 'Créé depuis', 'type' => 'date'],
            ['name' => 'createdTo', 'label' => 'Créé jusqu\'au', 'type' => 'date'],
        ];

        return [
            [
                'resource' => 'contacts',
                'type' => 'list',
                'title' => 'Contacts',
                'endpoint' => '/api/contacts',
                'schema' => ['columns' => [
                    ['name' => 'fullName', 'label' => 'Nom complet', 'type' => 'text', 'sortable' => true, 'avatar' => true, 'subtitleField' => 'position'],
                    ['name' => 'customer.name', 'label' => 'Client', 'type' => 'text', 'sortable' => true],
                    ['name' => 'email', 'label' => 'Email', 'type' => 'text', 'sortable' => true],
                    ['name' => 'phone', 'label' => 'Téléphone', 'type' => 'text'],
                    ['name' => 'createdAt', 'label' => 'Créé le', 'type' => 'datetime', 'sortable' => true],
                ]],
                'filters' => $filters,
                'actions' => [
                    $create,
                    ['label' => 'Exporter', 'type' => 'export', 'permission' => 'export_contacts', 'icon' => 'download'],
                ],
                'sort' => ['field' => 'createdAt', 'direction' => 'desc'],
                'permission' => 'view_contacts',
            ],
            [
                'resource' => 'contacts',
                'type' => 'cards',
                'title' => 'Contacts',
                'endpoint' => '/api/contacts',
                'schema' => ['cards' => [
                    'titleField' => 'fullName',
                    'subtitleField' => 'position',
                    'fields' => [
                        ['name' => 'customer.name', 'label' => 'Client', 'icon' => 'building'],
                        ['name' => 'email', 'label' => 'Email', 'icon' => 'mail'],
                        ['name' => 'phone', 'label' => 'Téléphone', 'icon' => 'phone'],
                    ],
                ]],
                'filters' => $filters,
                'actions' => [$create],
                'sort' => ['field' => 'fullName', 'direction' => 'asc'],
                'permission' => 'view_contacts',
            ],
        ];
    }

    /**
     * Correctifs appliqués aux bases déjà peuplées, que la garde d'idempotence
     * ci-dessus empêcherait sinon d'atteindre.
     */
    /** Bouton « PDF » de la fiche : document servi par `/api/{resource}/{id}/pdf`. */
    private static function pdfAction(string $resource): array
    {
        $permission = 'quotes' === $resource ? 'view_quotes' : 'view_sales_orders';

        return ['label' => 'PDF', 'type' => 'document', 'endpoint' => '/api/'.$resource.'/{id}/pdf', 'permission' => $permission, 'icon' => 'file-text'];
    }

    /** Taux de TVA de la commande, repris sur la facture. */
    private const ORDER_TAX_FIELD = ['name' => 'taxRate', 'label' => 'TVA (%)', 'type' => 'number', 'min' => 0, 'max' => 100, 'step' => 0.01, 'hint' => 'Appliquée à toutes les lignes, et reprise sur la facture.'];

    private static function patchExisting(EntityManagerInterface $em, Module $module): void
    {
        $orderForm = $em->getRepository(ModuleView::class)->findOneBy(['module' => $module, 'viewType' => 'form', 'resource' => 'sales-orders']);
        if ($orderForm) {
            $schema = $orderForm->getSchema() ?? [];
            $names = array_column($schema['sections'][0]['fields'] ?? [], 'name');
            if (isset($schema['sections'][0]['fields']) && !in_array('taxRate', $names, true)) {
                $schema['sections'][0]['fields'][] = self::ORDER_TAX_FIELD;
                $orderForm->setSchema($schema);
            }
        }

        foreach (['quotes', 'sales-orders'] as $resource) {
            $detail = $em->getRepository(ModuleView::class)->findOneBy(['module' => $module, 'viewType' => 'details', 'resource' => $resource]);
            $actions = $detail?->getActions() ?? [];

            if ($detail && [] === array_filter($actions, static fn (array $a) => 'document' === ($a['type'] ?? null))) {
                $detail->setActions([self::pdfAction($resource), ...$actions]);
            }
        }

        // Kanban des opportunités, retrouvé aussi par son endpoint : les bases
        // des premières versions l'enregistraient sans ressource.
        foreach ($em->getRepository(ModuleView::class)->findBy(['module' => $module, 'viewType' => 'kanban']) as $kanban) {
            if ('opportunities' !== $kanban->getResource() && !str_starts_with((string) $kanban->getEndpoint(), '/api/crm/opportunities')) {
                continue;
            }
            $schema = $kanban->getSchema() ?? [];
            if (isset($schema['kanban']) && empty($schema['kanban']['movable'])) {
                $schema['kanban']['movable'] = true;
                $kanban->setSchema($schema);
            }
            if (null === $kanban->getResource()) {
                $kanban->setResource('opportunities');
            }
        }

        // Commande client : chaque action n'apparaît que dans les états où le
        // serveur l'accepte (SalesOrderController::TRANSITIONS).
        $states = ['confirm' => ['draft'], 'process' => ['confirmed'], 'ship' => ['confirmed', 'processing'], 'deliver' => ['shipped'], 'cancel' => ['draft', 'confirmed', 'processing'], 'draft' => ['cancelled']];
        $orderDetail = $em->getRepository(ModuleView::class)->findOneBy(['module' => $module, 'viewType' => 'details', 'resource' => 'sales-orders']);
        if ($orderDetail) {
            $schema = $orderDetail->getSchema() ?? [];
            foreach ($schema['sections'] ?? [] as $i => $section) {
                // Lignes modifiables seulement en brouillon (le serveur refuse ensuite).
                if ('collection' === ($section['type'] ?? null) && 'items' === ($section['source'] ?? null)) {
                    $schema['sections'][$i]['editableWhen'] = ['status' => ['draft']];
                }
                foreach ($section['actions'] ?? [] as $j => $action) {
                    if (preg_match('#^/api/sales-orders/\{id\}/(\w+)$#', (string) ($action['endpoint'] ?? ''), $m) && isset($states[$m[1]]) && !isset($action['visibleWhen'])) {
                        $schema['sections'][$i]['actions'][$j]['visibleWhen'] = ['status' => $states[$m[1]]];
                    }
                }
            }
            $orderDetail->setSchema($schema);
        }

        // Étape des opportunités : la liste déroulante du formulaire attendait
        // des options et restait vide avec un endpoint. L'énumération donne
        // les étapes traduites (Prospection, Qualification…).
        foreach ($em->getRepository(ModuleView::class)->findBy(['module' => $module, 'resource' => 'opportunities']) as $view) {
            $schema = $view->getSchema() ?? [];
            $fixedSchema = self::stageAsEnum($schema);
            if ($fixedSchema !== $schema) {
                $view->setSchema($fixedSchema);
            }
            $filters = $view->getFilters() ?? [];
            $fixedFilters = self::stageAsEnum($filters);
            if ($fixedFilters !== $filters) {
                $view->setFilters($fixedFilters);
            }
        }

        $em->flush();
    }

    /** Remplace, à toute profondeur, l'endpoint des étapes d'un champ « stage » par l'énumération. */
    private static function stageAsEnum(array $node): array
    {
        if ('stage' === ($node['name'] ?? null) && 'select' === ($node['type'] ?? null) && isset($node['endpoint'])) {
            unset($node['endpoint']);
            $node['enum'] = 'opportunity_stage';
            if (!empty($node['required'])) {
                $node['default'] ??= 'prospecting';
            }
        }
        foreach ($node as $key => $value) {
            if (is_array($value)) {
                $node[$key] = self::stageAsEnum($value);
            }
        }

        return $node;
    }
}
