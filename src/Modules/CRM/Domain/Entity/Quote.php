<?php

declare(strict_types=1);

namespace App\Modules\CRM\Domain\Entity;

use App\Doctrine\Type\NumericFloatType;
use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use App\Shared\Enum\QuoteStatus;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Annotation as Serializer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Quote entity for managing customer quotations.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'crm_quotes')]
// Le numéro se compte par société : un unique global empêcherait la seconde
// société d'émettre son DEV-2026-0001.
#[ORM\UniqueConstraint(name: 'uniq_quote_number_company', columns: ['quotenumber', 'company_id'])]
#[UniqueEntity(fields: ['quoteNumber', 'company'], message: 'quote.number.unique_per_company', errorPath: 'quoteNumber', groups: ['Create', 'Update'])]
class Quote
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(name: 'quotenumber', type: Types::STRING, length: 50, nullable: false)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'quote.quote_number.required', groups: ['Default'])]
    protected string $quoteNumber;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $subject = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Serializer\Groups(['details'])]
    protected ?string $description = null;

    #[ORM\Column(type: Types::STRING, length: 20, nullable: false, options: ['default' => 'draft'])]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'quote.status.required', groups: ['Default'])]
    #[Assert\Choice(callback: [QuoteStatus::class, 'getCases'], message: 'quote.status.invalid')]
    protected string $status = QuoteStatus::DRAFT->value;

    #[ORM\Column(name: 'issuedate', type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?\DateTimeImmutable $issueDate = null;

    #[ORM\Column(name: 'expirydate', type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?\DateTimeImmutable $expiryDate = null;

    #[ORM\Column(type: NumericFloatType::NAME, precision: 10, scale: 2, nullable: false, options: ['default' => 0])]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\Type(type: 'numeric', message: 'quote.subtotal.numeric')]
    #[Assert\GreaterThanOrEqual(value: 0, message: 'quote.subtotal.negative')]
    protected float $subtotal = 0.0;

    #[ORM\Column(name: 'taxrate', type: NumericFloatType::NAME, precision: 5, scale: 2, nullable: false, options: ['default' => 0])]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\Type(type: 'numeric', message: 'quote.tax_rate.numeric')]
    #[Assert\GreaterThanOrEqual(value: 0, message: 'quote.tax_rate.negative')]
    #[Assert\LessThanOrEqual(value: 100, message: 'quote.tax_rate.max')]
    protected float $taxRate = 0.0;

    #[ORM\Column(name: 'taxamount', type: NumericFloatType::NAME, precision: 10, scale: 2, nullable: false, options: ['default' => 0])]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\Type(type: 'numeric', message: 'quote.tax_amount.numeric')]
    #[Assert\GreaterThanOrEqual(value: 0, message: 'quote.tax_amount.negative')]
    protected float $taxAmount = 0.0;

    #[ORM\Column(type: NumericFloatType::NAME, precision: 10, scale: 2, nullable: false, options: ['default' => 0])]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\Type(type: 'numeric', message: 'quote.total.numeric')]
    #[Assert\GreaterThanOrEqual(value: 0, message: 'quote.total.negative')]
    protected float $total = 0.0;

    #[ORM\Column(type: Types::STRING, length: 3, nullable: false)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'quote.currency.required', groups: ['Default'])]
    #[Assert\Currency(message: 'quote.currency.invalid')]
    protected string $currency = 'XOF';

    #[ORM\ManyToOne(targetEntity: Contact::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Serializer\Groups(['summary', 'details'])]
    protected Contact $contact;

    #[ORM\ManyToOne(targetEntity: Customer::class)]
    #[ORM\JoinColumn(nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?Customer $customer = null;

    /**
     * @var Collection<int, QuoteItem>
     */
    #[ORM\OneToMany(targetEntity: QuoteItem::class, mappedBy: 'quote', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[Serializer\Groups(['details'])]
    protected Collection $items;

    public function __construct()
    {
        $this->items = new ArrayCollection();
        // Set issue date to today if not set
        if (!$this->issueDate) {
            $this->issueDate = new \DateTimeImmutable();
        }
        // Set expiry date to 30 days from issue date if not set
        if (!$this->expiryDate && $this->issueDate) {
            $this->expiryDate = $this->issueDate->modify('+30 days');
        }
    }

    // Getters and Setters
    public function getQuoteNumber(): string
    {
        return $this->quoteNumber;
    }

    public function setQuoteNumber(string $quoteNumber): self
    {
        $this->quoteNumber = $quoteNumber;

        return $this;
    }

    public function getSubject(): ?string
    {
        return $this->subject;
    }

    public function setSubject(?string $subject): self
    {
        $this->subject = $subject;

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

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getIssueDate(): ?\DateTimeImmutable
    {
        return $this->issueDate;
    }

    public function setIssueDate(?\DateTimeImmutable $issueDate): self
    {
        $this->issueDate = $issueDate;

        return $this;
    }

    public function getExpiryDate(): ?\DateTimeImmutable
    {
        return $this->expiryDate;
    }

    public function setExpiryDate(?\DateTimeImmutable $expiryDate): self
    {
        $this->expiryDate = $expiryDate;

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

    public function getTaxRate(): float
    {
        return $this->taxRate;
    }

    public function setTaxRate(float $taxRate): self
    {
        $this->taxRate = $taxRate;

        // Recalculate tax amount and total when tax rate changes
        $this->recalculateTotals();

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

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): self
    {
        $this->currency = $currency;

        return $this;
    }

    public function getContact(): Contact
    {
        return $this->contact;
    }

    public function setContact(Contact $contact): self
    {
        $this->contact = $contact;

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

    /**
     * @return Collection<int, QuoteItem>
     */
    public function getItems(): Collection
    {
        return $this->items;
    }

    public function setItems(Collection $items): self
    {
        $this->items = $items;

        return $this;
    }

    public function addItem(QuoteItem $item): self
    {
        if (!$this->items->contains($item)) {
            $this->items->add($item);
            $item->setQuote($this);
        }

        return $this;
    }

    public function removeItem(QuoteItem $item): self
    {
        if ($this->items->removeElement($item)) {
            // set the owning side to null (unless already changed)
            if ($item->getQuote() === $this) {
                $item->setQuote(null);
            }
        }

        return $this;
    }

    /**
     * Recalculate totals based on items and tax rate.
     */
    public function recalculateTotals(): void
    {
        $subtotal = 0.0;
        foreach ($this->items as $item) {
            $subtotal += $item->getTotal();
        }

        $this->subtotal = $subtotal;
        $this->taxAmount = ($subtotal * $this->taxRate) / 100;
        $this->total = $subtotal + $this->taxAmount;
    }

    public function __toString(): string
    {
        return $this->quoteNumber;
    }
}
