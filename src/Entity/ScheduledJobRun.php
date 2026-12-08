<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Exécution d'une tâche automatique (journal : début, fin, résultat, message
 * à traduire). Les 500 plus récentes sont gardées. Écrit en DBAL par
 * App\Core\Schedule\Scheduler.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'scheduled_job_runs')]
#[ORM\Index(name: 'idx_scheduled_job_runs_job', columns: ['job', 'started_at'])]
class ScheduledJobRun
{
    #[ORM\Id]
    #[ORM\Column(name: 'id', type: 'bigint')]
    #[ORM\GeneratedValue(strategy: 'IDENTITY')]
    private ?string $id = null;

    #[ORM\Column(name: 'job', length: 80)]
    private string $job;

    #[ORM\Column(name: 'started_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $startedAt;

    #[ORM\Column(name: 'finished_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $finishedAt = null;

    #[ORM\Column(name: 'status', length: 10)]
    private string $status;

    #[ORM\Column(name: 'run_trigger', length: 10)]
    private string $trigger;

    #[ORM\Column(name: 'message_key', length: 120, nullable: true)]
    private ?string $messageKey = null;

    #[ORM\Column(name: 'message_params', type: 'json')]
    private array $messageParams = [];

    #[ORM\Column(name: 'error', type: 'text', nullable: true)]
    private ?string $error = null;

    public function getId(): ?string
    {
        return $this->id;
    }
}
