<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Domain\Entity;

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
 * Ligne d'un bon de commande. Sous-total, taxe et total sont calculés.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'pur_order_lines')]
class PurchaseOrderLine
{
    use Identifiable;
    use TimestampableEntity;

    #[ORM\ManyToOne(targetEntity: PurchaseOrder::class, inversedBy: 'lines')]
    #[ORM\JoinColumn(name: 'order_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    protected ?PurchaseOrder $order = null;

    #[ORM\ManyToOne(targetEntity: Product::class)]
    #[ORM\JoinColumn(name: 'product_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?Product $product = null;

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

    #[ORM\Column(name: 'tax_rate', type: 'numeric_float', precision: 5, scale: 2, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0, max: 100, notInRangeMessage: 'resource.field.between')]
    protected float $taxRate = 18.0;

    #[ORM\Column(name: 'received_quantity', type: 'numeric_float', precision: 14, scale: 3, nullable: false)]
    #[Groups(['summary', 'details'])]
    protected float $receivedQuantity = 0.0;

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

    public function getOrder(): ?PurchaseOrder
    {
        return $this->order;
    }

    public function setOrder(?PurchaseOrder $order): self
    {
        $this->order = $order;

        return $this;
    }

    #[Groups(['none'])]
    #[SerializedName('order')]
    public function getOrderRef(): ?array
    {
        return Ref::of($this->order, ['reference' => 'reference']);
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

    public function getTaxRate(): float
    {
        return $this->taxRate;
    }

    public function setTaxRate(float $taxRate): self
    {
        $this->taxRate = $taxRate;

        return $this;
    }

    public function getReceivedQuantity(): float
    {
        return $this->receivedQuantity;
    }

    public function setReceivedQuantity(float $receivedQuantity): self
    {
        $this->receivedQuantity = $receivedQuantity;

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
        $this->subtotal = round($this->quantity * $this->unitPrice, 2);
        $this->taxAmount = round($this->subtotal * $this->taxRate / 100, 2);
        $this->total = round($this->subtotal + $this->taxAmount, 2);
    }
}
