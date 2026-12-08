<?php

declare(strict_types=1);

namespace App\Core\Schedule\Job;

use App\Core\Schedule\JobResult;
use App\Core\Schedule\ScheduledJob;
use Doctrine\DBAL\Connection;

/**
 * Purge du journal d'audit au-delà de la durée de conservation choisie
 * (un an au moins). Désactivée à l'installation : le journal est une preuve,
 * c'est à l'entreprise de décider combien de temps le garder.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class AuditPurgeJob implements ScheduledJob
{
    public function __construct(private readonly Connection $db)
    {
    }

    public function name(): string
    {
        return 'audit.purge';
    }

    public function module(): ?string
    {
        return null;
    }

    public function defaultRule(): string
    {
        return 'monthly:1:03:00';
    }

    public function enabledByDefault(): bool
    {
        return false;
    }

    public function options(): array
    {
        return ['days' => ['default' => 1825, 'min' => 365, 'max' => 3650]];
    }

    public function run(\DateTimeImmutable $now, array $options): JobResult
    {
        $limit = $now->modify('-'.$options['days'].' days')->format('Y-m-d H:i:s');
        $count = $this->db->executeStatement('DELETE FROM audit_log WHERE occurred_at < ?', [$limit]);

        return JobResult::count($count, 'audit.purged', 'audit.nothing', ['%days%' => $options['days']]);
    }
}
