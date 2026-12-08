<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Chiffre les secrets de double authentification en base (libsodium,
 * secretbox) avec une clé dérivée de APP_SECRET : une copie de la base seule
 * ne livre pas les secrets. Changer APP_SECRET oblige à reconfigurer la
 * double authentification.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class SecretBox
{
    private string $key;

    public function __construct(#[Autowire('%kernel.secret%')] string $appSecret)
    {
        $this->key = sodium_crypto_generichash('erpagile-totp-v1|'.$appSecret, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    public function seal(string $plain): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return 'v1.'.sodium_bin2base64($nonce.sodium_crypto_secretbox($plain, $nonce, $this->key), SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
    }

    public function open(string $sealed): ?string
    {
        if (!str_starts_with($sealed, 'v1.')) {
            return null;
        }
        try {
            $raw = sodium_base642bin(substr($sealed, 3), SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING);
        } catch (\SodiumException) {
            return null;
        }
        if (strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            return null;
        }
        $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $this->key);

        return false === $plain ? null : $plain;
    }
}
