<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Domain\Entity;

use App\Modules\Accounting\Domain\Enum\BankLineStatus;
use App\Modules\Accounting\Domain\Enum\BankStatementStatus;
use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Relevé d'un compte bancaire sur une période : solde de départ, mouvements
 * (lignes), solde de fin annoncé par la banque. Il se clôt quand toutes ses
 * lignes sont rapprochées ou écartées et que le solde de fin se vérifie.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'acc_bank_statements')]
#[ORM\Index(name: 'idx_acc_bank_statements_account', columns: ['bank_account_id', 'statement_date'])]
class BankStatement
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    private const EPSILON = 0.005;

    #[ORM\Column(name: 'reference', type: Types::STRING, length: 40, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $reference = null;

    #[ORM\ManyToOne(targetEntity: BankAccount::class)]
    #[ORM\JoinColumn(name: 'bank_account_id', nullable: false, onDelete: 'RESTRICT')]
    #[Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?BankAccount $bankAccount = null;

    #[ORM\Column(name: 'period_start', type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $periodStart = null;

    /** Date du relevé (fin de période). */
    #[ORM\Column(name: 'statement_date', type: Types::DATE_MUTABLE)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?\DateTimeInterface $statementDate = null;

    #[ORM\Column(name: 'opening_balance', type: 'numeric_float', precision: 18, scale: 2, options: ['default' => 0])]
    #[Groups(['summary', 'details'])]
    protected float $openingBalance = 0.0;

    #[ORM\Column(name: 'closing_balance', type: 'numeric_float', precision: 18, scale: 2, options: ['default' => 0])]
    #[Groups(['summary', 'details'])]
    protected float $closingBalance = 0.0;

    #[ORM\Column(name: 'status', type: Types::STRING, length: 20, enumType: BankStatementStatus::class)]
    #[Groups(['summary', 'details'])]
    protected BankStatementStatus $status = BankStatementStatus::OPEN;

    #[ORM\Column(name: 'closed_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['details'])]
    protected ?\DateTimeInterface $closedAt = null;

    /** @var Collection<int, BankStatementLine> */
    #[ORM\OneToMany(targetEntity: BankStatementLine::class, mappedBy: 'statement', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['lineDate' => 'ASC', 'position' => 'ASC'])]
    protected Collection $lines;

    public function __construct()
    {
        $this->lines = new ArrayCollection();
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function setReference(?string $reference): self
    {
        $this->reference = $reference;

        return $this;
    }

    public function getBankAccount(): ?BankAccount
    {
        return $this->bankAccount;
    }

    public function setBankAccount(?BankAccount $bankAccount): self
    {
        $this->bankAccount = $bankAccount;

        return $this;
    }

    public function getPeriodStart(): ?\DateTimeInterface
    {
        return $this->periodStart;
    }

    public function setPeriodStart(?\DateTimeInterface $periodStart): self
    {
        $this->periodStart = $periodStart;

        return $this;
    }

    public function getStatementDate(): ?\DateTimeInterface
    {
        return $this->statementDate;
    }

    public function setStatementDate(?\DateTimeInterface $statementDate): self
    {
        $this->statementDate = $statementDate;

        return $this;
    }

    public function getOpeningBalance(): float
    {
        return $this->openingBalance;
    }

    public function setOpeningBalance(float $openingBalance): self
    {
        $this->openingBalance = round($openingBalance, 2);

        return $this;
    }

    public function getClosingBalance(): float
    {
        return $this->closingBalance;
    }

    public function setClosingBalance(float $closingBalance): self
    {
        $this->closingBalance = round($closingBalance, 2);

        return $this;
    }

    public function getStatus(): BankStatementStatus
    {
        return $this->status;
    }

    public function setStatus(BankStatementStatus $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function isClosed(): bool
    {
        return BankStatementStatus::CLOSED === $this->status;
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

    /** @return Collection<int, BankStatementLine> */
    public function getLines(): Collection
    {
        return $this->lines;
    }

    /** @return list<BankStatementLine> */
    #[Groups(['details'])]
    public function getLineList(): array
    {
        return array_values($this->lines->toArray());
    }

    public function addLine(BankStatementLine $line): self
    {
        if (!$this->lines->contains($line)) {
            $line->setStatement($this)->setPosition($this->lines->count());
            $this->lines->add($line);
        }

        return $this;
    }

    /** Total des mouvements (encaissements positifs, décaissements négatifs). */
    #[Groups(['summary', 'details'])]
    public function getMovements(): float
    {
        return round(array_sum(array_map(static fn (BankStatementLine $l) => $l->getAmount(), $this->lines->toArray())), 2);
    }

    #[Groups(['summary', 'details'])]
    public function getComputedClosing(): float
    {
        return round($this->openingBalance + $this->getMovements(), 2);
    }

    /** Écart entre le solde annoncé et solde de départ + mouvements (0 si le relevé est complet). */
    #[Groups(['summary', 'details'])]
    public function getDifference(): float
    {
        return round($this->closingBalance - $this->getComputedClosing(), 2);
    }

    #[Groups(['summary', 'details'])]
    public function getLinesCount(): int
    {
        return $this->lines->count();
    }

    #[Groups(['summary', 'details'])]
    public function getUnmatchedCount(): int
    {
        return $this->lines->filter(static fn (BankStatementLine $l) => BankLineStatus::UNMATCHED === $l->getStatus())->count();
    }

    /** Part rapprochée, de 0 à 100. */
    #[Groups(['summary', 'details'])]
    public function getProgress(): int
    {
        $count = $this->lines->count();

        return 0 === $count ? 0 : (int) floor(100 * ($count - $this->getUnmatchedCount()) / $count);
    }

    public function isBalanced(): bool
    {
        return abs($this->getDifference()) < self::EPSILON;
    }
}
