<?php

declare(strict_types=1);

namespace App\Entity;

use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use App\Shared\Enum\ActivityKind;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Activité planifiée sur une fiche : rappeler un client, relancer, préparer
 * une réunion… attribuée à une personne pour une date. Faite, elle entre
 * dans l'historique de la fiche avec son compte rendu.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'record_activities')]
#[ORM\Index(name: 'idx_record_activities_record', columns: ['record_id'])]
#[ORM\Index(name: 'idx_record_activities_assignee', columns: ['assigned_to_id', 'done_at', 'due_date'])]
class RecordActivity
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;

    public const SUMMARY_MAX = 200;

    #[ORM\Column(name: 'resource_key', type: Types::STRING, length: 80)]
    protected string $resourceKey = '';

    #[ORM\Column(name: 'record_id', type: Types::STRING, length: 36)]
    protected string $recordId = '';

    /** Libellé de la fiche au moment de la planification (liste « Mes activités »). */
    #[ORM\Column(name: 'record_label', type: Types::STRING, length: 255, nullable: true)]
    protected ?string $recordLabel = null;

    #[ORM\ManyToOne(targetEntity: Company::class)]
    #[ORM\JoinColumn(name: 'company_id', nullable: true, onDelete: 'CASCADE')]
    protected ?Company $company = null;

    #[ORM\Column(name: 'kind', type: Types::STRING, length: 20, enumType: ActivityKind::class)]
    protected ActivityKind $kind = ActivityKind::TODO;

    #[ORM\Column(name: 'summary', type: Types::STRING, length: 200)]
    protected string $summary = '';

    #[ORM\Column(name: 'note', type: Types::TEXT, nullable: true)]
    protected ?string $note = null;

    #[ORM\Column(name: 'due_date', type: Types::DATE_MUTABLE)]
    protected ?\DateTimeInterface $dueDate = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'assigned_to_id', nullable: true, onDelete: 'SET NULL')]
    protected ?User $assignedTo = null;

    #[ORM\Column(name: 'done_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    protected ?\DateTimeInterface $doneAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'done_by_id', nullable: true, onDelete: 'SET NULL')]
    protected ?User $doneBy = null;

    #[ORM\Column(name: 'feedback', type: Types::TEXT, nullable: true)]
    protected ?string $feedback = null;

    public function getResourceKey(): string
    {
        return $this->resourceKey;
    }

    public function getRecordId(): string
    {
        return $this->recordId;
    }

    public function setRecord(string $resourceKey, string $recordId, ?string $label): self
    {
        $this->resourceKey = $resourceKey;
        $this->recordId = $recordId;
        $this->recordLabel = null === $label ? null : mb_substr($label, 0, 255);

        return $this;
    }

    public function getRecordLabel(): ?string
    {
        return $this->recordLabel;
    }

    public function getCompany(): ?Company
    {
        return $this->company;
    }

    public function setCompany(?Company $company): self
    {
        $this->company = $company;

        return $this;
    }

    public function getKind(): ActivityKind
    {
        return $this->kind;
    }

    public function setKind(ActivityKind $kind): self
    {
        $this->kind = $kind;

        return $this;
    }

    public function getSummary(): string
    {
        return $this->summary;
    }

    public function setSummary(string $summary): self
    {
        $this->summary = mb_substr(trim($summary), 0, self::SUMMARY_MAX);

        return $this;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): self
    {
        $note = null === $note ? null : trim($note);
        $this->note = '' === $note ? null : $note;

        return $this;
    }

    public function getDueDate(): ?\DateTimeInterface
    {
        return $this->dueDate;
    }

    public function setDueDate(?\DateTimeInterface $dueDate): self
    {
        $this->dueDate = $dueDate;

        return $this;
    }

    public function getAssignedTo(): ?User
    {
        return $this->assignedTo;
    }

    public function setAssignedTo(?User $assignedTo): self
    {
        $this->assignedTo = $assignedTo;

        return $this;
    }

    public function getDoneAt(): ?\DateTimeInterface
    {
        return $this->doneAt;
    }

    public function isDone(): bool
    {
        return null !== $this->doneAt;
    }

    public function markDone(User $by, ?string $feedback): self
    {
        $this->doneAt = new \DateTime();
        $this->doneBy = $by;
        $feedback = null === $feedback ? null : trim($feedback);
        $this->feedback = '' === $feedback ? null : $feedback;

        return $this;
    }

    public function getDoneBy(): ?User
    {
        return $this->doneBy;
    }

    public function getFeedback(): ?string
    {
        return $this->feedback;
    }
}
