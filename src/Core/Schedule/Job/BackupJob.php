<?php

declare(strict_types=1);

namespace App\Core\Schedule\Job;

use App\Core\Backup\BackupService;
use App\Core\Schedule\JobResult;
use App\Core\Schedule\ScheduledJob;

/**
 * Sauvegarde complète (base et fichiers envoyés) chaque nuit, en gardant les
 * N plus récentes. À copier régulièrement hors du serveur (docs/SAUVEGARDE.md).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class BackupJob implements ScheduledJob
{
    public function __construct(private readonly BackupService $backups)
    {
    }

    public function name(): string
    {
        return 'backup.daily';
    }

    public function module(): ?string
    {
        return null;
    }

    public function defaultRule(): string
    {
        return 'daily:02:00';
    }

    public function enabledByDefault(): bool
    {
        return true;
    }

    public function options(): array
    {
        return ['keep' => ['default' => 14, 'min' => 1, 'max' => 365]];
    }

    public function run(\DateTimeImmutable $now, array $options): JobResult
    {
        $archive = $this->backups->create();
        $removed = $this->backups->prune($options['keep']);

        return JobResult::ok('backup.created', ['%file%' => basename($archive), '%removed%' => count($removed)]);
    }
}
