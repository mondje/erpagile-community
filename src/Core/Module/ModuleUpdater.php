<?php

declare(strict_types=1);

namespace App\Core\Module;

use App\Core\Module\Package\MarketplaceException;
use App\Entity\Module;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Mise à jour d'un module installé, qu'il ait été livré avec l'ERP ou
 * téléchargé : la version publiée sur le Marketplace (archive signée) remplace
 * les fichiers si elle est plus récente, puis migrations, crochet `upgrade` de
 * l'Installer et applications sont joués. En cas d'échec, l'ancienne version
 * des fichiers est remise en place.
 *
 * Sans Marketplace configuré, ou s'il n'a pas plus récent, la mise à jour
 * porte sur les fichiers déjà présents (module mis à jour à la main).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class ModuleUpdater
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ModuleManager $manager,
        private readonly ModuleDownloader $downloader,
        private readonly CacheReset $cache,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return array{from: string, to: string, downloaded: bool}
     *
     * @throws MarketplaceException
     */
    public function update(string $code): array
    {
        MarketplaceClient::assertCode($code);
        $module = $this->em->getRepository(Module::class)->findOneBy(['code' => $code]);
        if (null === $module || !$module->isInstalled()) {
            throw new MarketplaceException('marketplace.not_installed', ['%code%' => $code], 409);
        }

        $from = $module->getVersion();
        $directory = $this->manager->resolveModulePath($code);
        $local = self::manifestVersion($directory) ?? $from;
        $backup = null;
        $downloaded = false;

        if ($this->downloader->isEnabled()) {
            try {
                $result = $this->downloader->downloadUpdate($code, $directory, version_compare($local, $from, '>') ? $local : $from);
                $backup = $result['backup'];
                $downloaded = true;
            } catch (MarketplaceException $e) {
                // Rien de plus récent publié (ou module absent du catalogue) :
                // la mise à jour porte sur les fichiers présents.
                if (!in_array($e->getMessage(), ['marketplace.package.not_newer', 'marketplace.module_not_found'], true)) {
                    throw $e;
                }
            }
        }

        $to = self::manifestVersion($directory) ?? $from;
        if (!$downloaded && !version_compare($to, $from, '>')) {
            return ['from' => $from, 'to' => $from, 'downloaded' => false];
        }

        try {
            $this->manager->update($module, $to);
        } catch (\Throwable $e) {
            $this->logger->error('Mise à jour du module en échec', ['module' => $code, 'from' => $from, 'to' => $to, 'error' => $e->getMessage()]);
            if (null !== $backup) {
                $this->downloader->restore($backup, $directory);
            }
            $this->cache->schedule();
            throw new MarketplaceException('marketplace.update_failed', ['%code%' => $code], 500, $e);
        }
        $this->cache->schedule();

        return ['from' => $from, 'to' => $to, 'downloaded' => $downloaded];
    }

    private static function manifestVersion(string $directory): ?string
    {
        $file = rtrim($directory, '/').'/module.php';
        if (!is_file($file)) {
            return null;
        }
        $manifest = (static fn (string $f): mixed => include $f)($file);
        $version = is_array($manifest) ? (string) ($manifest['version'] ?? '') : '';

        return '' !== $version ? $version : null;
    }
}
