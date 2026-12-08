<?php

declare(strict_types=1);

namespace App\Modules\Accounting\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Modules\Accounting\Domain\Entity\Account;
use App\Modules\Accounting\Domain\Entity\Tax;
use Symfony\Component\Routing\Attribute\Route;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/accounting/taxes', name: 'accounting_taxes_')]
class TaxController extends ResourceController
{
    protected static function entityClass(): string
    {
        return Tax::class;
    }

    protected static function moduleCode(): string
    {
        return 'accounting';
    }

    protected static function permissionResource(): string
    {
        return 'taxes';
    }

    protected static function relations(): array
    {
        return ['account' => Account::class];
    }

    protected static function searchFields(): array
    {
        return ['name'];
    }

    protected static function sortFields(): array
    {
        return ['name', 'rate', 'createdAt'];
    }

    protected static function filters(): array
    {
        return ['scope' => ['scope'], 'active' => ['active']];
    }

    protected static function defaultSort(): array
    {
        return ['name', 'ASC'];
    }
}
