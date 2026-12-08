<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Core\License\InstanceIdentity;
use App\Core\License\LicenseToken;
use App\Core\Module\MarketplaceClient;
use App\Core\Module\Package\MarketplaceConfig;
use App\Core\Module\Package\PackageSignature;
use App\Entity\User;
use App\Shared\Enum\UserType;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * L'ERP et le Marketplace : catalogue distant vu de l'installation (installer,
 * mettre à jour), et licence récupérée sans copier-coller.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class MarketplaceSyncTest extends ApiTestCase
{
    /** @var array{public: string, secret: string} */
    private array $keys;
    /** @var list<string> */
    private array $calls = [];
    /** @var callable(string): MockResponse */
    private $answer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client->disableReboot();
        $this->keys = PackageSignature::keyPair();
        $config = new MarketplaceConfig('https://marketplace.example/api/v1', 'mkt_jeton', $this->keys['public']);
        $http = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $this->calls[] = $method.' '.$url;

            return ($this->answer)($url);
        });
        $container = static::getContainer();
        $container->set(MarketplaceConfig::class, $config);
        $container->set(MarketplaceClient::class, new MarketplaceClient($http, $config));
        $this->em->getConnection()->executeStatement("DELETE FROM instance_settings WHERE setting_key = 'license_synced_at'");
        $this->em->getConnection()->executeStatement("DELETE FROM module_licenses WHERE module_code = 'payroll'");
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->executeStatement("DELETE FROM module_licenses WHERE module_code = 'payroll'");
        $this->em->getConnection()->executeStatement("DELETE FROM instance_settings WHERE setting_key = 'license_synced_at'");
        parent::tearDown();
    }

    private static function reply(array $data, int $status = 200): MockResponse
    {
        return new MockResponse((string) json_encode($data), ['http_code' => $status, 'response_headers' => ['Content-Type' => 'application/json']]);
    }

    private function license(): string
    {
        $instance = static::getContainer()->get(InstanceIdentity::class)->id();

        return LicenseToken::issue($this->keys['secret'], 'LIC-MKT-1', $instance, ['payroll' => (new \DateTimeImmutable('+1 year'))->format('Y-m-d')], 'Lagune Équipement', (new \DateTimeImmutable('today'))->format('Y-m-d'), 15);
    }

    public function testLaLicencePayeeEnLigneSeRecupereSansCopierColler(): void
    {
        $this->requireModules('payroll');

        $token = $this->license();
        $this->answer = static fn (string $url) => self::reply(['token' => $token]);

        $this->request('POST', '/api/licenses/sync');
        $this->assertStatus(200);
        self::assertSame('updated', $this->json()['status']);
        self::assertSame(['payroll'], $this->json()['applied']);
        self::assertSame(['GET https://marketplace.example/api/v1/licenses/current'], $this->calls);
        $payroll = array_values(array_filter($this->json()['data'], static fn (array $r) => 'payroll' === $r['module']))[0];
        self::assertSame('active', $payroll['state']);

        // Même licence redemandée : rien à changer.
        $this->request('POST', '/api/licenses/sync');
        self::assertSame('unchanged', $this->json()['status']);
    }

    public function testSansAbonnementOuMarketplaceInjoignable(): void
    {
        $this->answer = static fn (string $url) => self::reply(['error' => 'none'], 404);
        $this->request('POST', '/api/licenses/sync');
        $this->assertStatus(200);
        self::assertSame('none', $this->json()['status']);

        $this->answer = static fn (string $url) => self::reply(['error' => 'x'], 500);
        $this->request('POST', '/api/licenses/sync');
        $this->assertStatus(502);
        self::assertStringContainsString('HTTP 500', $this->json()['error']);
    }

    public function testLaLectureDesLicencesSynchroniseDeuxFoisParJourAuPlus(): void
    {
        $token = $this->license();
        $this->answer = static fn (string $url) => self::reply(['token' => $token]);

        $this->request('GET', '/api/licenses');
        $this->assertStatus(200);
        self::assertTrue($this->json()['marketplace']);
        self::assertCount(1, $this->calls);
        $this->request('GET', '/api/licenses');
        self::assertCount(1, $this->calls, 'Pas de nouvel appel avant 12 heures');

        // Marketplace en panne : l'écran des licences s'affiche quand même.
        $this->em->getConnection()->executeStatement("DELETE FROM instance_settings WHERE setting_key = 'license_synced_at'");
        $this->answer = static fn (string $url) => new MockResponse('', ['error' => 'réseau coupé']);
        $this->request('GET', '/api/licenses');
        $this->assertStatus(200);
    }

    public function testLeCatalogueDistantIndiqueQuoiInstallerOuMettreAJour(): void
    {
        $this->requireModules('payroll');

        $this->answer = static fn (string $url) => self::reply(['data' => [
            ['code' => 'payroll', 'name' => 'Paie', 'version' => '9.0.0', 'pricing' => ['type' => 'subscription', 'trialDays' => 30, 'prices' => ['XOF' => 150000]], 'dependencies' => ['hr', 'accounting']],
            ['code' => 'crm', 'name' => 'CRM', 'version' => '1.0.0', 'pricing' => ['type' => 'subscription', 'trialDays' => 30]],
            ['code' => 'fleet', 'name' => 'Flotte', 'version' => '1.0.0', 'pricing' => ['type' => 'subscription', 'trialDays' => 30]],
            ['code' => 'Mauvais Code', 'name' => 'x'],
        ]]);

        // refresh=1 : le cache d'un passage précédent est ignoré.
        $this->request('GET', '/api/modules/marketplace?refresh=1');
        $this->assertStatus(200);
        $rows = array_column($this->json()['modules'], null, 'code');
        self::assertSame(['payroll', 'crm', 'fleet'], array_keys($rows), 'Code invalide écarté');
        self::assertSame(['update', 'none', 'install'], [$rows['payroll']['action'], $rows['crm']['action'], $rows['fleet']['action']]);
        self::assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', (string) $rows['payroll']['installedVersion'], 'Version installée lue en base');
        self::assertSame('trial', $rows['payroll']['license']['state']);
        self::assertFalse($rows['fleet']['present']);

        // Gardé en cache, relu sur demande.
        $this->request('GET', '/api/modules/marketplace');
        self::assertCount(1, array_filter($this->calls, static fn (string $c) => str_ends_with($c, '/modules')));
        $this->request('GET', '/api/modules/marketplace?refresh=1');
        self::assertCount(2, array_filter($this->calls, static fn (string $c) => str_ends_with($c, '/modules')));
    }

    public function testReserveAuxAdministrateurs(): void
    {
        $uid = bin2hex(random_bytes(4));
        $user = (new User())->setEmail("mkt.{$uid}@example.com")->setUsername("mkt_{$uid}")
            ->setFirstName('Awa')->setLastName('Lecture')->setUserType(UserType::USER)->setPassword('x')->setDefaultCompany($this->company);
        $user->addAuthorizedCompany($this->company);
        $this->em->persist($user);
        $this->em->flush();
        $token = $this->tokenFor($user);
        $this->requestAs($token, 'GET', '/api/modules/marketplace');
        $this->assertStatus(403);
        $this->requestAs($token, 'POST', '/api/licenses/sync');
        $this->assertStatus(403);
    }
}
