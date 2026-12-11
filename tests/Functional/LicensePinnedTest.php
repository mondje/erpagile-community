<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Core\License\InstanceIdentity;
use App\Core\License\LicenseException;
use App\Core\License\LicenseRegistry;
use App\Core\License\LicenseSync;
use App\Core\License\LicenseToken;
use App\Core\Module\MarketplaceClient;
use App\Core\Module\Package\MarketplaceConfig;
use App\Core\Module\Package\PackageSignature;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Official image (publisher keys pinned): licences only come from the
 * publisher, trials are started and remembered by the Marketplace, and
 * short-lived licences need renewing online.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class LicensePinnedTest extends ApiTestCase
{
    private string $dir;
    /** @var array{public: string, secret: string} */
    private array $keys;
    private MarketplaceConfig $config;
    private LicenseRegistry $registry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/erp-pin-'.bin2hex(random_bytes(4));
        mkdir($this->dir.'/Project', 0o700, true);
        file_put_contents($this->dir.'/Project/module.php', "<?php\nreturn ['code' => 'project', 'name' => 'Projets', 'version' => '1.0.0', 'pricing' => ['type' => 'subscription', 'trialDays' => 30]];\n");
        $this->keys = PackageSignature::keyPair();
        file_put_contents($this->dir.'/official-keys', $this->keys['public']."\n");
        // The installation also trusts a key of its own in its environment.
        $own = PackageSignature::keyPair();
        $this->config = new MarketplaceConfig('https://marketplace.example', null, $own['public'], officialKeysFile: $this->dir.'/official-keys');
        $this->registry = new LicenseRegistry($this->em, static::getContainer()->get(InstanceIdentity::class), $this->config, $this->dir);
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
        (new Filesystem())->remove($this->dir);
        parent::tearDown();
    }

    private function clean(): void
    {
        $db = $this->em->getConnection();
        $db->executeStatement("DELETE FROM module_licenses WHERE module_code IN ('project', '*')");
        $db->executeStatement("DELETE FROM instance_settings WHERE setting_key IN ('trial_started:project', 'trial_requested_at', 'license_synced_at')");
    }

    private function instance(): string
    {
        return static::getContainer()->get(InstanceIdentity::class)->id();
    }

    /** @param list<string> $trials */
    private function token(string $expires, ?string $validUntil = null, array $trials = [], ?string $secret = null): string
    {
        return LicenseToken::issue($secret ?? $this->keys['secret'], 'LIC-PIN-'.bin2hex(random_bytes(2)), $this->instance(), ['project' => $expires], 'Client', (new \DateTimeImmutable('-1 month'))->format('Y-m-d'), 15, false, $validUntil, $trials);
    }

    public function testUneCleQueLInstallationSeDonneNeVautPasLicence(): void
    {
        // The environment key opens nothing: only the publisher's key signs licences.
        $forged = PackageSignature::keyPair();
        $config = new MarketplaceConfig('https://marketplace.example', null, $forged['public'], officialKeysFile: $this->dir.'/official-keys');
        $registry = new LicenseRegistry($this->em, static::getContainer()->get(InstanceIdentity::class), $config, $this->dir);

        try {
            $registry->activate($this->token((new \DateTimeImmutable('+1 year'))->format('Y-m-d'), secret: $forged['secret']));
            self::fail('A licence signed by a key of the installation must be refused.');
        } catch (LicenseException $e) {
            self::assertSame('license.bad_signature', $e->getMessage());
        }
    }

    public function testPasDEssaiLocalLeMarketplaceLeDemarre(): void
    {
        $status = $this->registry->status('project');
        self::assertSame('missing', $status['state'], 'no local trial on an official image');
        self::assertTrue($status['trialPending']);
        self::assertSame(['project'], $this->registry->pendingTrials());

        // The Marketplace answers with a signed trial; erasing local settings cannot restart it.
        $ends = (new \DateTimeImmutable('+30 days'))->format('Y-m-d');
        $asked = [];
        $http = new MockHttpClient(function (string $method, string $url, array $options) use (&$asked, $ends): MockResponse {
            if (str_ends_with($url, '/trials')) {
                $asked[] = json_decode((string) $options['body'], true);

                return new MockResponse((string) json_encode(['token' => $this->token($ends, null, ['project'])]), ['http_code' => 200]);
            }

            return new MockResponse('{"error":"no token"}', ['http_code' => 401]);
        });
        $sync = new LicenseSync(new MarketplaceClient($http, $this->config), $this->registry, $this->em->getConnection(), new NullLogger(), static::getContainer()->get(InstanceIdentity::class));
        $result = $sync->sync(5);

        self::assertSame(['status' => 'updated', 'applied' => ['project']], $result);
        self::assertSame([['instance' => $this->instance(), 'modules' => ['project']]], $asked);
        $status = (new LicenseRegistry($this->em, static::getContainer()->get(InstanceIdentity::class), $this->config, $this->dir))->status('project');
        self::assertSame('trial', $status['state']);
        self::assertSame($ends, $status['trialEndsAt']);
        self::assertSame([], $this->registry->pendingTrials());

        // After its end: read-only, no grace.
        $after = $this->registry->status('project', new \DateTimeImmutable('+31 days'));
        self::assertSame('missing', $after['state']);
        self::assertFalse($after['writable']);
    }

    public function testUnAbonnementRemplaceLEssaiEtLEssaiNeRemplaceJamaisLAbonnement(): void
    {
        $this->registry->activate($this->token((new \DateTimeImmutable('+30 days'))->format('Y-m-d'), null, ['project']));
        $year = (new \DateTimeImmutable('+1 year'))->format('Y-m-d');
        self::assertSame(['project'], $this->registry->activate($this->token($year)));
        self::assertSame('active', $this->registry->status('project')['state']);

        try {
            $this->registry->activate($this->token((new \DateTimeImmutable('+2 years'))->format('Y-m-d'), null, ['project']));
            self::fail('A trial must not replace a subscription.');
        } catch (LicenseException $e) {
            self::assertSame('license.older', $e->getMessage());
        }
    }

    public function testUneLicenceCourteSeRenouvelleEnLigne(): void
    {
        $year = (new \DateTimeImmutable('+1 year'))->format('Y-m-d');
        $this->registry->activate($this->token($year, (new \DateTimeImmutable('+35 days'))->format('Y-m-d')));
        self::assertSame('active', $this->registry->status('project')['state']);

        // Not renewed for more than 35 days (server cut off from the Marketplace): read-only.
        $late = $this->registry->status('project', new \DateTimeImmutable('+40 days'));
        self::assertSame('expired', $late['state']);
        self::assertTrue($late['renewalRequired']);
        self::assertFalse($late['writable']);

        // Same subscription, fresher token: renewed.
        $later = (new \DateTimeImmutable('+70 days'))->format('Y-m-d');
        self::assertSame(['project'], $this->registry->activate($this->token($year, $later)));
        $renewed = (new LicenseRegistry($this->em, static::getContainer()->get(InstanceIdentity::class), $this->config, $this->dir))->status('project', new \DateTimeImmutable('+40 days'));
        self::assertSame('active', $renewed['state']);
        self::assertFalse($renewed['renewalRequired']);
    }
}
