<?php

declare(strict_types=1);

namespace App\Modules\HR\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Modules\HR\Domain\Entity\Attendance;
use App\Modules\HR\Domain\Entity\Employee;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/hr/attendances', name: 'hr_attendances_')]
class AttendanceController extends ResourceController
{
    protected static function entityClass(): string
    {
        return Attendance::class;
    }

    protected static function moduleCode(): string
    {
        return 'hr';
    }

    protected static function permissionResource(): string
    {
        return 'attendances';
    }

    protected static function relations(): array
    {
        return ['employee' => Employee::class];
    }

    protected static function dates(): array
    {
        return ['workDate', 'checkIn', 'checkOut'];
    }

    protected static function readOnlyFields(): array
    {
        return ['workedHours'];
    }

    protected static function sortFields(): array
    {
        return ['workDate', 'checkIn', 'workedHours', 'createdAt'];
    }

    protected static function filters(): array
    {
        return ['employeeId' => ['employee', 'ref'], 'from' => ['workDate', 'gte'], 'to' => ['workDate', 'lte']];
    }

    protected static function defaultSort(): array
    {
        return ['workDate', 'DESC'];
    }

    protected function prepare(object $entity, array $data, EntityManagerInterface $em, bool $creating): void
    {
        /** @var Attendance $entity */
        if (null === $entity->getWorkDate() && $entity->getCheckIn()) {
            $entity->setWorkDate(new \DateTime($entity->getCheckIn()->format('Y-m-d')));
        }

        $entity->computeWorkedHours();
    }
}
