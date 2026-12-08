<?php

declare(strict_types=1);

namespace App\Modules\CRM\UI\Controller;

use App\Core\Dashboard\AbstractDashboardController;
use App\Core\View\EnumLabelResolver;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Indicateurs du tableau de bord CRM, en une seule réponse.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/crm/dashboard', name: 'crm_dashboard', methods: ['GET'])]
class DashboardController extends AbstractDashboardController
{
    public function __invoke(Request $request, EntityManagerInterface $em, EnumLabelResolver $labels): Response
    {
        $this->denyAccessUnlessGranted('view_opportunities', 'crm');
        $this->boot($request, $em);
        $s = $this->scope();
        $month = (new \DateTimeImmutable('first day of this month'))->format('Y-m-d');

        return $this->json([
            'pipelineValue' => $this->scalar("SELECT COALESCE(SUM(estimated_value), 0) FROM crm_opportunities WHERE {$s} AND stage NOT IN ('won', 'lost')"),
            'openOpportunities' => $this->scalar("SELECT COUNT(id) FROM crm_opportunities WHERE {$s} AND stage NOT IN ('won', 'lost')"),
            'wonMonth' => $this->scalar("SELECT COALESCE(SUM(estimated_value), 0) FROM crm_opportunities WHERE {$s} AND stage = 'won' AND COALESCE(closed_at, updated_at) >= :m", ['m' => $month]),
            'newLeads' => $this->scalar("SELECT COUNT(id) FROM crm_leads WHERE {$s} AND status IN ('new', 'contacted')"),
            'customers' => $this->scalar("SELECT COUNT(id) FROM crm_customers WHERE {$s}"),
            'quotesSent' => $this->scalar("SELECT COUNT(id) FROM crm_quotes WHERE {$s} AND status = 'sent'"),
            'pipelineByStage' => $this->enumSeries($labels, 'opportunity_stage', "SELECT stage AS k, COALESCE(SUM(estimated_value), 0) AS value FROM crm_opportunities WHERE {$s} GROUP BY stage", $request, [], ['lost']),
            'leadsByStatus' => $this->enumSeries($labels, 'lead_status', "SELECT status AS k, COUNT(id) AS value FROM crm_leads WHERE {$s} GROUP BY status", $request),
            'wonByMonth' => $this->monthly("SELECT to_char(COALESCE(closed_at, updated_at), 'YYYY-MM') AS m, SUM(estimated_value) AS value FROM crm_opportunities WHERE {$s} AND stage = 'won' AND COALESCE(closed_at, updated_at) >= :since GROUP BY m", $request),
        ]);
    }
}
