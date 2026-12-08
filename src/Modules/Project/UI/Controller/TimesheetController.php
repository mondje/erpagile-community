<?php

declare(strict_types=1);

namespace App\Modules\Project\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Entity\User;
use App\Modules\Project\Domain\Entity\Task;
use App\Modules\Project\Domain\Entity\Timesheet;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/project/timesheets', name: 'project_timesheets_')]
class TimesheetController extends ResourceController
{
    protected static function entityClass(): string
    {
        return Timesheet::class;
    }

    protected static function moduleCode(): string
    {
        return 'project';
    }

    protected static function permissionResource(): string
    {
        return 'timesheets';
    }

    protected static function relations(): array
    {
        return ['task' => Task::class, 'user' => User::class];
    }

    protected static function dates(): array
    {
        return ['workDate'];
    }

    protected static function searchFields(): array
    {
        return ['description'];
    }

    protected static function sortFields(): array
    {
        return ['workDate', 'hours', 'createdAt'];
    }

    protected static function filters(): array
    {
        return ['taskId' => ['task', 'ref'], 'userId' => ['user', 'ref'], 'from' => ['workDate', 'gte'], 'to' => ['workDate', 'lte']];
    }

    protected static function defaultSort(): array
    {
        return ['workDate', 'DESC'];
    }

    /** Par défaut, le temps est saisi pour l'utilisateur connecté, aujourd'hui. */
    protected function prepare(object $entity, array $data, EntityManagerInterface $em, bool $creating): void
    {
        /** @var Timesheet $entity */
        if ($creating && null === $entity->getUser()) {
            $entity->setUser($this->getUserOrThrow());
        }
        if ($creating && null === $entity->getWorkDate()) {
            $entity->setWorkDate(new \DateTime('today'));
        }
    }
}
