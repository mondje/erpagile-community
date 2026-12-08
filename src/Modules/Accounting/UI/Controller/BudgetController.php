<?php

declare(strict_types=1);

namespace App\Modules\Accounting\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Modules\Accounting\Domain\Entity\Account;
use App\Modules\Accounting\Domain\Entity\AnalyticAccount;
use App\Modules\Accounting\Domain\Entity\Budget;
use App\Modules\Accounting\Domain\Entity\BudgetLine;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Budgets : période, compte analytique facultatif, lignes « compte général →
 * montant prévu ». Le réalisé se lit dans l'état « Budgets : prévu et
 * réalisé » (`/api/accounting/reports/budgets`).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/accounting/budgets', name: 'accounting_budgets_')]
class BudgetController extends ResourceController
{
    protected static function entityClass(): string
    {
        return Budget::class;
    }

    protected static function moduleCode(): string
    {
        return 'accounting';
    }

    protected static function permissionResource(): string
    {
        return 'budgets';
    }

    protected static function relations(): array
    {
        return ['analyticAccount' => AnalyticAccount::class];
    }

    protected static function dates(): array
    {
        return ['dateFrom', 'dateTo'];
    }

    protected static function searchFields(): array
    {
        return ['name'];
    }

    protected static function sortFields(): array
    {
        return ['name', 'dateFrom', 'dateTo', 'createdAt'];
    }

    protected static function filters(): array
    {
        return ['analyticAccountId' => ['analyticAccount', 'ref']];
    }

    protected static function defaultSort(): array
    {
        return ['dateFrom', 'DESC'];
    }

    protected static function lineSpec(): ?array
    {
        return ['class' => BudgetLine::class, 'parent' => 'budget', 'collection' => 'lines', 'relations' => ['account' => Account::class]];
    }

    protected function check(object $entity, EntityManagerInterface $em, bool $creating): array
    {
        /** @var Budget $entity */
        if (null !== $entity->getDateFrom() && null !== $entity->getDateTo() && $entity->getDateTo() < $entity->getDateFrom()) {
            return ['dateTo' => ['accounting.budget.period']];
        }

        return [];
    }
}
