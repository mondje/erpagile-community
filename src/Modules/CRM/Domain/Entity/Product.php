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
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Annotation as Serializer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Product entity for the product catalog.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'crm_products')]
// L'unicité de la référence est par société, pas globale : deux sociétés de
// la même instance peuvent employer la même référence. L'index composite
// existait en base mais n'était pas déclaré, donc le schéma le supprimait
// pour le remplacer par un unique global.
#[ORM\Index(name: 'idx_product_barcode', columns: ['barcode'])]
#[ORM\UniqueConstraint(name: 'uniq_product_sku_company', columns: ['sku', 'company_id'])]
#[UniqueEntity(fields: ['sku', 'company'], message: 'product.sku.unique_per_company', errorPath: 'sku', groups: ['Create', 'Update'])]
class Product
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: false)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'product.name.required', groups: ['Default'])]
    protected string $name;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Serializer\Groups(['details'])]
    protected ?string $description = null;

    #[ORM\Column(type: Types::STRING, length: 100, nullable: false)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'product.sku.required', groups: ['Default'])]
    #[Assert\Regex(pattern: '#/^[a-zA-Z0-9\-_]+$#', message: 'product.sku.invalid')]
    protected string $sku;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $barcode = null;

    #[ORM\Column(type: NumericFloatType::NAME, precision: 10, scale: 2, nullable: false, options: ['default' => 0])]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'product.price.required', groups: ['Default'])]
    #[Assert\Type(type: 'numeric', message: 'product.price.numeric')]
    #[Assert\GreaterThan(value: 0, message: 'product.price.positive')]
    protected float $price;

    #[ORM\Column(type: Types::STRING, length: 3, nullable: false)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'product.currency.required', groups: ['Default'])]
    #[Assert\Currency(message: 'product.currency.invalid')]
    protected string $currency = 'XOF';

    #[ORM\ManyToOne(targetEntity: ProductCategory::class, inversedBy: 'products')]
    #[ORM\JoinColumn(nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?ProductCategory $category = null;

    /** Taux de TVA propre à l'article (null = taux par défaut du point de vente). */
    #[ORM\Column(type: NumericFloatType::NAME, precision: 5, scale: 2, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\Range(notInRangeMessage: 'resource.field.between', min: 0, max: 100)]
    protected ?float $taxRate = null;

    /** Unité de vente (énumération product_unit : pièce, kg, litre, mètre…). */
    #[ORM\Column(type: Types::STRING, length: 20, nullable: false, options: ['default' => 'unit'])]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\Choice(callback: [\App\Modules\CRM\Domain\Enum\ProductUnit::class, 'values'], message: 'product.unit.invalid')]
    protected string $unit = 'unit';

    /** Article vendu au poids (quantité décimale saisie ou lue sur l'étiquette de la balance). */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    #[Serializer\Groups(['summary', 'details'])]
    protected bool $weighed = false;

    /** Code PLU de la balance (lu dans les étiquettes à code-barres de poids ou de prix). */
    #[ORM\Column(type: Types::STRING, length: 10, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\Regex(pattern: '/^[0-9]{1,10}$/', message: 'product.plu.invalid')]
    protected ?string $plu = null;

    public function __construct()
    {
    }

    public function getTaxRate(): ?float
    {
        return $this->taxRate;
    }

    public function setTaxRate(?float $taxRate): self
    {
        $this->taxRate = $taxRate;

        return $this;
    }

    public function getUnit(): string
    {
        return $this->unit;
    }

    public function setUnit(string $unit): self
    {
        $this->unit = $unit;

        return $this;
    }

    public function isWeighed(): bool
    {
        return $this->weighed;
    }

    public function setWeighed(bool $weighed): self
    {
        $this->weighed = $weighed;

        return $this;
    }

    public function getPlu(): ?string
    {
        return $this->plu;
    }

    public function setPlu(?string $plu): self
    {
        $this->plu = null === $plu || '' === trim($plu) ? null : trim($plu);

        return $this;
    }

    // Getters and Setters
    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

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

    public function getSku(): string
    {
        return $this->sku;
    }

    public function setSku(string $sku): self
    {
        $this->sku = $sku;

        return $this;
    }

    public function getBarcode(): ?string
    {
        return $this->barcode;
    }

    public function setBarcode(?string $barcode): self
    {
        $this->barcode = $barcode;

        return $this;
    }

    public function getPrice(): float
    {
        return $this->price;
    }

    public function setPrice(float $price): self
    {
        $this->price = $price;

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

    public function getCategory(): ?ProductCategory
    {
        return $this->category;
    }

    public function setCategory(?ProductCategory $category): self
    {
        $this->category = $category;

        return $this;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
