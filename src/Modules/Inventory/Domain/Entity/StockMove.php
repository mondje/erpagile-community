<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Entity;

use App\Modules\CRM\Domain\Entity\Product;
use App\Modules\Inventory\Domain\Enum\MoveStatus;
use App\Modules\Inventory\Domain\Enum\MoveType;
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
 * Mouvement de stock : réception, livraison, transfert entre entrepôts ou ajustement d'inventaire.
 *
 * Le stock d'un article dans un entrepôt est la somme de ses mouvements validés :
 * on ne le stocke pas, on le calcule, si bien qu'il ne peut pas diverger de son historique.
 * Un mouvement validé est figé ; on corrige une erreur par un mouvement inverse.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'inv_stock_moves')]
#[ORM\UniqueConstraint(name: 'uniq_inv_move_reference_company', columns: ['reference', 'company_id'])]
#[ORM\Index(name: 'idx_inv_move_status', columns: ['status'])]
#[ORM\Index(name: 'idx_inv_move_date', columns: ['move_date'])]
class StockMove
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(name: 'reference', type: Types::STRING, length: 30, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 30, maxMessage: 'resource.field.too_long')]
    protected ?string $reference = null;

    #[ORM\Column(name: 'type', type: Types::STRING, length: 30, nullable: false, enumType: MoveType::class)]
    #[Groups(['summary', 'details'])]
    protected MoveType $type = MoveType::RECEIPT;

    #[ORM\ManyToOne(targetEntity: Product::class)]
    #[ORM\JoinColumn(name: 'product_id', referencedColumnName: 'id', nullable: true, onDelete: 'RESTRICT')]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?Product $product = null;

    #[ORM\ManyToOne(targetEntity: Warehouse::class)]
    #[ORM\JoinColumn(name: 'warehouse_id', referencedColumnName: 'id', nullable: true, onDelete: 'RESTRICT')]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?Warehouse $warehouse = null;

    #[ORM\ManyToOne(targetEntity: Warehouse::class)]
    #[ORM\JoinColumn(name: 'destination_warehouse_id', referencedColumnName: 'id', nullable: true, onDelete: 'RESTRICT')]
    protected ?Warehouse $destinationWarehouse = null;

    #[ORM\Column(name: 'quantity', type: 'numeric_float', precision: 14, scale: 3, nullable: false)]
    #[Groups(['summary', 'details'])]
    protected float $quantity = 0.0;

    #[ORM\Column(name: 'unit_cost', type: 'numeric_float', precision: 15, scale: 2, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0, minMessage: 'resource.field.min')]
    protected ?float $unitCost = null;

    #[ORM\Column(name: 'move_date', type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?\DateTimeInterface $moveDate = null;

    #[ORM\Column(name: 'status', type: Types::STRING, length: 30, nullable: false, enumType: MoveStatus::class)]
    #[Groups(['summary', 'details'])]
    protected MoveStatus $status = MoveStatus::DRAFT;

    #[ORM\Column(name: 'origin', type: Types::STRING, length: 100, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 100, maxMessage: 'resource.field.too_long')]
    protected ?string $origin = null;

    #[ORM\Column(name: 'notes', type: Types::TEXT, nullable: true)]
    #[Groups(['details'])]
    protected ?string $notes = null;

    #[ORM\Column(name: 'done_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $doneAt = null;

    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function setReference(?string $reference): self
    {
        $this->reference = $reference;

        return $this;
    }

    public function getType(): MoveType
    {
        return $this->type;
    }

    public function setType(MoveType $type): self
    {
        $this->type = $type;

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

    #[Groups(['summary', 'details'])]
    #[SerializedName('product')]
    public function getProductRef(): ?array
    {
        return Ref::of($this->product, ['name' => 'name', 'sku' => 'sku']);
    }

    public function getWarehouse(): ?Warehouse
    {
        return $this->warehouse;
    }

    public function setWarehouse(?Warehouse $warehouse): self
    {
        $this->warehouse = $warehouse;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('warehouse')]
    public function getWarehouseRef(): ?array
    {
        return Ref::of($this->warehouse, ['name' => 'name']);
    }

    public function getDestinationWarehouse(): ?Warehouse
    {
        return $this->destinationWarehouse;
    }

    public function setDestinationWarehouse(?Warehouse $destinationWarehouse): self
    {
        $this->destinationWarehouse = $destinationWarehouse;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('destinationWarehouse')]
    public function getDestinationWarehouseRef(): ?array
    {
        return Ref::of($this->destinationWarehouse, ['name' => 'name']);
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

    public function getUnitCost(): ?float
    {
        return $this->unitCost;
    }

    public function setUnitCost(?float $unitCost): self
    {
        $this->unitCost = $unitCost;

        return $this;
    }

    public function getMoveDate(): ?\DateTimeInterface
    {
        return $this->moveDate;
    }

    public function setMoveDate(?\DateTimeInterface $moveDate): self
    {
        $this->moveDate = $moveDate;

        return $this;
    }

    public function getStatus(): MoveStatus
    {
        return $this->status;
    }

    public function setStatus(MoveStatus $status): self
    {
        $this->status = $status;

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

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): self
    {
        $this->notes = $notes;

        return $this;
    }

    public function getDoneAt(): ?\DateTimeInterface
    {
        return $this->doneAt;
    }

    public function setDoneAt(?\DateTimeInterface $doneAt): self
    {
        $this->doneAt = $doneAt;

        return $this;
    }

    /**
     * Effet du mouvement sur le stock d'un entrepôt donné : + pour une entrée,
     * − pour une sortie. Un transfert sort de l'entrepôt d'origine et entre dans
     * l'entrepôt de destination. Un ajustement porte un signe (quantité négative = perte).
     */
    public function signedQuantityFor(Warehouse $warehouse): float
    {
        return match ($this->type) {
            MoveType::RECEIPT, MoveType::ADJUSTMENT => $this->warehouse === $warehouse ? $this->quantity : 0.0,
            MoveType::DELIVERY => $this->warehouse === $warehouse ? -$this->quantity : 0.0,
            MoveType::INTERNAL => ($this->destinationWarehouse === $warehouse ? $this->quantity : 0.0) - ($this->warehouse === $warehouse ? $this->quantity : 0.0),
        };
    }

    #[Groups(['summary', 'details'])]
    public function getValue(): ?float
    {
        return null === $this->unitCost ? null : round(abs($this->quantity) * $this->unitCost, 2);
    }

    #[Assert\Callback]
    public function validateMove(ExecutionContextInterface $context): void
    {
        if (MoveType::ADJUSTMENT !== $this->type && $this->quantity <= 0) {
            $context->buildViolation('inventory.move.quantity_positive')->atPath('quantity')->addViolation();
        }

        if (MoveType::ADJUSTMENT === $this->type && 0.0 === $this->quantity) {
            $context->buildViolation('inventory.move.quantity_zero')->atPath('quantity')->addViolation();
        }

        if (MoveType::INTERNAL === $this->type) {
            if (null === $this->destinationWarehouse) {
                $context->buildViolation('resource.field.required')->atPath('destinationWarehouse')->addViolation();
            } elseif ($this->destinationWarehouse === $this->warehouse) {
                $context->buildViolation('inventory.move.same_warehouse')->atPath('destinationWarehouse')->addViolation();
            }
        }
    }
}
