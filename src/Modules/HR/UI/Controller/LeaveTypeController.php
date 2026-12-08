<?php

declare(strict_types=1);

namespace App\Modules\HR\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Modules\HR\Domain\Entity\LeaveType;
use Symfony\Component\Routing\Attribute\Route;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/hr/leave-types', name: 'hr_leave_types_')]
class LeaveTypeController extends ResourceController
{
    protected static function entityClass(): string
    {
        return LeaveType::class;
    }

    protected static function moduleCode(): string
    {
        return 'hr';
    }

    protected static function permissionResource(): string
    {
        return 'leave_types';
    }

    protected static function searchFields(): array
    {
        return ['name', 'code'];
    }

    protected static function sortFields(): array
    {
        return ['name', 'code', 'createdAt'];
    }

    protected static function filters(): array
    {
        return ['active' => ['active'], 'paid' => ['paid']];
    }

    protected static function defaultSort(): array
    {
        return ['name', 'ASC'];
    }
}
