<?php

declare(strict_types=1);

namespace App\Modules\Purchase\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Core\Crud\Sequence;
use App\Core\Document\PdfRenderer;
use App\Modules\CRM\Domain\Entity\Product;
use App\Modules\Inventory\Domain\Entity\StockMove;
use App\Modules\Inventory\Domain\Entity\Warehouse;
use App\Modules\Inventory\Domain\Enum\MoveStatus;
use App\Modules\Inventory\Domain\Enum\MoveType;
use App\Modules\Purchase\Domain\Entity\PurchaseOrder;
use App\Modules\Purchase\Domain\Entity\PurchaseOrderLine;
use App\Modules\Purchase\Domain\Entity\Supplier;
use App\Modules\Purchase\Domain\Enum\PurchaseOrderStatus;
use App\Modules\Purchase\Infrastructure\Document\PurchaseOrderDocument;
use App\Routing\RouteRequirements;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Bons de commande fournisseur et leur cycle : envoi, confirmation, réception
 * (qui crée les entrées en stock), annulation.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/purchase/orders', name: 'purchase_orders_')]
class PurchaseOrderController extends ResourceController
{
    protected static function entityClass(): string
    {
        return PurchaseOrder::class;
    }

    protected static function moduleCode(): string
    {
        return 'purchase';
    }

    protected static function permissionResource(): string
    {
        return 'purchase_orders';
    }

    protected static function relations(): array
    {
        return ['supplier' => Supplier::class, 'warehouse' => Warehouse::class];
    }

    protected static function dates(): array
    {
        return ['orderDate', 'expectedDate'];
    }

    protected static function readOnlyFields(): array
    {
        return ['reference', 'status', 'subtotal', 'taxAmount', 'total', 'receivedAt', 'lines', 'linesCount'];
    }

    protected static function searchFields(): array
    {
        return ['reference', 'supplierReference'];
    }

    protected static function sortFields(): array
    {
        return ['orderDate', 'expectedDate', 'reference', 'total', 'createdAt'];
    }

    protected static function filters(): array
    {
        return ['status' => ['status'], 'supplierId' => ['supplier', 'ref'], 'from' => ['orderDate', 'gte'], 'to' => ['orderDate', 'lte']];
    }

    protected static function defaultSort(): array
    {
        return ['orderDate', 'DESC'];
    }

    protected static function lineSpec(): ?array
    {
        return ['class' => PurchaseOrderLine::class, 'parent' => 'order', 'collection' => 'lines', 'relations' => ['product' => Product::class], 'readOnly' => ['subtotal', 'taxAmount', 'total', 'receivedQuantity']];
    }

    protected function lineLock(object $parent): ?string
    {
        /* @var PurchaseOrder $parent */
        return in_array($parent->getStatus(), [PurchaseOrderStatus::DRAFT, PurchaseOrderStatus::SENT], true) ? null : 'purchase.order.locked';
    }

    protected function recompute(object $parent, EntityManagerInterface $em): void
    {
        /* @var PurchaseOrder $parent */
        $parent->recomputeTotals();
    }

    protected function prepare(object $entity, array $data, EntityManagerInterface $em, bool $creating): void
    {
        /* @var PurchaseOrder $entity */
        if ($creating) {
            $entity->setReference(Sequence::next($em, PurchaseOrder::class, 'reference', $entity->getCompany(), 'BC'));
            if (null === $entity->getOrderDate()) {
                $entity->setOrderDate(new \DateTime('today'));
            }
            if ($entity->getSupplier() && !array_key_exists('currency', $data)) {
                $entity->setCurrency($entity->getSupplier()->getCurrency());
            }
        }
    }

    protected function check(object $entity, EntityManagerInterface $em, bool $creating): array
    {
        /* @var PurchaseOrder $entity */
        return !$creating && null !== $this->lineLock($entity) ? ['status' => ['purchase.order.locked']] : [];
    }

    #[Route(path: '/{id}/send', name: 'send', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function send(string $id, Request $request, EntityManagerInterface $em): Response
    {
        return $this->move($id, $request, $em, [PurchaseOrderStatus::DRAFT], PurchaseOrderStatus::SENT);
    }

    #[Route(path: '/{id}/confirm', name: 'confirm', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function confirm(string $id, Request $request, EntityManagerInterface $em): Response
    {
        return $this->move($id, $request, $em, [PurchaseOrderStatus::DRAFT, PurchaseOrderStatus::SENT], PurchaseOrderStatus::CONFIRMED);
    }

    #[Route(path: '/{id}/cancel', name: 'cancel', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function cancel(string $id, Request $request, EntityManagerInterface $em): Response
    {
        return $this->move($id, $request, $em, [PurchaseOrderStatus::DRAFT, PurchaseOrderStatus::SENT, PurchaseOrderStatus::CONFIRMED], PurchaseOrderStatus::CANCELLED);
    }

    #[Route(path: '/{id}/reset', name: 'reset', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function reset(string $id, Request $request, EntityManagerInterface $em): Response
    {
        return $this->move($id, $request, $em, [PurchaseOrderStatus::CANCELLED], PurchaseOrderStatus::DRAFT);
    }

    /**
     * Réception totale : chaque ligne portant un article crée une entrée en stock
     * validée dans l'entrepôt de la commande (à défaut, l'entrepôt par défaut).
     */
    #[Route(path: '/{id}/receive', name: 'receive', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function receive(string $id, Request $request, EntityManagerInterface $em): Response
    {
        return $this->transition($id, $request, $em, function (PurchaseOrder $order) use ($em) {
            if (PurchaseOrderStatus::CONFIRMED !== $order->getStatus()) {
                return 'purchase.order.invalid_transition';
            }

            $warehouse = $order->getWarehouse()
                ?? $em->getRepository(Warehouse::class)->findOneBy(['company' => $order->getCompany(), 'isDefault' => true])
                ?? $em->getRepository(Warehouse::class)->findOneBy(['company' => $order->getCompany(), 'active' => true]);

            $stockable = $order->getLines()->filter(static fn (PurchaseOrderLine $l) => null !== $l->getProduct() && $l->getQuantity() > 0);

            // Médicaments d'une pharmacie : ils se reçoivent lot par lot (numéro, péremption), par l'écran de la pharmacie.
            if (self::hasMedicines($em, $stockable->toArray())) {
                return 'purchase.order.lots_required';
            }

            if (!$stockable->isEmpty() && null === $warehouse) {
                return 'purchase.order.no_warehouse';
            }

            foreach ($stockable as $line) {
                $move = (new StockMove())
                    ->setType(MoveType::RECEIPT)
                    ->setProduct($line->getProduct())
                    ->setWarehouse($warehouse)
                    ->setQuantity($line->getQuantity())
                    ->setUnitCost($line->getUnitPrice())
                    ->setMoveDate(new \DateTime('today'))
                    ->setOrigin($order->getReference())
                    ->setStatus(MoveStatus::DONE)
                    ->setDoneAt(new \DateTime())
                    ->setReference(Sequence::next($em, StockMove::class, 'reference', $order->getCompany(), 'MV'));
                $move->setCompany($order->getCompany());
                $em->persist($move);
                $em->flush();
                $line->setReceivedQuantity($line->getQuantity());
            }

            $order->setStatus(PurchaseOrderStatus::RECEIVED)->setReceivedAt(new \DateTime());

            return null;
        });
    }

    /** @param list<PurchaseOrderLine> $lines */
    private static function hasMedicines(EntityManagerInterface $em, array $lines): bool
    {
        $ids = array_values(array_unique(array_map(static fn (PurchaseOrderLine $l): string => (string) $l->getProduct()?->getId(), $lines)));
        $connection = $em->getConnection();
        if ([] === $ids || !$connection->createSchemaManager()->tablesExist(['pha_medicines'])) {
            return false;
        }

        return (bool) $connection->fetchOne('SELECT 1 FROM pha_medicines WHERE product_id IN (:ids) LIMIT 1', ['ids' => $ids], ['ids' => \Doctrine\DBAL\ArrayParameterType::STRING]);
    }

    /** @param list<PurchaseOrderStatus> $from */
    private function move(string $id, Request $request, EntityManagerInterface $em, array $from, PurchaseOrderStatus $to): Response
    {
        return $this->transition($id, $request, $em, function (PurchaseOrder $order) use ($from, $to) {
            if (!in_array($order->getStatus(), $from, true)) {
                return 'purchase.order.invalid_transition';
            }

            if (PurchaseOrderStatus::CONFIRMED === $to && $order->getLines()->isEmpty()) {
                return 'purchase.order.empty';
            }

            $order->setStatus($to);

            return null;
        });
    }

    #[Route(path: '/stats', name: 'stats', methods: ['GET'], priority: 10)]
    public function stats(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('view_purchase_orders', 'purchase');

        $qb = $em->createQueryBuilder()->select('o.status AS status, COUNT(o.id) AS n, SUM(o.total) AS total')->from(PurchaseOrder::class, 'o')->groupBy('o.status');
        if ($company = $this->listCompany($request, $em)) {
            $qb->where('o.company = :company')->setParameter('company', $company);
        }

        $out = ['draft' => 0, 'toReceive' => 0, 'toReceiveAmount' => 0.0, 'receivedAmount' => 0.0];
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $status = $row['status'] instanceof PurchaseOrderStatus ? $row['status']->value : (string) $row['status'];
            match ($status) {
                'draft', 'sent' => $out['draft'] += (int) $row['n'],
                'confirmed' => [$out['toReceive'] = (int) $row['n'], $out['toReceiveAmount'] = (float) $row['total']],
                'received' => $out['receivedAmount'] = (float) $row['total'],
                default => null,
            };
        }

        return $this->json($out);
    }

    /** PDF du bon de commande à envoyer au fournisseur. */
    #[Route(path: '/{id}/pdf', name: 'pdf', requirements: ['id' => RouteRequirements::UUID], methods: ['GET'])]
    public function pdf(string $id, Request $request, EntityManagerInterface $em, PdfRenderer $renderer): Response
    {
        $this->denyAccessUnlessGranted('view_purchase_orders', 'purchase');
        /** @var PurchaseOrder $order */
        $order = $this->findOr404($id, $request, $em);

        return $renderer->response(PurchaseOrderDocument::from($order), $order->getCompany());
    }
}
