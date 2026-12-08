<?php

declare(strict_types=1);

namespace App\Modules\HR\Domain\Entity;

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
 * Pointage d'une journée : arrivée, départ, heures travaillées (calculées).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'hr_attendances')]
#[ORM\Index(name: 'idx_hr_attendance_day', columns: ['work_date'])]
class Attendance
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\ManyToOne(targetEntity: Employee::class)]
    #[ORM\JoinColumn(name: 'employee_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?Employee $employee = null;

    #[ORM\Column(name: 'work_date', type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?\DateTimeInterface $workDate = null;

    #[ORM\Column(name: 'check_in', type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?\DateTimeInterface $checkIn = null;

    #[ORM\Column(name: 'check_out', type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $checkOut = null;

    #[ORM\Column(name: 'worked_hours', type: 'numeric_float', precision: 5, scale: 2, nullable: false)]
    #[Groups(['summary', 'details'])]
    protected float $workedHours = 0.0;

    #[ORM\Column(name: 'note', type: Types::STRING, length: 255, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 255, maxMessage: 'resource.field.too_long')]
    protected ?string $note = null;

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

    public function getWorkDate(): ?\DateTimeInterface
    {
        return $this->workDate;
    }

    public function setWorkDate(?\DateTimeInterface $workDate): self
    {
        $this->workDate = $workDate;

        return $this;
    }

    public function getCheckIn(): ?\DateTimeInterface
    {
        return $this->checkIn;
    }

    public function setCheckIn(?\DateTimeInterface $checkIn): self
    {
        $this->checkIn = $checkIn;

        return $this;
    }

    public function getCheckOut(): ?\DateTimeInterface
    {
        return $this->checkOut;
    }

    public function setCheckOut(?\DateTimeInterface $checkOut): self
    {
        $this->checkOut = $checkOut;

        return $this;
    }

    public function getWorkedHours(): float
    {
        return $this->workedHours;
    }

    public function setWorkedHours(float $workedHours): self
    {
        $this->workedHours = $workedHours;

        return $this;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): self
    {
        $this->note = $note;

        return $this;
    }

    #[Assert\Callback]
    public function validateTimes(ExecutionContextInterface $context): void
    {
        if ($this->checkIn && $this->checkOut && $this->checkOut < $this->checkIn) {
            $context->buildViolation('hr.attendance.out_before_in')->atPath('checkOut')->addViolation();
        }
    }

    public function computeWorkedHours(): void
    {
        $this->workedHours = $this->checkIn && $this->checkOut
            ? round(max(0, $this->checkOut->getTimestamp() - $this->checkIn->getTimestamp()) / 3600, 2)
            : 0.0;
    }
}
