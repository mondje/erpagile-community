<?php

declare(strict_types=1);

namespace App\Modules\Project\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Core\Crud\Sequence;
use App\Entity\User;
use App\Modules\CRM\Domain\Entity\Customer;
use App\Modules\Project\Domain\Entity\Project;
use App\Modules\Project\Domain\Enum\ProjectStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/project/projects', name: 'project_projects_')]
class ProjectController extends ResourceController
{
    protected static function entityClass(): string
    {
        return Project::class;
    }

    protected static function moduleCode(): string
    {
        return 'project';
    }

    protected static function permissionResource(): string
    {
        return 'projects';
    }

    protected static function relations(): array
    {
        return ['customer' => Customer::class, 'manager' => User::class];
    }

    protected static function enums(): array
    {
        return ['status' => ProjectStatus::class];
    }

    protected static function dates(): array
    {
        return ['startDate', 'endDate'];
    }

    protected static function searchFields(): array
    {
        return ['name', 'code'];
    }

    protected static function sortFields(): array
    {
        return ['name', 'code', 'startDate', 'endDate', 'budget', 'createdAt'];
    }

    protected static function filters(): array
    {
        return ['status' => ['status'], 'customerId' => ['customer', 'ref'], 'managerId' => ['manager', 'ref']];
    }

    protected function prepare(object $entity, array $data, EntityManagerInterface $em, bool $creating): void
    {
        /** @var Project $entity */
        if ($creating && null === $entity->getCode()) {
            $entity->setCode(Sequence::next($em, Project::class, 'code', $entity->getCompany(), 'PRJ', false, 3));
        }
    }

    #[Route(path: '/stats', name: 'stats', methods: ['GET'], priority: 10)]
    public function stats(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('view_projects', 'project');

        $qb = $em->createQueryBuilder()->select('p.status AS status, COUNT(p.id) AS n, SUM(p.budget) AS budget')->from(Project::class, 'p')->groupBy('p.status');
        if ($company = $this->listCompany($request, $em)) {
            $qb->where('p.company = :company')->setParameter('company', $company);
        }

        $out = ['active' => 0, 'planned' => 0, 'completed' => 0, 'budget' => 0.0];
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $status = $row['status'] instanceof ProjectStatus ? $row['status']->value : (string) $row['status'];
            if (isset($out[$status])) {
                $out[$status] = (int) $row['n'];
            }
            if (in_array($status, ['active', 'planned'], true)) {
                $out['budget'] += (float) $row['budget'];
            }
        }

        return $this->json($out);
    }
}
