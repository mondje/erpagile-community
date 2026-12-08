<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Core\Module\Package\PackageSignature;
use App\Core\Module\Package\SafeZipExtractor;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Chaîne de l'éditeur : chaque module livré s'empaquette, se signe, et son
 * archive passe l'extraction stricte de l'instance. Côté instance, demander un
 * module absent sans Marketplace configuré donne un refus clair, sans appel réseau.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ModulePackageTest extends ApiTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/erp-pkg-'.bin2hex(random_bytes(4));
        mkdir($this->dir, 0o700, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
        parent::tearDown();
    }

    public function testChaqueModuleLivreSEmpaquetteEtPasseLExtractionStricte(): void
    {
        $application = new Application(static::$kernel);
        $keygen = new CommandTester($application->find('erpagile:marketplace:keygen'));
        self::assertSame(0, $keygen->execute(['--out' => $this->dir.'/signing.key']));
        self::assertSame('0600', substr(sprintf('%o', fileperms($this->dir.'/signing.key')), -4));
        preg_match('/^([A-Za-z0-9+\/=]{44})$/m', $keygen->getDisplay(), $public);
        self::assertNotEmpty($public, 'Clé publique affichée');
        self::assertStringNotContainsString(trim((string) file_get_contents($this->dir.'/signing.key')), $keygen->getDisplay(), 'La clé secrète n\'est jamais affichée');

        $package = new CommandTester($application->find('erpagile:module:package'));
        foreach (array_keys(self::modules()) as $code) {
            self::assertSame(0, $package->execute(['code' => $code, '--key-file' => $this->dir.'/signing.key', '--out' => $this->dir.'/out']), $package->getDisplay());

            $meta = json_decode((string) file_get_contents((string) (glob($this->dir."/out/{$code}-*.json") ?: [''])[0]), true);
            $zip = $this->dir."/out/{$code}-{$meta['version']}.zip";
            self::assertSame($meta['sha256'], hash_file('sha256', $zip));
            self::assertTrue(PackageSignature::verify(PackageSignature::message($code, $meta['version'], $meta['sha256']), $meta['signature'], [base64_decode($public[1])]));

            $top = (new SafeZipExtractor())->extract($zip, $this->dir."/extract/{$code}");
            self::assertSame(self::modules()[$code], $top);
            self::assertFileExists($this->dir."/extract/{$code}/{$top}/module.php");
        }
    }

    public function testTousLesModulesSEmpaquettentEnUneFois(): void
    {
        $application = new Application(static::$kernel);
        (new CommandTester($application->find('erpagile:marketplace:keygen')))->execute(['--out' => $this->dir.'/signing.key']);
        $package = new CommandTester($application->find('erpagile:module:package'));

        self::assertSame(0, $package->execute(['--all' => true, '--key-file' => $this->dir.'/signing.key', '--out' => $this->dir.'/all']), $package->getDisplay());
        $codes = array_map(static fn (string $f) => (string) json_decode((string) file_get_contents($f), true)['code'], glob($this->dir.'/all/*.json') ?: []);
        sort($codes);
        foreach (array_keys(self::modules()) as $code) {
            self::assertContains($code, $codes, 'Module livré présent dans le lot');
        }
        self::assertContains('admin', $codes, 'Le module du socle est publié aussi (mises à jour)');
        self::assertNotContains('sales', $codes, "Module en chantier ('marketplace' => false) : jamais empaqueté");
        self::assertCount(count($codes), glob($this->dir.'/all/*.zip') ?: []);

        self::assertSame(2, $package->execute(['code' => 'crm', '--all' => true, '--key-file' => $this->dir.'/signing.key']), 'Code et --all : refusé');
    }

    public function testLaCleSecreteNeSEcritPasDansLeProjet(): void
    {
        $keygen = new CommandTester((new Application(static::$kernel))->find('erpagile:marketplace:keygen'));
        self::assertSame(1, $keygen->execute(['--out' => static::getContainer()->getParameter('kernel.project_dir').'/var/signing.key']));
        self::assertFileDoesNotExist(static::getContainer()->getParameter('kernel.project_dir').'/var/signing.key');
    }

    public function testUnModuleAbsentSansMarketplaceDonneUnRefusClair(): void
    {
        $this->request('POST', '/api/modules/inventaire_magique/install');
        $this->assertStatus(503);
        self::assertStringContainsString('the Marketplace is not configured (MARKETPLACE_URL)', $this->json()['error']);

        $this->request('POST', '/api/modules/Etc..Passwd/install');
        self::assertContains($this->client->getResponse()->getStatusCode(), [400, 404]);
    }
}
