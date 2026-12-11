<?php

declare(strict_types=1);

namespace App\Core\License;

use App\Core\Module\MarketplaceClient;
use App\Core\Module\Package\MarketplaceException;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;

/**
 * Récupère auprès du Marketplace la licence en cours de cette installation
 * (après un paiement en ligne ou un renouvellement) et l'active : plus besoin
 * de copier la clé à la main.
 *
 * - `sync()` : à la demande (bouton « Récupérer ma licence », commande
 *   erpagile:license:sync, tâche planifiée) ;
 * - `autoSync()` : au plus deux fois par jour, en toile de fond de la lecture
 *   des licences, sans jamais bloquer ni faire échouer l'écran.
 *
 * La clé reçue est vérifiée comme une clé collée (signature, installation) ;
 * une licence plus courte que celle en place est ignorée.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class LicenseSync
{
    public const AUTO_EVERY_HOURS = 12;
    /** A trial asked for and not obtained (offline, refused) is asked again after this delay. */
    public const TRIAL_RETRY_MINUTES = 10;
    private const LAST = 'license_synced_at';
    private const TRIAL_ASKED = 'trial_requested_at';

    public function __construct(
        private readonly MarketplaceClient $client,
        private readonly LicenseRegistry $registry,
        private readonly Connection $db,
        private readonly LoggerInterface $logger,
        private readonly ?InstanceIdentity $instance = null,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->client->isEnabled();
    }

    /**
     * @return array{status: string, applied: list<string>} status : updated | unchanged | none
     *
     * @throws MarketplaceException|LicenseException
     */
    public function sync(float $timeout = 30): array
    {
        if (!$this->client->isEnabled()) {
            throw new MarketplaceException('marketplace.not_configured', status: 503);
        }
        $this->remember(self::LAST);
        $applied = $this->requestTrials($timeout);
        // Trials alone need no access token; the current licence does.
        $token = null === $this->client->token() && [] !== $applied ? null : $this->client->currentLicense($timeout);
        if (null === $token) {
            return ['status' => [] === $applied ? 'none' : 'updated', 'applied' => $applied];
        }
        $applied = [...$applied, ...$this->apply($token)];

        return ['status' => [] === $applied ? 'unchanged' : 'updated', 'applied' => array_values(array_unique($applied))];
    }

    /**
     * Official image: the trials of installed modules are started by the
     * Marketplace, which signs them.
     *
     * @return list<string> modules whose licence changed
     */
    private function requestTrials(float $timeout): array
    {
        $pending = null === $this->instance || !$this->registry->trialsFromMarketplace() ? [] : $this->registry->pendingTrials();
        if ([] === $pending) {
            return [];
        }
        $this->remember(self::TRIAL_ASKED);
        $token = $this->client->requestTrials($this->instance->id(), $pending, $timeout);

        return null === $token ? [] : $this->apply($token);
    }

    /** @return list<string> */
    private function apply(string $token): array
    {
        try {
            return $this->registry->activate($token);
        } catch (LicenseException $e) {
            if (in_array($e->getMessage(), ['license.older', 'license.already_active'], true)) {
                return [];
            }
            throw $e;
        }
    }

    /** Synchronisation discrète, si la dernière date de plus de 12 heures. */
    public function autoSync(): void
    {
        if (!$this->client->isEnabled()) {
            return;
        }
        $last = $this->db->fetchOne('SELECT setting_value FROM instance_settings WHERE setting_key = ?', [self::LAST]);
        $asked = $this->db->fetchOne('SELECT setting_value FROM instance_settings WHERE setting_key = ?', [self::TRIAL_ASKED]);
        // A module just installed asks for its trial at once, without waiting 12 hours.
        $trialDue = $this->registry->trialsFromMarketplace() && [] !== $this->registry->pendingTrials()
            && (false === $asked || strtotime((string) $asked) <= time() - self::TRIAL_RETRY_MINUTES * 60);
        if (!$trialDue && false !== $last && strtotime((string) $last) > time() - self::AUTO_EVERY_HOURS * 3600) {
            return;
        }
        try {
            $this->sync(5);
        } catch (\Throwable $e) {
            $this->logger->info('Licence : synchronisation automatique impossible', ['error' => $e->getMessage()]);
        }
    }

    private function remember(string $key): void
    {
        $this->db->executeStatement(
            'INSERT INTO instance_settings (setting_key, setting_value, updated_at) VALUES (?, ?, NOW())
             ON CONFLICT (setting_key) DO UPDATE SET setting_value = EXCLUDED.setting_value, updated_at = NOW()',
            [$key, date(\DATE_ATOM)],
        );
    }
}
