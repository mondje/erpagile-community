<?php

declare(strict_types=1);

namespace App\Tests\Functional\Crm;

// Contrat de navigation de TOUS les modules installés (le dossier Crm est historique).

use App\Tests\Functional\ApiTestCase;

/**
 * Contrat entre le lanceur, le menu, les descripteurs de vues et les endpoints.
 *
 * Le moteur frontend ne connaît rien du métier : il suit ce que le backend
 * décrit. Une application sans vue liste, une entrée de menu vers une ressource
 * sans vue, un descripteur qui pointe vers un endpoint absent ou une colonne qui
 * nomme un champ inexistant produisent une page morte, sans erreur côté serveur.
 * Ces tests ferment cet angle mort.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class DescriptorContractTest extends ApiTestCase
{
    /** Écrans du socle frontend, hors moteur de vues (pas de descripteur attendu). */
    private const FRONTEND_PAGES = ['/admin/apps', '/admin/devices', '/admin/maintenance', '/admin/schedule', '/admin/api', '/admin/import', '/accounting/bank-reconciliation', '/accounting/reconciliation', '/payroll/simulation', '/restaurant/pos', '/restaurant/kitchen', '/retail/checkout', '/ticketing/sell', '/ticketing/gate', '/pharmacy/counter', '/pharmacy/reorder', '/pharmacy/receive', '/discuss', '/agenda', '/documents'];

    /** Route de menu → [module, ressource, type de vue]. */
    private static function target(string $route): array
    {
        $path = parse_url($route, PHP_URL_PATH) ?: $route;
        $segments = array_values(array_filter(explode('/', $path)));
        $resource = $segments[1] ?? '';

        // /accounting/reports/balance-sheet → vue report de la ressource balance-sheet.
        if ('reports' === $resource) {
            return [$segments[0] ?? '', $segments[2] ?? '', 'report'];
        }

        return [$segments[0] ?? '', $resource, 'dashboard' === $resource ? 'dashboard' : ($segments[2] ?? 'list')];
    }

    /** Ressources CRM et leur endpoint de collection, pour obtenir un identifiant réel. */
    private const COLLECTIONS = [
        'customers' => '/api/customers',
        'contacts' => '/api/contacts',
        'campaigns' => '/api/campaigns',
        'products' => '/api/products',
        'product-categories' => '/api/products/categories',
        'quotes' => '/api/quotes',
        'sales-orders' => '/api/sales-orders',
        'leads' => '/api/crm/leads',
        'opportunities' => '/api/crm/opportunities',
        'email-templates' => '/api/crm/email-templates',
        'users' => '/api/users',
        'departments' => '/api/departments',
    ];

    /**
     * @return list<array{code: string, module: string, resource: string}>
     */
    private function launcherApps(): array
    {
        $this->request('GET', '/api/apps');
        $this->assertStatus(200, 'Lanceur');

        $apps = $this->json();
        self::assertIsArray($apps);
        self::assertNotEmpty($apps, 'Le lanceur ne doit pas être vide.');

        $apps = array_filter($apps, static fn (array $app) => !in_array((string) $app['route'], self::FRONTEND_PAGES, true));

        return array_values(array_map(static function (array $app): array {
            $segments = array_values(array_filter(explode('/', (string) $app['route'])));

            return [
                'code' => (string) $app['code'],
                'module' => (string) $app['module']['code'],
                'resource' => $segments[1] ?? '',
            ];
        }, $apps));
    }

    /**
     * Types de vue attendus pour une application : liste et fiche toujours, formulaire
     * seulement si la liste propose la création (les bulletins de paie naissent
     * d'une campagne, jamais d'un formulaire).
     *
     * @return list<string>
     */
    private function expectedViewTypes(string $module, string $resource): array
    {
        $this->request('GET', sprintf('/api/modules/%s/views/list?resource=%s', $module, $resource));
        $actions = 200 === $this->status() ? ($this->json()['actions'] ?? []) : [];
        $creatable = [] !== array_filter($actions, static fn ($a) => 'create' === ($a['type'] ?? null));

        return $creatable ? ['list', 'form', 'detail'] : ['list', 'detail'];
    }

    public function testChaqueApplicationDuLanceurEstNavigable(): void
    {
        foreach ($this->launcherApps() as $app) {
            foreach ($this->expectedViewTypes($app['module'], $app['resource']) as $type) {
                $this->request('GET', sprintf(
                    '/api/modules/%s/views/%s?resource=%s',
                    $app['module'],
                    $type,
                    $app['resource']
                ));

                $this->assertStatus(200, sprintf(
                    'Application "%s" : vue %s introuvable',
                    $app['code'],
                    $type
                ));
            }
        }
    }

    /**
     * Chaque entrée de menu doit mener à une ressource qui a une vue.
     *
     * Un menu est la porte d'entrée principale : une entrée qui pointe vers une
     * ressource sans descripteur affiche « Vue non trouvée », et rien n'indique
     * à l'utilisateur que c'est le menu qui ment. Inversement, une ressource
     * navigable absente du menu est invisible — c'est ce qui est arrivé aux sept
     * applications ajoutées après la dernière rédaction du menu.
     */
    public function testChaqueEntreeDeMenuMeneAUneVueExistante(): void
    {
        foreach (array_keys(self::modules()) as $moduleCode) {
            $this->request('GET', sprintf('/api/modules/%s/menus', $moduleCode));
            $this->assertStatus(200, sprintf('Menu du module %s', $moduleCode));

            $routes = [];
            $this->collectMenuRoutes($this->json() ?? [], $routes);

            self::assertNotEmpty($routes, sprintf('Le menu de "%s" ne doit pas être vide.', $moduleCode));

            foreach ($routes as $code => $route) {
                // /crm/opportunities/kanban → ressource opportunities, vue kanban ;
                // /crm/opportunities?filter=mine → vue liste ; /hr/dashboard → tableau de bord.
                if (in_array($route, self::FRONTEND_PAGES, true)) {
                    continue;
                }

                [$targetModule, $resource, $viewType] = self::target($route);

                self::assertNotSame('', $resource, sprintf('L\'entrée de menu "%s" (%s) ne nomme aucune ressource.', $code, $route));

                $this->request('GET', sprintf(
                    '/api/modules/%s/views/%s?resource=%s',
                    $targetModule,
                    $viewType,
                    $resource
                ));

                $this->assertStatus(200, sprintf(
                    'Entrée de menu "%s" → %s : aucune vue %s pour la ressource "%s"',
                    $code,
                    $route,
                    $viewType,
                    $resource
                ));
            }
        }
    }

    /**
     * Toute ressource navigable doit être atteignable depuis le menu.
     *
     * Le lanceur et le menu sont deux chemins vers la même ressource et doivent
     * rester alignés : une application présente dans le lanceur mais absente du
     * menu n'est trouvable qu'en devinant son URL.
     */
    public function testToutesLesApplicationsDuLanceurSontDansLeMenu(): void
    {
        $menuResources = [];

        foreach (array_keys(self::modules()) as $moduleCode) {
            $this->request('GET', sprintf('/api/modules/%s/menus', $moduleCode));
            $this->assertStatus(200, sprintf('Menu du module %s', $moduleCode));

            $routes = [];
            $this->collectMenuRoutes($this->json() ?? [], $routes);

            foreach ($routes as $route) {
                $path = parse_url($route, PHP_URL_PATH) ?: $route;
                $segments = array_values(array_filter(explode('/', $path)));

                if (isset($segments[1])) {
                    $menuResources[$segments[0].'/'.$segments[1]] = true;
                }
            }
        }

        $missing = [];

        foreach ($this->launcherApps() as $app) {
            $key = $app['module'].'/'.$app['resource'];

            if (!isset($menuResources[$key])) {
                $missing[] = sprintf('%s (%s)', $app['code'], $key);
            }
        }

        self::assertSame(
            [],
            $missing,
            "Applications du lanceur absentes du menu de leur module :\n  - ".implode("\n  - ", $missing)
        );
    }

    /**
     * @param array<mixed>          $nodes
     * @param array<string, string> $found code de menu => route
     */
    private function collectMenuRoutes(array $nodes, array &$found): void
    {
        foreach ($nodes as $node) {
            if (!is_array($node)) {
                continue;
            }

            if (isset($node['route']) && is_string($node['route']) && '' !== $node['route']) {
                $found[(string) ($node['code'] ?? $node['route'])] = $node['route'];
            }

            if (isset($node['children']) && is_array($node['children'])) {
                $this->collectMenuRoutes($node['children'], $found);
            }
        }
    }

    /**
     * Chaque endpoint référencé par un descripteur doit répondre.
     *
     * Les endpoints paramétrés (`/api/customers/{id}/360`) sont résolus avec un
     * identifiant réel au lieu d'être sautés : c'est précisément en les sautant
     * que la version précédente de ce test laissait passer six fiches sur dix,
     * toutes en 404. Un champ de relation pointant vers une route absente reste
     * vide sans erreur visible.
     */
    public function testChaqueEndpointDeDescripteurRepond(): void
    {
        $endpoints = [];

        foreach ($this->launcherApps() as $app) {
            foreach ($this->expectedViewTypes($app['module'], $app['resource']) as $type) {
                $this->request('GET', sprintf(
                    '/api/modules/%s/views/%s?resource=%s',
                    $app['module'],
                    $type,
                    $app['resource']
                ));
                $this->assertStatus(200, sprintf('Descripteur %s de "%s"', $type, $app['code']));

                $descriptor = $this->json() ?? [];
                $recordId = $this->recordId($app['resource']);

                // L'endpoint racine désigne l'enregistrement : il se résout avec
                // l'identifiant. Les endpoints imbriqués sont soit des
                // collections lues telles quelles (champs de relation, colonnes
                // kanban), soit des gabarits liés à l'enregistrement courant
                // (sections d'une fiche). Les confondre reviendrait à demander
                // /api/customers/{id-d-un-devis}.
                $root = (string) ($descriptor['endpoint'] ?? '');

                if ('' !== $root) {
                    $endpoints[$this->resolveEndpoint($root, $recordId)] = $root;
                }

                $nested = [];
                $this->collectEndpoints($descriptor['schema'] ?? [], $nested);
                $this->collectEndpoints($descriptor['filters'] ?? [], $nested);

                foreach ($nested as $endpoint) {
                    $url = str_contains($endpoint, '{')
                        ? $this->resolveEndpoint($endpoint, $recordId)
                        : $endpoint;

                    $endpoints[$url] = $endpoint;
                }
            }
        }

        self::assertNotEmpty($endpoints, 'Les descripteurs doivent référencer des endpoints.');

        foreach ($endpoints as $url => $declared) {
            // Un gabarit non résolu signale une ressource sans enregistrement :
            // le test ne peut rien conclure, il ne doit pas inventer d'identifiant.
            if (str_contains($url, '{')) {
                continue;
            }

            $this->request('GET', $url);
            self::assertSame(
                200,
                $this->status(),
                sprintf(
                    'L\'endpoint "%s" (déclaré "%s") répond %d. Concaténer un identifiant '
                    .'à un gabarit produit une URL sans route, et la fiche reste en erreur.',
                    $url,
                    $declared,
                    $this->status()
                )
            );
        }
    }

    /**
     * Chaque transition métier doit viser une route qui répond.
     *
     * Vingt-et-une actions ne déclaraient ni endpoint ni méthode : leurs boutons
     * s'affichaient et ne pouvaient rien faire, puisque le moteur n'avait aucun
     * moyen de deviner la cible. Envoyer un devis, l'accepter, confirmer puis
     * expédier une commande — tout le cycle commercial était injoignable depuis
     * l'écran alors que le serveur le servait.
     */
    /**
     * L'endpoint d'écriture d'une fiche détail doit accepter DELETE.
     *
     * `endpoint` sert parfois une vue enrichie qui n'existe qu'en GET — la
     * fiche 360 d'un client, par exemple. Le moteur frontend le réutilisait
     * pour la suppression et recevait 405 : DELETE sur /api/customers/{id}/360
     * n'existe pas, seul /api/customers/{id} l'accepte. `recordEndpoint` est le
     * contrat qui distingue les deux ; ce test exécute la vraie suppression,
     * sur un enregistrement jetable créé pour l'occasion, plutôt que de
     * supposer qu'une route existe.
     *
     * ResourceCrudTest supprime déjà chaque ressource, mais sur l'endpoint
     * racine qu'il connaît à l'avance — jamais sur celui que le descripteur
     * expose réellement. C'est précisément ce qui laissait passer ce défaut.
     */
    public function testLendpointDecritureDuneFicheAccepteLaSuppression(): void
    {
        $checked = 0;

        foreach ($this->launcherApps() as $app) {
            $this->request('GET', sprintf(
                '/api/modules/%s/views/detail?resource=%s',
                $app['module'],
                $app['resource']
            ));

            if (200 !== $this->status()) {
                continue;
            }

            $descriptor = $this->json() ?? [];

            // Une vue dérivée d'une liste (derivedFrom: 'list') expose déjà
            // l'endpoint racine de la ressource — canonique par construction.
            // Seules les vues déclarées avec un endpoint distinct méritent
            // d'être vérifiées ici.
            if (isset($descriptor['derivedFrom'])) {
                continue;
            }

            $writeEndpoint = $descriptor['schema']['recordEndpoint'] ?? $descriptor['endpoint'] ?? null;

            if (null === $writeEndpoint) {
                continue;
            }

            $id = $this->createSample($app['resource']);

            if (null === $id) {
                continue;
            }

            ++$checked;

            $this->request('DELETE', $this->resolveEndpoint((string) $writeEndpoint, $id));

            self::assertNotContains($this->status(), [404, 405], sprintf(
                '%s : DELETE %s répond %d. Ce n\'est pas l\'URL REST canonique de '
                .'l\'enregistrement — declarez schema.recordEndpoint si `endpoint` '
                .'sert une vue enrichie.',
                $app['code'],
                $writeEndpoint,
                $this->status()
            ));
        }

        self::assertGreaterThan(0, $checked, 'Aucune fiche détail à endpoint propre examinée.');
    }

    public function testChaqueActionViseUneRouteQuiRepond(): void
    {
        $checked = 0;

        foreach ($this->launcherApps() as $app) {
            foreach (['list', 'detail', 'form'] as $type) {
                $this->request('GET', sprintf(
                    '/api/modules/%s/views/%s?resource=%s',
                    $app['module'],
                    $type,
                    $app['resource']
                ));

                if (200 !== $this->status()) {
                    continue;
                }

                $descriptor = $this->json() ?? [];
                $actions = $descriptor['actions'] ?? [];

                foreach ($descriptor['schema']['sections'] ?? [] as $section) {
                    $actions = array_merge($actions, $section['actions'] ?? []);
                }

                foreach ($actions as $action) {
                    if ('action' !== ($action['type'] ?? null)) {
                        continue;
                    }

                    ++$checked;

                    self::assertNotEmpty($action['endpoint'] ?? null, sprintf(
                        'Action "%s" de "%s" : sans endpoint, son bouton ne peut rien appeler.',
                        $action['label'] ?? '?',
                        $app['code']
                    ));

                    $recordId = $this->recordId($app['resource']);

                    if (null === $recordId) {
                        continue;
                    }

                    $this->request(
                        $action['method'] ?? 'POST',
                        $this->resolveEndpoint((string) $action['endpoint'], $recordId)
                    );

                    // Une transition refusée par l'état courant répond 4xx, ce
                    // qui prouve que la route existe. Seule une 404 ou une 405
                    // signale une cible qui n'est pas servie.
                    self::assertNotContains($this->status(), [404, 405], sprintf(
                        'Action "%s" de "%s" : %s %s répond %d — la route n\'existe pas.',
                        $action['label'] ?? '?',
                        $app['code'],
                        $action['method'] ?? 'POST',
                        $action['endpoint'],
                        $this->status()
                    ));
                }
            }
        }

        self::assertGreaterThan(0, $checked, 'Aucune transition métier examinée.');
    }

    /**
     * Les sections d'une fiche doivent lire la charge utile qu'elles reçoivent.
     *
     * Un descripteur qui nomme `name`, `email`, `phone`… alors que la réponse
     * imbrique le client sous `customer` affiche onze champs vides, sans aucune
     * erreur. La vérification se fait section par section : une section dont
     * *aucun* chemin ne trouve sa racine dans la réponse lit une structure qui
     * n'est pas celle servie.
     *
     * Le seuil est celui-là, et pas « chaque chemin doit résoudre », parce que
     * `skip_null_values` retire les champs nuls de la réponse : exiger chaque
     * chemin ferait échouer un enregistrement dont un champ facultatif est vide.
     * En contrepartie, une faute de frappe sur un seul champ d'une section par
     * ailleurs correcte échappe à ce test.
     */
    public function testLesChampsDuneFicheExistentDansSaChargeUtile(): void
    {
        foreach ($this->launcherApps() as $app) {
            $recordId = $this->recordId($app['resource']);

            if (null === $recordId) {
                continue;
            }

            $this->request('GET', sprintf(
                '/api/modules/%s/views/detail?resource=%s',
                $app['module'],
                $app['resource']
            ));
            $this->assertStatus(200, sprintf('Descripteur détail de "%s"', $app['code']));

            $descriptor = $this->json() ?? [];
            $this->request('GET', $this->resolveEndpoint((string) $descriptor['endpoint'], $recordId));
            $this->assertStatus(200, sprintf('Fiche de "%s"', $app['code']));

            $record = $this->json() ?? [];

            foreach ($descriptor['schema']['sections'] ?? [] as $section) {
                if (!isset($section['source'])) {
                    continue;
                }

                self::assertArrayHasKey(
                    explode('.', (string) $section['source'])[0],
                    $record,
                    sprintf(
                        'Fiche "%s", section "%s" : la source "%s" est absente de la réponse de %s '
                        .'(clés : %s). La section resterait vide.',
                        $app['code'],
                        $section['label'] ?? '?',
                        $section['source'],
                        $descriptor['endpoint'],
                        implode(', ', array_keys($record))
                    )
                );
            }

            foreach ($this->inlineFieldPaths($descriptor['schema'] ?? []) as $section => $paths) {
                if ([] === $paths) {
                    continue;
                }

                $resolved = array_filter(
                    $paths,
                    static fn (string $path): bool => array_key_exists(explode('.', $path)[0], $record)
                );

                self::assertNotEmpty($resolved, sprintf(
                    'Fiche "%s", section "%s" : aucun de ses %d champs (%s) ne trouve sa racine '
                    ."dans la réponse de %s, dont les clés sont : %s.\n"
                    .'La section lit une structure différente de celle servie : tous ses champs sont vides.',
                    $app['code'],
                    $section,
                    count($paths),
                    implode(', ', $paths),
                    $descriptor['endpoint'],
                    implode(', ', array_keys($record))
                ));
            }
        }
    }

    /**
     * Chemins des champs lus directement dans le corps de la fiche, groupés par
     * section. Les sections qui ont leur propre endpoint lisent une autre charge
     * utile et sont donc exclues.
     *
     * @param array<mixed> $schema
     *
     * @return array<string, list<string>>
     */
    private function inlineFieldPaths(array $schema): array
    {
        $groups = [];

        foreach ($schema['sections'] ?? [] as $index => $section) {
            // Une section à endpoint ou à source lit une autre charge utile :
            // ses champs nomment les colonnes d'une ligne, pas la fiche.
            if (isset($section['endpoint']) || isset($section['source'])) {
                continue;
            }

            $fields = 'chart' === ($section['type'] ?? null)
                ? ($section['data'] ?? [])
                : ($section['fields'] ?? []);

            $label = (string) ($section['label'] ?? 'section '.$index);

            foreach ($fields as $field) {
                $groups[$label][] = (string) $field['name'];
            }
        }

        foreach ($schema['columns'] ?? [] as $column) {
            $groups['colonnes'][] = (string) $column['name'];
        }

        return $groups;
    }

    /**
     * Résout un gabarit d'endpoint comme le fait le moteur frontend
     * (voir resolveEndpoint dans src/engine/views/viewUtils.ts).
     */
    private function resolveEndpoint(string $endpoint, ?string $recordId): string
    {
        if (null === $recordId) {
            return $endpoint;
        }

        return preg_match('/\{[A-Za-z_]\w*\}/', $endpoint)
            ? preg_replace('/\{[A-Za-z_]\w*\}/', $recordId, $endpoint)
            : $endpoint.'/'.$recordId;
    }

    /** @var array<string, string|null> identifiants déjà obtenus, par ressource */
    private array $sampleIds = [];

    /**
     * Identifiant d'un enregistrement de la ressource, créé au besoin.
     *
     * Sans cette création, les tests de contrat seraient verts par vacuité sur
     * une base de test vide : ils sauteraient toute ressource sans donnée, donc
     * exactement celles dont on veut vérifier la fiche.
     */
    private function recordId(string $resource): ?string
    {
        if (array_key_exists($resource, $this->sampleIds)) {
            return $this->sampleIds[$resource];
        }

        // Réserver l'entrée avant de descendre dans les dépendances évite une
        // récursion infinie si deux ressources se référencent.
        $this->sampleIds[$resource] = null;

        return $this->sampleIds[$resource] = $this->anyRecordId($resource) ?? $this->createSample($resource);
    }

    /**
     * Crée un enregistrement minimal viable pour une ressource, dépendances
     * comprises. Retourne null pour une ressource qu'on ne sait pas peupler.
     */
    private function createSample(string $resource): ?string
    {
        $collection = self::COLLECTIONS[$resource] ?? null;

        if (null === $collection) {
            return null;
        }

        $suffix = bin2hex(random_bytes(3));

        $payload = match ($resource) {
            'customers' => ['name' => 'Contrat Client '.$suffix, 'type' => 'company', 'email' => sprintf('contrat-client-%s@tests.local', $suffix)],
            'contacts' => ['customerId' => $this->recordId('customers'), 'firstName' => 'Contrat', 'lastName' => 'Contact '.$suffix, 'email' => sprintf('contrat-contact-%s@tests.local', $suffix)],
            'leads' => ['firstName' => 'Contrat', 'lastName' => 'Prospect '.$suffix, 'email' => sprintf('contrat-lead-%s@tests.local', $suffix), 'status' => 'new'],
            'product-categories' => ['name' => 'Contrat Catégorie '.$suffix],
            'products' => ['name' => 'Contrat Produit '.$suffix, 'sku' => 'CTR-'.$suffix, 'price' => 100000, 'currency' => 'XOF', 'categoryId' => $this->recordId('product-categories')],
            'email-templates' => ['name' => 'Contrat Modèle '.$suffix, 'subject' => 'Objet de contrat', 'body' => 'Corps de contrat'],
            'campaigns' => ['name' => 'Contrat Campagne '.$suffix, 'startDate' => '2026-10-01', 'emailTemplateId' => $this->recordId('email-templates')],
            'opportunities' => [
                'title' => 'Contrat Opportunité '.$suffix,
                'customerId' => $this->recordId('customers'),
                'contactId' => $this->recordId('contacts'),
                'estimatedValue' => 500000,
                'currency' => 'XOF',
                'stage' => 'qualification',
                'status' => 'open',
                'probability' => 40,
            ],
            'quotes', 'sales-orders' => [
                'customerId' => $this->recordId('customers'),
                'contactId' => $this->recordId('contacts'),
                'currency' => 'XOF',
            ],
            'departments' => ['name' => 'Contrat Département '.$suffix, 'managerId' => $this->admin->getId()],
            default => null,
        };

        if (null === $payload) {
            return null;
        }

        return $this->createRecord($collection, $payload);
    }

    /** Identifiant d'un enregistrement quelconque d'une ressource, ou null si vide. */
    private function anyRecordId(string $resource): ?string
    {
        $collection = self::COLLECTIONS[$resource] ?? null;

        if (null === $collection) {
            return null;
        }

        $this->request('GET', $collection);

        if (200 !== $this->status()) {
            return null;
        }

        $body = $this->json();
        $rows = $body['data'] ?? $body;

        if (!is_array($rows) || [] === $rows || !isset($rows[0]['id'])) {
            return null;
        }

        return (string) $rows[0]['id'];
    }

    /**
     * Collecte récursivement les clés `endpoint` et `groupEndpoint` d'un descripteur.
     *
     * @param array<mixed> $node
     * @param list<string> $found
     */
    private function collectEndpoints(array $node, array &$found): void
    {
        foreach ($node as $key => $value) {
            if (is_array($value)) {
                // Les endpoints d'actions sont des transitions, déclarées avec
                // leur propre méthode : les interroger en GET donnerait 405.
                // testChaqueActionViseUneRouteQuiRepond les couvre.
                if ('actions' !== $key) {
                    $this->collectEndpoints($value, $found);
                }
                continue;
            }

            if (in_array($key, ['endpoint', 'groupEndpoint'], true) && is_string($value) && str_starts_with($value, '/api/')) {
                $found[] = $value;
            }
        }
    }

    public function testLesVuesKanbanDeclarentUneConfigurationExploitable(): void
    {
        $this->request('GET', '/api/modules/crm/views/kanban?resource=opportunities');
        $this->assertStatus(200, 'Vue kanban des opportunités');

        $schema = $this->json()['schema'] ?? [];
        // Les seeders écrivent la configuration à plat ; le moteur accepte aussi
        // schema.kanban. On vérifie la forme réellement servie.
        $config = $schema['kanban'] ?? $schema;

        self::assertNotEmpty($config['groupBy'] ?? null, 'Un kanban sans groupBy n\'a pas de colonnes.');
        self::assertNotEmpty($config['card']['title'] ?? null, 'Une carte sans titre est illisible.');
    }

    /**
     * Tout tableau kanban est déplaçable. Un statut tenu par un circuit de
     * validation (congé, bon de commande) déclare ses transitions par colonne
     * (`moves`) : chacune doit viser une route existante, et seules des valeurs
     * de l'énumération servent de colonnes.
     */
    public function testToutKanbanEstDeplacableEtSesTransitionsExistent(): void
    {
        $router = static::getContainer()->get('router');
        $boards = 0;
        foreach (array_keys(self::modules()) as $moduleCode) {
            $this->request('GET', "/api/modules/{$moduleCode}/views");
            foreach ($this->json() ?? [] as $view) {
                if ('kanban' !== ($view['type'] ?? null)) {
                    continue;
                }
                ++$boards;
                $config = $view['schema']['kanban'] ?? [];
                $label = "{$moduleCode}/{$view['resource']}";
                self::assertTrue($config['movable'] ?? false, "Kanban {$label} non déplaçable");

                foreach ($config['moves'] ?? [] as $column => $endpoint) {
                    if (isset($config['options'])) {
                        self::assertArrayHasKey($column, $config['options'], "{$label} : colonne {$column} hors énumération");
                    }
                    $path = str_replace('{id}', '01a0f957-b2b7-7b11-821b-62d85f9e2a5b', (string) $endpoint);
                    try {
                        $router->getContext()->setMethod('POST');
                        $match = $router->match($path);
                    } catch (\Throwable) {
                        $match = null;
                    }
                    self::assertNotNull($match, "{$label} : transition {$column} sans route ({$endpoint})");
                }
            }
        }
        self::assertGreaterThanOrEqual(6, $boards, 'Tableaux kanban des modules');
    }

    /**
     * Les tonalités de pastille doivent appartenir au vocabulaire du moteur.
     *
     * Une tonalité inconnue (`primary`, `secondary`, ou un nom d'icône) produit
     * une classe CSS qui n'existe pas : la pastille s'affiche sans fond ni
     * couleur, illisible et sans aucune erreur.
     */
    public function testLesTonalitesDePastilleSontConnuesDuMoteur(): void
    {
        $known = ['success', 'warning', 'danger', 'info', 'neutral', 'accent'];
        $unknown = [];

        foreach ($this->launcherApps() as $app) {
            foreach (['list', 'form', 'detail', 'kanban'] as $type) {
                $this->request('GET', sprintf(
                    '/api/modules/%s/views/%s?resource=%s',
                    $app['module'],
                    $type,
                    $app['resource']
                ));

                if (200 !== $this->status()) {
                    continue;
                }

                $this->collectBadgeTones($this->json() ?? [], $known, $app['code'], $unknown);
            }
        }

        self::assertSame([], array_values(array_unique($unknown)), sprintf(
            'Tonalités inconnues du moteur : %s. Vocabulaire admis : %s.',
            implode(', ', array_unique($unknown)),
            implode(', ', $known)
        ));
    }

    /**
     * @param array<mixed> $node
     * @param list<string> $known
     * @param list<string> $unknown
     */
    private function collectBadgeTones(array $node, array $known, string $context, array &$unknown): void
    {
        foreach ($node as $key => $value) {
            if ('badgeMap' === $key && is_array($value)) {
                foreach ($value as $state => $tone) {
                    if (is_string($tone) && !in_array($tone, $known, true)) {
                        $unknown[] = sprintf('%s: %s => %s', $context, $state, $tone);
                    }
                }
                continue;
            }

            if (is_array($value)) {
                $this->collectBadgeTones($value, $known, $context, $unknown);
            }
        }
    }

    /**
     * Une bande de chiffres clés doit être lisible de bout en bout.
     *
     * Elle a trois façons de tomber en panne silencieusement : son endpoint
     * n'existe pas, il existe mais ne répond pas, ou il répond et ne contient
     * aucun des chemins déclarés. Dans les trois cas la liste s'affiche
     * normalement et les chiffres manquent — c'est exactement le genre de défaut
     * que le moteur ne peut pas signaler, puisqu'il ne fait que suivre ce qu'on
     * lui décrit.
     *
     * Ce test est écrit avant que les onze autres ressources aient leur bande :
     * c'est lui qui rendra leur ajout sûr.
     */
    public function testLesBandesDeChiffresClesSontExploitables(): void
    {
        $checked = 0;

        foreach ($this->launcherApps() as $app) {
            $this->request('GET', sprintf(
                '/api/modules/%s/views/list?resource=%s',
                $app['module'],
                $app['resource']
            ));

            if (200 !== $this->status()) {
                continue;
            }

            $metrics = ($this->json()['schema'] ?? [])['metrics'] ?? null;

            if (null === $metrics) {
                continue;
            }

            self::assertNotEmpty(
                $metrics['endpoint'] ?? null,
                sprintf('Bande de "%s" : un endpoint est requis.', $app['code'])
            );
            self::assertNotEmpty(
                $metrics['items'] ?? null,
                sprintf('Bande de "%s" : une bande sans chiffre n\'a pas de raison d\'être.', $app['code'])
            );

            $this->request('GET', (string) $metrics['endpoint']);
            $this->assertStatus(200, sprintf(
                'Bande de "%s" : son endpoint %s ne répond pas',
                $app['code'],
                $metrics['endpoint']
            ));

            $payload = $this->json() ?? [];
            $missing = [];

            foreach ($metrics['items'] as $item) {
                self::assertNotEmpty($item['label'] ?? null, sprintf(
                    'Bande de "%s" : le chiffre "%s" n\'a pas de libellé.',
                    $app['code'],
                    $item['name'] ?? '?'
                ));

                if (null === $this->readPath($payload, (string) $item['name'])) {
                    $missing[] = (string) $item['name'];
                }

                ++$checked;
            }

            self::assertSame([], $missing, sprintf(
                'Bande de "%s" : %s absent(s) de la réponse de %s (clés : %s). '
                .'Ces chiffres resteraient vides.',
                $app['code'],
                implode(', ', $missing),
                $metrics['endpoint'],
                implode(', ', array_keys($payload))
            ));
        }

        // Sans ce garde-fou, le jour où plus aucune vue ne déclare de bande,
        // ce test resterait vert au lieu de signaler la disparition.
        self::assertGreaterThan(0, $checked, 'Aucune bande de chiffres clés examinée.');
    }

    /**
     * Lit un chemin pointé dans une réponse, comme le fait readPath côté moteur.
     *
     * @param array<mixed> $payload
     */
    private function readPath(array $payload, string $path): mixed
    {
        $current = $payload;

        foreach (explode('.', $path) as $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                return null;
            }

            $current = $current[$segment];
        }

        return $current;
    }

    /**
     * Aucun champ à valeurs fixes ne doit laisser passer une valeur brute.
     *
     * Le moteur frontend n'affiche que ce que le serveur décrit. Sans libellé,
     * il rendait la valeur brute lisible tant bien que mal — « Prospecting » au
     * lieu de « Prospection » —, un traitement qui ne traduit rien. Un champ à
     * pastille ou à choix doit donc porter ses libellés, ce que la clé `enum`
     * du descripteur obtient en les faisant traduire à la lecture.
     */
    public function testLesChampsAValeursFixesPortentLeursLibelles(): void
    {
        $raw = [];
        $examined = 0;

        foreach ($this->launcherApps() as $app) {
            foreach (['list', 'form', 'detail'] as $type) {
                $this->request('GET', sprintf(
                    '/api/modules/%s/views/%s?resource=%s',
                    $app['module'],
                    $type,
                    $app['resource']
                ));

                if (200 !== $this->status()) {
                    continue;
                }

                $descriptor = $this->json() ?? [];

                $examined += $this->collectUnlabelledChoices($descriptor['schema'] ?? [], $app['code'], $raw);
                $examined += $this->collectUnlabelledChoices($descriptor['filters'] ?? [], $app['code'], $raw);
            }
        }

        // Sans ce garde-fou, un descripteur qui perdrait tous ses champs à
        // valeurs fixes rendrait ce test vert au lieu de rouge.
        self::assertGreaterThan(10, $examined, 'Trop peu de champs à valeurs fixes examinés.');

        self::assertSame([], array_values(array_unique($raw)), sprintf(
            "Champs dont les valeurs arrivent sans libellé :\n  - %s\n"
            ."Déclarez 'enum' => '<nom>' dans le descripteur, ou fournissez 'options' "
            .'sous la forme valeur => libellé.',
            implode("\n  - ", array_unique($raw))
        ));
    }

    /**
     * Un champ à pastille ou à choix sans carte valeur => libellé exploitable.
     *
     * Une liste simple (['new', 'contacted']) ne porte pas de libellé : le
     * moteur afficherait la valeur elle-même.
     *
     * @param array<mixed> $node
     * @param list<string> $raw
     *
     * @return int nombre de champs à valeurs fixes rencontrés
     */
    private function collectUnlabelledChoices(array $node, string $context, array &$raw): int
    {
        $examined = 0;
        $type = $node['type'] ?? null;

        if (in_array($type, ['badge', 'select'], true) && isset($node['name'])) {
            ++$examined;
            $options = $node['options'] ?? null;
            $labelled = is_array($options) && [] !== $options && !array_is_list($options);

            // Un select alimenté par un endpoint tient ses libellés de la
            // réponse, pas du descripteur.
            if (!$labelled && !isset($node['endpoint'])) {
                $raw[] = sprintf('%s : %s (%s)', $context, $node['name'], $type);
            }
        }

        foreach ($node as $value) {
            if (is_array($value)) {
                $examined += $this->collectUnlabelledChoices($value, $context, $raw);
            }
        }

        return $examined;
    }

    /**
     * Les libellés doivent suivre la langue demandée.
     *
     * Ils étaient figés dans la base au moment du peuplement : corriger une
     * traduction obligeait à rejouer les seeders, et une instance servait la
     * même langue à tous.
     */
    public function testLesLibellesSuiventLaLangueDeLaRequete(): void
    {
        $byLocale = [];

        foreach (['fr', 'en'] as $locale) {
            $this->client->request(
                'GET',
                '/api/modules/crm/views/list?resource=opportunities',
                server: [
                    'HTTP_ACCEPT' => 'application/json',
                    'HTTP_ACCEPT_LANGUAGE' => $locale,
                    'HTTP_AUTHORIZATION' => 'Bearer '.$this->bearerToken(),
                ]
            );
            $this->assertStatus(200, sprintf('Descripteur en "%s"', $locale));

            foreach ($this->json()['schema']['columns'] ?? [] as $column) {
                if ('stage' === ($column['name'] ?? null)) {
                    $byLocale[$locale] = $column['options'] ?? [];
                }
            }
        }

        self::assertNotEmpty($byLocale['fr'] ?? [], 'La colonne "stage" doit porter ses libellés.');
        self::assertSame('Prospection', $byLocale['fr']['prospecting'] ?? null);
        self::assertSame('Prospecting', $byLocale['en']['prospecting'] ?? null);
        self::assertSame(
            array_keys($byLocale['fr']),
            array_keys($byLocale['en']),
            'Les deux langues doivent décrire les mêmes valeurs, dans le même ordre.'
        );
    }

    public function testUnePayloadInvalideEstRejeteeSansErreurServeur(): void
    {
        // Email manquant et type inconnu : le serveur doit répondre 4xx, pas 500.
        $this->request('POST', '/api/customers/create', ['type' => 'inconnu']);

        self::assertGreaterThanOrEqual(400, $this->status());
        self::assertLessThan(
            500,
            $this->status(),
            sprintf('Une saisie invalide doit produire une erreur de validation, pas une 500 (obtenu %d).', $this->status())
        );
    }

    public function testUneRessourceInexistanteRepond404(): void
    {
        $this->request('GET', '/api/customers/01a00000-0000-7000-8000-000000000000');

        self::assertSame(
            404,
            $this->status(),
            'Un identifiant inconnu doit donner 404 : une 500 ici masque la distinction entre absence et panne.'
        );
    }
}
