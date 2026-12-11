<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module;

use App\Core\Module\Package\MarketplaceConfig;
use PHPUnit\Framework\TestCase;

/**
 * Official images are connected to the official Marketplace by default; an
 * installation may point elsewhere or disconnect itself.
 */
final class MarketplaceConfigTest extends TestCase
{
    private string $key;

    protected function setUp(): void
    {
        $this->key = base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));
    }

    public function testValeursParDefautDeLImage(): void
    {
        $config = new MarketplaceConfig('', null, '', 'https://official.example/api/v1', $this->key);

        self::assertTrue($config->isEnabled());
        self::assertSame('https://official.example/api/v1', $config->url);
        self::assertSame('https://official.example', $config->publicUrl());
    }

    public function testLInstallationGardeSesPropresReglages(): void
    {
        $own = base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));
        $config = new MarketplaceConfig('https://mine.example', null, $own, 'https://official.example', $this->key);

        self::assertSame('https://mine.example', $config->url);
        self::assertSame([base64_decode($own)], $config->publicKeys);
    }

    public function testOffDeconnecte(): void
    {
        $config = new MarketplaceConfig('off', null, '', 'https://official.example', $this->key);

        self::assertFalse($config->isEnabled());
        self::assertNull($config->publicUrl());
    }

    public function testLaCleOfficielleDeLImageSeuleSigneLesLicences(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'keys');
        file_put_contents($file, $this->key."\n");
        $own = base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair()));

        try {
            // The installation trusts a key of its own: archives may use it, licences may not.
            $config = new MarketplaceConfig('https://mine.example', null, $own, 'https://official.example', $this->key, $file);
            self::assertTrue($config->pinned);
            self::assertSame([base64_decode($this->key)], $config->licenseKeys);
            self::assertContains(base64_decode($own), $config->publicKeys);
            self::assertContains(base64_decode($this->key), $config->publicKeys);

            // Disconnected (offline site): licences still verify against the official key.
            $offline = new MarketplaceConfig('off', null, '', '', '', $file);
            self::assertFalse($offline->isEnabled());
            self::assertSame([base64_decode($this->key)], $offline->licenseKeys);
        } finally {
            unlink($file);
        }

        // No official file (self-built server): the configured keys serve for both.
        $config = new MarketplaceConfig('https://mine.example', null, $own, officialKeysFile: '/nonexistent');
        self::assertFalse($config->pinned);
        self::assertSame([base64_decode($own)], $config->licenseKeys);
    }
}
