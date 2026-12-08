<?php

namespace App\Core\Module;

use App\Entity\Module;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class ModuleInstaller
{
    public function __construct(
        private EntityManagerInterface $em,
        private readonly string $modulesPath,
        private readonly ModuleManager $manager,
        private readonly ModuleDownloader $downloader,
        private readonly ModuleDiscovery $discovery,
    ) {
    }

    /**
     * @throws \Throwable
     */
    public function install(string $code): void
    {
        $code = strtolower(string: $code);

        // 1. check if already exist
        $module = $this->em
            ->getRepository(Module::class)
            ->findOneBy(criteria: ['code' => $code]);

        if (!$module || (!$module->isInstalled() && !$this->manager->isPresent($code))) {
            $module = $this->obtain($code);
        }

        $this->assertMapped([$code]);
        $this->manager->install(module: $module);
    }

    /**
     * @param list<string> $codes
     *
     * @throws ModuleRestartRequired si un module vient d'arriver du Marketplace
     */
    private function assertMapped(array $codes): void
    {
        foreach ($codes as $code) {
            if (!$this->manager->isMapped($code)) {
                throw new ModuleRestartRequired($codes);
            }
        }
    }

    /**
     * Module absent de la base : d'abord le disque (module déposé à la main),
     * sinon le Marketplace (archive signée, voir ModuleDownloader).
     */
    private function obtain(string $code): Module
    {
        MarketplaceClient::assertCode($code);
        $this->discovery->sync(em: $this->em, modulesPath: $this->modulesPath);
        $module = $this->em->getRepository(Module::class)->findOneBy(['code' => $code]);
        // Connu en base mais dossier absent (téléchargement interrompu, dossier
        // supprimé) : on le télécharge à nouveau.
        if ($module && ($module->isInstalled() || $this->manager->isPresent($code))) {
            return $module;
        }

        $this->downloader->downloadAndExtract(code: $code);
        $this->discovery->sync(em: $this->em, modulesPath: $this->modulesPath);

        return $this->getModule(code: $code);
    }

    /**
     * Rend présents le module demandé et, récursivement, ses dépendances
     * (téléchargées si besoin), pour que l'ordre d'installation les voie toutes.
     *
     * @param array<string, true> $seen
     */
    private function ensurePresent(string $code, array &$seen): void
    {
        $code = strtolower($code);
        if ('' === $code || isset($seen[$code])) {
            return;
        }
        $seen[$code] = true;

        $module = $this->em->getRepository(Module::class)->findOneBy(['code' => $code]);
        if (null === $module || (!$module->isInstalled() && !$this->manager->isPresent($code))) {
            $module = $this->obtain($code);
        }
        foreach ($module->getDependencies() as $dependency) {
            $this->ensurePresent(is_array($dependency) ? (string) ($dependency['code'] ?? '') : (string) $dependency, $seen);
        }
    }

    /**
     * Installe un ou plusieurs modules, chacun après ses dépendances (ajoutées
     * d'office). Les modules déjà installés sont ignorés.
     *
     * @param list<string> $codes
     *
     * @return list<string> codes effectivement installés, dans l'ordre
     *
     * @throws \Throwable
     */
    public function installWithDependencies(array $codes): array
    {
        $seen = [];
        foreach ($codes as $code) {
            $this->ensurePresent((string) $code, $seen);
        }

        $order = $this->installOrder($codes);
        $this->assertMapped($order);
        foreach ($order as $code) {
            $this->install($code);
        }

        return $order;
    }

    /**
     * @param list<string> $codes
     *
     * @return list<string>
     */
    public function installOrder(array $codes): array
    {
        $repo = $this->em->getRepository(Module::class);
        $order = [];
        $visit = function (string $code, array $stack) use (&$visit, &$order, $repo): void {
            $module = $repo->findOneBy(['code' => $code]);
            if (null === $module || $module->isInstalled() || in_array($code, $order, true) || in_array($code, $stack, true)) {
                return;
            }
            foreach ($module->getDependencies() as $dependency) {
                $visit(strtolower(is_array($dependency) ? (string) ($dependency['code'] ?? '') : (string) $dependency), [...$stack, $code]);
            }
            $order[] = $code;
        };
        foreach ($codes as $code) {
            $visit(strtolower($code), []);
        }

        return $order;
    }

    /**
     * Modules installés qui dépendent de celui-ci (le désinstaller les casserait).
     *
     * @return list<string> noms des modules dépendants
     */
    public function dependents(string $code): array
    {
        $out = [];
        foreach ($this->em->getRepository(Module::class)->findBy(['installed' => true]) as $module) {
            foreach ($module->getDependencies() as $dependency) {
                if (strtolower(is_array($dependency) ? (string) ($dependency['code'] ?? '') : (string) $dependency) === strtolower($code)) {
                    $out[] = $module->getName();
                }
            }
        }

        return $out;
    }

    /**
     * @throws \Throwable
     */
    public function uninstall(string $code): void
    {
        $module = $this->getModule(code: $code);

        $this->checkIfUsedByOthers(module: $module);

        if (!$module->isInstalled()) {
            throw new \LogicException(sprintf('Module "%s" not installed.', $code));
        }

        $this->em->beginTransaction();

        try {
            $this->runInstallerHook(code: $code);

            $module->setInstalled(installed: false);
            $module->setEnabled(enabled: false);

            $this->em->flush();
            $this->em->commit();
        } catch (\Throwable $e) {
            $this->em->rollback();
            throw $e;
        }
    }

    private function getModule(string $code): Module
    {
        $module = $this->em->getRepository(Module::class)
            ->findOneBy(criteria: ['code' => strtolower(string: $code)]);

        if (!$module) {
            throw new NotFoundHttpException(sprintf('Module "%s" not found.', $code));
        }

        return $module;
    }

    private function checkIfUsedByOthers(Module $module): void
    {
        $repo = $this->em->getRepository(Module::class);

        foreach ($repo->findAll() as $other) {
            if (
                in_array(needle: $module->getCode(), haystack: $other->getDependencies(), strict: true)
                && $other->isInstalled()
            ) {
                throw new \RuntimeException(sprintf('Cannot uninstall "%s": used by module "%s".', $module->getCode(), $other->getCode()));
            }
        }
    }

    private function runInstallerHook(string $code): void
    {
        $method = 'uninstall';
        $class = 'App\\Modules\\'.strtoupper(string: $code).'\\Installer\\Installer';

        if (!class_exists(class: $class)) {
            return;
        }

        $installer = new $class();

        if (method_exists(object_or_class: $installer, method: 'uninstall')) {
            $installer->$method($this->em);
        }
    }
}
