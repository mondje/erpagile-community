<?php

declare(strict_types=1);

namespace App\Modules\HR\Domain\Entity;

use App\Entity\User;
use App\Modules\HR\Domain\Enum\ExpenseCategory;
use App\Modules\HR\Domain\Enum\ExpenseStatus;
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
 * Note de frais d'un employé : brouillon → soumise → approuvée | refusée → payée.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'hr_expenses')]
class Expense
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\ManyToOne(targetEntity: Employee::class)]
    #[ORM\JoinColumn(name: 'employee_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?Employee $employee = null;

    #[ORM\Column(name: 'title', type: Types::STRING, length: 150, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Length(max: 150, maxMessage: 'resource.field.too_long')]
    protected string $title = '';

    #[ORM\Column(name: 'expense_date', type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?\DateTimeInterface $expenseDate = null;

    #[ORM\Column(name: 'category', type: Types::STRING, length: 30, nullable: false, enumType: ExpenseCategory::class)]
    #[Groups(['summary', 'details'])]
    protected ExpenseCategory $category = ExpenseCategory::OTHER;

    #[ORM\Column(name: 'amount', type: 'numeric_float', precision: 15, scale: 2, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0, minMessage: 'resource.field.min')]
    protected float $amount = 0.0;

    #[ORM\Column(name: 'currency', type: Types::STRING, length: 3, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 3, maxMessage: 'resource.field.too_long')]
    protected string $currency = 'XOF';

    #[ORM\Column(name: 'description', type: Types::TEXT, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $description = null;

    #[ORM\Column(name: 'status', type: Types::STRING, length: 30, nullable: false, enumType: ExpenseStatus::class)]
    #[Groups(['summary', 'details'])]
    protected ExpenseStatus $status = ExpenseStatus::DRAFT;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'decided_by_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?User $decidedBy = null;

    #[ORM\Column(name: 'decided_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $decidedAt = null;

    #[ORM\Column(name: 'paid_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $paidAt = null;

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

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function getExpenseDate(): ?\DateTimeInterface
    {
        return $this->expenseDate;
    }

    public function setExpenseDate(?\DateTimeInterface $expenseDate): self
    {
        $this->expenseDate = $expenseDate;

        return $this;
    }

    public function getCategory(): ExpenseCategory
    {
        return $this->category;
    }

    public function setCategory(ExpenseCategory $category): self
    {
        $this->category = $category;

        return $this;
    }

    public function getAmount(): float
    {
        return $this->amount;
    }

    public function setAmount(float $amount): self
    {
        $this->amount = $amount;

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

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function getStatus(): ExpenseStatus
    {
        return $this->status;
    }

    public function setStatus(ExpenseStatus $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getDecidedBy(): ?User
    {
        return $this->decidedBy;
    }

    public function setDecidedBy(?User $decidedBy): self
    {
        $this->decidedBy = $decidedBy;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('decidedBy')]
    public function getDecidedByRef(): ?array
    {
        return Ref::of($this->decidedBy, ['name' => 'username']);
    }

    public function getDecidedAt(): ?\DateTimeInterface
    {
        return $this->decidedAt;
    }

    public function setDecidedAt(?\DateTimeInterface $decidedAt): self
    {
        $this->decidedAt = $decidedAt;

        return $this;
    }

    public function getPaidAt(): ?\DateTimeInterface
    {
        return $this->paidAt;
    }

    public function setPaidAt(?\DateTimeInterface $paidAt): self
    {
        $this->paidAt = $paidAt;

        return $this;
    }
}
