<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Company;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Sauvegarde puis restauration : la base et les fichiers reviennent à l'état
 * sauvegardé, une archive étrangère est refusée, la rotation garde les plus récentes.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class BackupTest extends ApiTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/erpagile-backup-test-'.bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->dir);
        parent::tearDown();
    }

    private function command(string $name): CommandTester
    {
        return new CommandTester((new Application(self::$kernel))->find($name));
    }

    public function testUneSauvegardeRestaureLaBaseEtLesFichiers(): void
    {
        $uploads = (string) static::getContainer()->getParameter('app.uploads_path');
        (new Filesystem())->dumpFile($uploads.'/backup-test/marker.txt', 'avant');

        $company = $this->em->getRepository(Company::class)->findOneBy([], ['createdAt' => 'ASC']);
        $id = $company->getId();
        $name = $company->getName();

        $backup = $this->command('erpagile:backup');
        self::assertSame(0, $backup->execute(['--dir' => $this->dir]), $backup->getDisplay());
        $archives = glob($this->dir.'/erpagile-*.tar.gz');
        self::assertCount(1, $archives);

        // Changements après la sauvegarde.
        $company->setName($name.' (après sauvegarde)');
        $this->em->flush();
        file_put_contents($uploads.'/backup-test/marker.txt', 'après');
        file_put_contents($uploads.'/backup-test/new.txt', 'ajouté');

        // La base de test est créée par le schéma, sans historique de
        // migrations : on ne les rejoue pas ici.
        $restore = $this->command('erpagile:restore');
        self::assertSame(0, $restore->execute(['archive' => $archives[0], '--force' => true, '--no-safety-backup' => true, '--skip-migrations' => true]), $restore->getDisplay());

        $this->em->clear();
        self::assertSame($name, $this->em->getRepository(Company::class)->find($id)?->getName(), 'Base restaurée');
        self::assertSame('avant', file_get_contents($uploads.'/backup-test/marker.txt'), 'Fichier restauré');
        self::assertFileDoesNotExist($uploads.'/backup-test/new.txt', 'Fichier ajouté depuis retiré');
        (new Filesystem())->remove($uploads.'/backup-test');

        // L'API répond toujours.
        $this->request('GET', '/api/modules');
        $this->assertStatus(200);
    }

    public function testUneArchiveEtrangereEstRefuseeEtLaRotationGardeLesPlusRecentes(): void
    {
        $fs = new Filesystem();
        $fs->mkdir($this->dir);
        $foreign = $this->dir.'/erpagile-20200101-000000.tar.gz';
        $fs->dumpFile($this->dir.'/x/readme.txt', 'rien');
        exec(sprintf('tar -czf %s -C %s readme.txt', escapeshellarg($foreign), escapeshellarg($this->dir.'/x')));

        $restore = $this->command('erpagile:restore');
        self::assertSame(1, $restore->execute(['archive' => $foreign, '--force' => true]));
        self::assertStringContainsString('ERP Agile', $restore->getDisplay());

        foreach (['20200102-000000', '20200103-000000'] as $stamp) {
            $fs->copy($foreign, "{$this->dir}/erpagile-{$stamp}.tar.gz");
        }
        $backup = $this->command('erpagile:backup');
        self::assertSame(0, $backup->execute(['--dir' => $this->dir, '--keep' => '2']));
        $left = array_map('basename', glob($this->dir.'/erpagile-*.tar.gz'));
        self::assertCount(2, $left);
        self::assertContains('erpagile-20200103-000000.tar.gz', $left);
        self::assertNotContains('erpagile-20200101-000000.tar.gz', $left);
    }
}
