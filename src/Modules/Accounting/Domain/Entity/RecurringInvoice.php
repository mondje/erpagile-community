<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Domain\Entity;

use App\Modules\Accounting\Domain\Enum\RecurringFrequency;
use App\Modules\Accounting\Domain\Enum\RecurringStatus;
use App\Modules\CRM\Domain\Entity\Customer;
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
 * Contrat de facturation récurrente (abonnement, maintenance, location,
 * honoraires) : un client, des lignes, un rythme. À chaque échéance, une
 * facture est créée à partir des lignes, comptabilisée et envoyée si le
 * contrat le demande (tâche automatique « Factures récurrentes »).
 *
 * Les échéances se comptent depuis la date de départ : la n-ième tombe n
 * périodes plus tard, au même jour du mois (le 31 devient le dernier jour des
 * mois plus courts, sans dériver ensuite).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'acc_recurring_invoices')]
#[ORM\Index(name: 'idx_acc_recurring_due', columns: ['status', 'next_date'])]
#[ORM\UniqueConstraint(name: 'uniq_acc_recurring_number', columns: ['company_id', 'number'])]
class RecurringInvoice
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(name: 'number', type: Types::STRING, length: 30, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $number = null;

    #[ORM\Column(name: 'name', type: Types::STRING, length: 150)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Length(max: 150, maxMessage: 'resource.field.too_long')]
    protected string $name = '';

    #[ORM\ManyToOne(targetEntity: Customer::class)]
    #[ORM\JoinColumn(name: 'customer_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?Customer $customer = null;

    #[ORM\Column(name: 'currency', type: Types::STRING, length: 3)]
    #[Groups(['summary', 'details'])]
    protected string $currency = 'XOF';

    #[ORM\Column(name: 'frequency', type: Types::STRING, length: 20, enumType: RecurringFrequency::class)]
    #[Groups(['summary', 'details'])]
    protected RecurringFrequency $frequency = RecurringFrequency::MONTHLY;

    /** Intervalle : 2 avec un rythme mensuel = tous les deux mois. */
    #[ORM\Column(name: 'interval_count', type: Types::SMALLINT)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 1, max: 12, notInRangeMessage: 'resource.field.between')]
    protected int $intervalCount = 1;

    /** Date de la première facture : les suivantes en découlent. */
    #[ORM\Column(name: 'start_date', type: Types::DATE_MUTABLE)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?\DateTimeInterface $startDate = null;

    /** Dernier jour où une facture peut être émise (vide = sans fin). */
    #[ORM\Column(name: 'end_date', type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $endDate = null;

    #[ORM\Column(name: 'next_date', type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $nextDate = null;

    /** Nombre de factures émises : rang de la prochaine échéance. */
    #[ORM\Column(name: 'occurrences', type: Types::INTEGER)]
    #[Groups(['summary', 'details'])]
    protected int $occurrences = 0;

    #[ORM\Column(name: 'due_days', type: Types::SMALLINT)]
    #[Groups(['details'])]
    #[Assert\Range(min: 0, max: 365, notInRangeMessage: 'resource.field.between')]
    protected int $dueDays = 30;

    #[ORM\Column(name: 'reference', type: Types::STRING, length: 100, nullable: true)]
    #[Groups(['details'])]
    #[Assert\Length(max: 100, maxMessage: 'resource.field.too_long')]
    protected ?string $reference = null;

    /** Repris sur chaque facture, suivi de la période facturée. */
    #[ORM\Column(name: 'notes', type: Types::TEXT, nullable: true)]
    #[Groups(['details'])]
    protected ?string $notes = null;

    #[ORM\Column(name: 'auto_post', type: Types::BOOLEAN)]
    #[Groups(['summary', 'details'])]
    protected bool $autoPost = true;

    #[ORM\Column(name: 'auto_send', type: Types::BOOLEAN)]
    #[Groups(['summary', 'details'])]
    protected bool $autoSend = false;

    #[ORM\Column(name: 'status', type: Types::STRING, length: 20, enumType: RecurringStatus::class)]
    #[Groups(['summary', 'details'])]
    protected RecurringStatus $status = RecurringStatus::DRAFT;

    #[ORM\Column(name: 'last_invoice_date', type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $lastInvoiceDate = null;

    #[ORM\Column(name: 'last_invoice_number', type: Types::STRING, length: 50, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $lastInvoiceNumber = null;

    /** Dernier incident (comptabilisation ou envoi refusés), déjà traduit. */
    #[ORM\Column(name: 'last_error', type: Types::STRING, length: 500, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $lastError = null;

    #[ORM\Column(name: 'subtotal', type: 'numeric_float', precision: 15, scale: 2)]
    #[Groups(['summary', 'details'])]
    protected float $subtotal = 0.0;

    #[ORM\Column(name: 'tax_amount', type: 'numeric_float', precision: 15, scale: 2)]
    #[Groups(['summary', 'details'])]
    protected float $taxAmount = 0.0;

    #[ORM\Column(name: 'total', type: 'numeric_float', precision: 15, scale: 2)]
    #[Groups(['summary', 'details'])]
    protected float $total = 0.0;

    /** @var Collection<int, RecurringInvoiceLine> */
    #[ORM\OneToMany(targetEntity: RecurringInvoiceLine::class, mappedBy: 'recurringInvoice', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    protected Collection $lines;

    public function __construct()
    {
        $this->lines = new ArrayCollection();
    }

    public function getNumber(): ?string
    {
        return $this->number;
    }

    public function setNumber(?string $number): self
    {
        $this->number = $number;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = trim($name);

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
        return Ref::of($this->customer, ['name' => 'name', 'email' => 'email']);
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): self
    {
        $this->currency = strtoupper($currency);

        return $this;
    }

    public function getFrequency(): RecurringFrequency
    {
        return $this->frequency;
    }

    public function setFrequency(RecurringFrequency $frequency): self
    {
        $this->frequency = $frequency;

        return $this;
    }

    public function getIntervalCount(): int
    {
        return $this->intervalCount;
    }

    public function setIntervalCount(int $count): self
    {
        $this->intervalCount = $count;

        return $this;
    }

    public function getStartDate(): ?\DateTimeInterface
    {
        return $this->startDate;
    }

    public function setStartDate(?\DateTimeInterface $date): self
    {
        $this->startDate = $date;

        return $this;
    }

    public function getEndDate(): ?\DateTimeInterface
    {
        return $this->endDate;
    }

    public function setEndDate(?\DateTimeInterface $date): self
    {
        $this->endDate = $date;

        return $this;
    }

    public function getNextDate(): ?\DateTimeInterface
    {
        return $this->nextDate;
    }

    public function getOccurrences(): int
    {
        return $this->occurrences;
    }

    public function getDueDays(): int
    {
        return $this->dueDays;
    }

    public function setDueDays(int $days): self
    {
        $this->dueDays = $days;

        return $this;
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function setReference(?string $reference): self
    {
        $this->reference = '' === trim((string) $reference) ? null : trim((string) $reference);

        return $this;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): self
    {
        $this->notes = '' === trim((string) $notes) ? null : $notes;

        return $this;
    }

    public function isAutoPost(): bool
    {
        return $this->autoPost;
    }

    public function setAutoPost(bool $autoPost): self
    {
        $this->autoPost = $autoPost;

        return $this;
    }

    public function isAutoSend(): bool
    {
        return $this->autoSend;
    }

    public function setAutoSend(bool $autoSend): self
    {
        $this->autoSend = $autoSend;

        return $this;
    }

    public function getStatus(): RecurringStatus
    {
        return $this->status;
    }

    public function setStatus(RecurringStatus $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getLastInvoiceDate(): ?\DateTimeInterface
    {
        return $this->lastInvoiceDate;
    }

    public function getLastInvoiceNumber(): ?string
    {
        return $this->lastInvoiceNumber;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    public function setLastError(?string $error): self
    {
        $this->lastError = null === $error ? null : mb_substr($error, 0, 500);

        return $this;
    }

    public function getSubtotal(): float
    {
        return $this->subtotal;
    }

    public function getTaxAmount(): float
    {
        return $this->taxAmount;
    }

    public function getTotal(): float
    {
        return $this->total;
    }

    /** @return Collection<int, RecurringInvoiceLine> */
    public function getLines(): Collection
    {
        return $this->lines;
    }

    /** @return list<RecurringInvoiceLine> */
    #[Groups(['details'])]
    #[SerializedName('lines')]
    public function getLineList(): array
    {
        return array_values($this->lines->toArray());
    }

    /** Montant d'une période en clair : « 120 000 tous les 3 mois ». */
    #[Groups(['summary', 'details'])]
    public function getPeriodMonths(): int
    {
        return $this->frequency->months() * $this->intervalCount;
    }

    /** Date de la n-ième facture (0 = la première), au jour de la date de départ. */
    public function occurrenceDate(int $n): ?\DateTimeImmutable
    {
        if (null === $this->startDate) {
            return null;
        }
        $start = \DateTimeImmutable::createFromInterface($this->startDate)->setTime(0, 0);
        $first = $start->modify('first day of this month')->modify(sprintf('+%d months', $n * $this->getPeriodMonths()));
        $day = min((int) $start->format('j'), (int) $first->format('t'));

        return $first->setDate((int) $first->format('Y'), (int) $first->format('n'), $day);
    }

    /** Période couverte par la n-ième facture : de son échéance à la veille de la suivante. */
    public function period(int $n): array
    {
        $from = $this->occurrenceDate($n);

        return [$from, $this->occurrenceDate($n + 1)?->modify('-1 day')];
    }

    /** Prochaine échéance, ou null si la date de fin est dépassée. */
    public function refreshNextDate(): void
    {
        $next = $this->occurrenceDate($this->occurrences);
        $end = null === $this->endDate ? null : \DateTimeImmutable::createFromInterface($this->endDate)->setTime(0, 0);
        $this->nextDate = null === $next || (null !== $end && $next > $end) ? null : \DateTime::createFromImmutable($next);
    }

    /** Facture émise pour l'échéance en cours : le contrat passe à la suivante. */
    public function markIssued(\DateTimeInterface $date, ?string $number): void
    {
        ++$this->occurrences;
        $this->lastInvoiceDate = \DateTime::createFromInterface($date);
        $this->lastInvoiceNumber = $number;
        $this->refreshNextDate();
        if (null === $this->nextDate && RecurringStatus::ACTIVE === $this->status) {
            $this->status = RecurringStatus::ENDED;
        }
    }

    public function recomputeTotals(): void
    {
        $subtotal = 0.0;
        $tax = 0.0;
        foreach ($this->lines as $line) {
            $line->compute();
            $subtotal += $line->getSubtotal();
            $tax += $line->getTaxAmount();
        }
        $this->subtotal = round($subtotal, 2);
        $this->taxAmount = round($tax, 2);
        $this->total = round($subtotal + $tax, 2);
    }

    #[Assert\Callback]
    public function validateDates(ExecutionContextInterface $context): void
    {
        if (null !== $this->startDate && null !== $this->endDate && $this->endDate < $this->startDate) {
            $context->buildViolation('resource.dates.end_before_start')->atPath('endDate')->addViolation();
        }
        if ($this->autoSend && !$this->autoPost) {
            $context->buildViolation('accounting.recurring.send_needs_post')->atPath('autoSend')->addViolation();
        }
    }
}
