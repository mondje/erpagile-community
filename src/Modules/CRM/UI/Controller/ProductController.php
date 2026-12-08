<?php

declare(strict_types=1);

namespace App\Modules\CRM\UI\Controller;

use App\Controller\AbstractController;
use App\Modules\CRM\Application\Service\ProductService;
use App\Modules\CRM\Domain\Entity\Product;
use App\Modules\CRM\Domain\Entity\ProductCategory;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Routing\Annotation\Route;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(
    path: '/api/products',
    name: 'app_products_',
    requirements: ['id' => '^[0-9a-fA-F]{8}\-[0-9a-fA-F]{4}\-[0-9a-fA-F]{4}\-[0-9a-fA-F]{4}\-[0-9a-fA-F]{12}$']
)]
class ProductController extends AbstractController
{
    private ProductService $productService;

    public function __construct(ProductService $productService)
    {
        $this->productService = $productService;
    }

    // Product endpoints
    /**
     * List products with optional filtering.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \Throwable
     */
    #[Route(name: 'list', methods: ['GET'])]
    public function list(Request $request, EntityManagerInterface $em): Response
    {
        $company = $this->resolveCompanyOrThrow($request, $em);
        $categoryId = $request->query->get('categoryId');

        if ($categoryId) {
            $category = $this->referencedEntityOrThrow($em, ProductCategory::class, $categoryId, $request);
            $products = $this->productService->getProductsByCategory($category);
        } else {
            $products = $this->productService->getAllProducts();
        }

        // Filter by company
        $companyProducts = [];
        foreach ($products as $product) {
            if ($product->getCompany()->getId() === $company->getId()) {
                $companyProducts[] = $product;
            }
        }

        return $this->json($companyProducts, context: ['groups' => 'summary']);
    }

    /**
     * Create a new product.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \Throwable
     */
    #[Route(path: '/create', name: 'create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('create_products', 'crm');
        $data = json_decode($request->getContent(), true) ?: [];

        $product = new Product();
        $product->setCurrency(\App\Core\Localization\Localization::currency($this->resolveCompanyOrThrow($request, $em)));

        $product = $this->editProduct($product, $data, $request, $em);

        if (null !== ($response = $this->validate($product, null, ['Create']))) {
            return $response;
        }

        $em->persist($product);
        $em->flush();

        return $this->json($product, 201, context: ['groups' => 'summary']);
    }

    /**
     * Read a product.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}', name: 'read', methods: ['GET'])]
    public function read(Request $request, EntityManagerInterface $em): Response
    {
        $product = $this->getEntityOr404AndCheckCompany($em, Product::class, $request->attributes->get('id'), $request);

        return $this->json($product, context: ['groups' => 'details']);
    }

    /**
     * Update a product.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}', name: 'update', methods: ['PUT', 'PATCH', 'POST'])]
    public function update(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('update_products', 'crm');
        $product = $this->getEntityOr404AndCheckCompany($em, Product::class, $request->attributes->get('id'), $request);

        $data = json_decode($request->getContent(), true) ?: [];
        $product = $this->editProduct($product, $data, $request, $em);

        if (null !== ($response = $this->validate($product, null, ['Update']))) {
            return $response;
        }

        $em->flush();

        return $this->json($product);
    }

    /**
     * Delete a product.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('delete_products', 'crm');
        $product = $this->getEntityOr404AndCheckCompany($em, Product::class, $request->attributes->get('id'), $request);

        try {
            $em->remove($product);
            $em->flush();
        } catch (\Throwable $e) {
            $this->logErr($e, ['product_id' => $product->getId()]);
            throw new ConflictHttpException($this->getTranslator()->trans('http_error.request_cannot_be_processed', ['%id%' => $product->getId()], 'errors'), $e);
        }

        return new JsonResponse(null, 204);
    }

    // ProductCategory endpoints
    /**
     * List product categories.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \Throwable
     */
    #[Route(path: '/categories', name: 'list_categories', methods: ['GET'])]
    public function listCategories(Request $request, EntityManagerInterface $em): Response
    {
        $company = $this->resolveCompanyOrThrow($request, $em);
        $categories = $this->productService->getAllCategories();

        // Filter by company
        $companyCategories = [];
        foreach ($categories as $category) {
            if ($category->getCompany()->getId() === $company->getId()) {
                $companyCategories[] = $category;
            }
        }

        return $this->json($companyCategories, context: ['groups' => 'summary']);
    }

    /**
     * Create a new product category.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \Throwable
     */
    #[Route(path: '/categories/create', name: 'create_category', methods: ['POST'])]
    public function createCategory(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('create_product_categories', 'crm');
        $data = json_decode($request->getContent(), true) ?: [];

        $category = new ProductCategory();

        $category = $this->editCategory($category, $data, $request, $em);

        if (null !== ($response = $this->validate($category, null, ['Create']))) {
            return $response;
        }

        $em->persist($category);
        $em->flush();

        return $this->json($category, 201, context: ['groups' => 'summary']);
    }

    /**
     * Read a product category.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/categories/{id}', name: 'read_category', methods: ['GET'])]
    public function readCategory(Request $request, EntityManagerInterface $em): Response
    {
        $category = $this->getEntityOr404AndCheckCompany($em, ProductCategory::class, $request->attributes->get('id'), $request);

        return $this->json($category, context: ['groups' => 'details']);
    }

    /**
     * Update a product category.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/categories/{id}', name: 'update_category', methods: ['PUT', 'PATCH', 'POST'])]
    public function updateCategory(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('update_product_categories', 'crm');
        $category = $this->getEntityOr404AndCheckCompany($em, ProductCategory::class, $request->attributes->get('id'), $request);

        $data = json_decode($request->getContent(), true) ?: [];
        $category = $this->editCategory($category, $data, $request, $em);

        if (null !== ($response = $this->validate($category, null, ['Update']))) {
            return $response;
        }

        $em->flush();

        return $this->json($category);
    }

    /**
     * Delete a product category.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/categories/{id}', name: 'delete_category', methods: ['DELETE'])]
    public function deleteCategory(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('delete_product_categories', 'crm');
        $category = $this->getEntityOr404AndCheckCompany($em, ProductCategory::class, $request->attributes->get('id'), $request);

        try {
            $em->remove($category);
            $em->flush();
        } catch (\Throwable $e) {
            $this->logErr($e, ['category_id' => $category->getId()]);
            throw new ConflictHttpException($this->getTranslator()->trans('http_error.request_cannot_be_processed', ['%id%' => $category->getId()], 'errors'), $e);
        }

        return new JsonResponse(null, 204);
    }

    // Helper methods
    protected function editProduct(Product $product, array $data, Request $request, EntityManagerInterface $em): object
    {
        if (isset($data['name'])) {
            $product->setName($data['name']);
        }
        if (isset($data['description'])) {
            $product->setDescription($data['description']);
        }
        if (isset($data['sku'])) {
            $product->setSku($data['sku']);
        }
        if (isset($data['barcode'])) {
            $product->setBarcode($data['barcode']);
        }
        if (isset($data['price']) && is_numeric($data['price'])) {
            $product->setPrice((float) $data['price']);
        }
        if (isset($data['currency'])) {
            $product->setCurrency($data['currency']);
        }
        if (array_key_exists('taxRate', $data)) {
            $product->setTaxRate(null === $data['taxRate'] || '' === $data['taxRate'] ? null : (float) $data['taxRate']);
        }
        if (isset($data['unit']) && is_string($data['unit'])) {
            $product->setUnit($data['unit']);
        }
        if (array_key_exists('weighed', $data)) {
            $product->setWeighed((bool) $data['weighed']);
        }
        if (array_key_exists('plu', $data)) {
            $product->setPlu(null === $data['plu'] ? null : (string) $data['plu']);
        }
        if (isset($data['categoryId']) && null !== $data['categoryId']) {
            $category = $this->referencedEntityOrThrow($em, ProductCategory::class, $data['categoryId'], $request);
            $product->setCategory($category);
        } elseif (isset($data['categoryId']) && null === $data['categoryId']) {
            $product->setCategory(null);
        }

        // Set company
        $company = $this->resolveCompanyOrThrow($request, $em);
        $product->setCompany($company);

        return $product;
    }

    protected function editCategory(ProductCategory $category, array $data, Request $request, EntityManagerInterface $em): object
    {
        if (isset($data['name'])) {
            $category->setName($data['name']);
        }
        if (isset($data['description'])) {
            $category->setDescription($data['description']);
        }

        // Set company
        $company = $this->resolveCompanyOrThrow($request, $em);
        $category->setCompany($company);

        return $category;
    }
}
