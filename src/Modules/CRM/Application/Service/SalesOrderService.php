<?php

declare(strict_types=1);

namespace App\Modules\CRM\Application\Service;

use App\Entity\Company;
use App\Modules\CRM\Domain\Entity\Contact;
use App\Modules\CRM\Domain\Entity\Customer;
use App\Modules\CRM\Domain\Entity\Product;
use App\Modules\CRM\Domain\Entity\SalesOrder;
use App\Modules\CRM\Domain\Entity\SalesOrderItem;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Service for managing sales orders.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class SalesOrderService
{
    private EntityManagerInterface $em;

    public function __construct(EntityManagerInterface $em)
    {
        $this->em = $em;
    }

    // SalesOrder methods
    public function getAllSalesOrders(): array
    {
        return $this->em->getRepository(SalesOrder::class)->findAll();
    }

    public function getSalesOrderById(string $id): ?SalesOrder
    {
        return $this->em->getRepository(SalesOrder::class)->find($id);
    }

    /**
     * Numéro de commande suivant, au format CMD-{année}-{séquence}.
     * Séquence gérée côté serveur : ce n'est pas une saisie utilisateur.
     */
    public function nextOrderNumber(): string
    {
        $year = (new \DateTimeImmutable())->format('Y');
        $prefix = sprintf('CMD-%s-', $year);

        $last = $this->em->createQueryBuilder()
            ->select('o.orderNumber')
            ->from(SalesOrder::class, 'o')
            ->where('o.orderNumber LIKE :prefix')
            ->setParameter('prefix', $prefix.'%')
            ->orderBy('o.orderNumber', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        $next = 1;
        if ($last && preg_match('/(\d+)$/', (string) $last['orderNumber'], $m)) {
            $next = ((int) $m[1]) + 1;
        }

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    /**
     * $contact et $company précèdent les paramètres optionnels : un paramètre
     * requis placé après des optionnels est déprécié depuis PHP 8.0 et fatal
     * en 8.4. $company est requis car, sans société, l'enregistrement est
     * orphelin et le contrôle d'accès multi-société le rend invisible (403).
     */
    public function createSalesOrder(
        string $orderNumber,
        Contact $contact,
        Company $company,
        ?string $subject = null,
        ?string $description = null,
        ?\DateTimeImmutable $orderDate = null,
        ?\DateTimeImmutable $deliveryDate = null,
        string $currency = 'USD',
        ?Customer $customer = null,
    ): SalesOrder {
        $salesOrder = new SalesOrder();
        $salesOrder->setOrderNumber($orderNumber);
        $salesOrder->setSubject($subject);
        $salesOrder->setDescription($description);
        $salesOrder->setOrderDate($orderDate);
        $salesOrder->setDeliveryDate($deliveryDate);
        $salesOrder->setCurrency($currency);
        $salesOrder->setContact($contact);
        $salesOrder->setCustomer($customer);
        $salesOrder->setCompany($company);

        $this->em->persist($salesOrder);
        $this->em->flush();

        return $salesOrder;
    }

    public function updateSalesOrder(
        SalesOrder $salesOrder,
        ?string $orderNumber = null,
        ?string $subject = null,
        ?string $description = null,
        ?\DateTimeImmutable $orderDate = null,
        ?\DateTimeImmutable $deliveryDate = null,
        ?string $currency = null,
        ?Contact $contact = null,
        ?Customer $customer = null,
    ): SalesOrder {
        if (null !== $orderNumber) {
            $salesOrder->setOrderNumber($orderNumber);
        }
        if (null !== $subject) {
            $salesOrder->setSubject($subject);
        }
        if (null !== $description) {
            $salesOrder->setDescription($description);
        }
        if (null !== $orderDate) {
            $salesOrder->setOrderDate($orderDate);
        }
        if (null !== $deliveryDate) {
            $salesOrder->setDeliveryDate($deliveryDate);
        }
        if (null !== $currency) {
            $salesOrder->setCurrency($currency);
        }
        if (null !== $contact) {
            $salesOrder->setContact($contact);
        }
        if (null !== $customer) {
            $salesOrder->setCustomer($customer);
        }

        $this->em->flush();

        return $salesOrder;
    }

    public function deleteSalesOrder(SalesOrder $salesOrder): void
    {
        $this->em->remove($salesOrder);
        $this->em->flush();
    }

    // SalesOrderItem methods
    public function addSalesOrderItem(
        SalesOrder $salesOrder,
        string $description,
        int $quantity,
        float $unitPrice,
        float $discount = 0.0,
        ?Product $product = null,
    ): SalesOrderItem {
        $item = new SalesOrderItem();
        $item->setDescription($description);
        $item->setQuantity($quantity);
        $item->setUnitPrice($unitPrice);
        $item->setDiscount($discount);
        $item->setProduct($product);
        $item->setCurrency($salesOrder->getCurrency());
        $item->setSalesOrder($salesOrder);

        $this->em->persist($item);
        $this->em->flush();

        // Recalculate sales order totals
        $salesOrder->recalculateTotals();
        $this->em->flush();

        return $item;
    }

    public function updateSalesOrderItem(
        SalesOrderItem $item,
        ?string $description = null,
        ?int $quantity = null,
        ?float $unitPrice = null,
        ?float $discount = null,
        ?Product $product = null,
    ): SalesOrderItem {
        if (null !== $description) {
            $item->setDescription($description);
        }
        if (null !== $quantity) {
            $item->setQuantity($quantity);
        }
        if (null !== $unitPrice) {
            $item->setUnitPrice($unitPrice);
        }
        if (null !== $discount) {
            $item->setDiscount($discount);
        }
        if (null !== $product) {
            $item->setProduct($product);
        }

        $this->em->flush();

        // Recalculate sales order totals
        $salesOrder = $item->getSalesOrder();
        if ($salesOrder) {
            $salesOrder->recalculateTotals();
            $this->em->flush();
        }

        return $item;
    }

    public function deleteSalesOrderItem(SalesOrderItem $item): void
    {
        $salesOrder = $item->getSalesOrder();
        if ($salesOrder) {
            $this->em->remove($item);
            $this->em->flush();

            // Recalculate sales order totals
            $salesOrder->recalculateTotals();
            $this->em->flush();
        }
    }

    // Status management
    public function confirmSalesOrder(SalesOrder $salesOrder): SalesOrder
    {
        $salesOrder->setStatus('confirmed');
        $this->em->flush();

        return $salesOrder;
    }

    public function processSalesOrder(SalesOrder $salesOrder): SalesOrder
    {
        $salesOrder->setStatus('processing');
        $this->em->flush();

        return $salesOrder;
    }

    public function shipSalesOrder(SalesOrder $salesOrder): SalesOrder
    {
        $salesOrder->setStatus('shipped');
        $this->em->flush();

        return $salesOrder;
    }

    public function deliverSalesOrder(SalesOrder $salesOrder): SalesOrder
    {
        $salesOrder->setStatus('delivered');
        $this->em->flush();

        return $salesOrder;
    }

    public function cancelSalesOrder(SalesOrder $salesOrder): SalesOrder
    {
        $salesOrder->setStatus('cancelled');
        $this->em->flush();

        return $salesOrder;
    }

    public function draftSalesOrder(SalesOrder $salesOrder): SalesOrder
    {
        $salesOrder->setStatus('draft');
        $this->em->flush();

        return $salesOrder;
    }
}
