<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * État d'une tâche automatique : activée, fréquence, options, prochaine et
 * dernière exécution. Lu et écrit en DBAL par App\Core\Schedule\Scheduler ;
 * l'entité ne sert qu'à déclarer la table au schéma.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'scheduled_jobs')]
class ScheduledJobState
{
    #[ORM\Id]
    #[ORM\Column(name: 'name', length: 80)]
    private string $name;

    #[ORM\Column(name: 'enabled', type: 'boolean')]
    private bool $enabled = true;

    #[ORM\Column(name: 'rule', length: 40)]
    private string $rule;

    #[ORM\Column(name: 'options', type: 'json')]
    private array $options = [];

    #[ORM\Column(name: 'next_run_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $nextRunAt = null;

    #[ORM\Column(name: 'last_run_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $lastRunAt = null;

    #[ORM\Column(name: 'last_status', length: 10, nullable: true)]
    private ?string $lastStatus = null;

    #[ORM\Column(name: 'requested', type: 'boolean', options: ['default' => false])]
    private bool $requested = false;

    #[ORM\Column(name: 'run_count', type: 'integer')]
    private int $runCount = 0;

    #[ORM\Column(name: 'fail_count', type: 'integer')]
    private int $failCount = 0;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    public function getName(): string
    {
        return $this->name;
    }
}
