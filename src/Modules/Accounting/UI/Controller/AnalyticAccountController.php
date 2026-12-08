<?php

declare(strict_types=1);

namespace App\Modules\Accounting\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Modules\Accounting\Domain\Entity\AnalyticAccount;
use App\Modules\Accounting\Domain\Entity\AnalyticPlan;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Comptes analytiques (un projet, une agence…) d'un axe ; code unique par société.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/accounting/analytic-accounts', name: 'accounting_analytic_accounts_')]
class AnalyticAccountController extends ResourceController
{
    protected static function entityClass(): string
    {
        return AnalyticAccount::class;
    }

    protected static function moduleCode(): string
    {
        return 'accounting';
    }

    protected static function permissionResource(): string
    {
        return 'analytic_accounts';
    }

    protected static function relations(): array
    {
        return ['plan' => AnalyticPlan::class];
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
        return ['planId' => ['plan', 'ref'], 'active' => ['active']];
    }

    protected static function defaultSort(): array
    {
        return ['code', 'ASC'];
    }

    protected function check(object $entity, EntityManagerInterface $em, bool $creating): array
    {
        /** @var AnalyticAccount $entity */
        $same = $em->getRepository(AnalyticAccount::class)->findOneBy(['company' => $entity->getCompany(), 'code' => $entity->getCode()]);

        return null !== $same && $same !== $entity ? ['code' => ['accounting.analytic.code_taken']] : [];
    }
}
