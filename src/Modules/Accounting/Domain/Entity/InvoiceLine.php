<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Domain\Entity;

use App\Modules\CRM\Domain\Entity\Product;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use App\Shared\Ref;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Ligne de facture. Le compte de produit/charge par défaut vient du journal.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'acc_invoice_lines')]
class InvoiceLine
{
    use Identifiable;
    use TimestampableEntity;

    #[ORM\ManyToOne(targetEntity: Invoice::class, inversedBy: 'lines')]
    #[ORM\JoinColumn(name: 'invoice_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    protected ?Invoice $invoice = null;

    #[ORM\ManyToOne(targetEntity: Product::class)]
    #[ORM\JoinColumn(name: 'product_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?Product $product = null;

    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'account_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?Account $account = null;

    /** Compte analytique (projet, agence…) : ventile le produit ou la charge de la ligne. */
    #[ORM\ManyToOne(targetEntity: AnalyticAccount::class)]
    #[ORM\JoinColumn(name: 'analytic_account_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?AnalyticAccount $analyticAccount = null;

    #[ORM\Column(name: 'description', type: Types::STRING, length: 255, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Length(max: 255, maxMessage: 'resource.field.too_long')]
    protected string $description = '';

    #[ORM\Column(name: 'quantity', type: 'numeric_float', precision: 14, scale: 3, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0, minMessage: 'resource.field.min')]
    protected float $quantity = 1.0;

    #[ORM\Column(name: 'unit_price', type: 'numeric_float', precision: 15, scale: 2, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0, minMessage: 'resource.field.min')]
    protected float $unitPrice = 0.0;

    #[ORM\Column(name: 'discount', type: 'numeric_float', precision: 5, scale: 2, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0, max: 100, notInRangeMessage: 'resource.field.between')]
    protected float $discount = 0.0;

    #[ORM\Column(name: 'tax_rate', type: 'numeric_float', precision: 5, scale: 2, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0, max: 100, notInRangeMessage: 'resource.field.between')]
    protected float $taxRate = 18.0;

    #[ORM\Column(name: 'position', type: Types::INTEGER, nullable: false)]
    #[Groups(['summary', 'details'])]
    protected int $position = 0;

    #[ORM\Column(name: 'subtotal', type: 'numeric_float', precision: 15, scale: 2, nullable: false)]
    #[Groups(['summary', 'details'])]
    protected float $subtotal = 0.0;

    #[ORM\Column(name: 'tax_amount', type: 'numeric_float', precision: 15, scale: 2, nullable: false)]
    #[Groups(['summary', 'details'])]
    protected float $taxAmount = 0.0;

    #[ORM\Column(name: 'total', type: 'numeric_float', precision: 15, scale: 2, nullable: false)]
    #[Groups(['summary', 'details'])]
    protected float $total = 0.0;

    public function getInvoice(): ?Invoice
    {
        return $this->invoice;
    }

    public function setInvoice(?Invoice $invoice): self
    {
        $this->invoice = $invoice;

        return $this;
    }

    #[Groups(['none'])]
    #[SerializedName('invoice')]
    public function getInvoiceRef(): ?array
    {
        return Ref::of($this->invoice, ['number' => 'number']);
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

    #[Groups(['summary', 'details'])]
    #[SerializedName('product')]
    public function getProductRef(): ?array
    {
        return Ref::of($this->product, ['name' => 'name', 'sku' => 'sku']);
    }

    public function getAccount(): ?Account
    {
        return $this->account;
    }

    public function setAccount(?Account $account): self
    {
        $this->account = $account;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('account')]
    public function getAccountRef(): ?array
    {
        return Ref::of($this->account, ['name' => 'label']);
    }

    public function getDescription(): string
    {
        return $this->description;
    }

    public function setDescription(string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function getQuantity(): float
    {
        return $this->quantity;
    }

    public function setQuantity(float $quantity): self
    {
        $this->quantity = $quantity;

        return $this;
    }

    public function getUnitPrice(): float
    {
        return $this->unitPrice;
    }

    public function setUnitPrice(float $unitPrice): self
    {
        $this->unitPrice = $unitPrice;

        return $this;
    }

    public function getDiscount(): float
    {
        return $this->discount;
    }

    public function setDiscount(float $discount): self
    {
        $this->discount = $discount;

        return $this;
    }

    public function getTaxRate(): float
    {
        return $this->taxRate;
    }

    public function setTaxRate(float $taxRate): self
    {
        $this->taxRate = $taxRate;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): self
    {
        $this->position = $position;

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

    public function compute(): void
    {
        $this->subtotal = round($this->quantity * $this->unitPrice * (1 - $this->discount / 100), 2);
        $this->taxAmount = round($this->subtotal * $this->taxRate / 100, 2);
        $this->total = round($this->subtotal + $this->taxAmount, 2);
    }

    public function getAnalyticAccount(): ?AnalyticAccount
    {
        return $this->analyticAccount;
    }

    public function setAnalyticAccount(?AnalyticAccount $analyticAccount): self
    {
        $this->analyticAccount = $analyticAccount;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('analyticAccount')]
    public function getAnalyticAccountRef(): ?array
    {
        return Ref::of($this->analyticAccount, ['name' => 'label']);
    }
}
