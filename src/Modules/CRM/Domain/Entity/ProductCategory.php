<?php

declare(strict_types=1);

namespace App\Modules\CRM\Domain\Entity;

use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Annotation as Serializer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Product category for organizing products.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'crm_product_categories')]
#[ORM\UniqueConstraint(name: 'uniq_product_category_name_company', columns: ['name', 'company_id'])]
#[UniqueEntity(fields: ['name', 'company'], message: 'product_category.name_unique_per_company', errorPath: 'name', groups: ['Create', 'Update'])]
class ProductCategory
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: false)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'product_category.name.required', groups: ['Default'])]
    protected string $name;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Serializer\Groups(['details'])]
    protected ?string $description = null;

    /**
     * Volontairement hors des groupes de sérialisation : Product expose sa
     * catégorie en 'summary' et 'details', donc inclure la collection inverse
     * ici crée une référence circulaire (catégorie → produits → catégorie …)
     * qui faisait échouer la lecture d'un produit en 500.
     * Les produits d'une catégorie se lisent via /api/products filtré.
     */
    #[ORM\OneToMany(targetEntity: Product::class, mappedBy: 'category')]
    protected Collection $products;

    public function __construct()
    {
        $this->products = new ArrayCollection();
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

    /**
     * @return Collection<int, Product>
     */
    public function getProducts(): Collection
    {
        return $this->products;
    }

    public function setProducts(Collection $products): self
    {
        $this->products = $products;

        return $this;
    }

    public function addProduct(Product $product): self
    {
        if (!$this->products->contains($product)) {
            $this->products->add($product);
            $product->setCategory($this);
        }

        return $this;
    }

    public function removeProduct(Product $product): self
    {
        if ($this->products->removeElement($product)) {
            // set the owning side to null (unless already changed)
            if ($product->getCategory() === $this) {
                $product->setCategory(null);
            }
        }

        return $this;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
