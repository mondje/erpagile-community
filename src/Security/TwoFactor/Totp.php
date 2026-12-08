<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

/**
 * Mots de passe à usage unique basés sur le temps (TOTP, RFC 6238 sur HOTP,
 * RFC 4226) : 6 chiffres toutes les 30 secondes, HMAC-SHA1, secret en
 * base32 (RFC 4648). Compatible avec les applications d'authentification
 * (Google Authenticator, Microsoft Authenticator, FreeOTP, Aegis…).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Totp
{
    public const STEP = 30;
    public const DIGITS = 6;
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** Secret aléatoire de 160 bits, en base32 (32 caractères). */
    public static function generateSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    /** Pas de temps (compteur HOTP) d'un instant. */
    public static function timestep(int $time): int
    {
        return intdiv($time, self::STEP);
    }

    /** Code d'un pas de temps. */
    public static function code(string $secret, int $timestep): string
    {
        $key = self::base32Decode($secret);
        $hash = hash_hmac('sha1', pack('J', $timestep), $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24) | (ord($hash[$offset + 1]) << 16) | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);

        return str_pad((string) ($binary % 10 ** self::DIGITS), self::DIGITS, '0', \STR_PAD_LEFT);
    }

    /**
     * Pas de temps du code saisi, à ±1 pas (horloge du téléphone en léger
     * décalage), ou null. Comparaison à temps constant.
     */
    public static function match(string $secret, string $code, int $time, int $window = 1): ?int
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';
        if (1 !== preg_match('/^\d{6}$/', $code)) {
            return null;
        }
        $now = self::timestep($time);
        for ($i = -$window; $i <= $window; ++$i) {
            if (hash_equals(self::code($secret, $now + $i), $code)) {
                return $now + $i;
            }
        }

        return null;
    }

    /** Adresse `otpauth://` lue par les applications (QR code). */
    public static function uri(string $issuer, string $account, string $secret): string
    {
        return sprintf('otpauth://totp/%s:%s?%s', rawurlencode($issuer), rawurlencode($account), http_build_query(['secret' => $secret, 'issuer' => $issuer, 'algorithm' => 'SHA1', 'digits' => self::DIGITS, 'period' => self::STEP], '', '&', \PHP_QUERY_RFC3986));
    }

    public static function base32Encode(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', \STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    public static function base32Decode(string $text): string
    {
        $text = strtoupper((string) preg_replace('/[\s=]/', '', $text));
        $bits = '';
        foreach (str_split($text) as $char) {
            $value = strpos(self::ALPHABET, $char);
            if (false === $value) {
                throw new \InvalidArgumentException('Secret base32 invalide.');
            }
            $bits .= str_pad(decbin($value), 5, '0', \STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (8 === strlen($byte)) {
                $out .= chr((int) bindec($byte));
            }
        }

        return $out;
    }
}
