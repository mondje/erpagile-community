<?php

declare(strict_types=1);

namespace App\Modules\Accounting\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Modules\Accounting\Domain\Entity\Account;
use App\Modules\Accounting\Domain\Enum\AccountType;
use Symfony\Component\Routing\Attribute\Route;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/accounting/accounts', name: 'accounting_accounts_')]
class AccountController extends ResourceController
{
    protected static function entityClass(): string
    {
        return Account::class;
    }

    protected static function moduleCode(): string
    {
        return 'accounting';
    }

    protected static function permissionResource(): string
    {
        return 'accounts';
    }

    protected static function enums(): array
    {
        return ['type' => AccountType::class];
    }

    protected static function searchFields(): array
    {
        return ['code', 'name'];
    }

    protected static function sortFields(): array
    {
        return ['code', 'name', 'createdAt'];
    }

    protected static function filters(): array
    {
        return ['type' => ['type'], 'active' => ['active'], 'code' => ['code', 'like']];
    }

    protected static function defaultSort(): array
    {
        return ['code', 'ASC'];
    }
}
