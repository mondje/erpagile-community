<?php

declare(strict_types=1);

namespace App\Core\Module;

use App\Entity\Module;
use App\Entity\ModuleVersion;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Synchronisation manifest → base Marketplace.
 *
 * @author N'guessan N'cho N'tamon Stéphane
 */
class ModuleSyncService
{
    public function __construct(
        protected EntityManagerInterface $em,
    ) {
    }

    /**
     * @throws \Exception
     */
    public function syncFromPath(string $modulePath): Module
    {
        $manifestPath = $modulePath.'/module.php';

        if (!file_exists($manifestPath)) {
            throw new \Exception('Manifest not found.');
        }

        $manifest = require $manifestPath;

        return $this->syncFromArray($manifest);
    }

    /**
     * @throws \Exception
     */
    public function syncFromArray(array $manifest): Module
    {
        $this->validate($manifest);

        $repo = $this->em->getRepository(Module::class);

        $module = $repo->findOneBy(['code' => $manifest['code']]);

        if (!$module) {
            $module = new Module();
            $module->setCode($manifest['code']);
        }

        $this->hydrateModule($module, $manifest);
        $this->syncVersion($module, $manifest);

        $this->em->persist($module);
        $this->em->flush();

        return $module;
    }

    /**
     * Minimal validation of the manifest.
     *
     * @throws \Exception
     */
    protected function validate(array $manifest): void
    {
        if (!isset($manifest['code'])) {
            throw new \Exception('Manifest missing "code".');
        }

        if (!isset($manifest['version'])) {
            throw new \Exception('Manifest missing "version".');
        }
    }

    /**
     * Hydration of the Module entity.
     */
    protected function hydrateModule(Module $module, array $manifest): void
    {
        $module
            ->setName(name: $manifest['name'] ?? ucfirst($manifest['code']))
            ->setDescription(description: $manifest['description'] ?? null)
            ->setIcon(icon: $manifest['module']['icon'] ?? null)
            ->setAuthorLogo(authorLogo: $manifest['author']['logo'] ?? null)
            ->setEnabled(enabled: true);

        // pricing
        if (isset($manifest['pricing'])) {
            $module
                // Sans prix au manifeste (modules sur abonnement), le prix est
                // celui du catalogue du Marketplace : rien n'est inventé ici.
                ->setPrice(price: $manifest['pricing']['price'] ?? null)
                ->setCurrency(currency: $manifest['pricing']['currency'] ?? null)
                ->setPremium(
                    premium: ($manifest['pricing']['type'] ?? 'free') !== 'free'
                );
        }
    }

    /**
     * Version synchronization.
     */
    protected function syncVersion(Module $module, array $manifest): void
    {
        $repo = $this->em->getRepository(ModuleVersion::class);

        $version = $manifest['version'];

        $existing = $repo->findOneBy([
            'module' => $module,
            'version' => $version,
        ]);

        if ($existing) {
            return;
        }

        $moduleVersion = new ModuleVersion();

        $moduleVersion
            ->setModule(module: $module)
            ->setVersion(version: $version)
            ->setChangelog(changelog: null)
            ->setDownloadUrl(downloadUrl: $manifest['distribution']['url'] ?? '')
            ->setChecksum(checksum: $manifest['distribution']['checksum'] ?? '')
            ->setDependencies($this->extractDependencies($manifest));

        $this->em->persist($moduleVersion);
    }

    /**
     * Clean dependency extraction.
     */
    protected function extractDependencies(array $manifest): array
    {
        if (!isset($manifest['dependencies'])) {
            return [];
        }

        $deps = [];

        foreach ($manifest['dependencies'] as $dependency) {
            $deps[] = [
                'code' => $dependency['code'] ?? null,
                'version' => $dependency['version'] ?? null,
            ];
        }

        return $deps;
    }
}
