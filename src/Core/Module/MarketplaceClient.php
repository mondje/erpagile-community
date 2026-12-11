<?php

declare(strict_types=1);

namespace App\Core\Module;

use App\Core\Module\Package\MarketplaceConfig;
use App\Core\Module\Package\MarketplaceException;
use App\Core\Module\Package\ModulePackage;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Accès au Marketplace.
 *
 * Téléchargement d'un module : `GET {MARKETPLACE_URL}/modules/{code}/download`
 * renvoie l'archive ZIP et, en en-têtes, ce qui permet de l'authentifier :
 * `X-Module-Version`, `X-Module-Sha256` (empreinte de l'archive) et
 * `X-Module-Signature` (Ed25519 de PackageSignature::message, en base64).
 *
 * Garde-fous du transport : HTTPS (voir MarketplaceConfig), aucune
 * redirection suivie, délais bornés, taille plafonnée pendant la lecture.
 * L'authenticité, elle, est vérifiée par ModuleDownloader.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class MarketplaceClient
{
    public const MAX_PACKAGE_BYTES = 50 * 1024 * 1024;
    public const CODE_PATTERN = '/^[a-z][a-z0-9_]{1,39}$/';

    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly MarketplaceConfig $config,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->config->isEnabled();
    }

    /** Access token of this installation (null: not registered on the Marketplace). */
    public function token(): ?string
    {
        return $this->config->token;
    }

    public function download(string $code): ModulePackage
    {
        self::assertCode($code);
        $this->config->assertUsable();

        try {
            $response = $this->http->request('GET', $this->config->url.'/modules/'.$code.'/download', $this->options('application/zip'));
            $status = $response->getStatusCode();
            if (404 === $status) {
                throw new MarketplaceException('marketplace.module_not_found', ['%code%' => $code], 404);
            }
            if (402 === $status) {
                // A purchased software whose maintenance ended gets "maintenance_required".
                $reason = json_decode($response->getContent(false), true)['reason'] ?? null;
                throw new MarketplaceException('maintenance_required' === $reason ? 'marketplace.maintenance_required' : 'marketplace.subscription_required', ['%code%' => $code], 402);
            }
            if (401 === $status) {
                throw new MarketplaceException('marketplace.token_refused', status: 502);
            }
            if (200 !== $status) {
                throw new MarketplaceException('marketplace.unavailable', ['%status%' => $status], 502);
            }

            $headers = $response->getHeaders();
            $length = (int) ($headers['content-length'][0] ?? 0);
            if ($length > self::MAX_PACKAGE_BYTES) {
                throw new MarketplaceException('marketplace.package.too_large');
            }

            $body = '';
            foreach ($this->http->stream($response) as $chunk) {
                $body .= $chunk->getContent();
                if (strlen($body) > self::MAX_PACKAGE_BYTES) {
                    $response->cancel();
                    throw new MarketplaceException('marketplace.package.too_large');
                }
            }
        } catch (ExceptionInterface $e) {
            throw new MarketplaceException('marketplace.unreachable', status: 502, previous: $e);
        }

        return new ModulePackage(
            code: $code,
            version: trim((string) ($headers['x-module-version'][0] ?? '')),
            sha256: strtolower(trim((string) ($headers['x-module-sha256'][0] ?? ''))),
            signature: trim((string) ($headers['x-module-signature'][0] ?? '')),
            bytes: $body,
        );
    }

    /** @return array<mixed> fiche d'un module sur le Marketplace */
    public function fetchManifest(string $code): array
    {
        self::assertCode($code);

        return $this->getJson('/modules/'.$code);
    }

    /** @return array<mixed> catalogue du Marketplace */
    public function listAvailable(): array
    {
        return $this->getJson('/modules');
    }

    /**
     * Licence en cours de cette installation (tous ses abonnements), ou null
     * si elle n'a aucun abonnement.
     */
    public function currentLicense(float $timeout = 30): ?string
    {
        $this->config->assertUsable();
        try {
            $options = $this->options('application/json');
            $options['timeout'] = $timeout;
            $options['max_duration'] = $timeout * 2;
            $response = $this->http->request('GET', $this->config->url.'/licenses/current', $options);
            $status = $response->getStatusCode();
            if (404 === $status) {
                return null;
            }
            if (401 === $status) {
                throw new MarketplaceException('marketplace.token_refused', status: 502);
            }
            if (200 !== $status) {
                throw new MarketplaceException('marketplace.unavailable', ['%status%' => $status], 502);
            }
            $token = $response->toArray()['token'] ?? null;

            return is_string($token) && '' !== $token ? $token : null;
        } catch (ExceptionInterface $e) {
            throw new MarketplaceException('marketplace.unreachable', status: 502, previous: $e);
        }
    }

    /**
     * Asks the Marketplace to start (or recall) the free trial of these modules
     * for this installation: it remembers the start and answers with a signed
     * licence whose entries are marked `trial`. Null: no trial granted.
     *
     * @param list<string> $modules
     */
    public function requestTrials(string $instanceId, array $modules, float $timeout = 30): ?string
    {
        $this->config->assertUsable();
        try {
            $options = $this->options('application/json');
            $options['timeout'] = $timeout;
            $options['max_duration'] = $timeout * 2;
            $options['json'] = ['instance' => $instanceId, 'modules' => array_values($modules)];
            $response = $this->http->request('POST', $this->config->url.'/trials', $options);
            $status = $response->getStatusCode();
            if (in_array($status, [404, 409], true)) {
                return null;
            }
            if (429 === $status) {
                throw new MarketplaceException('marketplace.trial_limit', status: 429);
            }
            if (200 !== $status) {
                throw new MarketplaceException('marketplace.unavailable', ['%status%' => $status], 502);
            }
            $token = $response->toArray()['token'] ?? null;

            return is_string($token) && '' !== $token ? $token : null;
        } catch (ExceptionInterface $e) {
            throw new MarketplaceException('marketplace.unreachable', status: 502, previous: $e);
        }
    }

    public static function assertCode(string $code): void
    {
        if (!preg_match(self::CODE_PATTERN, $code)) {
            throw new MarketplaceException('marketplace.invalid_code', ['%code%' => mb_substr($code, 0, 40)], 400);
        }
    }

    /** @return array<mixed> */
    private function getJson(string $path): array
    {
        $this->config->assertUsable();
        try {
            $response = $this->http->request('GET', $this->config->url.$path, $this->options('application/json'));
            if (200 !== $response->getStatusCode()) {
                throw new MarketplaceException('marketplace.unavailable', ['%status%' => $response->getStatusCode()], 502);
            }

            return $response->toArray();
        } catch (ExceptionInterface $e) {
            throw new MarketplaceException('marketplace.unreachable', status: 502, previous: $e);
        }
    }

    /** @return array<string, mixed> */
    private function options(string $accept): array
    {
        return [
            'headers' => array_filter([
                'Accept' => $accept,
                'Authorization' => null === $this->config->token ? null : 'Bearer '.$this->config->token,
            ]),
            'max_redirects' => 0,
            'timeout' => 30,
            'max_duration' => 300,
        ];
    }
}
