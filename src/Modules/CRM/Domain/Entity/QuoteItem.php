<?php

declare(strict_types=1);

namespace App\Modules\CRM\Domain\Entity;

use App\Doctrine\Type\NumericFloatType;
use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation as Serializer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Quote item entity for managing individual line items in a quote.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'crm_quote_items')]
class QuoteItem
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: false)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'quote_item.description.required', groups: ['Default'])]
    protected string $description;

    #[ORM\Column(type: Types::INTEGER, nullable: false, options: ['unsigned' => true, 'default' => 1])]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'quote_item.quantity.required', groups: ['Default'])]
    #[Assert\Type(type: 'integer', message: 'quote_item.quantity.integer')]
    #[Assert\GreaterThan(value: 0, message: 'quote_item.quantity.positive')]
    protected int $quantity = 1;

    #[ORM\Column(name: 'unitprice', type: NumericFloatType::NAME, precision: 10, scale: 2, nullable: false, options: ['default' => 0])]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'quote_item.unit_price.required', groups: ['Default'])]
    #[Assert\Type(type: 'numeric', message: 'quote_item.unit_price.numeric')]
    #[Assert\GreaterThanOrEqual(value: 0, message: 'quote_item.unit_price.negative')]
    protected float $unitPrice = 0.0;

    #[ORM\Column(type: NumericFloatType::NAME, precision: 10, scale: 2, nullable: false, options: ['default' => 0])]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\Type(type: 'numeric', message: 'quote_item.discount.numeric')]
    #[Assert\GreaterThanOrEqual(value: 0, message: 'quote_item.discount.negative')]
    #[Assert\LessThanOrEqual(value: 100, message: 'quote_item.discount.max')]
    protected float $discount = 0.0;

    #[ORM\Column(name: 'taxamount', type: NumericFloatType::NAME, precision: 10, scale: 2, nullable: false, options: ['default' => 0])]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\Type(type: 'numeric', message: 'quote_item.tax_amount.numeric')]
    #[Assert\GreaterThanOrEqual(value: 0, message: 'quote_item.tax_amount.negative')]
    protected float $taxAmount = 0.0;

    #[ORM\Column(type: NumericFloatType::NAME, precision: 10, scale: 2, nullable: false, options: ['default' => 0])]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\Type(type: 'numeric', message: 'quote_item.total.numeric')]
    #[Assert\GreaterThanOrEqual(value: 0, message: 'quote_item.total.negative')]
    protected float $total = 0.0;

    #[ORM\Column(type: Types::STRING, length: 3, nullable: false)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'quote_item.currency.required', groups: ['Default'])]
    #[Assert\Currency(message: 'quote_item.currency.invalid')]
    protected string $currency = 'XOF';

    #[ORM\ManyToOne(targetEntity: Product::class)]
    #[ORM\JoinColumn(nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?Product $product = null;

    #[ORM\ManyToOne(targetEntity: Quote::class, inversedBy: 'items')]
    #[ORM\JoinColumn(nullable: false)]
    protected Quote $quote;

    public function __construct()
    {
    }

    // Getters and Setters
    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function setQuantity(int $quantity): self
    {
        $this->quantity = $quantity;

        // Recalculate totals when quantity changes
        $this->recalculateTotals();

        return $this;
    }

    public function getUnitPrice(): float
    {
        return $this->unitPrice;
    }

    public function setUnitPrice(float $unitPrice): self
    {
        $this->unitPrice = $unitPrice;

        // Recalculate totals when unit price changes
        $this->recalculateTotals();

        return $this;
    }

    public function getDiscount(): float
    {
        return $this->discount;
    }

    public function setDiscount(float $discount): self
    {
        $this->discount = $discount;

        // Recalculate totals when discount changes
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

    public function getProduct(): ?Product
    {
        return $this->product;
    }

    public function setProduct(?Product $product): self
    {
        $this->product = $product;

        return $this;
    }

    public function getQuote(): Quote
    {
        return $this->quote;
    }

    public function setQuote(Quote $quote): self
    {
        $this->quote = $quote;

        return $this;
    }

    /**
     * Recalculate totals based on quantity, unit price, and discount.
     */
    public function recalculateTotals(): void
    {
        $subtotal = $this->quantity * $this->unitPrice;
        $discountAmount = ($subtotal * $this->discount) / 100;
        $subtotalAfterDiscount = $subtotal - $discountAmount;

        // For simplicity, we'll assume tax is calculated at the quote level
        // In a real implementation, you might want to specify tax rate per item
        $this->taxAmount = 0.0; // Will be set by quote calculation
        $this->total = $subtotalAfterDiscount + $this->taxAmount;
    }

    public function __toString(): string
    {
        return $this->description;
    }
}
