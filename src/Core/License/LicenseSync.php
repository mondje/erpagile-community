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
    private const LAST = 'license_synced_at';

    public function __construct(
        private readonly MarketplaceClient $client,
        private readonly LicenseRegistry $registry,
        private readonly Connection $db,
        private readonly LoggerInterface $logger,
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
        $this->remember();
        $token = $this->client->currentLicense($timeout);
        if (null === $token) {
            return ['status' => 'none', 'applied' => []];
        }

        try {
            return ['status' => 'updated', 'applied' => $this->registry->activate($token)];
        } catch (LicenseException $e) {
            if (in_array($e->getMessage(), ['license.older', 'license.already_active'], true)) {
                return ['status' => 'unchanged', 'applied' => []];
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
        if (false !== $last && strtotime((string) $last) > time() - self::AUTO_EVERY_HOURS * 3600) {
            return;
        }
        try {
            $this->sync(5);
        } catch (\Throwable $e) {
            $this->logger->info('Licence : synchronisation automatique impossible', ['error' => $e->getMessage()]);
        }
    }

    private function remember(): void
    {
        $this->db->executeStatement(
            'INSERT INTO instance_settings (setting_key, setting_value, updated_at) VALUES (?, ?, NOW())
             ON CONFLICT (setting_key) DO UPDATE SET setting_value = EXCLUDED.setting_value, updated_at = NOW()',
            [self::LAST, date(\DATE_ATOM)],
        );
    }
}
