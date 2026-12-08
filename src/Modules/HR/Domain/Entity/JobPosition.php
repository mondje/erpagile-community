<?php

declare(strict_types=1);

namespace App\Modules\HR\Domain\Entity;

use App\Entity\Department;
use App\Modules\HR\Domain\Enum\ContractType;
use App\Modules\HR\Domain\Enum\JobStatus;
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
 * Poste ouvert au recrutement. Les candidatures s'y rattachent.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'hr_job_positions')]
class JobPosition
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(name: 'title', type: Types::STRING, length: 150, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Length(max: 150, maxMessage: 'resource.field.too_long')]
    protected string $title = '';

    #[ORM\ManyToOne(targetEntity: Department::class)]
    #[ORM\JoinColumn(name: 'department_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?Department $department = null;

    #[ORM\Column(name: 'location', type: Types::STRING, length: 150, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 150, maxMessage: 'resource.field.too_long')]
    protected ?string $location = null;

    #[ORM\Column(name: 'contract_type', type: Types::STRING, length: 30, nullable: false, enumType: ContractType::class)]
    #[Groups(['summary', 'details'])]
    protected ContractType $contractType = ContractType::PERMANENT;

    #[ORM\Column(name: 'openings', type: Types::INTEGER, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 1, minMessage: 'resource.field.min')]
    protected int $openings = 1;

    #[ORM\Column(name: 'status', type: Types::STRING, length: 30, nullable: false, enumType: JobStatus::class)]
    #[Groups(['summary', 'details'])]
    protected JobStatus $status = JobStatus::OPEN;

    #[ORM\Column(name: 'salary_min', type: 'numeric_float', precision: 15, scale: 2, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0, minMessage: 'resource.field.min')]
    protected ?float $salaryMin = null;

    #[ORM\Column(name: 'salary_max', type: 'numeric_float', precision: 15, scale: 2, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0, minMessage: 'resource.field.min')]
    protected ?float $salaryMax = null;

    #[ORM\Column(name: 'currency', type: Types::STRING, length: 3, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 3, maxMessage: 'resource.field.too_long')]
    protected string $currency = 'XOF';

    #[ORM\Column(name: 'deadline', type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $deadline = null;

    #[ORM\Column(name: 'description', type: Types::TEXT, nullable: true)]
    #[Groups(['details'])]
    protected ?string $description = null;

    #[ORM\Column(name: 'requirements', type: Types::TEXT, nullable: true)]
    #[Groups(['details'])]
    protected ?string $requirements = null;

    public function __construct()
    {
        $this->applicants = new ArrayCollection();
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

    public function getDepartment(): ?Department
    {
        return $this->department;
    }

    public function setDepartment(?Department $department): self
    {
        $this->department = $department;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('department')]
    public function getDepartmentRef(): ?array
    {
        return Ref::of($this->department, ['name' => 'name']);
    }

    public function getLocation(): ?string
    {
        return $this->location;
    }

    public function setLocation(?string $location): self
    {
        $this->location = $location;

        return $this;
    }

    public function getContractType(): ContractType
    {
        return $this->contractType;
    }

    public function setContractType(ContractType $contractType): self
    {
        $this->contractType = $contractType;

        return $this;
    }

    public function getOpenings(): int
    {
        return $this->openings;
    }

    public function setOpenings(int $openings): self
    {
        $this->openings = $openings;

        return $this;
    }

    public function getStatus(): JobStatus
    {
        return $this->status;
    }

    public function setStatus(JobStatus $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getSalaryMin(): ?float
    {
        return $this->salaryMin;
    }

    public function setSalaryMin(?float $salaryMin): self
    {
        $this->salaryMin = $salaryMin;

        return $this;
    }

    public function getSalaryMax(): ?float
    {
        return $this->salaryMax;
    }

    public function setSalaryMax(?float $salaryMax): self
    {
        $this->salaryMax = $salaryMax;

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

    public function getDeadline(): ?\DateTimeInterface
    {
        return $this->deadline;
    }

    public function setDeadline(?\DateTimeInterface $deadline): self
    {
        $this->deadline = $deadline;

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

    public function getRequirements(): ?string
    {
        return $this->requirements;
    }

    public function setRequirements(?string $requirements): self
    {
        $this->requirements = $requirements;

        return $this;
    }

    /** @var Collection<int, Applicant> */
    #[ORM\OneToMany(targetEntity: Applicant::class, mappedBy: 'jobPosition')]
    protected Collection $applicants;

    #[Groups(['summary', 'details'])]
    public function getApplicantsCount(): int
    {
        return $this->applicants->count();
    }
}
