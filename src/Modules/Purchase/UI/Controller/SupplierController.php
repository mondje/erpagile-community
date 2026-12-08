<?php

declare(strict_types=1);

namespace App\Modules\Purchase\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Modules\Purchase\Domain\Entity\Supplier;
use Symfony\Component\Routing\Attribute\Route;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/purchase/suppliers', name: 'purchase_suppliers_')]
class SupplierController extends ResourceController
{
    protected static function entityClass(): string
    {
        return Supplier::class;
    }

    protected static function moduleCode(): string
    {
        return 'purchase';
    }

    protected static function permissionResource(): string
    {
        return 'suppliers';
    }

    protected static function searchFields(): array
    {
        return ['name', 'contactName', 'email', 'city', 'taxId'];
    }

    protected static function sortFields(): array
    {
        return ['name', 'city', 'createdAt'];
    }

    protected static function filters(): array
    {
        return ['active' => ['active'], 'country' => ['country', 'like']];
    }

    protected static function defaultSort(): array
    {
        return ['name', 'ASC'];
    }
}
