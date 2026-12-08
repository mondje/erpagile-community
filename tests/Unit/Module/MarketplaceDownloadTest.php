<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module;

use App\Core\Module\MarketplaceClient;
use App\Core\Module\ModuleDownloader;
use App\Core\Module\Package\MarketplaceConfig;
use App\Core\Module\Package\MarketplaceException;
use App\Core\Module\Package\PackageSignature;
use App\Core\Module\Package\SafeZipExtractor;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Téléchargement d'un module : rien n'atterrit dans src/Modules sans archive
 * authentifiée (empreinte + signature Ed25519) et sans chemins sûrs.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class MarketplaceDownloadTest extends TestCase
{
    private const URL = 'https://marketplace.example';

    private string $root;
    private string $modules;
    /** @var array{public: string, secret: string} */
    private array $keys;
    /** @var list<string> */
    private array $requested = [];

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/erp-mkt-'.bin2hex(random_bytes(4));
        $this->modules = $this->root.'/Modules';
        mkdir($this->modules, 0o750, true);
        $this->keys = PackageSignature::keyPair();
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    // ── Outils ────────────────────────────────────────────────────────────

    /** @param array<string, string> $files chemin dans l'archive => contenu */
    private function zip(array $files, ?callable $tweak = null): string
    {
        $path = $this->root.'/build-'.bin2hex(random_bytes(4)).'.zip';
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::CREATE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        if ($tweak) {
            $tweak($zip);
        }
        $zip->close();
        $bytes = (string) file_get_contents($path);
        unlink($path);

        return $bytes;
    }

    private static function manifest(string $code = 'demo', string $version = '1.2.0'): string
    {
        return "<?php\nreturn ['code' => '{$code}', 'name' => 'Démo', 'version' => '{$version}'];\n";
    }

    private function module(string $version = '1.2.0'): string
    {
        return $this->zip([
            'Demo/module.php' => self::manifest('demo', $version),
            'Demo/Installer/Installer.php' => "<?php\n// installeur\n",
        ]);
    }

    /** @return array<string, string> en-têtes d'une archive signée */
    private function signed(string $bytes, string $code = 'demo', string $version = '1.2.0', ?string $secret = null): array
    {
        $sha = hash('sha256', $bytes);

        return [
            'X-Module-Version' => $version,
            'X-Module-Sha256' => $sha,
            'X-Module-Signature' => PackageSignature::sign(PackageSignature::message($code, $version, $sha), $secret ?? $this->keys['secret']),
        ];
    }

    /** @param array<string, string> $headers */
    private function downloader(string $body, array $headers = [], int $status = 200, ?MarketplaceConfig $config = null): ModuleDownloader
    {
        $config ??= new MarketplaceConfig(self::URL, 'jeton', $this->keys['public']);
        $http = new MockHttpClient(function (string $method, string $url, array $options) use ($body, $headers, $status) {
            $this->requested[] = $method.' '.$url;

            return new MockResponse($body, [
                'http_code' => $status,
                'response_headers' => ['Content-Type' => 'application/zip'] + $headers,
            ]);
        });

        return new ModuleDownloader(new MarketplaceClient($http, $config), $config, new SafeZipExtractor(), $this->modules, $this->root.'/staging');
    }

    private function refused(string $key, callable $action): void
    {
        try {
            $action();
            self::fail("Refus « {$key} » attendu");
        } catch (MarketplaceException $e) {
            self::assertSame($key, $e->getMessage());
        }
        self::assertSame([], glob($this->modules.'/*') ?: [], 'Rien ne doit être déposé dans le dossier des modules');
        self::assertSame([], glob($this->root.'/staging/*') ?: [], 'La zone d\'attente est nettoyée');
    }

    // ── Cas nominal ───────────────────────────────────────────────────────

    public function testUneArchiveSigneeEstDeposeeComplete(): void
    {
        $bytes = $this->module();
        $target = $this->downloader($bytes, $this->signed($bytes))->downloadAndExtract('demo');

        self::assertSame($this->modules.'/Demo', $target);
        self::assertFileExists($target.'/module.php');
        self::assertFileExists($target.'/Installer/Installer.php');
        self::assertSame(['GET '.self::URL.'/modules/demo/download'], $this->requested);
        self::assertSame([], glob($this->root.'/staging/*') ?: []);
    }

    public function testUneCleDeRotationEstAcceptee(): void
    {
        $bytes = $this->module();
        $other = PackageSignature::keyPair();
        $config = new MarketplaceConfig(self::URL, null, $this->keys['public'].', '.$other['public']);

        $this->downloader($bytes, $this->signed($bytes, secret: $other['secret']), config: $config)->downloadAndExtract('demo');
        self::assertFileExists($this->modules.'/Demo/module.php');
    }

    // ── Authenticité ──────────────────────────────────────────────────────

    public function testUneArchiveAltereeEstRefusee(): void
    {
        $bytes = $this->module();
        $headers = $this->signed($bytes);
        $tampered = $this->zip(['Demo/module.php' => self::manifest(), 'Demo/backdoor.php' => '<?php system($_GET["c"]);']);

        $this->refused('marketplace.package.tampered', fn () => $this->downloader($tampered, $headers)->downloadAndExtract('demo'));
    }

    public function testUneArchiveSigneeParUneAutreCleEstRefusee(): void
    {
        $bytes = $this->module();
        $this->refused('marketplace.package.bad_signature', fn () => $this->downloader($bytes, $this->signed($bytes, secret: PackageSignature::keyPair()['secret']))->downloadAndExtract('demo'));
    }

    public function testUneArchiveSansSignatureEstRefusee(): void
    {
        $bytes = $this->module();
        $this->refused('marketplace.package.unsigned', fn () => $this->downloader($bytes)->downloadAndExtract('demo'));
    }

    public function testUneSignaturePourUnAutreModuleOuUneAutreVersionEstRefusee(): void
    {
        $bytes = $this->module();
        // Signature valide, mais émise pour le module « crm » : on ne peut pas la réutiliser.
        $headers = $this->signed($bytes, code: 'crm');
        $this->refused('marketplace.package.bad_signature', fn () => $this->downloader($bytes, $headers)->downloadAndExtract('demo'));

        // Signée en 1.3.0 alors que le manifeste dit 1.2.0.
        $this->refused('marketplace.package.manifest_mismatch', fn () => $this->downloader($bytes, $this->signed($bytes, version: '1.3.0'))->downloadAndExtract('demo'));
    }

    public function testLeManifesteDoitDeclarerLeModuleDemande(): void
    {
        $bytes = $this->zip(['Demo/module.php' => self::manifest('crm')]);
        $this->refused('marketplace.package.manifest_mismatch', fn () => $this->downloader($bytes, $this->signed($bytes))->downloadAndExtract('demo'));
    }

    // ── Chemins et contenu de l'archive ───────────────────────────────────

    /** @return iterable<string, array{0: array<string, string>, 1: string}> */
    public static function unsafeArchives(): iterable
    {
        yield 'remontée de dossier' => [['Demo/module.php' => self::manifest(), 'Demo/../../evil.php' => '<?php'], 'marketplace.package.unsafe_path'];
        yield 'chemin absolu' => [['/tmp/evil.php' => '<?php'], 'marketplace.package.unsafe_path'];
        yield 'barre oblique inverse' => [['Demo\\..\\evil.php' => '<?php'], 'marketplace.package.unsafe_path'];
        yield 'dossier de premier niveau invalide' => [['demo/module.php' => self::manifest()], 'marketplace.package.unsafe_path'];
        yield 'plusieurs dossiers' => [['Demo/module.php' => self::manifest(), 'Other/x.php' => '<?php'], 'marketplace.package.several_roots'];
        yield 'fichier à la racine' => [['module.php' => self::manifest()], 'marketplace.package.unsafe_path'];
        yield 'archive bombe' => [['Demo/module.php' => self::manifest(), 'Demo/big.txt' => str_repeat('A', 8 * 1024 * 1024)], 'marketplace.package.too_large'];
    }

    /**
     * @dataProvider unsafeArchives
     *
     * @param array<string, string> $files
     */
    public function testUneArchiveAuxCheminsDangereuxEstRefusee(array $files, string $key): void
    {
        $bytes = $this->zip($files);
        $this->refused($key, fn () => $this->downloader($bytes, $this->signed($bytes))->downloadAndExtract('demo'));
        self::assertFileDoesNotExist($this->root.'/evil.php');
        self::assertFileDoesNotExist('/tmp/evil.php');
    }

    public function testUnLienSymboliqueEstRefuse(): void
    {
        $bytes = $this->zip(['Demo/module.php' => self::manifest(), 'Demo/link' => '/etc/passwd'], static function (\ZipArchive $zip): void {
            $zip->setExternalAttributesName('Demo/link', \ZipArchive::OPSYS_UNIX, 0o120777 << 16);
        });
        $this->refused('marketplace.package.unsafe_path', fn () => $this->downloader($bytes, $this->signed($bytes))->downloadAndExtract('demo'));
    }

    public function testUnModuleDejaPresentNEstJamaisEcrase(): void
    {
        mkdir($this->modules.'/Demo');
        file_put_contents($this->modules.'/Demo/module.php', self::manifest('demo', '1.0.0'));
        $bytes = $this->module();

        try {
            $this->downloader($bytes, $this->signed($bytes))->downloadAndExtract('demo');
            self::fail('Refus attendu');
        } catch (MarketplaceException $e) {
            self::assertSame('marketplace.package.already_present', $e->getMessage());
            self::assertSame(409, $e->status);
        }
        self::assertStringContainsString("'1.0.0'", (string) file_get_contents($this->modules.'/Demo/module.php'));
    }

    // ── Configuration et transport ────────────────────────────────────────

    public function testSansConfigurationLeTelechargementEstDesactive(): void
    {
        $bytes = $this->module();
        $this->refused('marketplace.disabled', fn () => $this->downloader($bytes, $this->signed($bytes), config: new MarketplaceConfig())->downloadAndExtract('demo'));
        $this->refused('marketplace.config.no_key', fn () => $this->downloader($bytes, $this->signed($bytes), config: new MarketplaceConfig(self::URL))->downloadAndExtract('demo'));
        $this->refused('marketplace.config.invalid_key', fn () => $this->downloader($bytes, $this->signed($bytes), config: new MarketplaceConfig(self::URL, null, 'pas-une-cle'))->downloadAndExtract('demo'));
        self::assertSame([], $this->requested, 'Aucun appel réseau sans configuration valide');
        self::assertFalse((new MarketplaceConfig(self::URL, null, 'pas-une-cle'))->isEnabled());
    }

    public function testUneAdresseNonChiffreeEstRefuseeSaufEnLocal(): void
    {
        $bytes = $this->module();
        $this->refused('marketplace.config.insecure_url', fn () => $this->downloader($bytes, $this->signed($bytes), config: new MarketplaceConfig('http://marketplace.example', null, $this->keys['public']))->downloadAndExtract('demo'));

        $this->downloader($bytes, $this->signed($bytes), config: new MarketplaceConfig('http://localhost:8090', null, $this->keys['public']))->downloadAndExtract('demo');
        self::assertFileExists($this->modules.'/Demo/module.php');
    }

    public function testUnCodeInvalideNeQuittePasLeServeur(): void
    {
        $this->refused('marketplace.invalid_code', fn () => $this->downloader('')->downloadAndExtract('../etc'));
        $this->refused('marketplace.invalid_code', fn () => $this->downloader('')->downloadAndExtract('Demo'));
        self::assertSame([], $this->requested);
    }

    public function testUnModuleInconnuDuMarketplace(): void
    {
        $this->refused('marketplace.module_not_found', fn () => $this->downloader('', status: 404)->downloadAndExtract('demo'));
        $this->refused('marketplace.unavailable', fn () => $this->downloader('', status: 500)->downloadAndExtract('demo'));
    }

    public function testUneArchiveTropLourdeEstCoupeeALaLecture(): void
    {
        $body = str_repeat('x', MarketplaceClient::MAX_PACKAGE_BYTES + 1);
        $this->refused('marketplace.package.too_large', fn () => $this->downloader($body)->downloadAndExtract('demo'));
    }

    // ── Mise à jour ───────────────────────────────────────────────────────

    private function installed(string $version): string
    {
        $dir = $this->modules.'/Demo';
        mkdir($dir.'/Installer', 0o750, true);
        file_put_contents($dir.'/module.php', self::manifest('demo', $version));
        file_put_contents($dir.'/Installer/Installer.php', "<?php\n// ancienne version\n");
        file_put_contents($dir.'/Ancien.php', "<?php\n// fichier retiré par la nouvelle version\n");

        return $dir;
    }

    public function testUneMiseAJourRemplaceLeModuleEtGardeLAncien(): void
    {
        $dir = $this->installed('1.0.0');
        $bytes = $this->module('1.2.0');
        $result = $this->downloader($bytes, $this->signed($bytes))->downloadUpdate('demo', $dir, '1.0.0');

        self::assertSame('1.2.0', $result['version']);
        self::assertStringContainsString("'version' => '1.2.0'", (string) file_get_contents($dir.'/module.php'));
        self::assertFileDoesNotExist($dir.'/Ancien.php', 'Le dossier est remplacé, pas fusionné');
        self::assertFileExists($result['backup'].'/Ancien.php', 'Ancienne version sauvegardée');
        self::assertSame([], glob($this->root.'/staging/*') ?: []);

        // Retour arrière : l'ancienne version revient telle quelle.
        $this->downloader('')->restore($result['backup'], $dir);
        self::assertStringContainsString("'version' => '1.0.0'", (string) file_get_contents($dir.'/module.php'));
        self::assertFileExists($dir.'/Ancien.php');
    }

    public function testUneVersionPasPlusRecenteNeRemplaceRien(): void
    {
        $dir = $this->installed('1.2.0');
        $bytes = $this->module('1.2.0');
        try {
            $this->downloader($bytes, $this->signed($bytes))->downloadUpdate('demo', $dir, '1.2.0');
            self::fail('Refus attendu');
        } catch (MarketplaceException $e) {
            self::assertSame('marketplace.package.not_newer', $e->getMessage());
        }
        self::assertFileExists($dir.'/Ancien.php');
    }

    public function testUneMiseAJourAltereeOuMalSigneeNeTouchePasAuModule(): void
    {
        $dir = $this->installed('1.0.0');
        $bytes = $this->module('1.2.0');
        $headers = $this->signed($bytes, secret: PackageSignature::keyPair()['secret']);
        try {
            $this->downloader($bytes, $headers)->downloadUpdate('demo', $dir, '1.0.0');
            self::fail('Refus attendu');
        } catch (MarketplaceException $e) {
            self::assertSame('marketplace.package.bad_signature', $e->getMessage());
        }
        self::assertFileExists($dir.'/Ancien.php');
        self::assertDirectoryDoesNotExist($this->root.'/module-backups');
    }

    public function testLeDossierDeLArchiveDoitEtreCeluiDuModule(): void
    {
        $dir = $this->installed('1.0.0');
        rename($dir, $this->modules.'/AutreNom');
        $bytes = $this->module('1.2.0');
        try {
            $this->downloader($bytes, $this->signed($bytes))->downloadUpdate('demo', $this->modules.'/AutreNom', '1.0.0');
            self::fail('Refus attendu');
        } catch (MarketplaceException $e) {
            self::assertSame('marketplace.package.manifest_mismatch', $e->getMessage());
        }
        self::assertFileExists($this->modules.'/AutreNom/Ancien.php');
    }

    public function testTroisSauvegardesSontGardees(): void
    {
        $dir = $this->installed('1.0.0');
        foreach (['1.1.0', '1.2.0', '1.3.0', '1.4.0'] as $i => $version) {
            $bytes = $this->module($version);
            $this->downloader($bytes, $this->signed($bytes, version: $version))->downloadUpdate('demo', $dir, $i ? ['1.1.0', '1.2.0', '1.3.0'][$i - 1] : '1.0.0');
        }
        self::assertCount(ModuleDownloader::BACKUPS_KEPT, glob($this->root.'/module-backups/Demo-*', GLOB_ONLYDIR) ?: []);
    }

    public function testUnModulePayantSansAbonnementEstRefuseAvecUnMessageClair(): void
    {
        $this->refused('marketplace.subscription_required', fn () => $this->downloader('{"error":"x"}', [], 402)->downloadAndExtract('demo'));
        $this->refused('marketplace.token_refused', fn () => $this->downloader('', [], 401)->downloadAndExtract('demo'));
    }
}
