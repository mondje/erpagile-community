<?php

declare(strict_types=1);

namespace App\Modules\CRM\UI\Controller;

use App\Controller\AbstractController;
use App\Core\Document\PdfRenderer;
use App\Modules\CRM\Application\Service\SalesOrderService;
use App\Modules\CRM\Domain\Entity\Contact;
use App\Modules\CRM\Domain\Entity\Customer;
use App\Modules\CRM\Domain\Entity\Product;
use App\Modules\CRM\Domain\Entity\SalesOrder;
use App\Modules\CRM\Domain\Entity\SalesOrderItem;
use App\Modules\CRM\Infrastructure\Document\SalesDocument;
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
    path: '/api/sales-orders',
    name: 'app_sales_orders_',
    requirements: ['id' => '^[0-9a-fA-F]{8}\-[0-9a-fA-F]{4}\-[0-9a-fA-F]{4}\-[0-9a-fA-F]{4}\-[0-9a-fA-F]{12}$']
)]
class SalesOrderController extends AbstractController
{
    private SalesOrderService $salesOrderService;

    public function __construct(SalesOrderService $salesOrderService)
    {
        $this->salesOrderService = $salesOrderService;
    }

    // SalesOrder endpoints
    /**
     * List sales orders with optional filtering.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \Throwable
     */
    #[Route(name: 'list', methods: ['GET'])]
    public function list(Request $request, EntityManagerInterface $em): Response
    {
        $company = $this->resolveCompanyOrThrow($request, $em);
        $salesOrders = $this->salesOrderService->getAllSalesOrders();

        // Filter by company. La variable accumulée portait un nom au singulier,
        // distinct de celle retournée : la liste revenait toujours vide.
        $companySalesOrders = [];
        foreach ($salesOrders as $salesOrder) {
            if ($salesOrder->getCompany()?->getId() === $company->getId()) {
                $companySalesOrders[] = $salesOrder;
            }
        }

        return $this->json($companySalesOrders, context: ['groups' => 'summary']);
    }

    /**
     * Create a new sales order.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \Throwable
     */
    #[Route(path: '/create', name: 'create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('create_sales_orders', 'crm');
        $data = json_decode($request->getContent(), true) ?: [];

        $orderNumber = $data['orderNumber'] ?? null;
        $subject = $data['subject'] ?? null;
        $description = $data['description'] ?? null;
        $orderDate = isset($data['orderDate']) ? new \DateTimeImmutable($data['orderDate']) : null;
        $deliveryDate = isset($data['deliveryDate']) ? new \DateTimeImmutable($data['deliveryDate']) : null;
        $company = $this->resolveCompanyOrThrow($request, $em);
        $currency = $data['currency'] ?? \App\Core\Localization\Localization::currency($company);
        $contactId = $data['contactId'] ?? null;
        $customerId = $data['customerId'] ?? null;

        if (!$contactId) {
            return $this->json(['error' => 'Contact is required'], 400);
        }

        $contact = $this->referencedEntityOrThrow($em, Contact::class, $contactId, $request);
        $customer = $customerId ? $this->referencedEntityOrThrow($em, Customer::class, $customerId, $request) : null;

        // Arguments nommés, et numéro généré quand il n'est pas fourni.
        $salesOrder = $this->salesOrderService->createSalesOrder(
            orderNumber: $orderNumber ?: $this->salesOrderService->nextOrderNumber(),
            contact: $contact,
            company: $company,
            subject: $subject,
            description: $description,
            orderDate: $orderDate,
            deliveryDate: $deliveryDate,
            currency: $currency,
            customer: $customer
        );
        if (isset($data['taxRate']) && is_numeric($data['taxRate'])) {
            $salesOrder->setTaxRate(max(0.0, min(100.0, (float) $data['taxRate'])));
            $salesOrder->recalculateTotals();
            $em->flush();
        }

        return $this->json($salesOrder, 201, context: ['groups' => 'summary']);
    }

    /**
     * Read a sales order.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}', name: 'read', methods: ['GET'])]
    public function read(Request $request, EntityManagerInterface $em): Response
    {
        $salesOrder = $this->getEntityOr404AndCheckCompany($em, SalesOrder::class, $request->attributes->get('id'), $request);

        return $this->json($salesOrder, context: ['groups' => 'details']);
    }

    /**
     * Update a sales order.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}', name: 'update', methods: ['PUT', 'PATCH', 'POST'])]
    public function update(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('update_sales_orders', 'crm');
        $salesOrder = $this->getEntityOr404AndCheckCompany($em, SalesOrder::class, $request->attributes->get('id'), $request);
        if ($locked = $this->lockedResponse($salesOrder)) {
            return $locked;
        }

        $data = json_decode($request->getContent(), true) ?: [];

        $orderNumber = $data['orderNumber'] ?? null;
        $subject = $data['subject'] ?? null;
        $description = $data['description'] ?? null;
        $orderDate = isset($data['orderDate']) ? new \DateTimeImmutable($data['orderDate']) : null;
        $deliveryDate = isset($data['deliveryDate']) ? new \DateTimeImmutable($data['deliveryDate']) : null;
        $currency = $data['currency'] ?? null;
        $contactId = $data['contactId'] ?? null;
        $customerId = $data['customerId'] ?? null;

        $contact = $contactId ? $this->referencedEntityOrThrow($em, Contact::class, $contactId, $request) : null;
        $customer = $customerId ? $this->referencedEntityOrThrow($em, Customer::class, $customerId, $request) : null;

        $salesOrder = $this->salesOrderService->updateSalesOrder(
            $salesOrder,
            $orderNumber,
            $subject,
            $description,
            $orderDate,
            $deliveryDate,
            $currency,
            $contact,
            $customer
        );
        if (isset($data['taxRate']) && is_numeric($data['taxRate'])) {
            $salesOrder->setTaxRate(max(0.0, min(100.0, (float) $data['taxRate'])));
            $salesOrder->recalculateTotals();
            $em->flush();
        }

        return $this->json($salesOrder);
    }

    /**
     * Delete a sales order.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('delete_sales_orders', 'crm');
        $salesOrder = $this->getEntityOr404AndCheckCompany($em, SalesOrder::class, $request->attributes->get('id'), $request);

        try {
            $this->salesOrderService->deleteSalesOrder($salesOrder);
        } catch (\Throwable $e) {
            $this->logErr($e, ['sales_order_id' => $salesOrder->getId()]);
            throw new ConflictHttpException($this->getTranslator()->trans('http_error.request_cannot_be_processed', ['%id%' => $salesOrder->getId()], 'errors'), $e);
        }

        return new JsonResponse(null, 204);
    }

    // SalesOrderItem endpoints
    /**
     * Add item to sales order.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \Throwable
     */
    #[Route(path: '/{salesOrderId}/items', name: 'add_item', methods: ['POST'])]
    public function addItem(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_sales_orders', 'crm');
        $salesOrder = $this->getEntityOr404AndCheckCompany($em, SalesOrder::class, $request->attributes->get('salesOrderId'), $request);
        if ($locked = $this->lockedResponse($salesOrder)) {
            return $locked;
        }

        $data = json_decode($request->getContent(), true) ?: [];

        $description = $data['description'] ?? null;
        $quantity = $data['quantity'] ?? null;
        $unitPrice = $data['unitPrice'] ?? null;
        $discount = $data['discount'] ?? 0.0;
        $productId = $data['productId'] ?? null;

        if (!$description || null === $quantity || null === $unitPrice) {
            return $this->json(['error' => 'Description, quantity, and unit price are required'], 400);
        }

        $product = $productId ? $this->referencedEntityOrThrow($em, Product::class, $productId, $request) : null;

        $item = $this->salesOrderService->addSalesOrderItem(
            $salesOrder,
            $description,
            (int) $quantity,
            (float) $unitPrice,
            (float) $discount,
            $product
        );

        return $this->json($item, 201, context: ['groups' => 'summary']);
    }

    /**
     * Update sales order item.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/items/{itemId}', name: 'update_item', methods: ['PUT', 'PATCH', 'POST'])]
    public function updateItem(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_sales_orders', 'crm');
        $item = $em->getRepository(SalesOrderItem::class)->find($request->attributes->get('itemId'));
        if (!$item) {
            throw $this->createNotFoundException('Sales order item not found');
        }

        // Check company access through the sales order
        $order = $this->getEntityOr404AndCheckCompany($em, SalesOrder::class, $item->getSalesOrder()->getId(), $request);
        if ($locked = $this->lockedResponse($order)) {
            return $locked;
        }

        $data = json_decode($request->getContent(), true) ?: [];

        $description = $data['description'] ?? null;
        $quantity = isset($data['quantity']) ? (int) $data['quantity'] : null;
        $unitPrice = isset($data['unitPrice']) ? (float) $data['unitPrice'] : null;
        $discount = isset($data['discount']) ? (float) $data['discount'] : null;
        $productId = $data['productId'] ?? null;

        $product = $productId ? $this->referencedEntityOrThrow($em, Product::class, $productId, $request) : null;

        $item = $this->salesOrderService->updateSalesOrderItem(
            $item,
            $description,
            $quantity,
            $unitPrice,
            $discount,
            $product
        );

        return $this->json($item, context: ['groups' => 'summary']);
    }

    /**
     * Delete sales order item.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/items/{itemId}', name: 'delete_item', methods: ['DELETE'])]
    public function deleteItem(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_sales_orders', 'crm');
        $item = $em->getRepository(SalesOrderItem::class)->find($request->attributes->get('itemId'));
        if (!$item) {
            throw $this->createNotFoundException('Sales order item not found');
        }

        // Check company access through the sales order
        $order = $this->getEntityOr404AndCheckCompany($em, SalesOrder::class, $item->getSalesOrder()->getId(), $request);
        if ($locked = $this->lockedResponse($order)) {
            return $locked;
        }

        try {
            $this->salesOrderService->deleteSalesOrderItem($item);
        } catch (\Throwable $e) {
            $this->logErr($e, ['sales_order_item_id' => $item->getId()]);
            throw new ConflictHttpException($this->getTranslator()->trans('http_error.request_cannot_be_processed', ['%id%' => $item->getId()], 'errors'), $e);
        }

        return new JsonResponse(null, 204);
    }

    // ── Cycle de la commande ─────────────────────────────────────────────
    // Chaque étape n'est permise que depuis certains états : sans ce contrôle,
    // une commande annulée pouvait être « livrée », une livrée remise en brouillon.

    /** État visé => états de départ admis. */
    public const TRANSITIONS = [
        'confirmed' => ['draft'],
        'processing' => ['confirmed'],
        'shipped' => ['confirmed', 'processing'],
        'delivered' => ['shipped'],
        'cancelled' => ['draft', 'confirmed', 'processing'],
        'draft' => ['cancelled'],
    ];

    #[Route(path: '/{id}/confirm', name: 'confirm', methods: ['POST'])]
    public function confirm(Request $request, EntityManagerInterface $em): Response
    {
        return $this->moveTo($request, $em, 'confirmed', fn (SalesOrder $o) => $this->salesOrderService->confirmSalesOrder($o));
    }

    #[Route(path: '/{id}/process', name: 'process', methods: ['POST'])]
    public function process(Request $request, EntityManagerInterface $em): Response
    {
        return $this->moveTo($request, $em, 'processing', fn (SalesOrder $o) => $this->salesOrderService->processSalesOrder($o));
    }

    #[Route(path: '/{id}/ship', name: 'ship', methods: ['POST'])]
    public function ship(Request $request, EntityManagerInterface $em): Response
    {
        return $this->moveTo($request, $em, 'shipped', fn (SalesOrder $o) => $this->salesOrderService->shipSalesOrder($o));
    }

    #[Route(path: '/{id}/deliver', name: 'deliver', methods: ['POST'])]
    public function deliver(Request $request, EntityManagerInterface $em): Response
    {
        return $this->moveTo($request, $em, 'delivered', fn (SalesOrder $o) => $this->salesOrderService->deliverSalesOrder($o));
    }

    #[Route(path: '/{id}/cancel', name: 'cancel', methods: ['POST'])]
    public function cancel(Request $request, EntityManagerInterface $em): Response
    {
        return $this->moveTo($request, $em, 'cancelled', fn (SalesOrder $o) => $this->salesOrderService->cancelSalesOrder($o));
    }

    #[Route(path: '/{id}/draft', name: 'draft', methods: ['POST'])]
    public function draft(Request $request, EntityManagerInterface $em): Response
    {
        return $this->moveTo($request, $em, 'draft', fn (SalesOrder $o) => $this->salesOrderService->draftSalesOrder($o));
    }

    /** Les lignes d'une commande confirmée sont figées : elles ont pu être expédiées ou facturées. */
    private function lockedResponse(SalesOrder $order): ?Response
    {
        if ('draft' === $order->getStatus()) {
            return null;
        }
        $message = $this->getTranslator()->trans('crm.sales_order.locked', [], 'validators');

        return $this->json(['title' => $message, 'violations' => ['status' => [$message]]], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function moveTo(Request $request, EntityManagerInterface $em, string $target, callable $apply): Response
    {
        $this->denyAccessUnlessGranted('edit_sales_orders', 'crm');
        /** @var SalesOrder $salesOrder */
        $salesOrder = $this->getEntityOr404AndCheckCompany($em, SalesOrder::class, $request->attributes->get('id'), $request);

        $error = null;
        if (!in_array($salesOrder->getStatus(), self::TRANSITIONS[$target], true)) {
            $error = 'crm.sales_order.invalid_transition';
        } elseif ('confirmed' === $target && $salesOrder->getItems()->isEmpty()) {
            $error = 'crm.sales_order.empty';
        }
        if (null !== $error) {
            $message = $this->getTranslator()->trans($error, [], 'validators');

            return $this->json(['title' => $message, 'violations' => ['status' => [$message]]], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->json($apply($salesOrder), context: ['groups' => ['summary', 'details']]);
    }

    /** PDF de la commande client (confirmation de commande). */
    #[Route(path: '/{id}/pdf', name: 'pdf', methods: ['GET'])]
    public function pdf(Request $request, EntityManagerInterface $em, PdfRenderer $renderer): Response
    {
        $this->denyAccessUnlessGranted('view_sales_orders', 'crm');
        /** @var SalesOrder $order */
        $order = $this->getEntityOr404AndCheckCompany($em, SalesOrder::class, $request->attributes->get('id'), $request);

        return $renderer->response(SalesDocument::fromOrder($order), $order->getCompany());
    }
}
