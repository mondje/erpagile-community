<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Entity;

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
 * Ligne d'inventaire : un article, le stock calculé (relu à chaque
 * modification et à la validation) et la quantité comptée.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'inv_stock_count_lines')]
#[ORM\UniqueConstraint(name: 'uniq_inv_count_line_product', columns: ['count_id', 'product_id'])]
class StockCountLine
{
    use Identifiable;
    use TimestampableEntity;

    #[ORM\ManyToOne(targetEntity: StockCount::class, inversedBy: 'lines')]
    #[ORM\JoinColumn(name: 'count_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    protected ?StockCount $count = null;

    #[ORM\ManyToOne(targetEntity: Product::class)]
    #[ORM\JoinColumn(name: 'product_id', referencedColumnName: 'id', nullable: true, onDelete: 'RESTRICT')]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?Product $product = null;

    #[ORM\Column(name: 'expected', type: 'numeric_float', precision: 14, scale: 3, nullable: false)]
    #[Groups(['summary', 'details'])]
    protected float $expected = 0.0;

    #[ORM\Column(name: 'counted', type: 'numeric_float', precision: 14, scale: 3, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0, minMessage: 'resource.field.min')]
    protected ?float $counted = null;

    #[ORM\Column(name: 'unit_cost', type: 'numeric_float', precision: 15, scale: 2, nullable: false)]
    #[Groups(['summary', 'details'])]
    protected float $unitCost = 0.0;

    #[ORM\Column(name: 'notes', type: Types::STRING, length: 255, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 255, maxMessage: 'resource.field.too_long')]
    protected ?string $notes = null;

    #[ORM\Column(name: 'position', type: Types::INTEGER, nullable: false)]
    #[Groups(['summary', 'details'])]
    protected int $position = 0;

    public function getCount(): ?StockCount
    {
        return $this->count;
    }

    public function setCount(?StockCount $count): self
    {
        $this->count = $count;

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

    public function getExpected(): float
    {
        return $this->expected;
    }

    public function setExpected(float $expected): self
    {
        $this->expected = round($expected, 3);

        return $this;
    }

    public function getCounted(): ?float
    {
        return $this->counted;
    }

    public function setCounted(?float $counted): self
    {
        $this->counted = null === $counted ? null : round($counted, 3);

        return $this;
    }

    /** Écart compté − attendu ; null tant que l'article n'est pas compté. */
    #[Groups(['summary', 'details'])]
    public function getDifference(): ?float
    {
        return null === $this->counted ? null : round($this->counted - $this->expected, 3) + 0.0;
    }

    #[Groups(['summary', 'details'])]
    public function getGapValue(): ?float
    {
        $difference = $this->getDifference();

        // « + 0.0 » : pas de « -0 » affiché quand le coût est nul.
        return null === $difference ? null : round($difference * $this->unitCost, 2) + 0.0;
    }

    public function getUnitCost(): float
    {
        return $this->unitCost;
    }

    public function setUnitCost(float $unitCost): self
    {
        $this->unitCost = round($unitCost, 2);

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

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): self
    {
        $this->position = $position;

        return $this;
    }
}
