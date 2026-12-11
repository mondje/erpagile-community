<?php

declare(strict_types=1);

namespace App\Core\License;

/**
 * Jeton de licence, émis et signé par le Marketplace, vérifié hors ligne.
 *
 *   EAL1.<contenu en base64url>.<signature Ed25519 en base64url>
 *
 * La signature porte sur « erpagile-license-v1\n<contenu en base64url> » : le
 * préfixe distingue une licence d'une archive de module signée par la même clé.
 *
 * Contenu (JSON) :
 *   {
 *     "id": "LIC-2026-000123",            identifiant de la licence
 *     "instance": "<uuid>",               InstanceIdentity::id() de l'installation
 *     "customer": "Société cliente",
 *     "issuedAt": "2026-10-06",
 *     "graceDays": 15,                    délai après l'échéance avant la lecture seule
 *     "modules": [{"code": "payroll", "expiresAt": "2027-10-06"}],
 *     "ownership": {"until": "2027-06-30"},   facultatif : licence d'acquisition
 *     "validUntil": "2026-11-10"              facultatif : the token itself stops here
 *   }
 *
 * `validUntil` (optional): licences served online are short-lived and renewed
 * automatically (LicenseSync); past this date the token no longer opens
 * anything, whatever its modules' expiry, until a fresh one is fetched. Keys
 * handed over offline carry none. A module entry may carry `"trial": true`:
 * a free trial started on the Marketplace (expiresAt = end of the trial, no
 * grace).
 *
 * Licence d'acquisition (`ownership`) : le logiciel est acheté, tous les
 * modules payants présents et à venir sont ouverts sans abonnement, pour
 * cette seule installation. `until` est l'échéance (paiement échelonné : une
 * nouvelle clé repousse l'échéance à chaque versement) ; `null` = sans
 * échéance (acquisition soldée). Une licence d'acquisition peut ne porter
 * aucun module (`modules: []`).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class LicenseToken
{
    public const PREFIX = 'EAL1';
    private const CONTEXT = 'erpagile-license-v1';
    private const MAX_LENGTH = 16384;
    private const MAX_GRACE_DAYS = 90;

    /**
     * @param list<string> $publicKeys clés publiques brutes de confiance
     *
     * @return array{id: string, instance: string, customer: ?string, issuedAt: \DateTimeImmutable, graceDays: int, modules: array<string, \DateTimeImmutable>, ownership: array{until: ?\DateTimeImmutable}|null, validUntil: ?\DateTimeImmutable, trials: list<string>}
     */
    public static function verify(string $token, array $publicKeys): array
    {
        $token = trim($token);
        $parts = explode('.', $token);
        if (strlen($token) > self::MAX_LENGTH || 3 !== count($parts) || self::PREFIX !== $parts[0]) {
            throw new LicenseException('license.malformed');
        }
        [, $body, $signature] = $parts;

        $raw = self::decode($signature);
        $valid = false;
        if (null !== $raw && SODIUM_CRYPTO_SIGN_BYTES === strlen($raw)) {
            foreach ($publicKeys as $key) {
                if (SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES === strlen($key) && sodium_crypto_sign_verify_detached($raw, self::CONTEXT."\n".$body, $key)) {
                    $valid = true;
                    break;
                }
            }
        }
        if (!$valid) {
            throw new LicenseException([] === $publicKeys ? 'license.no_key' : 'license.bad_signature');
        }

        $json = self::decode($body);
        $data = null === $json ? null : json_decode($json, true);
        if (!is_array($data)) {
            throw new LicenseException('license.malformed');
        }

        $id = (string) ($data['id'] ?? '');
        $instance = strtolower((string) ($data['instance'] ?? ''));
        $issuedAt = self::date($data['issuedAt'] ?? null);
        $grace = $data['graceDays'] ?? 0;
        $ownership = null;
        if (array_key_exists('ownership', $data) && null !== $data['ownership']) {
            $until = is_array($data['ownership']) && array_key_exists('until', $data['ownership']) ? $data['ownership']['until'] : false;
            $untilDate = null === $until ? null : self::date($until);
            if (false === $until || (null !== $until && (null === $untilDate || null === $issuedAt || $untilDate < $issuedAt))) {
                throw new LicenseException('license.malformed');
            }
            $ownership = ['until' => $untilDate];
        }
        if (!preg_match('/^[A-Za-z0-9_.\-]{1,64}$/', $id) || !preg_match('/^[0-9a-f-]{36}$/', $instance) || null === $issuedAt
            || !is_int($grace) || $grace < 0 || $grace > self::MAX_GRACE_DAYS || !is_array($data['modules'] ?? null) || ([] === $data['modules'] && null === $ownership)) {
            throw new LicenseException('license.malformed');
        }

        $validUntil = null;
        if (null !== ($data['validUntil'] ?? null)) {
            $validUntil = self::date($data['validUntil']);
            if (null === $validUntil || $validUntil < $issuedAt) {
                throw new LicenseException('license.malformed');
            }
        }

        $modules = [];
        $trials = [];
        foreach ($data['modules'] as $module) {
            $code = is_array($module) ? (string) ($module['code'] ?? '') : '';
            $expires = is_array($module) ? self::date($module['expiresAt'] ?? null) : null;
            if (!preg_match('/^[a-z][a-z0-9_]{1,39}$/', $code) || null === $expires || $expires < $issuedAt) {
                throw new LicenseException('license.malformed');
            }
            $modules[$code] = $expires;
            if (true === ($module['trial'] ?? false)) {
                $trials[] = $code;
            }
        }

        $customer = isset($data['customer']) ? mb_substr(trim((string) $data['customer']), 0, 255) : null;

        return ['id' => $id, 'instance' => $instance, 'customer' => '' === $customer ? null : $customer, 'issuedAt' => $issuedAt, 'graceDays' => $grace, 'modules' => $modules, 'ownership' => $ownership, 'validUntil' => $validUntil, 'trials' => $trials];
    }

    /**
     * Émet un jeton (côté éditeur : Marketplace, ou commande erpagile:license:issue).
     *
     * @param array<string, string> $modules   code => date d'échéance (AAAA-MM-JJ)
     * @param string|false|null     $ownership licence d'acquisition : échéance AAAA-MM-JJ, null = sans
     *                                         échéance, false = pas d'acquisition (abonnements seuls)
     * @param list<string>          $trials    modules whose entry is a free trial
     */
    public static function issue(string $secretKeyBase64, string $id, string $instance, array $modules, ?string $customer = null, ?string $issuedAt = null, int $graceDays = 15, string|false|null $ownership = false, ?string $validUntil = null, array $trials = []): string
    {
        $secret = base64_decode(trim($secretKeyBase64), true);
        if (false === $secret || SODIUM_CRYPTO_SIGN_SECRETKEYBYTES !== strlen($secret)) {
            throw new \InvalidArgumentException('Clé secrète Ed25519 invalide.');
        }

        $payload = [
            'id' => $id,
            'instance' => strtolower($instance),
            'customer' => $customer,
            'issuedAt' => $issuedAt ?? (new \DateTimeImmutable('today'))->format('Y-m-d'),
            'graceDays' => $graceDays,
            'modules' => array_map(static fn (string $code, string $expires) => ['code' => $code, 'expiresAt' => $expires] + (in_array($code, $trials, true) ? ['trial' => true] : []), array_keys($modules), array_values($modules)),
        ];
        if (false !== $ownership) {
            $payload['ownership'] = ['until' => $ownership];
        }
        if (null !== $validUntil) {
            $payload['validUntil'] = $validUntil;
        }
        $body = self::encode((string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        return self::PREFIX.'.'.$body.'.'.self::encode(sodium_crypto_sign_detached(self::CONTEXT."\n".$body, $secret));
    }

    private static function date(mixed $value): ?\DateTimeImmutable
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return false !== $date && $date->format('Y-m-d') === $value ? $date : null;
    }

    private static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function decode(string $text): ?string
    {
        if (!preg_match('/^[A-Za-z0-9_-]*$/', $text)) {
            return null;
        }
        $decoded = base64_decode(strtr($text, '-_', '+/'), true);

        return false === $decoded ? null : $decoded;
    }
}
