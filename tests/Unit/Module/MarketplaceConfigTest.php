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
}
