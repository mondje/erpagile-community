<?php

declare(strict_types=1);

namespace App\Modules\Inventory\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Modules\Inventory\Domain\Entity\Warehouse;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/inventory/warehouses', name: 'inventory_warehouses_')]
class WarehouseController extends ResourceController
{
    protected static function entityClass(): string
    {
        return Warehouse::class;
    }

    protected static function moduleCode(): string
    {
        return 'inventory';
    }

    protected static function permissionResource(): string
    {
        return 'warehouses';
    }

    protected static function searchFields(): array
    {
        return ['name', 'code', 'city'];
    }

    protected static function sortFields(): array
    {
        return ['name', 'code', 'createdAt'];
    }

    protected static function filters(): array
    {
        return ['active' => ['active']];
    }

    protected static function defaultSort(): array
    {
        return ['name', 'ASC'];
    }

    /** Un seul entrepôt par défaut par société : en marquer un démarque les autres. */
    protected function afterSave(object $entity, EntityManagerInterface $em, bool $created): void
    {
        /** @var Warehouse $entity */
        if (!$entity->getIsDefault()) {
            return;
        }

        $em->createQueryBuilder()->update(Warehouse::class, 'w')
            ->set('w.isDefault', ':no')
            ->where('w.company = :company AND w.id <> :self')
            ->setParameter('no', false)->setParameter('company', $entity->getCompany())->setParameter('self', $entity->getId())
            ->getQuery()->execute();
    }
}
