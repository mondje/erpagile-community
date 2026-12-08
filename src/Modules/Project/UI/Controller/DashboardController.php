<?php

declare(strict_types=1);

namespace App\Modules\Project\UI\Controller;

use App\Core\Dashboard\AbstractDashboardController;
use App\Core\View\EnumLabelResolver;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Indicateurs du tableau de bord Projets, en une seule réponse.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/project/dashboard', name: 'project_dashboard', methods: ['GET'])]
class DashboardController extends AbstractDashboardController
{
    public function __invoke(Request $request, EntityManagerInterface $em, EnumLabelResolver $labels): Response
    {
        $this->denyAccessUnlessGranted('view_projects', 'project');
        $this->boot($request, $em);
        $s = $this->scope();
        $month = (new \DateTimeImmutable('first day of this month'))->format('Y-m-d');

        return $this->json([
            'activeProjects' => $this->scalar("SELECT COUNT(id) FROM prj_projects WHERE {$s} AND status = 'active'"),
            'openTasks' => $this->scalar("SELECT COUNT(id) FROM prj_tasks WHERE {$s} AND stage <> 'done'"),
            'overdueTasks' => $this->scalar("SELECT COUNT(id) FROM prj_tasks WHERE {$s} AND stage <> 'done' AND deadline < :today", ['today' => $this->today()]),
            'hoursMonth' => $this->scalar("SELECT COALESCE(SUM(hours), 0) FROM prj_timesheets WHERE {$s} AND work_date >= :m", ['m' => $month]),
            'budget' => $this->scalar("SELECT COALESCE(SUM({$this->money('budget', 'currency', 'prj_projects')}), 0) FROM prj_projects WHERE {$s} AND status IN ('planned', 'active', 'on_hold')"),
            'doneMonth' => $this->scalar("SELECT COUNT(id) FROM prj_tasks WHERE {$s} AND completed_at >= :m", ['m' => $month]),
            'tasksByStage' => $this->enumSeries($labels, 'project_task_stage', "SELECT stage AS k, COUNT(id) AS value FROM prj_tasks WHERE {$s} GROUP BY stage", $request),
            'projectsByStatus' => $this->enumSeries($labels, 'project_status', "SELECT status AS k, COUNT(id) AS value FROM prj_projects WHERE {$s} GROUP BY status", $request),
            'hoursByProject' => $this->series("SELECT p.name AS label, SUM(t.hours) AS value FROM prj_timesheets t JOIN prj_tasks k ON k.id = t.task_id JOIN prj_projects p ON p.id = k.project_id WHERE {$this->scope('t')} GROUP BY p.name ORDER BY value DESC LIMIT 6"),
            'currency' => $this->currencyInfo(),
        ]);
    }
}
