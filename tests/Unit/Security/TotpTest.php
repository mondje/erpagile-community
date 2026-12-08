<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Security\TwoFactor\SecretBox;
use App\Security\TwoFactor\Totp;
use PHPUnit\Framework\TestCase;

/**
 * TOTP : vecteurs de la RFC 6238 (SHA-1, tronqués à 6 chiffres), fenêtre de
 * ±30 s, base32 aller-retour, adresse otpauth, coffre des secrets.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class TotpTest extends TestCase
{
    private const RFC_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'; // « 12345678901234567890 » en base32

    public function testVecteursDeLaRfc6238(): void
    {
        foreach ([59 => '287082', 1111111109 => '081804', 1111111111 => '050471', 1234567890 => '005924', 2000000000 => '279037', 20000000000 => '353130'] as $time => $code) {
            self::assertSame($code, Totp::code(self::RFC_SECRET, Totp::timestep($time)), "t={$time}");
        }
    }

    public function testFenetreEtFormat(): void
    {
        $secret = Totp::generateSecret();
        self::assertSame(32, strlen($secret));
        $now = 1_800_000_000;
        $code = Totp::code($secret, Totp::timestep($now));
        self::assertSame(Totp::timestep($now), Totp::match($secret, $code, $now));
        self::assertNotNull(Totp::match($secret, $code, $now + 30), 'Horloge du téléphone en retard de 30 s');
        self::assertNull(Totp::match($secret, $code, $now + 90));
        self::assertNull(Totp::match($secret, '12345', $now));
        self::assertSame(Totp::timestep($now), Totp::match($secret, substr($code, 0, 3).' '.substr($code, 3), $now), 'Espaces tolérés');
    }

    public function testBase32EtAdresse(): void
    {
        self::assertSame('12345678901234567890', Totp::base32Decode(self::RFC_SECRET));
        self::assertSame(self::RFC_SECRET, Totp::base32Encode('12345678901234567890'));
        $uri = Totp::uri('ERP Agile', 'awa@demo.ci', self::RFC_SECRET);
        self::assertStringStartsWith('otpauth://totp/ERP%20Agile:awa%40demo.ci?secret='.self::RFC_SECRET, $uri);
        self::assertStringContainsString('issuer=ERP%20Agile', $uri);
    }

    public function testCoffre(): void
    {
        $box = new SecretBox('secret-a');
        $sealed = $box->seal(self::RFC_SECRET);
        self::assertStringStartsWith('v1.', $sealed);
        self::assertStringNotContainsString(self::RFC_SECRET, $sealed);
        self::assertSame(self::RFC_SECRET, $box->open($sealed));
        self::assertNull((new SecretBox('secret-b'))->open($sealed), 'Autre APP_SECRET : illisible');
        self::assertNull($box->open('v1.abc'));
    }
}
