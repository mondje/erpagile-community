<?php

declare(strict_types=1);

namespace App\Modules\CRM\Application\Service;

use App\Modules\CRM\Domain\Entity\Product;
use App\Modules\CRM\Domain\Entity\ProductCategory;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Service for managing products and categories.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class ProductService
{
    private EntityManagerInterface $em;

    public function __construct(EntityManagerInterface $em)
    {
        $this->em = $em;
    }

    // Product methods
    public function getAllProducts(): array
    {
        return $this->em->getRepository(Product::class)->findAll();
    }

    public function getProductById(string $id): ?Product
    {
        return $this->em->getRepository(Product::class)->find($id);
    }

    public function createProduct(
        string $name,
        ?string $description,
        string $sku,
        ?string $barcode,
        float $price,
        string $currency,
        ?ProductCategory $category = null,
    ): Product {
        $product = new Product();
        $product->setName($name);
        $product->setDescription($description);
        $product->setSku($sku);
        $product->setBarcode($barcode);
        $product->setPrice($price);
        $product->setCurrency($currency);
        $product->setCategory($category);

        $this->em->persist($product);
        $this->em->flush();

        return $product;
    }

    public function updateProduct(
        Product $product,
        ?string $name = null,
        ?string $description = null,
        ?string $sku = null,
        ?string $barcode = null,
        ?float $price = null,
        ?string $currency = null,
        ?ProductCategory $category = null,
    ): Product {
        if (null !== $name) {
            $product->setName($name);
        }
        if (null !== $description) {
            $product->setDescription($description);
        }
        if (null !== $sku) {
            $product->setSku($sku);
        }
        if (null !== $barcode) {
            $product->setBarcode($barcode);
        }
        if (null !== $price) {
            $product->setPrice($price);
        }
        if (null !== $currency) {
            $product->setCurrency($currency);
        }
        if (null !== $category) {
            $product->setCategory($category);
        }

        $this->em->flush();

        return $product;
    }

    public function deleteProduct(Product $product): void
    {
        $this->em->remove($product);
        $this->em->flush();
    }

    // ProductCategory methods
    public function getAllCategories(): array
    {
        return $this->em->getRepository(ProductCategory::class)->findAll();
    }

    public function getCategoryById(string $id): ?ProductCategory
    {
        return $this->em->getRepository(ProductCategory::class)->find($id);
    }

    public function createCategory(string $name, ?string $description = null): ProductCategory
    {
        $category = new ProductCategory();
        $category->setName($name);
        $category->setDescription($description);

        $this->em->persist($category);
        $this->em->flush();

        return $category;
    }

    public function updateCategory(
        ProductCategory $category,
        ?string $name = null,
        ?string $description = null,
    ): ProductCategory {
        if (null !== $name) {
            $category->setName($name);
        }
        if (null !== $description) {
            $category->setDescription($description);
        }

        $this->em->flush();

        return $category;
    }

    public function deleteCategory(ProductCategory $category): void
    {
        $this->em->remove($category);
        $this->em->flush();
    }

    public function getProductsByCategory(ProductCategory $category): array
    {
        return $this->em->getRepository(Product::class)->findBy(['category' => $category]);
    }
}
