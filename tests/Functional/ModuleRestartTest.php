<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Core\Module\ModuleManager;
use App\Entity\Module;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Module arrivé du Marketplace pendant la requête : ses entités ne sont pas
 * encore connues de Doctrine (cache construit avant son arrivée).
 * L'installation répond 202 et se termine à l'appel suivant, sans laisser le
 * module « installé » à moitié.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ModuleRestartTest extends ApiTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = static::getContainer()->getParameter('kernel.project_dir').'/src/Modules/Zzarrive';
        (new Filesystem())->dumpFile($this->dir.'/module.php', "<?php\nreturn ['code' => 'zzarrive', 'name' => 'Arrivé', 'version' => '1.0.0', 'pricing' => ['type' => 'free']];\n");
        (new Filesystem())->dumpFile($this->dir.'/Domain/Entity/Thing.php', "<?php\nnamespace App\\Modules\\Zzarrive\\Domain\\Entity;\nfinal class Thing {}\n");
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->getConnection()->executeStatement("DELETE FROM modules WHERE code = 'zzarrive'");
        parent::tearDown();
    }

    public function testUnModuleArriveSInstalleAuDeuxiemeAppel(): void
    {
        $this->requireModules('hotel');

        $manager = static::getContainer()->get(ModuleManager::class);
        self::assertTrue($manager->isMapped('hotel'));
        self::assertFalse($manager->isMapped('zzarrive'));

        $this->request('POST', '/api/modules/zzarrive/install');
        $this->assertStatus(202);
        self::assertTrue($this->json()['pending']);
        self::assertSame(['zzarrive'], $this->json()['modules']);

        $module = static::getContainer()->get(EntityManagerInterface::class)->getRepository(Module::class)->findOneBy(['code' => 'zzarrive']);
        self::assertNotNull($module, 'Le module est connu, en attente');
        self::assertFalse($module->isInstalled());
    }
}
