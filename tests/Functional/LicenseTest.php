<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Core\License\InstanceIdentity;
use App\Core\License\LicenseRegistry;
use App\Core\License\LicenseToken;
use App\Core\Module\Package\MarketplaceConfig;
use App\Core\Module\Package\PackageSignature;
use App\Entity\Company;
use App\Entity\ModuleLicense;
use App\Entity\User;
use App\Shared\Enum\UserType;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Licence annuelle par instance d'un module sur abonnement : lecture seule sans
 * licence ou après le délai de grâce (administrateurs compris), activation
 * d'une clé signée pour cette instance, horloge qui ne recule pas.
 *
 * Le test remplace les manifestes par celui d'un module Projets sur abonnement,
 * sans essai gratuit d'abord (lecture seule immédiate sans licence), puis avec
 * un essai de 30 jours.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class LicenseTest extends ApiTestCase
{
    private string $manifests;
    /** @var array{public: string, secret: string} */
    private array $keys;
    private LicenseRegistry $registry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client->disableReboot();

        $this->manifests = sys_get_temp_dir().'/erp-lic-'.bin2hex(random_bytes(4));
        mkdir($this->manifests.'/Project', 0o700, true);
        $this->keys = PackageSignature::keyPair();
        $this->clean();
        // Les tests de l'essai gratuit ont « Essai » dans leur nom.
        $this->useManifest(str_contains($this->getName(false), 'Essai') ? 30 : 0);
    }

    /** Manifeste de substitution du module Projets, et registre qui le lit. */
    private function useManifest(int $trialDays): void
    {
        file_put_contents($this->manifests.'/Project/module.php', "<?php\nreturn ['code' => 'project', 'name' => 'Projets', 'version' => '1.0.0', 'pricing' => ['type' => 'subscription', 'trialDays' => {$trialDays}]];\n");
        $container = static::getContainer();
        $this->registry = new LicenseRegistry($this->em, $container->get(InstanceIdentity::class), new MarketplaceConfig('https://marketplace.example', null, $this->keys['public']), $this->manifests);
        $container->set(LicenseRegistry::class, $this->registry);
    }

    protected function tearDown(): void
    {
        $this->clean();
        (new Filesystem())->remove($this->manifests);
        parent::tearDown();
    }

    private function clean(): void
    {
        $this->em->getConnection()->executeStatement("DELETE FROM module_licenses WHERE module_code IN ('project', '*')");
        $this->em->getConnection()->executeStatement("DELETE FROM instance_settings WHERE setting_key IN ('license_last_seen', 'trial_started:project')");
    }

    private function instance(): string
    {
        return static::getContainer()->get(InstanceIdentity::class)->id();
    }

    private function token(string $expires, ?string $instance = null, ?string $secret = null, int $grace = 15): string
    {
        return LicenseToken::issue($secret ?? $this->keys['secret'], 'LIC-TEST-'.bin2hex(random_bytes(2)), $instance ?? $this->instance(), ['project' => $expires], 'Client de test', (new \DateTimeImmutable('-1 year'))->format('Y-m-d'), $grace);
    }

    private function createProject(): int
    {
        $this->request('POST', '/api/project/projects/create', ['companyId' => $this->company->getId(), 'name' => 'Projet sous licence '.bin2hex(random_bytes(2))]);

        return $this->client->getResponse()->getStatusCode();
    }

    /** @return array<string, mixed> */
    private function projectStatus(): array
    {
        $this->request('GET', '/api/licenses');
        $this->assertStatus(200);
        foreach ($this->json()['data'] as $row) {
            if ('project' === $row['module']) {
                return $row;
            }
        }
        self::fail('Module Projets absent de /api/licenses');
    }

    public function testSansLicenceLeModuleEstEnLectureSeulePourTous(): void
    {
        self::assertSame('missing', $this->projectStatus()['state']);
        self::assertSame($this->instance(), $this->json()['instanceId'], 'L\'administrateur voit l\'identifiant d\'instance');

        // Administrateur compris : la licence n'est pas une question de droits.
        self::assertSame(402, $this->createProject());
        self::assertStringContainsString('read-only', $this->json()['error']);
        self::assertSame('missing', $this->json()['license']['state']);

        // La lecture reste permise.
        $this->request('GET', '/api/project/projects?companyId='.$this->company->getId());
        $this->assertStatus(200);
    }

    public function testUneLicenceValideRendLEcriture(): void
    {
        $this->request('POST', '/api/licenses', ['token' => $this->token((new \DateTimeImmutable('+200 days'))->format('Y-m-d'))]);
        $this->assertStatus(200);
        self::assertSame(['project'], $this->json()['applied']);
        self::assertSame('active', $this->projectStatus()['state']);
        self::assertSame(201, $this->createProject());
    }

    public function testEcheanceProcheDelaiDeGraceEtExpiration(): void
    {
        $this->request('POST', '/api/licenses', ['token' => $this->token((new \DateTimeImmutable('+10 days'))->format('Y-m-d'), grace: 15)]);
        $this->assertStatus(200);
        self::assertSame('expiring', $this->projectStatus()['state']);
        self::assertSame(10, $this->projectStatus()['daysLeft']);

        self::assertSame('grace', $this->registry->status('project', new \DateTimeImmutable('+20 days'))['state']);
        self::assertTrue($this->registry->status('project', new \DateTimeImmutable('+20 days'))['writable']);

        $expired = $this->registry->status('project', new \DateTimeImmutable('+26 days'));
        self::assertSame('expired', $expired['state']);
        self::assertFalse($expired['writable']);
    }

    public function testReculerLHorlogeNeProlongePasLaLicence(): void
    {
        $this->request('POST', '/api/licenses', ['token' => $this->token((new \DateTimeImmutable('+5 days'))->format('Y-m-d'), grace: 0)]);
        $this->assertStatus(200);

        // Le serveur a vu le +30 jours ; ramené ensuite à la date réelle, il reste au +30.
        self::assertSame('expired', $this->registry->status('project', new \DateTimeImmutable('+30 days'))['state']);
        self::assertSame('expired', $this->registry->status('project', new \DateTimeImmutable('today'))['state']);
    }

    public function testUneCleRefuseeNeChangeRien(): void
    {
        $future = (new \DateTimeImmutable('+200 days'))->format('Y-m-d');

        $this->request('POST', '/api/licenses', ['token' => $this->token($future, instance: '00000000-0000-4000-8000-000000000000')]);
        $this->assertStatus(422);
        self::assertStringContainsString('another installation', $this->json()['error']);

        $this->request('POST', '/api/licenses', ['token' => $this->token($future, secret: PackageSignature::keyPair()['secret'])]);
        $this->assertStatus(422);

        $this->request('POST', '/api/licenses', ['token' => 'EAL1.n.importe.quoi']);
        $this->assertStatus(422);

        $this->request('POST', '/api/licenses', ['token' => '']);
        $this->assertStatus(400);

        self::assertSame('missing', $this->projectStatus()['state']);
        self::assertNull($this->em->getRepository(ModuleLicense::class)->findOneBy(['moduleCode' => 'project']));
    }

    public function testUneLicencePlusCourteNeRemplacePasLaLicenceEnCours(): void
    {
        $this->request('POST', '/api/licenses', ['token' => $this->token((new \DateTimeImmutable('+300 days'))->format('Y-m-d'))]);
        $this->assertStatus(200);
        $this->request('POST', '/api/licenses', ['token' => $this->token((new \DateTimeImmutable('+100 days'))->format('Y-m-d'))]);
        $this->assertStatus(422);
        self::assertSame((new \DateTimeImmutable('+300 days'))->format('Y-m-d'), $this->projectStatus()['expiresAt']);
    }

    public function testSeulUnAdministrateurActiveUneLicence(): void
    {
        $company = $this->em->getRepository(Company::class)->find($this->company->getId());
        $uid = bin2hex(random_bytes(4));
        $user = (new User())->setEmail("lic.{$uid}@example.com")->setUsername("lic_{$uid}")
            ->setFirstName('Awa')->setLastName('Licence')->setUserType(UserType::USER)->setPassword('x')->setDefaultCompany($company);
        $user->addAuthorizedCompany($company);
        $this->em->persist($user);
        $this->em->flush();
        $token = $this->tokenFor($user);

        $this->requestAs($token, 'GET', '/api/licenses');
        $this->assertStatus(200);
        self::assertNull($this->json()['instanceId'], 'Identifiant d\'instance réservé aux administrateurs');

        $this->requestAs($token, 'POST', '/api/licenses', ['token' => $this->token((new \DateTimeImmutable('+200 days'))->format('Y-m-d'))]);
        $this->assertStatus(403);
    }

    /** Oublie les états mémorisés pour la requête en cours (comme une requête neuve). */
    private function forgetCachedStatus(): void
    {
        (new \ReflectionProperty(LicenseRegistry::class, 'cache'))->setValue($this->registry, []);
    }

    public function testLEssaiGratuitPermetDeTravaillerTrenteJours(): void
    {
        $today = new \DateTimeImmutable('today');

        $status = $this->projectStatus();
        self::assertSame('trial', $status['state']);
        self::assertTrue($status['writable']);
        self::assertSame(30, $status['trialDays']);
        self::assertSame(30, $status['daysLeft']);
        self::assertSame($today->modify('+30 days')->format('Y-m-d'), $status['trialEndsAt']);
        self::assertSame(201, $this->createProject());

        self::assertSame('trial', $this->registry->status('project', $today->modify('+29 days'))['state']);
        $ended = $this->registry->status('project', $today->modify('+30 days'));
        self::assertSame('missing', $ended['state']);
        self::assertFalse($ended['writable']);
        self::assertSame(0, $ended['daysLeft']);
    }

    public function testApresLEssaiLeModulePasseEnLectureSeule(): void
    {
        $this->projectStatus(); // l'essai démarre aujourd'hui
        $this->registry->status('project', new \DateTimeImmutable('+31 days')); // le serveur a vu J+31

        // J+31 reste acquis, même horloge du serveur ramenée à aujourd'hui.
        $this->forgetCachedStatus();
        self::assertSame('missing', $this->projectStatus()['state']);
        self::assertSame(402, $this->createProject());
        self::assertStringContainsString('free trial', $this->json()['error']);

        // Une licence rend l'écriture.
        $this->request('POST', '/api/licenses', ['token' => $this->token((new \DateTimeImmutable('+200 days'))->format('Y-m-d'))]);
        $this->assertStatus(200);
        self::assertSame('active', $this->projectStatus()['state']);
    }

    public function testLEssaiNeRedemarrePasAUneReinstallation(): void
    {
        $this->em->getConnection()->executeStatement("INSERT INTO instance_settings (setting_key, setting_value, updated_at) VALUES ('trial_started:project', ?, NOW())", [(new \DateTimeImmutable('-40 days'))->format('Y-m-d')]);

        $module = $this->em->getRepository(\App\Entity\Module::class)->findOneBy(['code' => 'project']);
        $module->setInstalled(false);
        $this->em->flush();
        $module->setInstalled(true);
        $this->em->flush();

        self::assertSame('missing', $this->projectStatus()['state']);
    }

    /** Clé d'acquisition : échéance AAAA-MM-JJ ou null (sans échéance). */
    private function ownershipToken(?string $until, ?string $instance = null, int $grace = 15): string
    {
        return LicenseToken::issue($this->keys['secret'], 'LIC-ACQ-'.bin2hex(random_bytes(2)), $instance ?? $this->instance(), [], 'Hôtel Lagune', (new \DateTimeImmutable('-1 month'))->format('Y-m-d'), $grace, $until);
    }

    public function testUneAcquisitionSansEcheanceOuvreTousLesModulesPayants(): void
    {
        self::assertSame(402, $this->createProject());

        $this->request('POST', '/api/licenses', ['token' => $this->ownershipToken(null)]);
        $this->assertStatus(200);
        self::assertSame(['*'], $this->json()['applied']);
        self::assertTrue($this->json()['ownership']['perpetual']);
        self::assertSame('Hôtel Lagune', $this->json()['ownership']['customer']);

        $status = $this->projectStatus();
        self::assertSame('active', $status['state']);
        self::assertSame('ownership', $status['kind']);
        self::assertTrue($status['perpetual']);
        self::assertNull($status['daysLeft']);
        self::assertSame(201, $this->createProject());

        // Dans cent ans, toujours ouvert.
        self::assertTrue($this->registry->status('project', new \DateTimeImmutable('+100 years'))['writable']);
    }

    public function testUneAcquisitionEcheloneeSEteintSeuleALEcheance(): void
    {
        $until = (new \DateTimeImmutable('+60 days'))->format('Y-m-d');
        $this->request('POST', '/api/licenses', ['token' => $this->ownershipToken($until, grace: 10)]);
        $this->assertStatus(200);
        self::assertSame($until, $this->projectStatus()['expiresAt']);
        self::assertSame('ownership', $this->projectStatus()['kind']);

        self::assertSame('expiring', $this->registry->status('project', new \DateTimeImmutable('+40 days'))['state']);
        self::assertSame('grace', $this->registry->status('project', new \DateTimeImmutable('+65 days'))['state']);
        // Échéance et grâce passées : le module retombe sur son propre état (aucun abonnement).
        $after = $this->registry->status('project', new \DateTimeImmutable('+71 days'));
        self::assertSame('missing', $after['state']);
        self::assertFalse($after['writable']);
        self::assertSame('expired', $this->registry->ownership(new \DateTimeImmutable('+71 days'))['state']);
    }

    public function testChaqueVersementRepousseLEcheanceJusquALaCleDefinitive(): void
    {
        $this->request('POST', '/api/licenses', ['token' => $this->ownershipToken((new \DateTimeImmutable('+90 days'))->format('Y-m-d'))]);
        $this->assertStatus(200);

        // Une clé plus courte ne raccourcit rien.
        $this->request('POST', '/api/licenses', ['token' => $this->ownershipToken((new \DateTimeImmutable('+30 days'))->format('Y-m-d'))]);
        $this->assertStatus(422);

        // Versement suivant : échéance repoussée.
        $later = (new \DateTimeImmutable('+180 days'))->format('Y-m-d');
        $this->request('POST', '/api/licenses', ['token' => $this->ownershipToken($later)]);
        $this->assertStatus(200);
        self::assertSame($later, $this->json()['ownership']['expiresAt']);

        // Solde : clé sans échéance.
        $this->request('POST', '/api/licenses', ['token' => $this->ownershipToken(null)]);
        $this->assertStatus(200);
        self::assertTrue($this->json()['ownership']['perpetual']);
        $this->request('POST', '/api/licenses', ['token' => $this->ownershipToken(null)]);
        $this->assertStatus(422, 'Déjà acquis sans échéance');
    }

    public function testUneAcquisitionNeSeTransfertPasAUneAutreInstallation(): void
    {
        $this->request('POST', '/api/licenses', ['token' => $this->ownershipToken(null, instance: '00000000-0000-4000-8000-000000000000')]);
        $this->assertStatus(422);
        self::assertStringContainsString('another installation', $this->json()['error']);
        self::assertNull($this->registry->ownership());
        self::assertSame(402, $this->createProject());
    }

    public function testLAbonnementLePlusFavorableLEmporteSurUneAcquisitionProche(): void
    {
        $this->request('POST', '/api/licenses', ['token' => $this->token((new \DateTimeImmutable('+300 days'))->format('Y-m-d'))]);
        $this->assertStatus(200);
        $this->request('POST', '/api/licenses', ['token' => $this->ownershipToken((new \DateTimeImmutable('+20 days'))->format('Y-m-d'))]);
        $this->assertStatus(200);

        $status = $this->projectStatus();
        self::assertSame('subscription', $status['kind']);
        self::assertSame('active', $status['state']);
    }
}
