<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Core\Module\CacheReset;
use App\Core\Module\MarketplaceClient;
use App\Core\Module\ModuleDownloader;
use App\Core\Module\ModuleManager;
use App\Core\Module\ModuleUpdater;
use App\Core\Module\Package\MarketplaceConfig;
use App\Core\Module\Package\MarketplaceException;
use App\Core\Module\Package\PackageSignature;
use App\Core\Module\Package\SafeZipExtractor;
use App\Entity\Module;
use App\Entity\ModuleMigration;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Mise à jour d'un module livré avec l'ERP (Projets) par sa version publiée sur
 * le Marketplace : fichiers remplacés, puis migrations ; si une migration
 * échoue, l'ancienne version des fichiers revient et la version en base ne
 * bouge pas.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ModuleUpdateTest extends ApiTestCase
{
    private string $work;
    private string $projectDir;
    private string $original;
    private string $installed;
    /** @var array{public: string, secret: string} */
    private array $keys;

    protected function setUp(): void
    {
        parent::setUp();
        $this->work = sys_get_temp_dir().'/erp-update-'.bin2hex(random_bytes(4));
        mkdir($this->work, 0o700, true);
        $this->keys = PackageSignature::keyPair();
        $this->projectDir = static::getContainer()->get(ModuleManager::class)->resolveModulePath('project');
        $this->original = self::fingerprint($this->projectDir);
        // Version installée = celle du dépôt, quelle qu'elle soit.
        $this->installed = (string) (include $this->projectDir.'/module.php')['version'];
        $this->em->getRepository(Module::class)->findOneBy(['code' => 'project'])?->setVersion($this->installed);

        // Base de test créée depuis le mapping : on note les migrations du
        // module comme jouées, ainsi que le ferait une vraie installation.
        foreach (glob($this->projectDir.'/Migrations/Version*.php') ?: [] as $file) {
            if (null === $this->em->getRepository(ModuleMigration::class)->findOneBy(['moduleCode' => 'PROJECT', 'version' => basename($file)])) {
                $this->em->persist(new ModuleMigration('PROJECT', basename($file)));
                $this->marked[] = basename($file);
            }
        }
        $this->em->flush();
    }

    /** @var list<string> */
    private array $marked = [];

    protected function tearDown(): void
    {
        // Filet : quoi qu'il arrive, le module Projets du dépôt est remis tel quel.
        $backups = glob($this->work.'/backups/Project-*', GLOB_ONLYDIR) ?: [];
        if ([] !== $backups && self::fingerprint($this->projectDir) !== $this->original) {
            (new Filesystem())->remove($this->projectDir);
            rename($backups[0], $this->projectDir);
        }
        (new Filesystem())->remove($this->work);
        $this->em->clear();
        $module = $this->em->getRepository(Module::class)->findOneBy(['code' => 'project']);
        $module?->setVersion($this->installed);
        $this->em->flush();
        $connection = $this->em->getConnection();
        foreach ([...$this->marked, 'Version99990101000000.php', 'Version99990101000001.php'] as $version) {
            $connection->executeStatement("DELETE FROM module_migrations WHERE module_code = 'PROJECT' AND version = ?", [$version]);
        }
        parent::tearDown();
    }

    private static function fingerprint(string $dir): string
    {
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $files[substr($file->getPathname(), strlen($dir))] = hash_file('sha256', $file->getPathname());
        }
        ksort($files);

        return hash('sha256', (string) json_encode($files));
    }

    /** Archive signée du module Projets en version 9.9.9, avec une migration en plus. */
    private function package(string $migrationBody, string $migration = 'Version99990101000000'): string
    {
        $zipPath = $this->work.'/project.zip';
        $zip = new \ZipArchive();
        $zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->projectDir, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $relative = substr($file->getPathname(), strlen($this->projectDir) + 1);
            $content = (string) file_get_contents($file->getPathname());
            if ('module.php' === $relative) {
                $content = (string) preg_replace("/'version' => '[0-9.]+'/", "'version' => '9.9.9'", $content, 1);
            }
            $zip->addFromString('Project/'.$relative, $content);
        }
        // Un nom de classe par test : une classe déjà chargée ne se recharge pas.
        $zip->addFromString("Project/Migrations/{$migration}.php", "<?php\nnamespace App\\Modules\\Project\\Migrations;\nuse Doctrine\\DBAL\\Schema\\Schema;\nuse Doctrine\\Migrations\\AbstractMigration;\nfinal class {$migration} extends AbstractMigration\n{\n    public function up(Schema \$schema): void\n    {\n        {$migrationBody}\n    }\n}\n");
        $zip->close();

        return (string) file_get_contents($zipPath);
    }

    private function updater(string $bytes, CacheReset $cache): ModuleUpdater
    {
        $sha = hash('sha256', $bytes);
        $headers = ['X-Module-Version' => '9.9.9', 'X-Module-Sha256' => $sha, 'X-Module-Signature' => PackageSignature::sign(PackageSignature::message('project', '9.9.9', $sha), $this->keys['secret'])];
        $config = new MarketplaceConfig('https://marketplace.example/api/v1', 'mkt_test', $this->keys['public']);
        $http = new MockHttpClient(new MockResponse($bytes, ['response_headers' => ['Content-Type' => 'application/zip'] + $headers]));
        $container = static::getContainer();
        $downloader = new ModuleDownloader(new MarketplaceClient($http, $config), $config, new SafeZipExtractor(), (string) $container->getParameter('app.modules_path'), $this->work.'/staging', $this->work.'/backups');

        return new ModuleUpdater($this->em, $container->get(ModuleManager::class), $downloader, $cache, new NullLogger());
    }

    public function testUneMigrationEnEchecRemetLAncienneVersion(): void
    {
        $cache = new CacheReset($this->work.'/cache', 'test');
        try {
            $this->updater($this->package("throw new \\RuntimeException('migration en échec');"), $cache)->update('project');
            self::fail('Échec attendu');
        } catch (MarketplaceException $e) {
            self::assertSame('marketplace.update_failed', $e->getMessage());
            self::assertStringContainsString('migration en échec', (string) $e->getPrevious()?->getMessage());
        }

        self::assertSame($this->original, self::fingerprint($this->projectDir), 'Fichiers d\'origine remis en place');
        $this->em->clear();
        self::assertSame($this->installed, $this->em->getRepository(Module::class)->findOneBy(['code' => 'project'])->getVersion());
        self::assertTrue($cache->isScheduled(), 'Cache à reconstruire');
    }

    public function testUneMiseAJourReussiePasseALaNouvelleVersion(): void
    {
        $cache = new CacheReset($this->work.'/cache', 'test');
        $result = $this->updater($this->package('$this->addSql(\'SELECT 1\');', 'Version99990101000001'), $cache)->update('project');

        self::assertSame(['from' => $this->installed, 'to' => '9.9.9', 'downloaded' => true], $result);
        self::assertStringContainsString("'version' => '9.9.9'", (string) file_get_contents($this->projectDir.'/module.php'));
        self::assertFileExists($this->projectDir.'/Migrations/Version99990101000001.php');
        $this->em->clear();
        self::assertSame('9.9.9', $this->em->getRepository(Module::class)->findOneBy(['code' => 'project'])->getVersion());
        self::assertTrue($cache->isScheduled());
        self::assertCount(1, glob($this->work.'/backups/Project-'.$this->installed.'-*', GLOB_ONLYDIR) ?: [], 'Version précédente sauvegardée');
    }
}
