<?php

declare(strict_types=1);

namespace App\Core\License;

use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * Identité de cette installation et horloge de confiance des licences.
 *
 * - `id()` : identifiant unique de l'instance, créé une fois et conservé (une
 *   licence est émise pour cet identifiant) ;
 * - `today()` : la date du jour, sans jamais revenir avant la plus récente
 *   déjà vue. Reculer l'horloge du serveur ne prolonge pas une licence.
 *
 * Réglages en DBAL (table instance_settings) : pas d'entité, pas d'audit.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class InstanceIdentity
{
    private const ID = 'instance_id';
    private const LAST_SEEN = 'license_last_seen';

    public function __construct(private readonly Connection $db)
    {
    }

    public function id(): string
    {
        $id = $this->get(self::ID);
        if (null !== $id) {
            return $id;
        }
        // Deux requêtes simultanées : la première écriture gagne, l'autre relit.
        $this->db->executeStatement(
            'INSERT INTO instance_settings (setting_key, setting_value, updated_at) VALUES (?, ?, NOW()) ON CONFLICT (setting_key) DO NOTHING',
            [self::ID, Uuid::v4()->toRfc4122()],
        );

        return (string) $this->get(self::ID);
    }

    public function today(?\DateTimeImmutable $clock = null): \DateTimeImmutable
    {
        $today = ($clock ?? new \DateTimeImmutable('today'))->setTime(0, 0);
        $seen = $this->get(self::LAST_SEEN);
        $last = null !== $seen ? \DateTimeImmutable::createFromFormat('!Y-m-d', $seen) : false;

        if (false !== $last && $last > $today) {
            return $last;
        }
        if (false === $last || $last < $today) {
            $this->db->executeStatement(
                'INSERT INTO instance_settings (setting_key, setting_value, updated_at) VALUES (?, ?, NOW())
                 ON CONFLICT (setting_key) DO UPDATE SET setting_value = GREATEST(instance_settings.setting_value, EXCLUDED.setting_value), updated_at = NOW()',
                [self::LAST_SEEN, $today->format('Y-m-d')],
            );
        }

        return $today;
    }

    private function get(string $key): ?string
    {
        $value = $this->db->fetchOne('SELECT setting_value FROM instance_settings WHERE setting_key = ?', [$key]);

        return false === $value ? null : (string) $value;
    }
}
