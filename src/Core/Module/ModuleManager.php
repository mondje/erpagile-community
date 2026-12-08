<?php

declare(strict_types=1);

namespace App\Core\Module;

use App\Entity\Module;
use App\Entity\ModuleApp;
use Doctrine\Bundle\DoctrineBundle\Mapping\MappingDriver as BundleMappingDriver;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\Mapping\Driver\MappingDriverChain;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
readonly class ModuleManager
{
    public function __construct(
        private EntityManagerInterface $em,
        private MigrationRunner $migrationRunner,
        private string $modulesPath,
        private VersionComparator $versionComparator,
    ) {
    }

    /**
     * Installe un module : migrations → seeder → activation.
     *
     * FIX Bug 8 : vérification que le dossier physique existe avant d'aller plus loin.
     *
     * @throws \RuntimeException si le dossier physique est absent
     * @throws \LogicException   si le module est déjà installé
     * @throws \Exception        si une dépendance manque
     * @throws \Throwable
     */
    public function install(Module $module): void
    {
        if ($module->isInstalled()) {
            throw new \LogicException(sprintf('Module "%s" is already installed.', $module->getCode()));
        }

        $this->checkDependencies($module);

        $modulePath = $this->resolveModulePath($module->getCode());

        $this->checkAvailability($module->getCode(), $modulePath);

        $module->setInstalled(installed: true)->setEnabled(enabled: true);
        $this->em->flush();

        try {
            $this->migrationRunner->run($module->getCode(), $modulePath);
            $this->runInstallerHook($module->getCode(), method: 'install');
            $this->runSeeder($module);

            // Process apps from module manifest
            $manifestPath = $modulePath.'/module.php';
            if (file_exists($manifestPath)) {
                $manifest = include $manifestPath;
                $this->processApps($module, $manifest);
            }

            $this->em->flush();
        } catch (\Throwable $e) {
            // Installation interrompue : le module ne reste pas « installé » à
            // moitié. Les migrations jouées restent tracées, une nouvelle
            // tentative reprend là où elle s'est arrêtée.
            $module->setInstalled(installed: false)->setEnabled(enabled: false);
            $this->em->getConnection()->executeStatement('UPDATE modules SET installed = false, enabled = false WHERE code = ?', [$module->getCode()]);

            throw $e;
        }
    }

    /** Le dossier du module est-il sur le disque ? */
    public function isPresent(string $code): bool
    {
        try {
            $this->resolveModulePath($code);

            return true;
        } catch (\RuntimeException) {
            return false;
        }
    }

    /**
     * Les entités du module sont-elles connues de Doctrine dans ce processus ?
     * Faux pour un module arrivé du Marketplace depuis la construction du
     * cache : `doctrine_modules.php` ne le verra qu'à la reconstruction.
     */
    public function isMapped(string $code): bool
    {
        try {
            $modulePath = $this->resolveModulePath($code);
        } catch (\RuntimeException) {
            return false;
        }
        if (!is_dir($modulePath.'/Domain/Entity')) {
            return true;
        }
        $chain = $this->em->getConfiguration()->getMetadataDriverImpl();
        // DoctrineBundle enveloppe la chaîne dans son propre pilote.
        if ($chain instanceof BundleMappingDriver) {
            $chain = $chain->getDriver();
        }

        return !$chain instanceof MappingDriverChain
            || array_key_exists('App\\Modules\\'.basename($modulePath).'\\Domain\\Entity', $chain->getDrivers());
    }

    /**
     * Met à jour un module vers une nouvelle version disponible.
     *
     * @throws \LogicException|\Throwable si c'est un downgrade ou si les versions sont identiques
     */
    public function update(Module $module, string $availableVersion): void
    {
        $installedVersion = $module->getVersion();

        if ($this->versionComparator->isDowngrade($installedVersion, $availableVersion)) {
            throw new \LogicException(sprintf('Downgrade not supported (%s → %s).', $installedVersion, $availableVersion));
        }

        if ($this->versionComparator->isSame($installedVersion, $availableVersion)) {
            return;
        }

        $modulePath = $this->resolveModulePath($module->getCode());

        $this->migrationRunner->run($module->getCode(), $modulePath);
        $this->runInstallerHook($module->getCode(), 'upgrade', $installedVersion, $availableVersion);

        // Process apps from module manifest
        $manifestPath = $modulePath.'/module.php';
        if (file_exists($manifestPath)) {
            $manifest = include $manifestPath;
            $this->processApps($module, $manifest);
        }

        $module->setVersion($availableVersion);
        $this->em->flush();
    }

    // -------------------------------------------------------------------------
    // Private Helpers
    // -------------------------------------------------------------------------

    /**
     * Désinstalle un module : exécute le hook uninstall et désactive le module.
     *
     * @throws \LogicException si le module n'est pas installé
     * @throws \Throwable
     */
    public function uninstall(Module $module): void
    {
        if (!$module->isInstalled()) {
            throw new \LogicException(sprintf('Module "%s" is not installed.', $module->getCode()));
        }

        $this->runInstallerHook($module->getCode(), method: 'uninstall');

        $module->setInstalled(installed: false)->setEnabled(enabled: false);
        $this->em->flush();
    }

    /**
     * Chemin absolu du dossier d'un module, résolu depuis son code.
     * Public car les appelants externes (contrôleurs) en ont besoin pour lire le manifeste.
     *
     * @throws \RuntimeException si aucun dossier ne correspond au code
     */
    public function resolveModulePath(string $code): string
    {
        $base = rtrim($this->modulesPath, '/');

        // Source de vérité : le dossier dont le manifeste déclare ce code. Cela couvre
        // toutes les casses de nommage (CRM, Sales, PointOfSale) sans deviner.
        foreach (glob($base.'/*/module.php') ?: [] as $manifestPath) {
            $manifest = include $manifestPath;

            if (is_array($manifest) && ($manifest['code'] ?? null) === $code) {
                return \dirname($manifestPath);
            }
        }

        // Repli sur les conventions de nommage si aucun manifeste ne correspond
        // (dossier présent mais manifeste absent ou illisible).
        foreach ($this->candidateDirNames($code) as $dirName) {
            $path = $base.'/'.$dirName;

            if (is_dir($path)) {
                return $path;
            }
        }

        throw new \RuntimeException(sprintf('Module directory not found for code "%s" in "%s". Re-download from Marketplace first.', $code, $base));
    }

    /**
     * Segment de namespace d'un module : c'est le nom exact de son dossier
     * (App\Modules\{segment}\...), déduit du dossier réellement présent sur le disque.
     */
    private function resolveModuleNamespaceSegment(string $code): string
    {
        return basename($this->resolveModulePath($code));
    }

    /**
     * Noms de dossier possibles pour un code donné, du plus au moins probable :
     * crm → CRM|Crm, hr → HR|Hr, sales → SALES|Sales, point_of_sale → PointOfSale.
     *
     * @return list<string>
     */
    private function candidateDirNames(string $code): array
    {
        $code = strtolower($code);

        if (str_contains($code, '_')) {
            $studly = implode('', array_map('ucfirst', explode('_', $code)));

            return [$studly, strtoupper(str_replace('_', '', $code))];
        }

        return [strtoupper($code), ucfirst($code)];
    }

    /**
     * Refuse l'installation d'un module dont le manifeste se déclare indisponible
     * ('available' => false), c'est-à-dire dont le domaine n'est pas encore implémenté.
     * L'installer produirait un module sans vue ni menu, donc une navigation morte.
     *
     * @throws \LogicException si le module n'est pas disponible
     */
    private function checkAvailability(string $code, string $modulePath): void
    {
        $manifestPath = $modulePath.'/module.php';

        if (!file_exists($manifestPath)) {
            return;
        }

        $manifest = include $manifestPath;

        if (is_array($manifest) && false === ($manifest['available'] ?? true)) {
            throw new \LogicException(sprintf('Module "%s" is not available yet: its domain is not implemented.', $code));
        }
    }

    private function checkDependencies(Module $module): void
    {
        foreach ($module->getDependencies() as $dep) {
            $code = is_array($dep) ? ($dep['code'] ?? $dep) : $dep;

            $depModule = $this->em->getRepository(Module::class)
                ->findOneBy(['code' => $code]);

            if (!$depModule || !$depModule->isInstalled()) {
                throw new \RuntimeException(sprintf('Dependency "%s" required by "%s" is not installed.', $code, $module->getCode()));
            }
        }
    }

    private function runSeeder(Module $module): void
    {
        $dirName = $this->resolveModuleNamespaceSegment($module->getCode());
        $class = sprintf('App\\Modules\\%s\\DataFixtures\\%sSeeder', $dirName, $dirName);

        if (!class_exists($class)) {
            return;
        }

        $seeder = new $class();

        if (method_exists($seeder, method: 'run')) {
            $seeder->run($this->em);
        }
    }

    /**
     * Aligne les ModuleApp d'un module installé sur la clé 'apps' de son manifeste.
     *
     * Nécessaire parce que `update()` sort tôt quand la version n'a pas changé : sans ce
     * point d'entrée, un module déjà installé dont le manifeste gagne des apps ne les
     * verrait jamais créées. L'opération est idempotente (processApps met à jour l'existant).
     */
    public function syncApps(Module $module): void
    {
        if (!$module->isInstalled()) {
            return;
        }

        $manifestPath = $this->resolveModulePath($module->getCode()).'/module.php';

        if (!file_exists($manifestPath)) {
            return;
        }

        $manifest = include $manifestPath;

        if (!is_array($manifest)) {
            return;
        }

        $this->processApps($module, $manifest);
        $this->em->flush();
    }

    /**
     * Process apps from module manifest and create ModuleApp entities.
     */
    private function processApps(Module $module, array $manifest): void
    {
        if (!isset($manifest['apps']) || !is_array($manifest['apps'])) {
            return;
        }

        // Une application retirée du manifeste disparaît du lanceur : sans cela
        // elle restait affichée et menait à une ressource qui n'existe plus.
        $declared = array_filter(array_map(static fn ($c) => is_array($c) ? ($c['code'] ?? null) : null, $manifest['apps']));
        foreach ($module->getApps() as $existing) {
            if (!in_array($existing->getCode(), $declared, true)) {
                $existing->setEnabled(false);
            }
        }

        foreach ($manifest['apps'] as $appConfig) {
            if (!is_array($appConfig)) {
                continue;
            }

            $code = $appConfig['code'] ?? null;
            $label = $appConfig['label'] ?? null;

            if (!$code || !$label) {
                continue;
            }

            // Check if app already exists for this module
            $existingApp = $module->getApps()
                ->filter(fn (ModuleApp $app) => $app->getCode() === $code)
                ->first();

            if ($existingApp) {
                // Update existing app
                $existingApp->setLabel($label);
                if (isset($appConfig['icon'])) {
                    $existingApp->setIcon($appConfig['icon']);
                }
                if (isset($appConfig['route'])) {
                    $existingApp->setRoute($appConfig['route']);
                }
                if (isset($appConfig['position'])) {
                    $existingApp->setPosition($appConfig['position']);
                }
                if (isset($appConfig['enabled'])) {
                    $existingApp->setEnabled($appConfig['enabled']);
                }
                if (isset($appConfig['requiredPermission'])) {
                    $existingApp->setRequiredPermission($appConfig['requiredPermission']);
                }
                if (isset($appConfig['requiredAccessLevel'])) {
                    $existingApp->setRequiredAccessLevel($appConfig['requiredAccessLevel']);
                }
                $existingApp->setColor($appConfig['color'] ?? null);
                $existingApp->setDescription($appConfig['description'] ?? null);
            } else {
                // Create new app
                $app = new ModuleApp($code, $label);
                if (isset($appConfig['icon'])) {
                    $app->setIcon($appConfig['icon']);
                }
                if (isset($appConfig['route'])) {
                    $app->setRoute($appConfig['route']);
                }
                if (isset($appConfig['position'])) {
                    $app->setPosition($appConfig['position']);
                }
                if (isset($appConfig['enabled'])) {
                    $app->setEnabled($appConfig['enabled']);
                } else {
                    $app->setEnabled(true);
                }
                if (isset($appConfig['requiredPermission'])) {
                    $app->setRequiredPermission($appConfig['requiredPermission']);
                }
                if (isset($appConfig['requiredAccessLevel'])) {
                    $app->setRequiredAccessLevel($appConfig['requiredAccessLevel']);
                }
                $app->setColor($appConfig['color'] ?? null);
                $app->setDescription($appConfig['description'] ?? null);
                $app->setModule($module);
                $module->addApp($app);
                $this->em->persist($app);
            }
        }
    }

    /**
     * Installeur d'un module, ou null s'il n'en déclare pas.
     */
    public function installerFor(string $code): ?object
    {
        try {
            $class = sprintf('App\\Modules\\%s\\Installer\\Installer', $this->resolveModuleNamespaceSegment($code));
        } catch (\RuntimeException) {
            return null;
        }

        return class_exists($class) ? new $class() : null;
    }

    private function runInstallerHook(string $code, string $method, string ...$extraArgs): void
    {
        $dirName = $this->resolveModuleNamespaceSegment($code);
        $class = sprintf('App\\Modules\\%s\\Installer\\Installer', $dirName);

        if (!class_exists($class)) {
            return;
        }

        $installer = new $class();

        if (method_exists($installer, $method)) {
            $installer->$method($this->em, ...$extraArgs);
        }
    }
}
