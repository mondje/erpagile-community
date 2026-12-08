<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Core\Backup\BackupService;
use App\Core\Demo\DemoLoader;
use App\Core\Demo\PublicDemo;
use App\Core\Schedule\Job\DemoResetJob;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Instance de démonstration publique : fermée par défaut, profils publiés pour
 * l'écran de connexion, tâche de remise à zéro.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class PublicDemoTest extends ApiTestCase
{
    private function demo(bool $enabled, ?string $password = 'motdepasse-public'): PublicDemo
    {
        $c = static::getContainer();

        return new PublicDemo($c->get(Connection::class), $c->get(EntityManagerInterface::class), $c->get(BackupService::class), $c->get(DemoLoader::class), sys_get_temp_dir().'/demo-'.bin2hex(random_bytes(3)), $enabled, $password, '02:30');
    }

    public function testFermeeParDefautEtRefuseDEffacer(): void
    {
        $this->request('GET', '/system/instance');
        $this->assertStatus(200);
        self::assertNull($this->json()['demo'] ?? null, 'Aucune démonstration hors DEMO_MODE');

        $demo = $this->demo(false);
        self::assertNull($demo->publicInfo());
        $this->expectException(\RuntimeException::class);
        $demo->reset();
    }

    public function testProfilsPubliesEtTacheNocturne(): void
    {
        $db = static::getContainer()->get(Connection::class);
        $db->executeStatement("DELETE FROM instance_settings WHERE setting_key = 'demo_accounts'");
        $db->executeStatement("INSERT INTO instance_settings (setting_key, setting_value, updated_at) VALUES ('demo_accounts', ?, NOW())", [json_encode([['email' => 'direction@lagune-equipement.demo', 'name' => "Koffi N'Dri", 'role' => 'Direction']])]);
        try {
            $info = $this->demo(true)->publicInfo();
            self::assertSame('motdepasse-public', $info['password']);
            self::assertSame('02:30', $info['resetAt']);
            self::assertSame('direction@lagune-equipement.demo', $info['accounts'][0]['email']);

            self::assertNull($this->demo(true, 'court')->publicInfo(), 'Mot de passe trop court : démonstration fermée');

            $job = new DemoResetJob($this->demo(true), sys_get_temp_dir(), 'test');
            self::assertSame('daily:02:30', $job->defaultRule());
            self::assertTrue($job->enabledByDefault());
            self::assertSame('error', $job->run(new \DateTimeImmutable(), [])->status, 'Sans installation de base, rien n\'est effacé');
            self::assertSame('skipped', (new DemoResetJob($this->demo(false), sys_get_temp_dir(), 'test'))->run(new \DateTimeImmutable(), [])->status);
        } finally {
            $db->executeStatement("DELETE FROM instance_settings WHERE setting_key = 'demo_accounts'");
        }
    }
}
