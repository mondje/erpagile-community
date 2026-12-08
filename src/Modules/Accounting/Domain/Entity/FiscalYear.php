<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Domain\Entity;

use App\Modules\Accounting\Domain\Enum\FiscalYearStatus;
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
 * Exercice comptable d'une société.
 *
 * Ouvert, il accepte des écritures, sauf jusqu'à sa date de verrouillage
 * (périodes déjà déclarées). Clôturé, il est figé : ses comptes de résultat
 * sont soldés et les à-nouveaux ouvrent l'exercice suivant.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'acc_fiscal_years')]
#[ORM\UniqueConstraint(name: 'uniq_acc_fiscal_year_start_company', columns: ['start_date', 'company_id'])]
class FiscalYear
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(name: 'name', type: Types::STRING, length: 60, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Length(max: 60, maxMessage: 'resource.field.too_long')]
    protected string $name = '';

    #[ORM\Column(name: 'start_date', type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?\DateTimeInterface $startDate = null;

    #[ORM\Column(name: 'end_date', type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?\DateTimeInterface $endDate = null;

    #[ORM\Column(name: 'status', type: Types::STRING, length: 20, nullable: false, enumType: FiscalYearStatus::class)]
    #[Groups(['summary', 'details'])]
    protected FiscalYearStatus $status = FiscalYearStatus::OPEN;

    /** Écritures refusées jusqu'à cette date incluse. */
    #[ORM\Column(name: 'locked_until', type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $lockedUntil = null;

    #[ORM\Column(name: 'closed_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $closedAt = null;

    #[ORM\ManyToOne(targetEntity: JournalEntry::class)]
    #[ORM\JoinColumn(name: 'closing_entry_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?JournalEntry $closingEntry = null;

    #[ORM\ManyToOne(targetEntity: JournalEntry::class)]
    #[ORM\JoinColumn(name: 'opening_entry_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?JournalEntry $openingEntry = null;

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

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

    public function getStatus(): FiscalYearStatus
    {
        return $this->status;
    }

    public function setStatus(FiscalYearStatus $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function isClosed(): bool
    {
        return FiscalYearStatus::CLOSED === $this->status;
    }

    public function getLockedUntil(): ?\DateTimeInterface
    {
        return $this->lockedUntil;
    }

    public function setLockedUntil(?\DateTimeInterface $lockedUntil): self
    {
        $this->lockedUntil = $lockedUntil;

        return $this;
    }

    public function getClosedAt(): ?\DateTimeInterface
    {
        return $this->closedAt;
    }

    public function setClosedAt(?\DateTimeInterface $closedAt): self
    {
        $this->closedAt = $closedAt;

        return $this;
    }

    public function getClosingEntry(): ?JournalEntry
    {
        return $this->closingEntry;
    }

    public function setClosingEntry(?JournalEntry $closingEntry): self
    {
        $this->closingEntry = $closingEntry;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('closingEntry')]
    public function getClosingEntryRef(): ?array
    {
        return Ref::of($this->closingEntry, ['name' => 'reference']);
    }

    public function getOpeningEntry(): ?JournalEntry
    {
        return $this->openingEntry;
    }

    public function setOpeningEntry(?JournalEntry $openingEntry): self
    {
        $this->openingEntry = $openingEntry;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('openingEntry')]
    public function getOpeningEntryRef(): ?array
    {
        return Ref::of($this->openingEntry, ['name' => 'reference']);
    }

    public function contains(\DateTimeInterface $date): bool
    {
        $day = $date->format('Y-m-d');

        return null !== $this->startDate && null !== $this->endDate
            && $day >= $this->startDate->format('Y-m-d') && $day <= $this->endDate->format('Y-m-d');
    }

    #[Assert\Callback]
    public function validatePeriod(ExecutionContextInterface $context): void
    {
        if (!$this->startDate || !$this->endDate) {
            return;
        }
        if ($this->endDate <= $this->startDate) {
            $context->buildViolation('accounting.fiscal_year.end_before_start')->atPath('endDate')->addViolation();
        }
        if ($this->lockedUntil && !$this->contains($this->lockedUntil)) {
            $context->buildViolation('accounting.fiscal_year.lock_outside')->atPath('lockedUntil')->addViolation();
        }
    }
}
