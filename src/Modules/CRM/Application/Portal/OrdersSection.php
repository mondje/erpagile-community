<?php

declare(strict_types=1);

namespace App\Modules\CRM\Application\Portal;

use App\Core\Document\PdfRenderer;
use App\Modules\CRM\Domain\Entity\Customer;
use App\Modules\CRM\Domain\Entity\SalesOrder;
use App\Modules\CRM\Infrastructure\Document\SalesDocument;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Commandes du client et leur avancement (confirmée, expédiée, livrée), avec
 * le bon de commande en PDF. Les brouillons restent internes.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class OrdersSection extends AbstractPortalSection
{
    private const TONES = ['confirmed' => 'info', 'processing' => 'info', 'shipped' => 'warning', 'delivered' => 'success', 'cancelled' => 'danger'];

    public function __construct(EntityManagerInterface $em, TranslatorInterface $translator, private readonly PdfRenderer $renderer)
    {
        parent::__construct($em, $translator);
    }

    public function code(): string
    {
        return 'orders';
    }

    public function module(): string
    {
        return 'crm';
    }

    public function position(): int
    {
        return 20;
    }

    public function count(Customer $customer): int
    {
        return (int) $this->query($customer)->select('COUNT(e.id)')->getQuery()->getSingleScalarResult();
    }

    public function list(Customer $customer, int $page, int $limit, string $locale): array
    {
        $page = $this->paginate($this->query($customer)->orderBy('e.orderDate', 'DESC')->addOrderBy('e.createdAt', 'DESC'), $page, $limit);

        return ['total' => $page['total'], 'items' => array_map(fn (SalesOrder $o) => [
            'id' => (string) $o->getId(),
            'number' => $o->getOrderNumber(),
            'title' => $o->getSubject(),
            'date' => self::date($o->getOrderDate()),
            'dueDate' => self::date($o->getDeliveryDate()),
            'dueLabel' => $this->label('field.delivery', $locale),
            'amount' => self::money($o->getTotal(), $o->getCurrency()),
            'currency' => $o->getCurrency(),
            'status' => $o->getStatus(),
            'statusLabel' => $this->enum('sales_order_status', $o->getStatus(), $locale),
            'tone' => self::TONES[$o->getStatus()] ?? 'neutral',
            'pdf' => true,
            'actions' => [],
        ], $page['items'])];
    }

    public function pdf(Customer $customer, string $id, string $locale): ?Response
    {
        $order = $this->own(SalesOrder::class, $id, $customer);
        if (!$order instanceof SalesOrder || 'draft' === $order->getStatus()) {
            return null;
        }

        return $this->renderer->response(SalesDocument::fromOrder($order), $order->getCompany());
    }

    private function query(Customer $customer): \Doctrine\ORM\QueryBuilder
    {
        return $this->em->createQueryBuilder()->select('e')->from(SalesOrder::class, 'e')
            ->where("e.customer = :customer AND e.status <> 'draft'")->setParameter('customer', $customer);
    }
}
