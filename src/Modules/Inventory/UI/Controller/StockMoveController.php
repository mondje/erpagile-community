<?php

declare(strict_types=1);

namespace App\Modules\Inventory\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Core\Crud\Sequence;
use App\Modules\CRM\Domain\Entity\Product;
use App\Modules\Inventory\Domain\Entity\StockMove;
use App\Modules\Inventory\Domain\Entity\Warehouse;
use App\Modules\Inventory\Domain\Enum\MoveStatus;
use App\Modules\Inventory\Domain\Enum\MoveType;
use App\Modules\Inventory\Service\StockLedger;
use App\Routing\RouteRequirements;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Mouvements de stock. Seule la validation (done) les fait compter dans le stock ;
 * une sortie n'est validée que si l'entrepôt d'origine dispose de la quantité.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/inventory/moves', name: 'inventory_moves_')]
class StockMoveController extends ResourceController
{
    public function __construct(private readonly StockLedger $ledger)
    {
    }

    protected static function entityClass(): string
    {
        return StockMove::class;
    }

    protected static function moduleCode(): string
    {
        return 'inventory';
    }

    protected static function permissionResource(): string
    {
        return 'stock_moves';
    }

    protected static function relations(): array
    {
        return ['product' => Product::class, 'warehouse' => Warehouse::class, 'destinationWarehouse' => Warehouse::class];
    }

    protected static function enums(): array
    {
        return ['type' => MoveType::class];
    }

    protected static function dates(): array
    {
        return ['moveDate'];
    }

    protected static function readOnlyFields(): array
    {
        return ['reference', 'status', 'doneAt'];
    }

    protected static function searchFields(): array
    {
        return ['reference', 'origin'];
    }

    protected static function sortFields(): array
    {
        return ['moveDate', 'reference', 'quantity', 'createdAt'];
    }

    protected static function filters(): array
    {
        return [
            'type' => ['type'],
            'status' => ['status'],
            'productId' => ['product', 'ref'],
            'warehouseId' => ['warehouse', 'ref'],
            'from' => ['moveDate', 'gte'],
            'to' => ['moveDate', 'lte'],
        ];
    }

    protected static function defaultSort(): array
    {
        return ['moveDate', 'DESC'];
    }

    protected function prepare(object $entity, array $data, EntityManagerInterface $em, bool $creating): void
    {
        /* @var StockMove $entity */
        if ($creating) {
            $entity->setReference(Sequence::next($em, StockMove::class, 'reference', $entity->getCompany(), 'MV'));
        }
    }

    protected function check(object $entity, EntityManagerInterface $em, bool $creating): array
    {
        /* @var StockMove $entity */
        return !$creating && MoveStatus::DRAFT !== $entity->getStatus() ? ['status' => ['resource.locked']] : [];
    }

    #[Route(path: '/{id}/validate', name: 'validate', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function validateMove(string $id, Request $request, EntityManagerInterface $em): Response
    {
        return $this->transition($id, $request, $em, fn (StockMove $move) => $this->ledger->validate($move, $em));
    }

    #[Route(path: '/{id}/cancel', name: 'cancel', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function cancel(string $id, Request $request, EntityManagerInterface $em): Response
    {
        return $this->transition($id, $request, $em, function (StockMove $move) {
            if (MoveStatus::DRAFT !== $move->getStatus()) {
                return 'resource.invalid_transition';
            }

            $move->setStatus(MoveStatus::CANCELLED);

            return null;
        });
    }
}
