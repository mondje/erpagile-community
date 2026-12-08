<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Company;
use App\Entity\Module;
use App\Entity\ModuleApp;
use App\Entity\ModuleView;
use App\Entity\User;
use App\Shared\Enum\UserType;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Base des tests fonctionnels d'API.
 *
 * Fournit un client authentifié en administrateur, une société et les
 * descripteurs de vues des modules, puis des raccourcis pour les requêtes JSON.
 * Chaque test part d'une base au schéma connu (voir bin/prepare-test-db) et
 * nettoie ce qu'il a créé.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
abstract class ApiTestCase extends WebTestCase
{
    /**
     * Modules installés pour les tests : code => nom du dossier, dans l'ordre
     * des dépendances (un module après ceux qu'il requiert).
     */
    private const ALL_MODULES = [
        'admin' => 'Admin',
        'crm' => 'CRM',
        'hr' => 'HR',
        'inventory' => 'Inventory',
        'purchase' => 'Purchase',
        'accounting' => 'Accounting',
        'project' => 'Project',
        'payroll' => 'Payroll',
        'hotel' => 'Hotel',
        'pos' => 'Pos',
        'restaurant' => 'Restaurant',
        'retail' => 'Retail',
        'ticketing' => 'Ticketing',
        'pharmacy' => 'Pharmacy',
        'estate' => 'Estate',
        'discuss' => 'Discuss',
        'agenda' => 'Agenda',
        'documents' => 'Documents',
        'helpdesk' => 'Helpdesk',
        'manufacturing' => 'Manufacturing',
        'maintenance' => 'Maintenance',
    ];

    /**
     * Modules present on disk, in dependency order: the Community edition
     * ships without the Premium modules, and its test suite runs without them.
     *
     * @return array<string, string> code => folder
     */
    protected static function modules(): array
    {
        static $present = null;

        return $present ??= array_filter(self::ALL_MODULES, static fn (string $dir): bool => is_file(__DIR__.'/../../src/Modules/'.$dir.'/module.php'));
    }

    /** Is this module part of the edition under test? */
    protected static function hasModule(string $code): bool
    {
        return isset(self::modules()[$code]);
    }

    /** A module of the full edition that is not on disk here. */
    protected static function absentModule(string $code): bool
    {
        return isset(self::ALL_MODULES[$code]) && !self::hasModule($code);
    }

    /** Skips a test that needs Premium modules absent from the Community edition. */
    protected function requireModules(string ...$codes): void
    {
        foreach ($codes as $code) {
            if (!self::hasModule($code)) {
                self::markTestSkipped(sprintf('Module "%s" is not part of this edition.', $code));
            }
        }
    }

    protected KernelBrowser $client;
    protected EntityManagerInterface $em;
    protected Company $company;
    protected User $admin;
    private string $token;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $this->company = $this->ensureCompany();
        $this->admin = $this->ensureAdmin($this->company);
        $this->ensureModulesInstalled();

        // Le pare-feu de /api est sans état et attend un JWT : loginUser() pose
        // une session, que ce pare-feu ignore. On signe donc un vrai jeton et on
        // l'envoie sur chaque requête, comme le fait le frontend.
        $this->token = static::getContainer()
            ->get(JWTTokenManagerInterface::class)
            ->create($this->admin);
    }

    // ── Requêtes ────────────────────────────────────────────────────────────

    /**
     * @param array<string, mixed>|null $payload
     */
    protected function request(string $method, string $uri, ?array $payload = null): void
    {
        $this->client->request(
            $method,
            $uri,
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer '.$this->token,
            ],
            content: null === $payload ? null : json_encode($payload, JSON_THROW_ON_ERROR)
        );
    }

    /** Jeton signé pour ce test, quand une requête doit porter d'autres en-têtes. */
    protected function bearerToken(): string
    {
        return $this->token;
    }

    /**
     * Signe un jeton pour un autre utilisateur que l'administrateur.
     *
     * Toute la suite s'exécutait sous le compte administrateur, qui contourne
     * les contrôles de société : rien ne vérifiait donc qu'un utilisateur
     * restreint reste dans la sienne.
     */
    protected function tokenFor(User $user): string
    {
        return static::getContainer()->get(JWTTokenManagerInterface::class)->create($user);
    }

    /**
     * Requête émise avec un autre jeton que celui de l'administrateur.
     *
     * @param array<string, mixed>|null $payload
     */
    protected function requestAs(string $token, string $method, string $uri, ?array $payload = null): void
    {
        $this->client->request(
            $method,
            $uri,
            server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer '.$token,
            ],
            content: null === $payload ? null : json_encode($payload, JSON_THROW_ON_ERROR)
        );
    }

    /**
     * Corps de la dernière réponse, décodé. Null si le corps est vide (204).
     *
     * @return array<mixed>|null
     */
    protected function json(): ?array
    {
        $content = $this->client->getResponse()->getContent();

        if (false === $content || '' === trim((string) $content)) {
            return null;
        }

        $decoded = json_decode((string) $content, true);

        return is_array($decoded) ? $decoded : null;
    }

    protected function status(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }

    /**
     * Échoue avec le corps de la réponse en message : sans lui, un test rouge
     * n'indique que le code HTTP et oblige à rejouer la requête à la main.
     */
    protected function assertStatus(int $expected, string $context = ''): void
    {
        $actual = $this->status();

        if ($actual !== $expected) {
            self::fail(sprintf(
                "%s: attendu HTTP %d, obtenu %d.\nRéponse : %s",
                $context ?: 'Requête',
                $expected,
                $actual,
                substr(strip_tags((string) $this->client->getResponse()->getContent()), 0, 400)
            ));
        }

        self::assertSame($expected, $actual);
    }

    /**
     * Crée un enregistrement et retourne son identifiant.
     *
     * @param array<string, mixed> $payload
     */
    protected function createRecord(string $endpoint, array $payload): string
    {
        $this->request('POST', $endpoint.'/create', $payload);
        $this->assertStatus(201, sprintf('POST %s/create', $endpoint));

        $body = $this->json();
        self::assertIsArray($body);
        self::assertArrayHasKey('id', $body, 'La réponse de création doit porter un identifiant.');

        return (string) $body['id'];
    }

    protected function deleteRecord(string $endpoint, string $id): void
    {
        $this->request('DELETE', sprintf('%s/%s', $endpoint, $id));
    }

    // ── Données de référence ────────────────────────────────────────────────

    private function ensureCompany(): Company
    {
        // Toujours la même société d'un test à l'autre (findOneBy([]) sans tri en
        // rendait une au hasard dès qu'un test en avait créé d'autres).
        $repo = $this->em->getRepository(Company::class);
        $company = $repo->findOneBy(['name' => 'Société de test'], ['createdAt' => 'ASC']) ?? $repo->findOneBy([], ['createdAt' => 'ASC']);

        if (!$company) {
            $company = new Company();
            $company->setName('Société de test');
            $this->em->persist($company);
            $this->em->flush();
        }

        return $company;
    }

    private function ensureAdmin(Company $company): User
    {
        $email = 'admin.tests@example.com';
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);

        if (!$user) {
            $user = new User();
            $user
                ->setEmail($email)
                ->setUsername('admin_tests')
                ->setFirstName('Admin')
                ->setLastName('Tests')
                ->setUserType(UserType::ADMIN)
                ->setPassword('irrelevant-les-tests-utilisent-loginUser')
                ->setDefaultCompany($company);
            $user->addAuthorizedCompany($company);

            $this->em->persist($user);
            $this->em->flush();
        } elseif ((string) $user->getDefaultCompany()?->getId() !== (string) $company->getId() || !$user->isAuthorizedForCompany($company)) {
            // Un test précédent a pu changer la société par défaut de l'administrateur.
            $user->grantCompanyAccess($company, makeDefault: true);
            $this->em->flush();
        }

        return $user;
    }

    /**
     * Installe les modules et peuple leurs vues : les endpoints de descripteurs
     * (/api/modules/{code}/views/…) n'existent pas sans cette étape.
     */
    private function ensureModulesInstalled(): void
    {
        $repo = $this->em->getRepository(Module::class);
        $projectDir = static::getContainer()->getParameter('kernel.project_dir');

        foreach (self::modules() as $code => $dir) {
            $module = $repo->findOneBy(['code' => $code]);
            $manifest = require sprintf('%s/src/Modules/%s/module.php', $projectDir, $dir);

            if (!$module) {
                $module = new Module($manifest['code'], $manifest['name'] ?? ucfirst($code));
                $module
                    ->setVersion($manifest['version'] ?? '1.0.0')
                    ->setIcon($manifest['icon'] ?? null)
                    ->setRoute($manifest['route'] ?? null)
                    ->setDependencies($manifest['dependencies'] ?? []);
                $this->em->persist($module);
            }

            $module->setInstalled(true)->setEnabled(true)->setCore((bool) ($manifest['core'] ?? $manifest['module']['core'] ?? false));
        }

        $this->em->flush();

        // Essais gratuits relancés à chaque test : une base de test qui vieillit
        // ne doit pas faire passer les modules en lecture seule au bout de
        // 30 jours. Les tests de licence règlent eux-mêmes leur horloge.
        $this->em->getConnection()->executeStatement("DELETE FROM instance_settings WHERE setting_key LIKE 'trial_started:%' OR setting_key = 'license_last_seen'");

        // Les modules existent déjà (bin/prepare-test-db lance la découverte) :
        // c'est l'absence de vues qui indique une base à peupler.
        // Un module ajouté depuis (base de test préparée avant lui) est peuplé seul.
        $views = $this->em->getRepository(ModuleView::class);
        if (0 === $views->count([])) {
            $this->seedViewsMenusAndApps($projectDir, self::modules());
        } else {
            // Un module sans vue (Discussion, écran hors moteur) se reconnaît à ses menus.
            $menus = $this->em->getRepository(\App\Entity\Menu::class);
            $missing = array_filter(self::modules(), fn (string $dir, string $code): bool => 0 === $views->count(['module' => $repo->findOneBy(['code' => $code])])
                && 0 === $menus->count(['module' => $repo->findOneBy(['code' => $code])]), ARRAY_FILTER_USE_BOTH);
            if ([] !== $missing) {
                $this->seedViewsMenusAndApps($projectDir, $missing);
            }
        }
    }

    /**
     * Rejoue les seeders de vues et de menus, et peuple les applications depuis
     * les manifestes. Sans cette étape, /api/apps et les endpoints de
     * descripteurs répondent sur une base vide et les tests de contrat sont
     * vert par vacuité.
     */
    /** @param array<string, string> $modules code => dossier */
    private function seedViewsMenusAndApps(string $projectDir, array $modules): void
    {
        // Le vrai chemin d'installation : chaque Installer publie ses vues et
        // ses menus, et dote la société de test de ses données de référence
        // (plan comptable, journaux, entrepôt, types de congés…).
        foreach ($modules as $dir) {
            $class = sprintf('App\\Modules\\%s\\Installer\\Installer', $dir);
            if (class_exists($class)) {
                (new $class())->install($this->em);
            }
        }
        $this->em->flush();

        $repo = $this->em->getRepository(Module::class);

        foreach ($modules as $code => $dir) {
            $module = $repo->findOneBy(['code' => $code]);
            $manifest = require sprintf('%s/src/Modules/%s/module.php', $projectDir, $dir);

            foreach ($manifest['apps'] ?? [] as $config) {
                if ($this->em->getRepository(ModuleApp::class)->findOneBy(['module' => $module, 'code' => $config['code']])) {
                    continue;
                }
                $app = new ModuleApp($config['code'], $config['label']);
                $app
                    ->setIcon($config['icon'] ?? null)
                    ->setColor($config['color'] ?? null)
                    ->setDescription($config['description'] ?? null)
                    ->setRoute($config['route'] ?? null)
                    ->setPosition($config['position'] ?? null)
                    ->setEnabled(true)
                    ->setRequiredPermission($config['requiredPermission'] ?? null)
                    ->setRequiredAccessLevel($config['requiredAccessLevel'] ?? null)
                    ->setModule($module);

                $this->em->persist($app);
            }
        }

        $this->em->flush();
    }
}
