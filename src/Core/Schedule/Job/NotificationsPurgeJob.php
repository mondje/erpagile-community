<?php

declare(strict_types=1);

namespace App\Core\Schedule\Job;

use App\Core\Schedule\JobResult;
use App\Core\Schedule\ScheduledJob;
use Doctrine\DBAL\Connection;

/**
 * Ménage du centre de notifications : les notifications plus anciennes que la
 * durée choisie disparaissent (lues ou non : elles ont perdu leur intérêt).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class NotificationsPurgeJob implements ScheduledJob
{
    public function __construct(private readonly Connection $db)
    {
    }

    public function name(): string
    {
        return 'notifications.purge';
    }

    public function module(): ?string
    {
        return null;
    }

    public function defaultRule(): string
    {
        return 'daily:03:30';
    }

    public function enabledByDefault(): bool
    {
        return true;
    }

    public function options(): array
    {
        return ['days' => ['default' => 90, 'min' => 7, 'max' => 730]];
    }

    public function run(\DateTimeImmutable $now, array $options): JobResult
    {
        $limit = $now->modify('-'.$options['days'].' days')->format('Y-m-d H:i:s');
        $count = $this->db->executeStatement('DELETE FROM notifications WHERE created_at < ?', [$limit]);

        return JobResult::count($count, 'notifications.purged', 'notifications.nothing', ['%days%' => $options['days']]);
    }
}
