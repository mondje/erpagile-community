<?php

declare(strict_types=1);

namespace App\Modules\Pos\Domain\Entity;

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
 * Session de caisse : de l'ouverture (fond de caisse compté) à la fermeture
 * (espèces comptées, écart avec le montant attendu), puis comptabilisation des
 * ventes du jour. Tous les encaissements d'une caisse passent par sa session.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'pos_sessions')]
#[ORM\UniqueConstraint(name: 'uniq_pos_session_number_company', columns: ['number', 'company_id'])]
#[ORM\Index(name: 'idx_pos_session_status', columns: ['status'])]
class CashSession
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\ManyToOne(targetEntity: CashRegister::class, inversedBy: 'sessions')]
    #[ORM\JoinColumn(name: 'register_id', referencedColumnName: 'id', nullable: true, onDelete: 'RESTRICT')]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?CashRegister $register = null;

    #[ORM\Column(name: 'number', type: Types::STRING, length: 30, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 30, maxMessage: 'resource.field.too_long_max')]
    protected string $number = '';

    #[ORM\Column(name: 'status', type: Types::STRING, length: 30, nullable: false, enumType: \App\Modules\Pos\Domain\Enum\SessionStatus::class)]
    #[Groups(['summary', 'details'])]
    protected \App\Modules\Pos\Domain\Enum\SessionStatus $status = \App\Modules\Pos\Domain\Enum\SessionStatus::OPEN;

    #[ORM\Column(name: 'opened_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $openedAt = null;

    #[ORM\Column(name: 'closed_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $closedAt = null;

    #[ORM\Column(name: 'opening_float', type: 'numeric_float', precision: 15, scale: 2, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0, minMessage: 'resource.field.min')]
    protected float $openingFloat = 0.0;

    #[ORM\Column(name: 'counted_cash', type: 'numeric_float', precision: 15, scale: 2, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0, minMessage: 'resource.field.min')]
    protected ?float $countedCash = null;

    #[ORM\Column(name: 'expected_cash', type: 'numeric_float', precision: 15, scale: 2, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?float $expectedCash = null;

    #[ORM\Column(name: 'difference', type: 'numeric_float', precision: 15, scale: 2, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?float $difference = null;

    #[ORM\Column(name: 'currency', type: Types::STRING, length: 3, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Currency(message: 'resource.field.invalid')]
    #[Assert\Length(max: 3, maxMessage: 'resource.field.too_long_max')]
    protected string $currency = 'XOF';

    #[ORM\Column(name: 'opening_notes', type: Types::STRING, length: 255, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 255, maxMessage: 'resource.field.too_long_max')]
    protected ?string $openingNotes = null;

    #[ORM\Column(name: 'closing_notes', type: Types::TEXT, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $closingNotes = null;

    #[ORM\Column(name: 'closed_by', type: Types::STRING, length: 100, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 100, maxMessage: 'resource.field.too_long_max')]
    protected ?string $closedBy = null;

    #[ORM\Column(name: 'journal_reference', type: Types::STRING, length: 50, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 50, maxMessage: 'resource.field.too_long_max')]
    protected ?string $journalReference = null;

    /** @var Collection<int, PosPayment> */
    #[ORM\OneToMany(targetEntity: PosPayment::class, mappedBy: 'session')]
    #[ORM\OrderBy(['paidAt' => 'ASC'])]
    protected Collection $payments;

    /** @var Collection<int, CashMovement> */
    #[ORM\OneToMany(targetEntity: CashMovement::class, mappedBy: 'session', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['movedAt' => 'ASC'])]
    protected Collection $movements;

    public function __construct()
    {
        $this->payments = new ArrayCollection();
        $this->movements = new ArrayCollection();
    }

    public function isOpen(): bool
    {
        return \App\Modules\Pos\Domain\Enum\SessionStatus::OPEN === $this->status;
    }

    /**
     * Liste sérialisée, toujours un tableau JSON : une collection vide ou
     * trouée par une suppression partirait en objet.
     *
     * @return list<object>
     */
    #[Groups(['details'])]
    #[SerializedName('payments')]
    public function getPaymentsList(): array
    {
        return array_values($this->payments->toArray());
    }

    /** @return Collection<int, PosPayment> */
    public function getPayments(): Collection
    {
        return $this->payments;
    }

    public function addPayment(PosPayment $payment): self
    {
        if (!$this->payments->contains($payment)) {
            $this->payments->add($payment);
            $payment->setSession($this);
        }

        return $this;
    }

    /**
     * Liste sérialisée, toujours un tableau JSON : une collection vide ou
     * trouée par une suppression partirait en objet.
     *
     * @return list<object>
     */
    #[Groups(['details'])]
    #[SerializedName('movements')]
    public function getMovementsList(): array
    {
        return array_values($this->movements->toArray());
    }

    /** @return Collection<int, CashMovement> */
    public function getMovements(): Collection
    {
        return $this->movements;
    }

    public function addMovement(CashMovement $movement): self
    {
        if (!$this->movements->contains($movement)) {
            $this->movements->add($movement);
            $movement->setSession($this);
        }

        return $this;
    }

    #[Groups(['summary', 'details'])]
    public function getCashierName(): ?string
    {
        return self::personName($this->createdBy);
    }

    /** Photo de profil de cette personne (initiales à l'écran sinon). */
    #[Groups(['summary', 'details'])]
    public function getCashierPhoto(): ?string
    {
        return $this->createdBy?->getPhoto();
    }

    #[Groups(['summary', 'details'])]
    public function getRegisterName(): ?string
    {
        return $this->register?->getName();
    }

    #[Groups(['summary', 'details'])]
    public function getLabel(): string
    {
        return trim(($this->register?->getName() ?? '').' · '.$this->number, ' ·');
    }

    /** Ventes encaissées (remboursements non déduits). */
    #[Groups(['summary', 'details'])]
    public function getTotalSales(): float
    {
        return $this->sum(static fn (PosPayment $p): bool => !$p->isRefund());
    }

    #[Groups(['summary', 'details'])]
    public function getTotalRefunds(): float
    {
        return $this->sum(static fn (PosPayment $p): bool => $p->isRefund());
    }

    /** Ventes moins remboursements. */
    #[Groups(['summary', 'details'])]
    public function getNetSales(): float
    {
        return round($this->getTotalSales() - $this->getTotalRefunds(), 2);
    }

    #[Groups(['summary', 'details'])]
    public function getPaymentsCount(): int
    {
        return $this->payments->filter(static fn (PosPayment $p): bool => !$p->isRefund())->count();
    }

    /** Espèces nettes encaissées (ventes moins remboursements en espèces). */
    #[Groups(['summary', 'details'])]
    public function getCashSales(): float
    {
        $total = 0.0;
        foreach ($this->payments as $payment) {
            if ($payment->getMethod()->isCash()) {
                $total += $payment->getSignedAmount();
            }
        }

        return round($total, 2);
    }

    #[Groups(['summary', 'details'])]
    public function getCashIn(): float
    {
        return $this->movementTotal(static fn (CashMovement $m): bool => $m->getType()->isInflow());
    }

    #[Groups(['summary', 'details'])]
    public function getCashOut(): float
    {
        return $this->movementTotal(static fn (CashMovement $m): bool => !$m->getType()->isInflow());
    }

    /** Espèces attendues dans le tiroir : fond + espèces nettes + apports − sorties. */
    #[Groups(['summary', 'details'])]
    public function getExpectedCashNow(): float
    {
        return round($this->openingFloat + $this->getCashSales() + $this->getCashIn() - $this->getCashOut(), 2);
    }

    /**
     * Totaux par mode d'encaissement.
     *
     * @return list<array{method: string, amount: float, count: int}>
     */
    #[Groups(['summary', 'details'])]
    public function getByMethod(): array
    {
        $out = [];
        foreach ($this->payments as $payment) {
            $key = $payment->getMethod()->value;
            $out[$key] ??= ['method' => $key, 'amount' => 0.0, 'count' => 0];
            $out[$key]['amount'] = round($out[$key]['amount'] + $payment->getSignedAmount(), 2);
            if (!$payment->isRefund()) {
                ++$out[$key]['count'];
            }
        }

        return array_values($out);
    }

    /** Ticket moyen : ventes encaissées divisées par le nombre d'encaissements. */
    #[Groups(['summary', 'details'])]
    public function getAverageTicket(): float
    {
        $count = $this->getPaymentsCount();

        return $count > 0 ? round($this->getTotalSales() / $count, 2) : 0.0;
    }

    /** @param callable(PosPayment): bool $keep */
    private function sum(callable $keep): float
    {
        $total = 0.0;
        foreach ($this->payments as $payment) {
            if ($keep($payment)) {
                $total += $payment->getAmount();
            }
        }

        return round($total, 2);
    }

    /** @param callable(CashMovement): bool $keep */
    private function movementTotal(callable $keep): float
    {
        $total = 0.0;
        foreach ($this->movements as $movement) {
            if ($keep($movement)) {
                $total += $movement->getAmount();
            }
        }

        return round($total, 2);
    }

    /** Nom affiché d'un utilisateur : prénom et nom, sinon identifiant. */
    private static function personName(?\App\Entity\User $user): ?string
    {
        if (null === $user) {
            return null;
        }
        $name = trim($user->getFirstName().' '.$user->getLastName());

        return '' !== $name ? $name : $user->getUsername();
    }

    public function getRegister(): ?CashRegister
    {
        return $this->register;
    }

    public function setRegister(?CashRegister $register): self
    {
        $this->register = $register;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('register')]
    public function getRegisterRef(): ?array
    {
        return Ref::of($this->register, ['name' => 'name', 'code' => 'code']);
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function setNumber(string $number): self
    {
        $this->number = $number;

        return $this;
    }

    public function getStatus(): \App\Modules\Pos\Domain\Enum\SessionStatus
    {
        return $this->status;
    }

    public function setStatus(\App\Modules\Pos\Domain\Enum\SessionStatus $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getOpenedAt(): ?\DateTimeInterface
    {
        return $this->openedAt;
    }

    public function setOpenedAt(?\DateTimeInterface $openedAt): self
    {
        $this->openedAt = $openedAt;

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

    public function getOpeningFloat(): float
    {
        return $this->openingFloat;
    }

    public function setOpeningFloat(float $openingFloat): self
    {
        $this->openingFloat = $openingFloat;

        return $this;
    }

    public function getCountedCash(): ?float
    {
        return $this->countedCash;
    }

    public function setCountedCash(?float $countedCash): self
    {
        $this->countedCash = $countedCash;

        return $this;
    }

    public function getExpectedCash(): ?float
    {
        return $this->expectedCash;
    }

    public function setExpectedCash(?float $expectedCash): self
    {
        $this->expectedCash = $expectedCash;

        return $this;
    }

    public function getDifference(): ?float
    {
        return $this->difference;
    }

    public function setDifference(?float $difference): self
    {
        $this->difference = $difference;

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

    public function getOpeningNotes(): ?string
    {
        return $this->openingNotes;
    }

    public function setOpeningNotes(?string $openingNotes): self
    {
        $this->openingNotes = $openingNotes;

        return $this;
    }

    public function getClosingNotes(): ?string
    {
        return $this->closingNotes;
    }

    public function setClosingNotes(?string $closingNotes): self
    {
        $this->closingNotes = $closingNotes;

        return $this;
    }

    public function getClosedBy(): ?string
    {
        return $this->closedBy;
    }

    public function setClosedBy(?string $closedBy): self
    {
        $this->closedBy = $closedBy;

        return $this;
    }

    public function getJournalReference(): ?string
    {
        return $this->journalReference;
    }

    public function setJournalReference(?string $journalReference): self
    {
        $this->journalReference = $journalReference;

        return $this;
    }
}
