<?php

declare(strict_types=1);

namespace App\Core\Module;

use App\Core\Module\Package\MarketplaceConfig;
use App\Core\Module\Package\MarketplaceException;
use App\Core\Module\Package\ModulePackage;
use App\Core\Module\Package\PackageSignature;
use App\Core\Module\Package\SafeZipExtractor;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Obtient un module depuis le Marketplace et le dépose dans src/Modules.
 *
 * Un module est du code PHP exécuté sur le serveur du client : rien n'est
 * écrit avant que l'archive soit authentifiée.
 *
 * 1. Empreinte SHA-256 de l'archive reçue = celle annoncée.
 * 2. Signature Ed25519 de (code, version, empreinte) par une clé de confiance.
 * 3. Extraction contrôlée (SafeZipExtractor) dans une zone d'attente, hors de
 *    src/Modules.
 * 4. Le manifeste extrait déclare bien ce code et cette version.
 * 5. Mise en place par renommage du dossier : le module apparaît d'un coup,
 *    complet, ou pas du tout. Un module déjà présent n'est jamais écrasé par
 *    une installation.
 *
 * Mise à jour (`downloadUpdate`) : mêmes contrôles, version strictement plus
 * récente, puis l'ancien dossier est mis de côté dans var/module-backups
 * (trois sauvegardes gardées par module) avant que le nouveau prenne sa place.
 * `restore()` remet l'ancien si la suite de la mise à jour échoue.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class ModuleDownloader
{
    private const VERSION_PATTERN = '/^\d{1,4}\.\d{1,4}\.\d{1,6}(?:-[0-9A-Za-z.]{1,32})?$/';

    private readonly string $stagingRoot;
    private readonly Filesystem $fs;

    public function __construct(
        private readonly MarketplaceClient $client,
        private readonly MarketplaceConfig $config,
        private readonly SafeZipExtractor $extractor,
        private readonly string $modulesPath,
        #[Autowire('%kernel.project_dir%/var/module-staging')] ?string $stagingRoot = null,
        #[Autowire('%kernel.project_dir%/var/module-backups')] ?string $backupRoot = null,
    ) {
        $this->stagingRoot = rtrim($stagingRoot ?? sys_get_temp_dir().'/erpagile-module-staging', '/');
        $this->backupRoot = rtrim($backupRoot ?? \dirname($this->stagingRoot).'/module-backups', '/');
        $this->fs = new Filesystem();
    }

    public const BACKUPS_KEPT = 3;

    private readonly string $backupRoot;

    public function isEnabled(): bool
    {
        return $this->client->isEnabled();
    }

    /** @return string dossier du module installé */
    public function downloadAndExtract(string $code): string
    {
        $package = $this->client->download($code);
        $this->authenticate($package);

        $this->fs->mkdir($this->stagingRoot, 0o750);
        $staging = $this->stagingRoot.'/'.$code.'-'.bin2hex(random_bytes(8));
        $zipPath = $staging.'.zip';

        try {
            if (false === file_put_contents($zipPath, $package->bytes, LOCK_EX)) {
                throw new MarketplaceException('marketplace.package.install_failed', status: 500);
            }
            chmod($zipPath, 0o600);

            $top = $this->extractor->extract($zipPath, $staging);
            $this->assertManifest($staging.'/'.$top, $package);

            $target = rtrim($this->modulesPath, '/').'/'.$top;
            if (file_exists($target) || is_link($target) || $this->declaredElsewhere($code)) {
                throw new MarketplaceException('marketplace.package.already_present', ['%code%' => $code], 409);
            }

            $this->place($staging.'/'.$top, $target);

            return $target;
        } finally {
            $this->fs->remove([$zipPath, $staging]);
        }
    }

    /**
     * Remplace un module présent par sa version publiée, si elle est plus
     * récente que $installedVersion.
     *
     * @return array{directory: string, backup: string, version: string}
     */
    public function downloadUpdate(string $code, string $directory, string $installedVersion): array
    {
        $package = $this->client->download($code);
        $this->authenticate($package);
        if (!version_compare($package->version, $installedVersion, '>')) {
            throw new MarketplaceException('marketplace.package.not_newer', ['%code%' => $code, '%version%' => $package->version], 409);
        }

        $this->fs->mkdir($this->stagingRoot, 0o750);
        $staging = $this->stagingRoot.'/'.$code.'-'.bin2hex(random_bytes(8));
        $zipPath = $staging.'.zip';
        $directory = rtrim($directory, '/');

        try {
            if (false === file_put_contents($zipPath, $package->bytes, LOCK_EX)) {
                throw new MarketplaceException('marketplace.package.install_failed', status: 500);
            }
            chmod($zipPath, 0o600);
            $top = $this->extractor->extract($zipPath, $staging);
            $this->assertManifest($staging.'/'.$top, $package);
            if ($top !== basename($directory) || !is_dir($directory) || is_link($directory)) {
                throw new MarketplaceException('marketplace.package.manifest_mismatch', ['%code%' => $code]);
            }

            // L'ancien dossier part en sauvegarde, le nouveau prend sa place.
            $this->fs->mkdir($this->backupRoot, 0o750);
            $backup = $this->backupRoot.'/'.$top.'-'.preg_replace('/[^0-9A-Za-z.]/', '_', $installedVersion).'-'.date('Ymd-His').'-'.bin2hex(random_bytes(2));
            if (!@rename($directory, $backup)) {
                $this->fs->mirror($directory, $backup);
                $this->fs->remove($directory);
            }
            try {
                $this->place($staging.'/'.$top, $directory);
            } catch (\Throwable $e) {
                $this->restore($backup, $directory);
                throw $e;
            }
            $this->pruneBackups($top);

            return ['directory' => $directory, 'backup' => $backup, 'version' => $package->version];
        } finally {
            $this->fs->remove([$zipPath, $staging]);
        }
    }

    /** Remet en place la version sauvegardée d'un module. */
    public function restore(string $backup, string $directory): void
    {
        if (!is_dir($backup)) {
            return;
        }
        $this->fs->remove($directory);
        if (!@rename($backup, $directory)) {
            $this->fs->mirror($backup, $directory);
        }
    }

    private function pruneBackups(string $top): void
    {
        $backups = glob($this->backupRoot.'/'.$top.'-*', GLOB_ONLYDIR) ?: [];
        usort($backups, static fn (string $a, string $b) => filemtime($b) <=> filemtime($a));
        foreach (array_slice($backups, self::BACKUPS_KEPT) as $old) {
            $this->fs->remove($old);
        }
    }

    private function authenticate(ModulePackage $package): void
    {
        if (!preg_match(self::VERSION_PATTERN, $package->version)) {
            throw new MarketplaceException('marketplace.package.unsigned');
        }
        if (!preg_match('/^[0-9a-f]{64}$/', $package->sha256) || '' === $package->signature) {
            throw new MarketplaceException('marketplace.package.unsigned');
        }
        if (!hash_equals($package->sha256, hash('sha256', $package->bytes))) {
            throw new MarketplaceException('marketplace.package.tampered');
        }
        $message = PackageSignature::message($package->code, $package->version, $package->sha256);
        if (!PackageSignature::verify($message, $package->signature, $this->config->publicKeys)) {
            throw new MarketplaceException('marketplace.package.bad_signature');
        }
    }

    private function assertManifest(string $directory, ModulePackage $package): void
    {
        $manifestPath = $directory.'/module.php';
        if (!is_file($manifestPath) || is_link($manifestPath)) {
            throw new MarketplaceException('marketplace.package.manifest_mismatch', ['%code%' => $package->code]);
        }

        // L'archive est authentifiée : son manifeste peut être lu comme ceux des
        // modules livrés (tableau PHP), dans une portée isolée.
        $manifest = (static fn (string $file): mixed => include $file)($manifestPath);
        if (!is_array($manifest)
            || ($manifest['code'] ?? null) !== $package->code
            || (string) ($manifest['version'] ?? '') !== $package->version) {
            throw new MarketplaceException('marketplace.package.manifest_mismatch', ['%code%' => $package->code]);
        }
    }

    /** Un autre dossier déclare-t-il déjà ce code de module ? */
    private function declaredElsewhere(string $code): bool
    {
        foreach (glob(rtrim($this->modulesPath, '/').'/*/module.php') ?: [] as $manifest) {
            $data = (static fn (string $file): mixed => include $file)($manifest);
            if (is_array($data) && ($data['code'] ?? null) === $code) {
                return true;
            }
        }

        return false;
    }

    private function place(string $source, string $target): void
    {
        $this->fs->mkdir(\dirname($target));
        if (@rename($source, $target)) {
            return;
        }

        // Zone d'attente sur un autre disque : copie dans un dossier voisin de
        // la cible, puis renommage, pour garder une mise en place d'un seul coup.
        $sibling = \dirname($target).'/.'.basename($target).'-'.bin2hex(random_bytes(4));
        try {
            $this->fs->mirror($source, $sibling);
            if (!@rename($sibling, $target)) {
                throw new MarketplaceException('marketplace.package.install_failed', status: 500);
            }
        } finally {
            $this->fs->remove($sibling);
        }
    }
}
