<?php

declare(strict_types=1);

namespace App\Modules\HR\Domain\Entity;

use App\Entity\Department;
use App\Entity\User;
use App\Modules\HR\Domain\Enum\ContractType;
use App\Modules\HR\Domain\Enum\EmployeeStatus;
use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use App\Shared\Enum\GenderType;
use App\Shared\Ref;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Dossier d'un employé : identité, poste, contrat, rémunération et contacts.
 *
 * Distinct du compte utilisateur : un employé n'a pas forcément d'accès à l'ERP,
 * et un compte (prestataire, administrateur) n'est pas forcément un employé.
 * Le lien `user` les rapproche quand les deux existent.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'hr_employees')]
#[ORM\UniqueConstraint(name: 'uniq_hr_employee_number_company', columns: ['employee_number', 'company_id'])]
#[ORM\Index(name: 'idx_hr_employee_status', columns: ['status'])]
class Employee
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(name: 'employee_number', type: Types::STRING, length: 30, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 30, maxMessage: 'resource.field.too_long')]
    protected ?string $employeeNumber = null;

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

    #[ORM\Column(name: 'work_email', type: Types::STRING, length: 180, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Email(message: 'resource.field.email')]
    #[Assert\Length(max: 180, maxMessage: 'resource.field.too_long')]
    protected ?string $workEmail = null;

    #[ORM\Column(name: 'work_phone', type: Types::STRING, length: 30, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 30, maxMessage: 'resource.field.too_long')]
    protected ?string $workPhone = null;

    #[ORM\Column(name: 'mobile_phone', type: Types::STRING, length: 30, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 30, maxMessage: 'resource.field.too_long')]
    protected ?string $mobilePhone = null;

    #[ORM\Column(name: 'job_title', type: Types::STRING, length: 150, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 150, maxMessage: 'resource.field.too_long')]
    protected ?string $jobTitle = null;

    #[ORM\ManyToOne(targetEntity: Department::class)]
    #[ORM\JoinColumn(name: 'department_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?Department $department = null;

    #[ORM\ManyToOne(targetEntity: Employee::class)]
    #[ORM\JoinColumn(name: 'manager_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?Employee $manager = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?User $user = null;

    #[ORM\Column(name: 'hire_date', type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $hireDate = null;

    #[ORM\Column(name: 'end_date', type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $endDate = null;

    #[ORM\Column(name: 'contract_type', type: Types::STRING, length: 30, nullable: false, enumType: ContractType::class)]
    #[Groups(['summary', 'details'])]
    protected ContractType $contractType = ContractType::PERMANENT;

    #[ORM\Column(name: 'status', type: Types::STRING, length: 30, nullable: false, enumType: EmployeeStatus::class)]
    #[Groups(['summary', 'details'])]
    protected EmployeeStatus $status = EmployeeStatus::ACTIVE;

    #[ORM\Column(name: 'gender', type: Types::STRING, length: 30, nullable: true, enumType: GenderType::class)]
    #[Groups(['summary', 'details'])]
    protected ?GenderType $gender = null;

    #[ORM\Column(name: 'birth_date', type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['details'])]
    protected ?\DateTimeInterface $birthDate = null;

    #[ORM\Column(name: 'nationality', type: Types::STRING, length: 80, nullable: true)]
    #[Groups(['details'])]
    #[Assert\Length(max: 80, maxMessage: 'resource.field.too_long')]
    protected ?string $nationality = null;

    #[ORM\Column(name: 'address', type: Types::STRING, length: 255, nullable: true)]
    #[Groups(['details'])]
    #[Assert\Length(max: 255, maxMessage: 'resource.field.too_long')]
    protected ?string $address = null;

    #[ORM\Column(name: 'city', type: Types::STRING, length: 100, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 100, maxMessage: 'resource.field.too_long')]
    protected ?string $city = null;

    #[ORM\Column(name: 'country', type: Types::STRING, length: 100, nullable: true)]
    #[Groups(['details'])]
    #[Assert\Length(max: 100, maxMessage: 'resource.field.too_long')]
    protected ?string $country = null;

    #[ORM\Column(name: 'emergency_contact_name', type: Types::STRING, length: 150, nullable: true)]
    #[Groups(['details'])]
    #[Assert\Length(max: 150, maxMessage: 'resource.field.too_long')]
    protected ?string $emergencyContactName = null;

    #[ORM\Column(name: 'emergency_contact_phone', type: Types::STRING, length: 30, nullable: true)]
    #[Groups(['details'])]
    #[Assert\Length(max: 30, maxMessage: 'resource.field.too_long')]
    protected ?string $emergencyContactPhone = null;

    #[ORM\Column(name: 'salary', type: 'numeric_float', precision: 15, scale: 2, nullable: true)]
    #[Groups(['details'])]
    #[Assert\Range(min: 0, minMessage: 'resource.field.min')]
    protected ?float $salary = null;

    #[ORM\Column(name: 'currency', type: Types::STRING, length: 3, nullable: false)]
    #[Groups(['details'])]
    #[Assert\Length(max: 3, maxMessage: 'resource.field.too_long')]
    protected string $currency = 'XOF';

    #[ORM\Column(name: 'annual_leave_days', type: 'numeric_float', precision: 5, scale: 1, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0, max: 365, notInRangeMessage: 'resource.field.between')]
    protected float $annualLeaveDays = 26.0;

    #[ORM\Column(name: 'notes', type: Types::TEXT, nullable: true)]
    #[Groups(['details'])]
    protected ?string $notes = null;

    /** Photo d'identité (chemin public, /uploads/employees/…) : fiches, cartes, organigramme. */
    #[ORM\Column(name: 'photo', type: Types::STRING, length: 255, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $photo = null;

    public function getEmployeeNumber(): ?string
    {
        return $this->employeeNumber;
    }

    public function setEmployeeNumber(?string $employeeNumber): self
    {
        $this->employeeNumber = $employeeNumber;

        return $this;
    }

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

    public function getWorkEmail(): ?string
    {
        return $this->workEmail;
    }

    public function setWorkEmail(?string $workEmail): self
    {
        $this->workEmail = $workEmail;

        return $this;
    }

    public function getWorkPhone(): ?string
    {
        return $this->workPhone;
    }

    public function setWorkPhone(?string $workPhone): self
    {
        $this->workPhone = $workPhone;

        return $this;
    }

    public function getMobilePhone(): ?string
    {
        return $this->mobilePhone;
    }

    public function setMobilePhone(?string $mobilePhone): self
    {
        $this->mobilePhone = $mobilePhone;

        return $this;
    }

    public function getJobTitle(): ?string
    {
        return $this->jobTitle;
    }

    public function setJobTitle(?string $jobTitle): self
    {
        $this->jobTitle = $jobTitle;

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

    public function getManager(): ?Employee
    {
        return $this->manager;
    }

    public function setManager(?Employee $manager): self
    {
        $this->manager = $manager;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('manager')]
    public function getManagerRef(): ?array
    {
        return Ref::of($this->manager, ['name' => 'fullName']);
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): self
    {
        $this->user = $user;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('user')]
    public function getUserRef(): ?array
    {
        return null === $this->user ? null : Ref::of($this->user, ['name' => 'email']) + ['photo' => $this->user->getPhoto()];
    }

    public function getHireDate(): ?\DateTimeInterface
    {
        return $this->hireDate;
    }

    public function setHireDate(?\DateTimeInterface $hireDate): self
    {
        $this->hireDate = $hireDate;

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

    public function getContractType(): ContractType
    {
        return $this->contractType;
    }

    public function setContractType(ContractType $contractType): self
    {
        $this->contractType = $contractType;

        return $this;
    }

    public function getStatus(): EmployeeStatus
    {
        return $this->status;
    }

    public function setStatus(EmployeeStatus $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getGender(): ?GenderType
    {
        return $this->gender;
    }

    public function setGender(?GenderType $gender): self
    {
        $this->gender = $gender;

        return $this;
    }

    public function getBirthDate(): ?\DateTimeInterface
    {
        return $this->birthDate;
    }

    public function setBirthDate(?\DateTimeInterface $birthDate): self
    {
        $this->birthDate = $birthDate;

        return $this;
    }

    public function getNationality(): ?string
    {
        return $this->nationality;
    }

    public function setNationality(?string $nationality): self
    {
        $this->nationality = $nationality;

        return $this;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function setAddress(?string $address): self
    {
        $this->address = $address;

        return $this;
    }

    public function getCity(): ?string
    {
        return $this->city;
    }

    public function setCity(?string $city): self
    {
        $this->city = $city;

        return $this;
    }

    public function getCountry(): ?string
    {
        return $this->country;
    }

    public function setCountry(?string $country): self
    {
        $this->country = $country;

        return $this;
    }

    public function getEmergencyContactName(): ?string
    {
        return $this->emergencyContactName;
    }

    public function setEmergencyContactName(?string $emergencyContactName): self
    {
        $this->emergencyContactName = $emergencyContactName;

        return $this;
    }

    public function getEmergencyContactPhone(): ?string
    {
        return $this->emergencyContactPhone;
    }

    public function setEmergencyContactPhone(?string $emergencyContactPhone): self
    {
        $this->emergencyContactPhone = $emergencyContactPhone;

        return $this;
    }

    public function getSalary(): ?float
    {
        return $this->salary;
    }

    public function setSalary(?float $salary): self
    {
        $this->salary = $salary;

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

    public function getAnnualLeaveDays(): float
    {
        return $this->annualLeaveDays;
    }

    public function setAnnualLeaveDays(float $annualLeaveDays): self
    {
        $this->annualLeaveDays = $annualLeaveDays;

        return $this;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function getPhoto(): ?string
    {
        return $this->photo;
    }

    public function setPhoto(?string $photo): self
    {
        $this->photo = $photo;

        return $this;
    }

    public function setNotes(?string $notes): self
    {
        $this->notes = $notes;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    public function getFullName(): string
    {
        return trim($this->firstName.' '.$this->lastName);
    }

    /**
     * Un employé ne peut pas être son propre manager, et la date de sortie suit l'embauche.
     */
    #[Assert\Callback]
    public function validateConsistency(ExecutionContextInterface $context): void
    {
        if (null !== $this->manager && $this->manager === $this) {
            $context->buildViolation('hr.employee.manager_self')->atPath('manager')->addViolation();
        }

        if ($this->hireDate && $this->endDate && $this->endDate < $this->hireDate) {
            $context->buildViolation('resource.dates.end_before_start')->atPath('endDate')->addViolation();
        }
    }
}
