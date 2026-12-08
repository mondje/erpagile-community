<?php

declare(strict_types=1);

namespace App\Modules\HR\Domain\Entity;

use App\Modules\HR\Domain\Enum\ApplicantStage;
use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use App\Shared\Ref;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Candidature à un poste, suivie étape par étape (kanban de recrutement).
 * L'embauche crée le dossier employé correspondant.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'hr_applicants')]
#[ORM\Index(name: 'idx_hr_applicant_stage', columns: ['stage'])]
class Applicant
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(name: 'first_name', type: Types::STRING, length: 100, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Length(max: 100, maxMessage: 'resource.field.too_long')]
    protected string $firstName = '';

    #[ORM\Column(name: 'last_name', type: Types::STRING, length: 100, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Length(max: 100, maxMessage: 'resource.field.too_long')]
    protected string $lastName = '';

    #[ORM\Column(name: 'email', type: Types::STRING, length: 180, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Email(message: 'resource.field.email')]
    #[Assert\Length(max: 180, maxMessage: 'resource.field.too_long')]
    protected ?string $email = null;

    #[ORM\Column(name: 'phone', type: Types::STRING, length: 30, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 30, maxMessage: 'resource.field.too_long')]
    protected ?string $phone = null;

    #[ORM\ManyToOne(targetEntity: JobPosition::class, inversedBy: 'applicants')]
    #[ORM\JoinColumn(name: 'job_position_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?JobPosition $jobPosition = null;

    #[ORM\Column(name: 'stage', type: Types::STRING, length: 30, nullable: false, enumType: ApplicantStage::class)]
    #[Groups(['summary', 'details'])]
    protected ApplicantStage $stage = ApplicantStage::NEW;

    #[ORM\Column(name: 'source', type: Types::STRING, length: 100, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 100, maxMessage: 'resource.field.too_long')]
    protected ?string $source = null;

    #[ORM\Column(name: 'expected_salary', type: 'numeric_float', precision: 15, scale: 2, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0, minMessage: 'resource.field.min')]
    protected ?float $expectedSalary = null;

    #[ORM\Column(name: 'availability_date', type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $availabilityDate = null;

    #[ORM\Column(name: 'rating', type: Types::INTEGER, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0, max: 5, notInRangeMessage: 'resource.field.between')]
    protected int $rating = 0;

    #[ORM\Column(name: 'linkedin_url', type: Types::STRING, length: 255, nullable: true)]
    #[Groups(['details'])]
    #[Assert\Length(max: 255, maxMessage: 'resource.field.too_long')]
    protected ?string $linkedinUrl = null;

    #[ORM\Column(name: 'notes', type: Types::TEXT, nullable: true)]
    #[Groups(['details'])]
    protected ?string $notes = null;

    #[ORM\ManyToOne(targetEntity: Employee::class)]
    #[ORM\JoinColumn(name: 'employee_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?Employee $employee = null;

    public function getFirstName(): string
    {
        return $this->firstName;
    }

    public function setFirstName(string $firstName): self
    {
        $this->firstName = $firstName;

        return $this;
    }

    public function getLastName(): string
    {
        return $this->lastName;
    }

    public function setLastName(string $lastName): self
    {
        $this->lastName = $lastName;

        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): self
    {
        $this->email = $email;

        return $this;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(?string $phone): self
    {
        $this->phone = $phone;

        return $this;
    }

    public function getJobPosition(): ?JobPosition
    {
        return $this->jobPosition;
    }

    public function setJobPosition(?JobPosition $jobPosition): self
    {
        $this->jobPosition = $jobPosition;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('jobPosition')]
    public function getJobPositionRef(): ?array
    {
        return Ref::of($this->jobPosition, ['name' => 'title']);
    }

    public function getStage(): ApplicantStage
    {
        return $this->stage;
    }

    public function setStage(ApplicantStage $stage): self
    {
        $this->stage = $stage;

        return $this;
    }

    public function getSource(): ?string
    {
        return $this->source;
    }

    public function setSource(?string $source): self
    {
        $this->source = $source;

        return $this;
    }

    public function getExpectedSalary(): ?float
    {
        return $this->expectedSalary;
    }

    public function setExpectedSalary(?float $expectedSalary): self
    {
        $this->expectedSalary = $expectedSalary;

        return $this;
    }

    public function getAvailabilityDate(): ?\DateTimeInterface
    {
        return $this->availabilityDate;
    }

    public function setAvailabilityDate(?\DateTimeInterface $availabilityDate): self
    {
        $this->availabilityDate = $availabilityDate;

        return $this;
    }

    public function getRating(): int
    {
        return $this->rating;
    }

    public function setRating(int $rating): self
    {
        $this->rating = $rating;

        return $this;
    }

    public function getLinkedinUrl(): ?string
    {
        return $this->linkedinUrl;
    }

    public function setLinkedinUrl(?string $linkedinUrl): self
    {
        $this->linkedinUrl = $linkedinUrl;

        return $this;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): self
    {
        $this->notes = $notes;

        return $this;
    }

    public function getEmployee(): ?Employee
    {
        return $this->employee;
    }

    public function setEmployee(?Employee $employee): self
    {
        $this->employee = $employee;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('employee')]
    public function getEmployeeRef(): ?array
    {
        return Ref::of($this->employee, ['name' => 'fullName', 'photo' => 'photo']);
    }

    #[Groups(['summary', 'details'])]
    public function getFullName(): string
    {
        return trim($this->firstName.' '.$this->lastName);
    }
}
