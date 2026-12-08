<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Entity;

use App\Modules\Inventory\Domain\Enum\CountStatus;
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
 * Inventaire physique d'un entrepôt : les quantités comptées en rayon. À la
 * validation, chaque écart avec le stock calculé devient un mouvement
 * d'ajustement validé ; un article non compté (quantité vide) est laissé tel quel.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'inv_stock_counts')]
#[ORM\UniqueConstraint(name: 'uniq_inv_count_reference_company', columns: ['reference', 'company_id'])]
class StockCount
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(name: 'reference', type: Types::STRING, length: 30, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $reference = null;

    #[ORM\ManyToOne(targetEntity: Warehouse::class)]
    #[ORM\JoinColumn(name: 'warehouse_id', referencedColumnName: 'id', nullable: true, onDelete: 'RESTRICT')]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?Warehouse $warehouse = null;

    #[ORM\Column(name: 'count_date', type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?\DateTimeInterface $countDate = null;

    #[ORM\Column(name: 'status', type: Types::STRING, length: 20, nullable: false, enumType: CountStatus::class)]
    #[Groups(['summary', 'details'])]
    protected CountStatus $status = CountStatus::DRAFT;

    #[ORM\Column(name: 'notes', type: Types::TEXT, nullable: true)]
    #[Groups(['details'])]
    protected ?string $notes = null;

    #[ORM\Column(name: 'validated_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $validatedAt = null;

    /** Valeur des écarts au coût moyen (positif = surplus), figée à la validation. */
    #[ORM\Column(name: 'gap_value', type: 'numeric_float', precision: 15, scale: 2, nullable: false)]
    #[Groups(['summary', 'details'])]
    protected float $gapValue = 0.0;

    /** @var Collection<int, StockCountLine> */
    #[ORM\OneToMany(targetEntity: StockCountLine::class, mappedBy: 'count', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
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
        return Ref::of($this->warehouse, ['name' => 'name', 'code' => 'code']);
    }

    public function getCountDate(): ?\DateTimeInterface
    {
        return $this->countDate;
    }

    public function setCountDate(?\DateTimeInterface $countDate): self
    {
        $this->countDate = $countDate;

        return $this;
    }

    public function getStatus(): CountStatus
    {
        return $this->status;
    }

    public function setStatus(CountStatus $status): self
    {
        $this->status = $status;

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

    public function getValidatedAt(): ?\DateTimeInterface
    {
        return $this->validatedAt;
    }

    public function setValidatedAt(?\DateTimeInterface $validatedAt): self
    {
        $this->validatedAt = $validatedAt;

        return $this;
    }

    public function getGapValue(): float
    {
        return $this->gapValue;
    }

    public function setGapValue(float $gapValue): self
    {
        $this->gapValue = round($gapValue, 2);

        return $this;
    }

    /** @return Collection<int, StockCountLine> */
    public function getLines(): Collection
    {
        return $this->lines;
    }

    /** @return list<StockCountLine> */
    #[Groups(['details'])]
    #[SerializedName('lines')]
    public function getLinesList(): array
    {
        return array_values($this->lines->toArray());
    }

    public function addLine(StockCountLine $line): self
    {
        if (!$this->lines->contains($line)) {
            $this->lines->add($line);
            $line->setCount($this);
            $line->setPosition($this->lines->count());
        }

        return $this;
    }

    public function removeLine(StockCountLine $line): self
    {
        $this->lines->removeElement($line);

        return $this;
    }

    #[Groups(['summary', 'details'])]
    public function getLinesCount(): int
    {
        return $this->lines->count();
    }

    #[Groups(['summary', 'details'])]
    public function getCountedCount(): int
    {
        return $this->lines->filter(static fn (StockCountLine $l) => null !== $l->getCounted())->count();
    }

    #[Groups(['summary', 'details'])]
    public function getGapCount(): int
    {
        return $this->lines->filter(static fn (StockCountLine $l) => abs($l->getDifference() ?? 0.0) > 1e-9)->count();
    }
}
