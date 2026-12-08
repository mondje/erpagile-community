<?php

declare(strict_types=1);

namespace App\Tests\Unit\License;

use App\Core\License\LicenseException;
use App\Core\License\LicenseToken;
use App\Core\Module\Package\PackageSignature;
use PHPUnit\Framework\TestCase;

/**
 * Jeton de licence : vérification hors ligne, sans confiance dans son contenu.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class LicenseTokenTest extends TestCase
{
    private const INSTANCE = '3f0c5d2e-8a41-4c7e-9b1a-2d5e6f7a8b9c';

    /** @var array{public: string, secret: string} */
    private array $keys;

    protected function setUp(): void
    {
        $this->keys = PackageSignature::keyPair();
    }

    /** @return list<string> */
    private function trusted(): array
    {
        return [base64_decode($this->keys['public'])];
    }

    private function refused(string $key, string $token, ?array $keys = null): void
    {
        try {
            LicenseToken::verify($token, $keys ?? $this->trusted());
            self::fail("Refus « {$key} » attendu");
        } catch (LicenseException $e) {
            self::assertSame($key, $e->getMessage());
        }
    }

    public function testUnJetonEmisSeRelitALIdentique(): void
    {
        $token = LicenseToken::issue($this->keys['secret'], 'LIC-2026-0001', strtoupper(self::INSTANCE), ['payroll' => '2027-10-06', 'crm' => '2027-04-01'], 'Société Ivoirienne de Négoce', '2026-10-06', 20);
        self::assertStringStartsWith('EAL1.', $token);

        $payload = LicenseToken::verify($token, $this->trusted());
        self::assertSame('LIC-2026-0001', $payload['id']);
        self::assertSame(self::INSTANCE, $payload['instance'], 'Identifiant d\'instance normalisé en minuscules');
        self::assertSame('Société Ivoirienne de Négoce', $payload['customer']);
        self::assertSame(20, $payload['graceDays']);
        self::assertSame(['payroll' => '2027-10-06', 'crm' => '2027-04-01'], array_map(static fn (\DateTimeImmutable $d) => $d->format('Y-m-d'), $payload['modules']));
    }

    public function testUnJetonModifieEstRefuse(): void
    {
        $token = LicenseToken::issue($this->keys['secret'], 'LIC-1', self::INSTANCE, ['payroll' => '2027-10-06']);
        [$prefix, $body, $signature] = explode('.', $token);

        // Échéance repoussée de dix ans dans le contenu, signature d'origine.
        $json = json_decode(base64_decode(strtr($body, '-_', '+/')), true);
        $json['modules'][0]['expiresAt'] = '2037-10-06';
        $forged = rtrim(strtr(base64_encode((string) json_encode($json)), '+/', '-_'), '=');

        $this->refused('license.bad_signature', "{$prefix}.{$forged}.{$signature}");
    }

    public function testUnJetonSigneParUneAutreCleEstRefuse(): void
    {
        $token = LicenseToken::issue(PackageSignature::keyPair()['secret'], 'LIC-1', self::INSTANCE, ['payroll' => '2027-10-06']);
        $this->refused('license.bad_signature', $token);
        $this->refused('license.no_key', $token, []);
    }

    public function testUneSignatureDArchiveNeVautPasLicence(): void
    {
        // Même clé, mais message d'archive de module : le contexte diffère.
        $body = rtrim(strtr(base64_encode((string) json_encode(['id' => 'X', 'instance' => self::INSTANCE, 'issuedAt' => '2026-10-06', 'graceDays' => 0, 'modules' => [['code' => 'payroll', 'expiresAt' => '2030-01-01']]])), '+/', '-_'), '=');
        $signature = base64_decode(PackageSignature::sign($body, $this->keys['secret']));
        $this->refused('license.bad_signature', 'EAL1.'.$body.'.'.rtrim(strtr(base64_encode($signature), '+/', '-_'), '='));
    }

    /** @return iterable<string, array{0: string}> */
    public static function malformed(): iterable
    {
        yield 'vide' => [''];
        yield 'mauvais préfixe' => ['EAL2.abc.def'];
        yield 'deux parties' => ['EAL1.abc'];
        yield 'caractères hors base64url' => ['EAL1.ab+c/.de=f'];
    }

    /** @dataProvider malformed */
    public function testUnJetonIllisibleEstRefuse(string $token): void
    {
        try {
            LicenseToken::verify($token, $this->trusted());
            self::fail('Refus attendu');
        } catch (LicenseException $e) {
            self::assertContains($e->getMessage(), ['license.malformed', 'license.bad_signature']);
        }
    }

    public function testUnContenuIncoherentEstRefuseMemeSigne(): void
    {
        $this->refused('license.malformed', LicenseToken::issue($this->keys['secret'], 'LIC-1', self::INSTANCE, ['payroll' => '2027-10-06'], graceDays: 365));
        $this->refused('license.malformed', LicenseToken::issue($this->keys['secret'], 'LIC-1', self::INSTANCE, ['Paie!' => '2027-10-06']));
        $this->refused('license.malformed', LicenseToken::issue($this->keys['secret'], 'LIC-1', self::INSTANCE, ['payroll' => '2027-02-30']));
        $this->refused('license.malformed', LicenseToken::issue($this->keys['secret'], 'LIC-1', self::INSTANCE, ['payroll' => '2025-01-01'], issuedAt: '2026-10-06'));
        $this->refused('license.malformed', LicenseToken::issue($this->keys['secret'], 'LIC-1', 'pas-un-uuid', ['payroll' => '2027-10-06']));
    }

    public function testUneLicenceDAcquisitionSeRelitAvecOuSansEcheance(): void
    {
        $dated = LicenseToken::verify(LicenseToken::issue($this->keys['secret'], 'LIC-ACQ-1', self::INSTANCE, [], 'Hôtel Lagune', '2026-10-06', 15, '2027-06-30'), $this->trusted());
        self::assertSame([], $dated['modules'], 'Une acquisition peut ne porter aucun module');
        self::assertSame('2027-06-30', $dated['ownership']['until']->format('Y-m-d'));

        $perpetual = LicenseToken::verify(LicenseToken::issue($this->keys['secret'], 'LIC-ACQ-2', self::INSTANCE, [], 'Hôtel Lagune', '2026-10-06', 0, null), $this->trusted());
        self::assertSame(['until' => null], $perpetual['ownership']);

        $subscription = LicenseToken::verify(LicenseToken::issue($this->keys['secret'], 'LIC-3', self::INSTANCE, ['payroll' => '2027-10-06']), $this->trusted());
        self::assertNull($subscription['ownership'], 'Pas d\'acquisition dans une licence d\'abonnement');
    }

    public function testUneAcquisitionIncoherenteEstRefusee(): void
    {
        // Ni module ni acquisition.
        $this->refused('license.malformed', LicenseToken::issue($this->keys['secret'], 'LIC-1', self::INSTANCE, []));
        // Échéance antérieure à l'émission, ou date impossible.
        $this->refused('license.malformed', LicenseToken::issue($this->keys['secret'], 'LIC-1', self::INSTANCE, [], issuedAt: '2026-10-06', ownership: '2026-01-01'));
        $this->refused('license.malformed', LicenseToken::issue($this->keys['secret'], 'LIC-1', self::INSTANCE, [], ownership: '2027-02-30'));
    }

    public function testUneAcquisitionNeSeFabriquePasAPartirDUnAbonnement(): void
    {
        // Ajouter `ownership` au contenu d'une licence d'abonnement casse la signature.
        $token = LicenseToken::issue($this->keys['secret'], 'LIC-1', self::INSTANCE, ['payroll' => '2027-10-06']);
        [$prefix, $body, $signature] = explode('.', $token);
        $json = json_decode(base64_decode(strtr($body, '-_', '+/')), true);
        $json['ownership'] = ['until' => null];
        $forged = rtrim(strtr(base64_encode((string) json_encode($json)), '+/', '-_'), '=');

        $this->refused('license.bad_signature', "{$prefix}.{$forged}.{$signature}");
    }
}
