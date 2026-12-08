<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Domain\Entity;

use App\Modules\Accounting\Domain\Enum\InvoiceStatus;
use App\Modules\Accounting\Domain\Enum\InvoiceType;
use App\Modules\CRM\Domain\Entity\Customer;
use App\Modules\Purchase\Domain\Entity\Supplier;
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
 * Facture client ou facture fournisseur.
 *
 * brouillon → comptabilisée (numérotée, écriture générée) → payée ; annulable tant qu'aucun paiement n'est enregistré.
 * Une facture comptabilisée est figée : on la corrige par un avoir.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'acc_invoices')]
#[ORM\UniqueConstraint(name: 'uniq_acc_invoice_number_company', columns: ['number', 'company_id'])]
#[ORM\Index(name: 'idx_acc_invoice_status', columns: ['status'])]
#[ORM\Index(name: 'idx_acc_invoice_origin', columns: ['origin'])]
#[ORM\Index(name: 'idx_acc_invoice_type', columns: ['type'])]
class Invoice
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(name: 'number', type: Types::STRING, length: 30, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 30, maxMessage: 'resource.field.too_long')]
    protected ?string $number = null;

    #[ORM\Column(name: 'type', type: Types::STRING, length: 30, nullable: false, enumType: InvoiceType::class)]
    #[Groups(['summary', 'details'])]
    protected InvoiceType $type = InvoiceType::CUSTOMER_INVOICE;

    #[ORM\ManyToOne(targetEntity: Customer::class)]
    #[ORM\JoinColumn(name: 'customer_id', referencedColumnName: 'id', nullable: true, onDelete: 'RESTRICT')]
    protected ?Customer $customer = null;

    #[ORM\ManyToOne(targetEntity: Supplier::class)]
    #[ORM\JoinColumn(name: 'supplier_id', referencedColumnName: 'id', nullable: true, onDelete: 'RESTRICT')]
    protected ?Supplier $supplier = null;

    #[ORM\ManyToOne(targetEntity: Journal::class)]
    #[ORM\JoinColumn(name: 'journal_id', referencedColumnName: 'id', nullable: true, onDelete: 'RESTRICT')]
    protected ?Journal $journal = null;

    #[ORM\Column(name: 'invoice_date', type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?\DateTimeInterface $invoiceDate = null;

    #[ORM\Column(name: 'due_date', type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $dueDate = null;

    #[ORM\Column(name: 'status', type: Types::STRING, length: 30, nullable: false, enumType: InvoiceStatus::class)]
    #[Groups(['summary', 'details'])]
    protected InvoiceStatus $status = InvoiceStatus::DRAFT;

    #[ORM\Column(name: 'currency', type: Types::STRING, length: 3, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 3, maxMessage: 'resource.field.too_long')]
    protected string $currency = 'XOF';

    #[ORM\Column(name: 'reference', type: Types::STRING, length: 100, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 100, maxMessage: 'resource.field.too_long')]
    protected ?string $reference = null;

    /** Document d'origine (« sales_order:{id} ») : une commande ne se facture qu'une fois. */
    #[ORM\Column(name: 'origin', type: Types::STRING, length: 64, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $origin = null;

    /**
     * Cours appliqué à la comptabilisation (devise de la société pour une unité
     * de la devise de la facture) ; 1 pour une facture dans la devise de la société.
     */
    #[ORM\Column(name: 'exchange_rate', type: 'numeric_float', precision: 18, scale: 8, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?float $exchangeRate = null;

    /** Montant porté au compte du tiers, en devise de la société. */
    #[ORM\Column(name: 'company_total', type: 'numeric_float', precision: 15, scale: 2, nullable: true)]
    #[Groups(['details'])]
    protected ?float $companyTotal = null;

    /** Part déjà soldée au compte du tiers, en devise de la société (au cours de la facture). */
    #[ORM\Column(name: 'company_paid', type: 'numeric_float', precision: 15, scale: 2, nullable: false, options: ['default' => 0])]
    #[Groups(['details'])]
    protected float $companyPaid = 0.0;

    #[ORM\Column(name: 'subtotal', type: 'numeric_float', precision: 15, scale: 2, nullable: false)]
    #[Groups(['summary', 'details'])]
    protected float $subtotal = 0.0;

    #[ORM\Column(name: 'tax_amount', type: 'numeric_float', precision: 15, scale: 2, nullable: false)]
    #[Groups(['summary', 'details'])]
    protected float $taxAmount = 0.0;

    #[ORM\Column(name: 'total', type: 'numeric_float', precision: 15, scale: 2, nullable: false)]
    #[Groups(['summary', 'details'])]
    protected float $total = 0.0;

    #[ORM\Column(name: 'amount_paid', type: 'numeric_float', precision: 15, scale: 2, nullable: false)]
    #[Groups(['summary', 'details'])]
    protected float $amountPaid = 0.0;

    #[ORM\Column(name: 'notes', type: Types::TEXT, nullable: true)]
    #[Groups(['details'])]
    protected ?string $notes = null;

    /** Certification électronique (pack pays `einvoice.php`) : none | certified | failed. */
    #[ORM\Column(name: 'certification_status', type: Types::STRING, length: 20, options: ['default' => 'none'])]
    #[Groups(['summary', 'details'])]
    protected string $certificationStatus = 'none';

    /** Numéro attribué par la plateforme de certification. */
    #[ORM\Column(name: 'certification_reference', type: Types::STRING, length: 60, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $certificationReference = null;

    /** Code de vérification, imprimé en QR code sur la facture. */
    #[ORM\Column(name: 'certification_token', type: Types::STRING, length: 500, nullable: true)]
    #[Groups(['details'])]
    protected ?string $certificationToken = null;

    /** Identifiant de la facture chez la plateforme (pour un avoir). */
    #[ORM\Column(name: 'certification_external_id', type: Types::STRING, length: 80, nullable: true)]
    protected ?string $certificationExternalId = null;

    /** @var array<string, string>|null identifiant de chaque ligne chez la plateforme, par identifiant de ligne */
    #[ORM\Column(name: 'certification_items', type: Types::JSON, nullable: true)]
    protected ?array $certificationItems = null;

    #[ORM\Column(name: 'certified_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeImmutable $certifiedAt = null;

    #[ORM\Column(name: 'certification_error', type: Types::STRING, length: 500, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $certificationError = null;

    #[ORM\Column(name: 'posted_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $postedAt = null;

    /** Dernier envoi de la facture par email, et destinataire. */
    #[ORM\Column(name: 'sent_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $sentAt = null;

    #[ORM\Column(name: 'sent_to', type: Types::STRING, length: 180, nullable: true)]
    #[Groups(['details'])]
    protected ?string $sentTo = null;

    /** Relances d'une facture impayée : nombre et date de la dernière. */
    #[ORM\Column(name: 'reminder_count', type: Types::INTEGER, nullable: false, options: ['default' => 0])]
    #[Groups(['summary', 'details'])]
    protected int $reminderCount = 0;

    #[ORM\Column(name: 'last_reminder_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $lastReminderAt = null;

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

    public function getType(): InvoiceType
    {
        return $this->type;
    }

    public function setType(InvoiceType $type): self
    {
        $this->type = $type;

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
        return Ref::of($this->customer, ['name' => 'name']);
    }

    public function getSupplier(): ?Supplier
    {
        return $this->supplier;
    }

    public function setSupplier(?Supplier $supplier): self
    {
        $this->supplier = $supplier;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('supplier')]
    public function getSupplierRef(): ?array
    {
        return Ref::of($this->supplier, ['name' => 'name']);
    }

    public function getJournal(): ?Journal
    {
        return $this->journal;
    }

    public function setJournal(?Journal $journal): self
    {
        $this->journal = $journal;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('journal')]
    public function getJournalRef(): ?array
    {
        return Ref::of($this->journal, ['name' => 'name']);
    }

    public function getInvoiceDate(): ?\DateTimeInterface
    {
        return $this->invoiceDate;
    }

    public function setInvoiceDate(?\DateTimeInterface $invoiceDate): self
    {
        $this->invoiceDate = $invoiceDate;

        return $this;
    }

    public function getDueDate(): ?\DateTimeInterface
    {
        return $this->dueDate;
    }

    public function setDueDate(?\DateTimeInterface $dueDate): self
    {
        $this->dueDate = $dueDate;

        return $this;
    }

    public function getStatus(): InvoiceStatus
    {
        return $this->status;
    }

    public function setStatus(InvoiceStatus $status): self
    {
        $this->status = $status;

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

    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function getExchangeRate(): ?float
    {
        return $this->exchangeRate;
    }

    public function setExchangeRate(?float $exchangeRate): self
    {
        $this->exchangeRate = $exchangeRate;

        return $this;
    }

    public function getCompanyTotal(): ?float
    {
        return $this->companyTotal;
    }

    public function setCompanyTotal(?float $companyTotal): self
    {
        $this->companyTotal = $companyTotal;

        return $this;
    }

    public function getCompanyPaid(): float
    {
        return $this->companyPaid;
    }

    public function setCompanyPaid(float $companyPaid): self
    {
        $this->companyPaid = $companyPaid;

        return $this;
    }

    public function getSentAt(): ?\DateTimeInterface
    {
        return $this->sentAt;
    }

    public function getSentTo(): ?string
    {
        return $this->sentTo;
    }

    public function markSent(string $to): self
    {
        $this->sentAt = new \DateTime();
        $this->sentTo = mb_substr($to, 0, 180);

        return $this;
    }

    public function getReminderCount(): int
    {
        return $this->reminderCount;
    }

    public function getLastReminderAt(): ?\DateTimeInterface
    {
        return $this->lastReminderAt;
    }

    public function markReminded(string $to): self
    {
        ++$this->reminderCount;
        $this->lastReminderAt = new \DateTime();
        $this->sentTo = mb_substr($to, 0, 180);

        return $this;
    }

    public function getOrigin(): ?string
    {
        return $this->origin;
    }

    public function setOrigin(?string $origin): self
    {
        $this->origin = $origin;

        return $this;
    }

    public function setReference(?string $reference): self
    {
        $this->reference = $reference;

        return $this;
    }

    public function getSubtotal(): float
    {
        return $this->subtotal;
    }

    public function setSubtotal(float $subtotal): self
    {
        $this->subtotal = $subtotal;

        return $this;
    }

    public function getTaxAmount(): float
    {
        return $this->taxAmount;
    }

    public function setTaxAmount(float $taxAmount): self
    {
        $this->taxAmount = $taxAmount;

        return $this;
    }

    public function getTotal(): float
    {
        return $this->total;
    }

    public function setTotal(float $total): self
    {
        $this->total = $total;

        return $this;
    }

    public function getAmountPaid(): float
    {
        return $this->amountPaid;
    }

    public function setAmountPaid(float $amountPaid): self
    {
        $this->amountPaid = $amountPaid;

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

    public function getPostedAt(): ?\DateTimeInterface
    {
        return $this->postedAt;
    }

    public function setPostedAt(?\DateTimeInterface $postedAt): self
    {
        $this->postedAt = $postedAt;

        return $this;
    }

    /** @var Collection<int, InvoiceLine> */
    #[ORM\OneToMany(targetEntity: InvoiceLine::class, mappedBy: 'invoice', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    #[Groups(['details'])]
    protected Collection $lines;

    /** @return Collection<int, InvoiceLine> */
    public function getLines(): Collection
    {
        return $this->lines;
    }

    public function isSupplierSide(): bool
    {
        return in_array($this->type, [InvoiceType::SUPPLIER_BILL, InvoiceType::SUPPLIER_REFUND], true);
    }

    public function isRefund(): bool
    {
        return in_array($this->type, [InvoiceType::CUSTOMER_REFUND, InvoiceType::SUPPLIER_REFUND], true);
    }

    /** Nom du tiers, client ou fournisseur selon le sens de la facture. */
    #[Groups(['summary', 'details'])]
    public function getPartnerName(): ?string
    {
        return $this->isSupplierSide() ? $this->supplier?->getName() : $this->customer?->getName();
    }

    #[Groups(['summary', 'details'])]
    public function getAmountDue(): float
    {
        return round(max(0, $this->total - $this->amountPaid), 2);
    }

    #[Groups(['summary', 'details'])]
    public function isOverdue(): bool
    {
        return InvoiceStatus::POSTED === $this->status && null !== $this->dueDate && $this->dueDate < new \DateTime('today');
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
    public function validatePartner(ExecutionContextInterface $context): void
    {
        if ($this->isSupplierSide() && null === $this->supplier) {
            $context->buildViolation('resource.field.required')->atPath('supplier')->addViolation();
        }
        if (!$this->isSupplierSide() && null === $this->customer) {
            $context->buildViolation('resource.field.required')->atPath('customer')->addViolation();
        }
        if ($this->invoiceDate && $this->dueDate && $this->dueDate < $this->invoiceDate) {
            $context->buildViolation('resource.dates.end_before_start')->atPath('dueDate')->addViolation();
        }
    }

    public function getCertificationStatus(): string
    {
        return $this->certificationStatus;
    }

    public function getCertificationReference(): ?string
    {
        return $this->certificationReference;
    }

    public function getCertificationToken(): ?string
    {
        return $this->certificationToken;
    }

    public function getCertificationExternalId(): ?string
    {
        return $this->certificationExternalId;
    }

    /** @return array<string, string> */
    public function getCertificationItems(): array
    {
        return $this->certificationItems ?? [];
    }

    public function getCertifiedAt(): ?\DateTimeImmutable
    {
        return $this->certifiedAt;
    }

    public function getCertificationError(): ?string
    {
        return $this->certificationError;
    }

    public function isCertified(): bool
    {
        return 'certified' === $this->certificationStatus;
    }

    /** Facture client du pays d'une société dont le pack prévoit la certification électronique, pas encore certifiée. */
    #[Groups(['summary', 'details'])]
    public function isCertifiable(): bool
    {
        return !$this->isSupplierSide() && !$this->isCertified() && null !== \App\Core\Localization\Localization::einvoice($this->getCompany());
    }

    /** @param array<string, string> $items */
    public function markCertified(string $reference, ?string $token, ?string $externalId, array $items): self
    {
        $this->certificationStatus = 'certified';
        $this->certificationReference = $reference;
        $this->certificationToken = $token;
        $this->certificationExternalId = $externalId;
        $this->certificationItems = $items;
        $this->certifiedAt = new \DateTimeImmutable();
        $this->certificationError = null;

        return $this;
    }

    public function markCertificationFailed(string $error): self
    {
        $this->certificationStatus = 'failed';
        $this->certificationError = mb_substr($error, 0, 500);

        return $this;
    }
}
