<?php

declare(strict_types=1);

namespace App\Modules\Project\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Entity\User;
use App\Modules\Project\Domain\Entity\Project;
use App\Modules\Project\Domain\Entity\Task;
use App\Modules\Project\Domain\Enum\TaskPriority;
use App\Modules\Project\Domain\Enum\TaskStage;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Tâches. L'étape se change depuis le kanban (PATCH { stage }) ; la date de fin
 * est posée quand la tâche passe en « terminée ».
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/project/tasks', name: 'project_tasks_')]
class TaskController extends ResourceController
{
    protected static function entityClass(): string
    {
        return Task::class;
    }

    protected static function moduleCode(): string
    {
        return 'project';
    }

    protected static function permissionResource(): string
    {
        return 'tasks';
    }

    protected static function relations(): array
    {
        return ['project' => Project::class, 'assignee' => User::class];
    }

    protected static function enums(): array
    {
        return ['stage' => TaskStage::class, 'priority' => TaskPriority::class];
    }

    protected static function dates(): array
    {
        return ['deadline'];
    }

    protected static function readOnlyFields(): array
    {
        return ['completedAt', 'spentHours', 'overdue'];
    }

    protected static function searchFields(): array
    {
        return ['title', 'tags'];
    }

    protected static function sortFields(): array
    {
        return ['title', 'deadline', 'priority', 'createdAt'];
    }

    protected static function filters(): array
    {
        return ['stage' => ['stage'], 'priority' => ['priority'], 'projectId' => ['project', 'ref'], 'assigneeId' => ['assignee', 'ref']];
    }

    protected static function defaultSort(): array
    {
        return ['deadline', 'ASC'];
    }

    /** `mine=true` : les tâches de l'utilisateur connecté. */
    protected function customizeList(QueryBuilder $qb, Request $request): void
    {
        if ('true' === $request->query->get('mine')) {
            $qb->andWhere('e.assignee = :me')->setParameter('me', $this->getUserOrThrow());
        }
    }

    protected function prepare(object $entity, array $data, EntityManagerInterface $em, bool $creating): void
    {
        /** @var Task $entity */
        if (TaskStage::DONE === $entity->getStage() && null === $entity->getCompletedAt()) {
            $entity->setCompletedAt(new \DateTime());
        } elseif (TaskStage::DONE !== $entity->getStage()) {
            $entity->setCompletedAt(null);
        }
    }

    #[Route(path: '/stages', name: 'stages', methods: ['GET'], priority: 10)]
    public function stages(Request $request, \App\Core\View\EnumLabelResolver $labels): Response
    {
        $this->denyAccessUnlessGranted('view_tasks', 'project');

        $out = [];
        foreach ($labels->labels('project_task_stage', $request->getLocale()) as $value => $label) {
            $out[] = ['value' => $value, 'label' => $label];
        }

        return $this->json($out);
    }
}
