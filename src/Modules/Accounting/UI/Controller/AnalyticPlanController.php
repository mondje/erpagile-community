<?php

declare(strict_types=1);

namespace App\Modules\Accounting\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Modules\Accounting\Domain\Entity\AnalyticPlan;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Axes analytiques (Projets, Agences, Chantiers…) de la société.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/accounting/analytic-plans', name: 'accounting_analytic_plans_')]
class AnalyticPlanController extends ResourceController
{
    protected static function entityClass(): string
    {
        return AnalyticPlan::class;
    }

    protected static function moduleCode(): string
    {
        return 'accounting';
    }

    protected static function permissionResource(): string
    {
        return 'analytic_plans';
    }

    protected static function searchFields(): array
    {
        return ['name', 'description'];
    }

    protected static function sortFields(): array
    {
        return ['name', 'createdAt'];
    }

    protected static function defaultSort(): array
    {
        return ['name', 'ASC'];
    }
}
