<?php

declare(strict_types=1);

namespace App\Core\Module\Package;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Réglages du Marketplace, lus dans l'environnement (jamais dans le code) :
 *
 * - MARKETPLACE_URL         : adresse de l'API, en HTTPS (HTTP admis seulement
 *                             vers la machine locale, pour le développement) ;
 * - MARKETPLACE_TOKEN       : jeton d'accès de cette instance (facultatif) ;
 * - MARKETPLACE_PUBLIC_KEYS : clés publiques Ed25519 de confiance, en base64,
 *                             séparées par des virgules (plusieurs clés pour
 *                             permettre leur renouvellement).
 *
 * Sans adresse ou sans clé de confiance, le téléchargement est désactivé :
 * aucun code n'est accepté s'il ne peut pas être authentifié.
 *
 * Official images carry the official Marketplace as a default
 * (ERPAGILE_MARKETPLACE_URL, ERPAGILE_MARKETPLACE_PUBLIC_KEYS, baked at build
 * time): an installation is connected out of the box, its own MARKETPLACE_*
 * settings win, and MARKETPLACE_URL=off disconnects it (offline sites).
 *
 * Licences are verified with the publisher's official keys only, when the
 * image carries them (OFFICIAL_KEYS_FILE, written at build time, outside the
 * environment): an installation can point to another Marketplace for module
 * archives, but cannot trust a key of its own to issue itself licences.
 * Without that file (development, self-built server), MARKETPLACE_PUBLIC_KEYS
 * is used for both.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class MarketplaceConfig
{
    /** Official public keys of the publisher, written by the image build (one base64 key per line). */
    public const OFFICIAL_KEYS_FILE = '/usr/local/etc/erpagile/official-keys';

    /** @var list<string> clés publiques brutes (32 octets) */
    public readonly array $publicKeys;
    /** @var list<string> keys trusted for licences (the official ones when the image pins them) */
    public readonly array $licenseKeys;
    /** The image pins the official keys: licences can only come from the publisher. */
    public readonly bool $pinned;
    public readonly string $url;
    public readonly ?string $token;
    /** Une clé mal formée bloque le téléchargement, sans empêcher le reste de l'application de démarrer. */
    private bool $invalidKey = false;

    public function __construct(
        #[Autowire('%env(default::MARKETPLACE_URL)%')] ?string $url = null,
        #[Autowire('%env(default::MARKETPLACE_TOKEN)%')] ?string $token = null,
        #[Autowire('%env(default::MARKETPLACE_PUBLIC_KEYS)%')] ?string $publicKeys = null,
        #[Autowire('%env(default::ERPAGILE_MARKETPLACE_URL)%')] ?string $defaultUrl = null,
        #[Autowire('%env(default::ERPAGILE_MARKETPLACE_PUBLIC_KEYS)%')] ?string $defaultPublicKeys = null,
        string $officialKeysFile = self::OFFICIAL_KEYS_FILE,
    ) {
        $url = trim((string) $url);
        if ('off' === strtolower($url)) {
            $url = '';
            $publicKeys = '';
        } elseif ('' === $url) {
            // Not configured by the installation: the official Marketplace of the image, if any.
            $url = trim((string) $defaultUrl);
            if ('' === trim((string) $publicKeys)) {
                $publicKeys = $defaultPublicKeys;
            }
        }
        $this->url = rtrim($url, '/');
        $this->token = '' === trim((string) $token) ? null : trim((string) $token);

        $keys = self::parseKeys((string) $publicKeys, $invalid);
        $this->invalidKey = $invalid;

        $official = is_file($officialKeysFile) ? self::parseKeys(str_replace("\n", ',', (string) file_get_contents($officialKeysFile)), $ignored) : [];
        $this->pinned = [] !== $official;
        // Official keys always sign the official modules, whatever Marketplace is set.
        $this->publicKeys = array_values(array_unique([...$official, ...$keys]));
        $this->licenseKeys = $this->pinned ? $official : $keys;
    }

    /** @return list<string> raw keys; $invalid tells whether a malformed key was met */
    private static function parseKeys(string $list, ?bool &$invalid = null): array
    {
        $invalid = false;
        $keys = [];
        foreach (explode(',', $list) as $encoded) {
            $encoded = trim($encoded);
            if ('' === $encoded) {
                continue;
            }
            $raw = base64_decode($encoded, true);
            if (false === $raw || SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES !== strlen($raw)) {
                $invalid = true;
                continue;
            }
            $keys[] = $raw;
        }

        return $keys;
    }

    /**
     * Adresse publique du Marketplace (site et espace client) : celle de l'API
     * sans son suffixe /api/v1. Null s'il n'est pas configuré.
     */
    public function publicUrl(): ?string
    {
        if (!$this->isEnabled()) {
            return null;
        }

        return (string) preg_replace('#/api(?:/v\d+)?$#', '', $this->url);
    }

    /** Page d'abonnement d'un module pour cette installation, dans l'espace client. */
    public function subscribeUrl(string $module, string $instanceId): ?string
    {
        $base = $this->publicUrl();

        return null === $base ? null : $base.'/espace?'.http_build_query(['module' => $module, 'instance' => $instanceId]).'#'.rawurlencode('offre-'.$module);
    }

    public function isEnabled(): bool
    {
        return '' !== $this->url && [] !== $this->publicKeys && !$this->invalidKey;
    }

    /** Refuse une configuration incomplète ou une adresse non chiffrée. */
    public function assertUsable(): void
    {
        if ('' === $this->url) {
            throw new MarketplaceException('marketplace.disabled', status: 503);
        }
        if ($this->invalidKey) {
            throw new MarketplaceException('marketplace.config.invalid_key', status: 500);
        }
        if ([] === $this->publicKeys) {
            throw new MarketplaceException('marketplace.config.no_key', status: 503);
        }

        $scheme = strtolower((string) parse_url($this->url, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($this->url, PHP_URL_HOST));
        $local = in_array($host, ['localhost', '127.0.0.1', '::1', '[::1]'], true);
        if ('https' !== $scheme && !('http' === $scheme && $local)) {
            throw new MarketplaceException('marketplace.config.insecure_url', status: 500);
        }
    }
}
