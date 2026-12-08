<?php

namespace App\Controller;

use App\Core\License\LicenseRegistry;
use App\Core\Module\CacheReset;
use App\Core\Module\MarketplaceClient;
use App\Core\Module\ModuleInstaller;
use App\Core\Module\ModuleManager;
use App\Core\Module\ModuleRestartRequired;
use App\Core\Module\ModuleUpdater;
use App\Core\Module\Package\MarketplaceException;
use App\Core\View\UiTranslator;
use App\Entity\Module;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/modules', name: 'app_modules_')]
class ModulesController extends AbstractController
{
    public function __construct(
        private readonly ModuleInstaller $installer,
        private readonly ModuleManager $manager,
        private readonly EntityManagerInterface $em,
        private readonly CacheReset $cache,
    ) {
    }

    #[Route(name: 'app_modules_list', methods: ['GET'])]
    public function list(Request $request, UiTranslator $ui): Response
    {
        $this->denyAccessUnlessGranted(attribute: 'read_module', subject: 'system');

        $response = $this->json(
            $this->em->getRepository(Module::class)->findBy(['enabled' => true]),
            200,
            [],
            ['groups' => ['summary']]
        );

        return $this->json($this->translateModules(json_decode((string) $response->getContent(), true) ?: [], $ui, $request->getLocale()));
    }

    /**
     * Nom et description des modules dans la langue de la requête.
     *
     * @param list<array<string, mixed>> $modules
     *
     * @return list<array<string, mixed>>
     */
    private function translateModules(array $modules, UiTranslator $ui, string $locale): array
    {
        return array_map(static function (array $module) use ($ui, $locale): array {
            if (isset($module['name']) && is_string($module['name'])) {
                $module['name'] = $ui->text($module['name'], $locale);
            }

            return $ui->tree($module, $locale);
        }, $modules);
    }

    /**
     * Catalogue local : tous les modules présents sur l'instance, installés ou non.
     *
     * Alimente l'écran « Applications » où l'administrateur installe, met à jour
     * ou désinstalle un module. Le dossier src/Modules est relu à chaque appel :
     * un module déposé (ou téléchargé depuis le Marketplace) apparaît sans
     * commande console.
     */
    #[Route(path: '/catalog', name: 'app_modules_catalog', methods: ['GET'], priority: 10)]
    public function catalog(Request $request, UiTranslator $ui, LicenseRegistry $licenses, \App\Core\Module\ModuleDiscovery $discovery, #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%app.modules_path%')] string $modulesPath): Response
    {
        if (!$this->getUserOrThrow()->isAdmin()) {
            return $this->json(['error' => 'Access denied'], 403);
        }

        $discovery->sync($this->em, $modulesPath);

        $out = [];
        foreach ($this->em->getRepository(Module::class)->findBy([], ['name' => 'ASC']) as $module) {
            $manifest = [];
            try {
                $path = $this->manager->resolveModulePath($module->getCode()).'/module.php';
                $manifest = is_file($path) ? (include $path) : [];
            } catch (\RuntimeException) {
            }

            $available = (string) ($manifest['version'] ?? $module->getVersion());
            $apps = is_array($manifest['apps'] ?? null) ? $manifest['apps'] : [];

            $out[] = [
                'code' => $module->getCode(),
                'name' => $module->getName(),
                'description' => $manifest['description'] ?? $module->getDescription(),
                'icon' => $apps[0]['icon'] ?? $module->getIcon(),
                'color' => $apps[0]['color'] ?? null,
                'installedVersion' => $module->isInstalled() ? $module->getVersion() : null,
                'availableVersion' => $available,
                'installed' => $module->isInstalled(),
                'isCore' => $module->isCore(),
                'updatable' => $module->isInstalled() && version_compare($available, $module->getVersion(), '>'),
                'dependencies' => array_values(array_map(static fn ($d) => is_array($d) ? ($d['code'] ?? '') : (string) $d, $module->getDependencies())),
                'apps' => array_values(array_map(static fn (array $a) => ['label' => $a['label'] ?? '', 'icon' => $a['icon'] ?? null, 'color' => $a['color'] ?? null, 'premium' => 'freemium' === $licenses->edition($module->getCode()) && true === ($a['premium'] ?? false)], $apps)),
                'edition' => $licenses->edition($module->getCode()),
                'license' => $licenses->license($module->getCode()),
                'trialDays' => $licenses->requiresLicense($module->getCode()) ? $licenses->trialDays($module->getCode()) : 0,
            ];
        }

        return $this->json($this->translateModules($out, $ui, $request->getLocale()), 200, [], ['groups' => ['summary']]);
    }

    #[Route(path: '/{code}/install', name: 'app_modules_install', methods: ['POST'])]
    public function install(string $code, Request $request): Response
    {
        // Only admin users can install modules
        $user = $this->getUserOrThrow();
        if (!$user->isAdmin()) {
            return $this->json(['error' => 'Access denied'], 403);
        }

        $code = strtolower($code);
        $this->denyAccessUnlessGranted(attribute: 'manage_module', subject: 'system');

        try {
            // Les dépendances manquantes sont installées d'abord : l'administrateur
            // choisit une application, pas un ordre d'installation.
            $installed = $this->installer->installWithDependencies([$code]);
            $this->cache->schedule();

            return $this->json(['message' => sprintf('Module "%s" installed successfully.', $code), 'installed' => $installed], 200);
        } catch (ModuleRestartRequired $e) {
            // Archives téléchargées : le cache est reconstruit en fin de requête,
            // l'interface refait l'appel pour terminer l'installation.
            $this->cache->schedule();

            return $this->json(['pending' => true, 'modules' => $e->codes, 'message' => $this->getTranslator()->trans($e->getMessage(), [], 'validators')], 202);
        } catch (MarketplaceException $e) {
            // Refus motivé (Marketplace désactivé, archive non signée…) : message traduit.
            if ($e->status >= 500) {
                $this->logErr($e, ['module' => $code]);
            }

            return $this->json(['error' => $this->getTranslator()->trans($e->getMessage(), $e->params, 'validators')], $e->status);
        } catch (\Throwable $e) {
            $this->logErr($e, ['module' => $code]);

            return $this->json(['error' => $e->getMessage()], 500);
        }
    }

    #[Route(path: '/{code}/uninstall', name: 'app_modules_uninstall', methods: ['POST'])]
    public function uninstall(string $code, Request $request): Response
    {
        // Only admin users can uninstall modules
        $user = $this->getUserOrThrow();
        if (!$user->isAdmin()) {
            return $this->json(['error' => 'Access denied'], 403);
        }

        $code = strtolower($code);
        $this->denyAccessUnlessGranted(attribute: 'manage_module', subject: 'system');

        /** @var Module|null $module */
        $module = $this->em->getRepository(Module::class)->findOneBy(['code' => $code]);
        if (!$module) {
            return $this->json(['error' => sprintf('Module "%s" not found.', $code)], 404);
        }

        if (!$module->isInstalled()) {
            return $this->json(['error' => sprintf('Module "%s" is not installed.', $code)], 400);
        }

        if ($module->isCore()) {
            return $this->json(['error' => $this->getTranslator()->trans('module.core_locked', [], 'validators')], 409);
        }

        if ($dependents = $this->installer->dependents($code)) {
            return $this->json(['error' => $this->getTranslator()->trans('module.required_by', ['%modules%' => implode(', ', $dependents)], 'validators'), 'dependents' => $dependents], 409);
        }

        try {
            $this->manager->uninstall($module);
            $this->cache->schedule();

            return $this->json(['message' => sprintf('Module "%s" uninstalled successfully.', $code)], 200);
        } catch (\Throwable $e) {
            return $this->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Met à jour un module installé : version publiée sur le Marketplace si
     * elle est plus récente (fichiers remplacés, ancienne version sauvegardée
     * et remise en place en cas d'échec), sinon fichiers déjà présents.
     */
    #[Route(path: '/{code}/update', name: 'app_modules_update', methods: ['POST'])]
    public function update(string $code, ModuleUpdater $updater): Response
    {
        if (!$this->getUserOrThrow()->isAdmin()) {
            return $this->json(['error' => $this->getTranslator()->trans('http_error.forbidden', [], 'errors')], 403);
        }
        $this->denyAccessUnlessGranted(attribute: 'manage_module', subject: 'system');

        try {
            $result = $updater->update(strtolower($code));
        } catch (MarketplaceException $e) {
            if ($e->status >= 500) {
                $this->logErr($e, ['module' => $code]);
            }

            return $this->json(['error' => $this->getTranslator()->trans($e->getMessage(), $e->params, 'validators')], $e->status);
        }

        return $this->json(['message' => sprintf('Module "%s" updated.', $code)] + $result);
    }

    /**
     * Catalogue du Marketplace vu de cette installation : modules publiés,
     * prix et essai, et pour chacun ce qui est possible ici (installer, mettre
     * à jour, rien). Gardé 10 minutes ; ?refresh=1 relit tout de suite.
     */
    #[Route(path: '/marketplace', name: 'app_modules_marketplace', methods: ['GET'], priority: 10)]
    public function marketplace(Request $request, MarketplaceClient $client, LicenseRegistry $licenses, UiTranslator $ui, \Symfony\Contracts\Cache\CacheInterface $cache): Response
    {
        if (!$this->getUserOrThrow()->isAdmin()) {
            return $this->json(['error' => $this->getTranslator()->trans('http_error.forbidden', [], 'errors')], 403);
        }
        if (!$client->isEnabled()) {
            return $this->json(['enabled' => false, 'error' => null, 'modules' => []]);
        }

        try {
            if ($request->query->getBoolean('refresh')) {
                $cache->delete('marketplace_catalog');
            }
            $remote = $cache->get('marketplace_catalog', static function (\Symfony\Contracts\Cache\ItemInterface $item) use ($client): array {
                $item->expiresAfter(600);

                return $client->listAvailable()['data'] ?? [];
            });
        } catch (MarketplaceException $e) {
            return $this->json(['enabled' => true, 'error' => $this->getTranslator()->trans($e->getMessage(), $e->params, 'validators'), 'modules' => []]);
        }

        $out = [];
        foreach (is_array($remote) ? $remote : [] as $row) {
            $code = (string) ($row['code'] ?? '');
            if (!preg_match(MarketplaceClient::CODE_PATTERN, $code)) {
                continue;
            }
            $module = $this->em->getRepository(Module::class)->findOneBy(['code' => $code]);
            $installed = (bool) $module?->isInstalled();
            $installedVersion = $installed ? $module->getVersion() : null;
            $remoteVersion = (string) ($row['version'] ?? '');
            $out[] = [
                'code' => $code,
                'name' => $ui->text((string) ($row['name'] ?? $code), $request->getLocale()),
                'summary' => $row['summary'] ?? null,
                'icon' => $row['icon'] ?? null,
                'color' => $row['color'] ?? null,
                'version' => $remoteVersion,
                'pricing' => $row['pricing'] ?? ['type' => 'free'],
                'dependencies' => array_values(array_filter(array_map('strval', (array) ($row['dependencies'] ?? [])))),
                'present' => null !== $module,
                'installed' => $installed,
                'installedVersion' => $installedVersion,
                'action' => !$installed ? 'install' : (null !== $installedVersion && '' !== $remoteVersion && version_compare($remoteVersion, $installedVersion, '>') ? 'update' : 'none'),
                'license' => $licenses->requiresLicense($code) ? $licenses->status($code) : null,
            ];
        }

        return $this->json(['enabled' => true, 'error' => null, 'modules' => $out]);
    }
}
