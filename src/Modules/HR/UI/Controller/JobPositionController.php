<?php

declare(strict_types=1);

namespace App\Modules\HR\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Entity\Department;
use App\Modules\HR\Domain\Entity\JobPosition;
use App\Modules\HR\Domain\Enum\ContractType;
use App\Modules\HR\Domain\Enum\JobStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/hr/jobs', name: 'hr_jobs_')]
class JobPositionController extends ResourceController
{
    protected static function entityClass(): string
    {
        return JobPosition::class;
    }

    protected static function moduleCode(): string
    {
        return 'hr';
    }

    protected static function permissionResource(): string
    {
        return 'jobs';
    }

    protected static function relations(): array
    {
        return ['department' => Department::class];
    }

    protected static function enums(): array
    {
        return ['contractType' => ContractType::class, 'status' => JobStatus::class];
    }

    protected static function dates(): array
    {
        return ['deadline'];
    }

    protected static function searchFields(): array
    {
        return ['title', 'location'];
    }

    protected static function sortFields(): array
    {
        return ['title', 'deadline', 'openings', 'createdAt'];
    }

    protected static function filters(): array
    {
        return ['status' => ['status'], 'departmentId' => ['department', 'ref'], 'contractType' => ['contractType']];
    }

    protected function check(object $entity, EntityManagerInterface $em, bool $creating): array
    {
        /** @var JobPosition $entity */
        if (null !== $entity->getSalaryMin() && null !== $entity->getSalaryMax() && $entity->getSalaryMax() < $entity->getSalaryMin()) {
            return ['salaryMax' => ['hr.job.salary_range']];
        }

        return [];
    }
}
