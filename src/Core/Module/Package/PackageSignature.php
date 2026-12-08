<?php

declare(strict_types=1);

namespace App\Core\Module\Package;

/**
 * Signature d'un paquet de module (Ed25519, libsodium).
 *
 * Le Marketplace signe un message qui lie le code du module, sa version et
 * l'empreinte SHA-256 de l'archive : on ne peut ni modifier l'archive, ni la
 * faire passer pour un autre module, ni pour une autre version.
 *
 * La clé privée reste sur le Marketplace ; l'instance ne connaît que les clés
 * publiques de confiance (MARKETPLACE_PUBLIC_KEYS).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class PackageSignature
{
    private const FORMAT = 'erpagile-module-v1';

    public static function message(string $code, string $version, string $sha256): string
    {
        return implode("\n", [self::FORMAT, $code, $version, strtolower($sha256)]);
    }

    /** @param list<string> $publicKeys clés publiques brutes */
    public static function verify(string $message, string $signatureBase64, array $publicKeys): bool
    {
        $signature = base64_decode(trim($signatureBase64), true);
        if (false === $signature || SODIUM_CRYPTO_SIGN_BYTES !== strlen($signature)) {
            return false;
        }
        foreach ($publicKeys as $key) {
            if (SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES === strlen($key) && sodium_crypto_sign_verify_detached($signature, $message, $key)) {
                return true;
            }
        }

        return false;
    }

    /** Signature en base64 ; `$secretKeyBase64` : clé secrète Ed25519 (64 octets) en base64. */
    public static function sign(string $message, string $secretKeyBase64): string
    {
        $secret = base64_decode(trim($secretKeyBase64), true);
        if (false === $secret || SODIUM_CRYPTO_SIGN_SECRETKEYBYTES !== strlen($secret)) {
            throw new \InvalidArgumentException('Clé secrète Ed25519 invalide.');
        }

        return base64_encode(sodium_crypto_sign_detached($message, $secret));
    }

    /** @return array{public: string, secret: string} paire de clés, en base64 */
    public static function keyPair(): array
    {
        $pair = sodium_crypto_sign_keypair();

        return [
            'public' => base64_encode(sodium_crypto_sign_publickey($pair)),
            'secret' => base64_encode(sodium_crypto_sign_secretkey($pair)),
        ];
    }
}
