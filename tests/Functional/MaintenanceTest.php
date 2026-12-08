<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Shared\Enum\UserType;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Carte d'identité publique du serveur (applications installées) et écran
 * Maintenance : opérations en boutons, réservées aux administrateurs, jouées
 * en arrière-plan avec leur journal, une à la fois.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class MaintenanceTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Exécutions des tests précédents : sans cela, une opération restée « en attente » bloquerait celle-ci.
        (new \Symfony\Component\Filesystem\Filesystem())->remove(static::getContainer()->getParameter('kernel.project_dir').'/var/maintenance/test');
    }

    public function testLaCarteDuServeurEstPubliqueEtSansSecret(): void
    {
        $this->client->request('GET', '/system/instance', server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_ORIGIN' => 'tauri://localhost']);
        $this->assertStatus(200);
        $info = $this->json();
        self::assertSame('erpagile', $info['product']);
        self::assertMatchesRegularExpression('/^\d+\.\d+\.\d+/', $info['version']);
        self::assertSame(1, $info['apiVersion']);
        self::assertTrue($info['installed']);
        self::assertNotEmpty($info['name']);
        self::assertSame(['apiVersion', 'downloadsUrl', 'installed', 'license', 'logo', 'minClientApi', 'name', 'product', 'publicUrl', 'version', 'website'], self::sortedKeys($info), 'Rien d\'autre que la carte publique');
        // L'application de bureau (origine tauri://localhost) est admise par CORS.
        self::assertSame('tauri://localhost', $this->client->getResponse()->headers->get('Access-Control-Allow-Origin'));
    }

    /** @param array<string, mixed> $data */
    private static function sortedKeys(array $data): array
    {
        $keys = array_keys($data);
        sort($keys);

        return $keys;
    }

    public function testSeulUnAdministrateurVoitLaMaintenance(): void
    {
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => 'caissier.maintenance@example.com']) ?? (new User())
            ->setEmail('caissier.maintenance@example.com')
            ->setUsername('caissier_maintenance')
            ->setFirstName('Caissier')
            ->setLastName('Tests')
            ->setUserType(UserType::USER)
            ->setPassword('irrelevant')
            ->setDefaultCompany($this->company);
        $user->addAuthorizedCompany($this->company);
        $this->em->persist($user);
        $this->em->flush();

        $this->requestAs($this->tokenFor($user), 'GET', '/api/system/maintenance');
        $this->assertStatus(403);
        $this->requestAs($this->tokenFor($user), 'POST', '/api/system/maintenance/run', ['action' => 'cache_clear']);
        $this->assertStatus(403);
    }

    public function testUneOperationSeJoueEnArrierePlanAvecSonJournal(): void
    {
        $this->request('GET', '/api/system/maintenance');
        $this->assertStatus(200);
        $status = $this->json();
        self::assertSame('source', $status['server']['mode']);
        self::assertTrue($status['server']['database']);
        $actions = array_column($status['actions'], null, 'code');
        self::assertFalse($actions['update_server']['available'], 'Pas de conteneur de mise à jour ici');
        self::assertNotEmpty($actions['update_server']['reasonText']);
        self::assertContains('crm', array_column($actions['reseed_ui']['params'][0]['options'], 'value'));

        // Choix fermés : pas de module inconnu, pas de commande libre.
        $this->request('POST', '/api/system/maintenance/run', ['action' => 'module_migrate', 'params' => ['module' => '../../etc']]);
        $this->assertStatus(422);
        $this->request('POST', '/api/system/maintenance/run', ['action' => 'rm -rf']);
        $this->assertStatus(422);
        $this->request('POST', '/api/system/maintenance/run', ['action' => 'update_server']);
        $this->assertStatus(422);

        $this->request('POST', '/api/system/maintenance/run', ['action' => 'reseed_ui', 'params' => ['module' => 'crm']]);
        $this->assertStatus(202);
        $run = $this->json()['run'];
        self::assertSame('pending', $run['state']);
        self::assertCount(1, $run['steps']);
        self::assertArrayNotHasKey('argv', $run['steps'][0], 'La commande exacte reste côté serveur');

        // Une seule opération à la fois.
        $this->request('POST', '/api/system/maintenance/run', ['action' => 'sync_modules']);
        $this->assertStatus(409);

        $tester = new CommandTester((new Application(self::$kernel))->find('erpagile:maintenance:run'));
        self::assertSame(0, $tester->execute(['id' => $run['id']]));

        $this->request('GET', '/api/system/maintenance/runs/'.$run['id']);
        $this->assertStatus(200);
        self::assertSame('done', $this->json()['run']['state']);
        self::assertSame('done', $this->json()['run']['steps'][0]['state']);
        self::assertStringContainsString('bin/console erpagile:module:reseed-ui crm', $this->json()['log']);
        self::assertStringContainsString('✓', $this->json()['log']);

        // Rejouée ? Non.
        self::assertSame(1, $tester->execute(['id' => $run['id']]));

        $this->request('GET', '/api/system/maintenance');
        self::assertSame($run['id'], $this->json()['runs'][0]['id']);
        self::assertSame('done', $this->json()['runs'][0]['state']);
    }

    /**
     * Le dossier du projet appartient souvent à un autre utilisateur que PHP
     * (dossier partagé avec l'ordinateur) : git y travaille quand même, et une
     * étape en échec laisse au journal le conseil traduit qui la concerne.
     */
    public function testGitTravailleDansLeProjetEtUnEchecDonneSonConseil(): void
    {
        $runs = static::getContainer()->get(\App\Core\Maintenance\MaintenanceRuns::class);
        $run = $runs->start('update_source', [], [
            ['label' => 'maintenance.step.git_pull', 'args' => [], 'argv' => ['git', 'config', '--get-all', 'safe.directory'], 'title' => 'Git', 'hintText' => 'Conseil git'],
            ['label' => 'maintenance.step.composer', 'args' => [], 'argv' => ['git', 'rev-parse', '--verify', 'ref-inexistante-'.bin2hex(random_bytes(4))], 'title' => 'Échoue', 'hintText' => 'Conseil composer'],
        ], 'test', ['done' => 'Terminé', 'failed' => 'Échec']);
        self::assertIsArray($run);

        $tester = new CommandTester((new Application(self::$kernel))->find('erpagile:maintenance:run'));
        self::assertSame(1, $tester->execute(['id' => $run['id']]));
        $log = $runs->logTail($run['id']);
        $projectDir = static::getContainer()->getParameter('kernel.project_dir');
        self::assertStringContainsString($projectDir, $log, 'Dossier du projet déclaré sûr pour git');
        self::assertStringNotContainsString('Conseil git', $log, 'Pas de conseil pour une étape réussie');
        self::assertStringContainsString('→ Conseil composer', $log);
        self::assertStringContainsString('✗ Échec', $log);

        // Les étapes de la vraie mise à jour portent leur conseil, traduit au lancement.
        $plan = static::getContainer()->get(\App\Core\Maintenance\MaintenanceCatalog::class)->plan('update_source', []);
        if (is_array($plan)) {
            self::assertContains('maintenance.hint.git_pull', array_column($plan, 'hint'));
        }
    }

    /**
     * Charger la démonstration depuis l'écran : nom de société facultatif,
     * transmis à la commande ; sans nom, un nom déjà pris devient « Démo 2 — … ».
     */
    public function testLaDemonstrationPrendUnNomLibreOuLeNomSaisi(): void
    {
        $catalog = static::getContainer()->get(\App\Core\Maintenance\MaintenanceCatalog::class);
        $plan = $catalog->plan('demo_load', ['country' => 'ci', 'users' => true, 'company_name' => "  Ma démo\nbis "]);
        self::assertIsArray($plan);
        self::assertContains('--name=Ma démo bis', $plan[0]['argv']);
        self::assertContains('--users', $plan[0]['argv']);

        $plan = $catalog->plan('demo_load', ['country' => 'ci', 'company_name' => '']);
        self::assertIsArray($plan);
        self::assertSame([], array_values(array_filter($plan[0]['argv'], static fn (string $a) => str_starts_with($a, '--name'))));
        self::assertSame('maintenance.company_name_too_long', $catalog->plan('demo_load', ['country' => 'ci', 'company_name' => str_repeat('x', 101)]));

        $this->request('GET', '/api/system/maintenance');
        $demo = array_values(array_filter($this->json()['actions'], static fn (array $a) => 'demo_load' === $a['code']))[0];
        self::assertContains('company_name', array_column($demo['params'], 'name'));

        $taken = ['Démo — Lagune Équipement SARL', 'Démo 2 — Lagune Équipement SARL'];
        $exists = static fn (string $n) => in_array($n, $taken, true);
        self::assertSame('Démo 3 — Lagune Équipement SARL', \App\Core\Demo\DemoLoader::freeName('Démo — Lagune Équipement SARL', $exists));
        self::assertSame('Démo 3 — Lagune Équipement SARL', \App\Core\Demo\DemoLoader::freeName('Démo 2 — Lagune Équipement SARL', $exists));
        self::assertSame('Ma société (2)', \App\Core\Demo\DemoLoader::freeName('Ma société', static fn (string $n) => 'Ma société' === $n));
    }
}
