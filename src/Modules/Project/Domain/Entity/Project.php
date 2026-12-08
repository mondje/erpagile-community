<?php

declare(strict_types=1);

namespace App\Modules\Project\Domain\Entity;

use App\Entity\User;
use App\Modules\CRM\Domain\Entity\Customer;
use App\Modules\Project\Domain\Enum\ProjectStatus;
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
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Projet : client, responsable, échéances, budget. L'avancement se calcule sur ses tâches.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'prj_projects')]
#[ORM\UniqueConstraint(name: 'uniq_prj_project_code_company', columns: ['code', 'company_id'])]
class Project
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(name: 'name', type: Types::STRING, length: 200, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Length(max: 200, maxMessage: 'resource.field.too_long')]
    protected string $name = '';

    #[ORM\Column(name: 'code', type: Types::STRING, length: 20, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 20, maxMessage: 'resource.field.too_long')]
    protected ?string $code = null;

    #[ORM\ManyToOne(targetEntity: Customer::class)]
    #[ORM\JoinColumn(name: 'customer_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?Customer $customer = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'manager_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?User $manager = null;

    #[ORM\Column(name: 'status', type: Types::STRING, length: 30, nullable: false, enumType: ProjectStatus::class)]
    #[Groups(['summary', 'details'])]
    protected ProjectStatus $status = ProjectStatus::PLANNED;

    #[ORM\Column(name: 'start_date', type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $startDate = null;

    #[ORM\Column(name: 'end_date', type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $endDate = null;

    #[ORM\Column(name: 'budget', type: 'numeric_float', precision: 15, scale: 2, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0, minMessage: 'resource.field.min')]
    protected ?float $budget = null;

    #[ORM\Column(name: 'currency', type: Types::STRING, length: 3, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 3, maxMessage: 'resource.field.too_long')]
    protected string $currency = 'XOF';

    #[ORM\Column(name: 'color', type: Types::STRING, length: 20, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 20, maxMessage: 'resource.field.too_long')]
    protected ?string $color = null;

    #[ORM\Column(name: 'description', type: Types::TEXT, nullable: true)]
    #[Groups(['details'])]
    protected ?string $description = null;

    public function __construct()
    {
        $this->tasks = new ArrayCollection();
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getCode(): ?string
    {
        return $this->code;
    }

    public function setCode(?string $code): self
    {
        $this->code = $code;

        return $this;
    }

    public function getCustomer(): ?Customer
    {
        return $this->customer;
    }

    public function setCustomer(?Customer $customer): self
    {
        $this->customer = $customer;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('customer')]
    public function getCustomerRef(): ?array
    {
        return Ref::of($this->customer, ['name' => 'name']);
    }

    public function getManager(): ?User
    {
        return $this->manager;
    }

    public function setManager(?User $manager): self
    {
        $this->manager = $manager;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('manager')]
    public function getManagerRef(): ?array
    {
        return Ref::of($this->manager, ['name' => 'username']);
    }

    public function getStatus(): ProjectStatus
    {
        return $this->status;
    }

    public function setStatus(ProjectStatus $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getStartDate(): ?\DateTimeInterface
    {
        return $this->startDate;
    }

    public function setStartDate(?\DateTimeInterface $startDate): self
    {
        $this->startDate = $startDate;

        return $this;
    }

    public function getEndDate(): ?\DateTimeInterface
    {
        return $this->endDate;
    }

    public function setEndDate(?\DateTimeInterface $endDate): self
    {
        $this->endDate = $endDate;

        return $this;
    }

    public function getBudget(): ?float
    {
        return $this->budget;
    }

    public function setBudget(?float $budget): self
    {
        $this->budget = $budget;

        return $this;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): self
    {
        $this->currency = $currency;

        return $this;
    }

    public function getColor(): ?string
    {
        return $this->color;
    }

    public function setColor(?string $color): self
    {
        $this->color = $color;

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

    /** @var Collection<int, Task> */
    #[ORM\OneToMany(targetEntity: Task::class, mappedBy: 'project')]
    protected Collection $tasks;

    #[Groups(['summary', 'details'])]
    public function getTasksCount(): int
    {
        return $this->tasks->count();
    }

    /** Avancement : part des tâches terminées, en pourcentage. */
    #[Groups(['summary', 'details'])]
    public function getProgress(): int
    {
        $total = $this->tasks->count();
        if (0 === $total) {
            return 0;
        }
        $done = $this->tasks->filter(static fn (Task $t) => \App\Modules\Project\Domain\Enum\TaskStage::DONE === $t->getStage())->count();

        return (int) round($done * 100 / $total);
    }

    #[Groups(['summary', 'details'])]
    public function getSpentHours(): float
    {
        $hours = 0.0;
        foreach ($this->tasks as $task) {
            $hours += $task->getSpentHours();
        }

        return round($hours, 2);
    }

    #[Assert\Callback]
    public function validateDates(ExecutionContextInterface $context): void
    {
        if ($this->startDate && $this->endDate && $this->endDate < $this->startDate) {
            $context->buildViolation('resource.dates.end_before_start')->atPath('endDate')->addViolation();
        }
    }
}
