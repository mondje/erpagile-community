<?php

namespace App\Core\Module;

use App\Entity\Module;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Finder\Finder;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class ModuleDiscovery
{
    public function sync(EntityManagerInterface $em, string $modulesPath): void
    {
        $finder = new Finder();
        $finder->directories()->in(dirs: $modulesPath)->depth(levels: '== 0');

        $repo = $em->getRepository(Module::class);

        foreach ($finder as $dir) {
            $manifestPath = $dir->getRealPath().'/module.php';

            if (false === file_exists(filename: $manifestPath)) {
                continue;
            }

            $config = require $manifestPath;

            // Un manifeste peut se déclarer indisponible ('available' => false) tant que son
            // domaine n'est pas implémenté. On ne l'enregistre pas : il n'apparaît donc ni dans
            // GET /api/modules, ni comme cible installable, ce qui évite d'exposer un module
            // sans vue ni menu. Absence de la clé = disponible (comportement par défaut).
            if (false === ($config['available'] ?? true)) {
                continue;
            }

            $module = $repo->findOneBy(criteria: ['code' => $config['code']]);

            if (!$module) {
                $module = new Module(code: $config['code'], name: $config['name'] ?? ucfirst(string: $config['code']));
            }

            $module
                ->setName(name: $config['name'] ?? ucfirst(string: $config['code']))
                ->setDescription($config['description'] ?? null)
                ->setVersion(version: $config['version'] ?? '1.0.0')
                ->setIcon(icon: $config['icon'] ?? $config['module']['icon'] ?? null)
                ->setRoute(route: $config['route'] ?? null)
                // Deux formes coexistent dans les manifestes : une clé racine et
                // une clé imbriquée sous 'module'. La seconde n'était jamais lue,
                // si bien qu'aucun module ne pouvait se déclarer comme socle.
                ->setCore(core: (bool) ($config['core'] ?? $config['module']['core'] ?? false))
                ->setDependencies(dependencies: $config['dependencies'] ?? []);
            if (!$module->isInstalled()) {
                $module->setInstalled(installed: false)
                        ->setEnabled(enabled: false);
            }

            $em->persist(object: $module);
        }

        $em->flush();
    }
}
