<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\Entity;

use App\Entity\User;
use App\Modules\Project\Domain\Enum\TaskPriority;
use App\Modules\Project\Domain\Enum\TaskStage;
use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use App\Shared\Ref;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Tâche d'un projet, suivie en kanban (à faire → en cours → revue → terminée).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'prj_tasks')]
#[ORM\Index(name: 'idx_prj_task_stage', columns: ['stage'])]
class Task
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\ManyToOne(targetEntity: Project::class, inversedBy: 'tasks')]
    #[ORM\JoinColumn(name: 'project_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?Project $project = null;

    #[ORM\Column(name: 'title', type: Types::STRING, length: 255, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Length(max: 255, maxMessage: 'resource.field.too_long')]
    protected string $title = '';

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'assignee_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?User $assignee = null;

    #[ORM\Column(name: 'stage', type: Types::STRING, length: 30, nullable: false, enumType: TaskStage::class)]
    #[Groups(['summary', 'details'])]
    protected TaskStage $stage = TaskStage::TODO;

    #[ORM\Column(name: 'priority', type: Types::STRING, length: 30, nullable: false, enumType: TaskPriority::class)]
    #[Groups(['summary', 'details'])]
    protected TaskPriority $priority = TaskPriority::NORMAL;

    #[ORM\Column(name: 'deadline', type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $deadline = null;

    #[ORM\Column(name: 'estimated_hours', type: 'numeric_float', precision: 7, scale: 2, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0, minMessage: 'resource.field.min')]
    protected ?float $estimatedHours = null;

    #[ORM\Column(name: 'tags', type: Types::STRING, length: 255, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 255, maxMessage: 'resource.field.too_long')]
    protected ?string $tags = null;

    #[ORM\Column(name: 'description', type: Types::TEXT, nullable: true)]
    #[Groups(['details'])]
    protected ?string $description = null;

    #[ORM\Column(name: 'completed_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $completedAt = null;

    public function __construct()
    {
        $this->timesheets = new ArrayCollection();
    }

    public function getProject(): ?Project
    {
        return $this->project;
    }

    public function setProject(?Project $project): self
    {
        $this->project = $project;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('project')]
    public function getProjectRef(): ?array
    {
        // Couleur du projet : celle de la tâche dans l'échéancier.
        return Ref::of($this->project, ['name' => 'name', 'color' => 'color']);
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function getAssignee(): ?User
    {
        return $this->assignee;
    }

    public function setAssignee(?User $assignee): self
    {
        $this->assignee = $assignee;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('assignee')]
    public function getAssigneeRef(): ?array
    {
        return Ref::of($this->assignee, ['name' => 'username', 'photo' => 'photo']);
    }

    public function getStage(): TaskStage
    {
        return $this->stage;
    }

    public function setStage(TaskStage $stage): self
    {
        $this->stage = $stage;

        return $this;
    }

    public function getPriority(): TaskPriority
    {
        return $this->priority;
    }

    public function setPriority(TaskPriority $priority): self
    {
        $this->priority = $priority;

        return $this;
    }

    public function getDeadline(): ?\DateTimeInterface
    {
        return $this->deadline;
    }

    public function setDeadline(?\DateTimeInterface $deadline): self
    {
        $this->deadline = $deadline;

        return $this;
    }

    public function getEstimatedHours(): ?float
    {
        return $this->estimatedHours;
    }

    public function setEstimatedHours(?float $estimatedHours): self
    {
        $this->estimatedHours = $estimatedHours;

        return $this;
    }

    public function getTags(): ?string
    {
        return $this->tags;
    }

    public function setTags(?string $tags): self
    {
        $this->tags = $tags;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function getCompletedAt(): ?\DateTimeInterface
    {
        return $this->completedAt;
    }

    public function setCompletedAt(?\DateTimeInterface $completedAt): self
    {
        $this->completedAt = $completedAt;

        return $this;
    }

    /** @var Collection<int, Timesheet> */
    #[ORM\OneToMany(targetEntity: Timesheet::class, mappedBy: 'task')]
    protected Collection $timesheets;

    #[Groups(['summary', 'details'])]
    public function getSpentHours(): float
    {
        $hours = 0.0;
        foreach ($this->timesheets as $sheet) {
            $hours += $sheet->getHours();
        }

        return round($hours, 2);
    }

    #[Groups(['summary', 'details'])]
    public function isOverdue(): bool
    {
        return TaskStage::DONE !== $this->stage && null !== $this->deadline && $this->deadline < new \DateTime('today');
    }
}
