<?php

declare(strict_types=1);

namespace App\Modules\HR\Domain\Entity;

use App\Entity\User;
use App\Modules\HR\Domain\Enum\LeaveStatus;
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
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Demande d'absence d'un employé, soumise à un circuit d'approbation.
 *
 * brouillon → soumise → approuvée | refusée ; annulable tant qu'elle n'est pas refusée.
 * Le nombre de jours est calculé par le serveur (jours ouvrés), jamais saisi.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'hr_leave_requests')]
#[ORM\Index(name: 'idx_hr_leave_status', columns: ['status'])]
class LeaveRequest
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\ManyToOne(targetEntity: Employee::class)]
    #[ORM\JoinColumn(name: 'employee_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?Employee $employee = null;

    #[ORM\ManyToOne(targetEntity: LeaveType::class)]
    #[ORM\JoinColumn(name: 'leave_type_id', referencedColumnName: 'id', nullable: true, onDelete: 'RESTRICT')]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?LeaveType $leaveType = null;

    #[ORM\Column(name: 'start_date', type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?\DateTimeInterface $startDate = null;

    #[ORM\Column(name: 'end_date', type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?\DateTimeInterface $endDate = null;

    #[ORM\Column(name: 'half_day', type: Types::BOOLEAN, nullable: false)]
    #[Groups(['summary', 'details'])]
    protected bool $halfDay = false;

    #[ORM\Column(name: 'days', type: 'numeric_float', precision: 6, scale: 1, nullable: false)]
    #[Groups(['summary', 'details'])]
    protected float $days = 0.0;

    #[ORM\Column(name: 'reason', type: Types::TEXT, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $reason = null;

    #[ORM\Column(name: 'status', type: Types::STRING, length: 30, nullable: false, enumType: LeaveStatus::class)]
    #[Groups(['summary', 'details'])]
    protected LeaveStatus $status = LeaveStatus::DRAFT;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'decided_by_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?User $decidedBy = null;

    #[ORM\Column(name: 'decided_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $decidedAt = null;

    #[ORM\Column(name: 'decision_comment', type: Types::TEXT, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $decisionComment = null;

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

    public function getLeaveType(): ?LeaveType
    {
        return $this->leaveType;
    }

    public function setLeaveType(?LeaveType $leaveType): self
    {
        $this->leaveType = $leaveType;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('leaveType')]
    public function getLeaveTypeRef(): ?array
    {
        return Ref::of($this->leaveType, ['name' => 'name', 'color' => 'color']);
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

    public function isHalfDay(): bool
    {
        return $this->halfDay;
    }

    public function setHalfDay(bool $halfDay): self
    {
        $this->halfDay = $halfDay;

        return $this;
    }

    public function getDays(): float
    {
        return $this->days;
    }

    public function setDays(float $days): self
    {
        $this->days = $days;

        return $this;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function setReason(?string $reason): self
    {
        $this->reason = $reason;

        return $this;
    }

    public function getStatus(): LeaveStatus
    {
        return $this->status;
    }

    public function setStatus(LeaveStatus $status): self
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

    public function getDecisionComment(): ?string
    {
        return $this->decisionComment;
    }

    public function setDecisionComment(?string $decisionComment): self
    {
        $this->decisionComment = $decisionComment;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    public function getTitle(): string
    {
        return sprintf('%s — %s', $this->employee?->getFullName() ?? '', $this->leaveType?->getName() ?? '');
    }

    #[Assert\Callback]
    public function validateDates(ExecutionContextInterface $context): void
    {
        if ($this->startDate && $this->endDate && $this->endDate < $this->startDate) {
            $context->buildViolation('resource.dates.end_before_start')->atPath('endDate')->addViolation();
        }

        if ($this->leaveType?->getMaxDaysPerRequest() && $this->days > $this->leaveType->getMaxDaysPerRequest()) {
            $context->buildViolation('hr.leave.too_long')->atPath('endDate')->addViolation();
        }
    }
}
