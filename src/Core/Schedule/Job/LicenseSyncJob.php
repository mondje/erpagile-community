<?php

declare(strict_types=1);

namespace App\Core\Schedule\Job;

use App\Core\License\LicenseSync;
use App\Core\Schedule\JobResult;
use App\Core\Schedule\ScheduledJob;

/**
 * Récupère la licence de l'installation auprès du Marketplace : un
 * renouvellement payé en ligne s'applique sans geste de l'administrateur.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class LicenseSyncJob implements ScheduledJob
{
    public function __construct(private readonly LicenseSync $sync)
    {
    }

    public function name(): string
    {
        return 'license.sync';
    }

    public function module(): ?string
    {
        return null;
    }

    public function defaultRule(): string
    {
        return 'every:720';
    }

    public function enabledByDefault(): bool
    {
        return true;
    }

    public function options(): array
    {
        return [];
    }

    public function run(\DateTimeImmutable $now, array $options): JobResult
    {
        if (!$this->sync->isEnabled()) {
            return JobResult::skipped('license.not_configured');
        }
        $result = $this->sync->sync(20);

        return match ($result['status']) {
            'updated' => JobResult::ok('license.updated', ['%modules%' => implode(', ', $result['applied'])]),
            'none' => JobResult::idle('license.none'),
            default => JobResult::idle('license.unchanged'),
        };
    }
}
