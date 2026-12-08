<?php

declare(strict_types=1);

namespace App\Modules\Inventory\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Core\Crud\Sequence;
use App\Modules\CRM\Domain\Entity\Product;
use App\Modules\Inventory\Domain\Entity\StockCount;
use App\Modules\Inventory\Domain\Entity\StockCountLine;
use App\Modules\Inventory\Domain\Entity\Warehouse;
use App\Modules\Inventory\Domain\Enum\CountStatus;
use App\Modules\Inventory\Service\StockCounting;
use App\Routing\RouteRequirements;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * Inventaires physiques : lignes préparées depuis le stock de l'entrepôt
 * (« Préparer »), quantités comptées saisies, puis validation qui ajuste le
 * stock. Droits : `edit_stock_counts` pour compter, `validate_stock_counts`
 * pour valider (les écarts changent la valeur du stock).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/inventory/counts', name: 'inventory_counts_')]
class StockCountController extends ResourceController
{
    public function __construct(private readonly StockCounting $counting)
    {
    }

    protected static function entityClass(): string
    {
        return StockCount::class;
    }

    protected static function moduleCode(): string
    {
        return 'inventory';
    }

    protected static function permissionResource(): string
    {
        return 'stock_counts';
    }

    protected static function relations(): array
    {
        return ['warehouse' => Warehouse::class];
    }

    protected static function dates(): array
    {
        return ['countDate'];
    }

    protected static function readOnlyFields(): array
    {
        return ['reference', 'status', 'validatedAt', 'gapValue'];
    }

    protected static function searchFields(): array
    {
        return ['reference', 'notes'];
    }

    protected static function sortFields(): array
    {
        return ['countDate', 'reference', 'createdAt'];
    }

    protected static function filters(): array
    {
        return [
            'status' => ['status'],
            'warehouseId' => ['warehouse', 'ref'],
            'from' => ['countDate', 'gte'],
            'to' => ['countDate', 'lte'],
        ];
    }

    protected static function defaultSort(): array
    {
        return ['countDate', 'DESC'];
    }

    protected static function lineSpec(): ?array
    {
        return ['class' => StockCountLine::class, 'parent' => 'count', 'collection' => 'lines', 'relations' => ['product' => Product::class], 'readOnly' => ['expected', 'unitCost', 'position', 'difference', 'gapValue']];
    }

    protected function lineLock(object $parent): ?string
    {
        /* @var StockCount $parent */
        return CountStatus::DRAFT === $parent->getStatus() ? null : 'inventory.count.locked';
    }

    /** Ligne ajoutée (position 0) : stock attendu et coût relus, rangée en fin de liste. */
    protected function recompute(object $parent, EntityManagerInterface $em): void
    {
        /** @var StockCount $parent */
        $last = 0;
        foreach ($parent->getLines() as $line) {
            $last = max($last, $line->getPosition());
        }
        foreach ($parent->getLines() as $line) {
            if (0 === $line->getPosition()) {
                $this->counting->refresh($em, $line);
                $line->setPosition(++$last);
            }
        }
    }

    protected function prepare(object $entity, array $data, EntityManagerInterface $em, bool $creating): void
    {
        /* @var StockCount $entity */
        if ($creating) {
            $entity->setReference(Sequence::next($em, StockCount::class, 'reference', $entity->getCompany(), 'INV'));
            if (null === $entity->getCountDate()) {
                $entity->setCountDate(new \DateTime('today'));
            }
        }
    }

    protected function check(object $entity, EntityManagerInterface $em, bool $creating): array
    {
        /* @var StockCount $entity */
        if ($creating) {
            return [];
        }
        if (CountStatus::DRAFT !== $entity->getStatus()) {
            return ['status' => ['resource.locked']];
        }

        return [];
    }

    #[Route(path: '/{id}/lines', name: 'line_create', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function createLine(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_stock_counts', 'inventory');
        $data = $this->payload($request);
        $productId = (string) ($data['productId'] ?? $data['product'] ?? '');
        $count = Uuid::isValid($id) ? $em->getRepository(StockCount::class)->find($id) : null;
        $product = Uuid::isValid($productId) ? $em->getRepository(Product::class)->find($productId) : null;
        if ($count instanceof StockCount && $count->getCompany() === $this->resolveCompanyOrThrow($request, $em) && $product instanceof Product) {
            foreach ($count->getLines() as $line) {
                if ($line->getProduct() === $product) {
                    return $this->refusal('inventory.count.duplicate');
                }
            }
            if (null !== ($error = $this->counting->refuse($em, $product))) {
                return $this->refusal($error);
            }
        }

        return parent::createLine($id, $request, $em);
    }

    /** Ajoute les articles présents dans l'entrepôt, comptés à vide. */
    #[Route(path: '/{id}/fill', name: 'fill', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function fill(string $id, Request $request, EntityManagerInterface $em): Response
    {
        return $this->transition($id, $request, $em, function (StockCount $count) use ($em) {
            if (CountStatus::DRAFT !== $count->getStatus()) {
                return 'inventory.count.locked';
            }
            $this->counting->fill($em, $count);

            return null;
        }, permission: 'edit_stock_counts');
    }

    #[Route(path: '/{id}/validate', name: 'validate', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function validateCount(string $id, Request $request, EntityManagerInterface $em): Response
    {
        return $this->transition($id, $request, $em, fn (StockCount $count) => $this->counting->validate($em, $count), permission: 'validate_stock_counts');
    }

    #[Route(path: '/{id}/cancel', name: 'cancel', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function cancel(string $id, Request $request, EntityManagerInterface $em): Response
    {
        return $this->transition($id, $request, $em, static function (StockCount $count) {
            if (CountStatus::DRAFT !== $count->getStatus()) {
                return 'resource.invalid_transition';
            }
            $count->setStatus(CountStatus::CANCELLED);

            return null;
        });
    }

    private function refusal(string $key): Response
    {
        $message = $this->getTranslator()->trans($key, [], 'validators');

        return $this->json(['title' => $message, 'violations' => ['lines' => [$message]]], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
