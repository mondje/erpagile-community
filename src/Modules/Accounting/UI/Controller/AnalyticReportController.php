<?php

declare(strict_types=1);

namespace App\Modules\Accounting\UI\Controller;

use App\Controller\AbstractController;
use App\Core\Document\PdfRenderer;
use App\Entity\Company;
use App\Modules\Accounting\Application\Report\AnalyticReports;
use App\Modules\Accounting\Application\Report\Report;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * États analytiques : résultat par compte analytique (`/analytic?from=&to=`)
 * et budgets comparés au réalisé (`/budgets?to=[&budgetId=]`) ; PDF avec `format=pdf`.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/accounting/reports', name: 'accounting_analytic_reports_')]
final class AnalyticReportController extends AbstractController
{
    public function __construct(private readonly AnalyticReports $reports)
    {
    }

    #[Route(path: '/analytic', name: 'analytic', methods: ['GET'])]
    public function analytic(Request $request, EntityManagerInterface $em, PdfRenderer $pdf): Response
    {
        $this->denyAccessUnlessGranted('view_analytic_accounts', 'accounting');
        $company = $this->resolveCompanyOrThrow($request, $em);
        $to = self::date($request, 'to') ?? new \DateTimeImmutable('today');
        $from = self::date($request, 'from') ?? new \DateTimeImmutable($to->format('Y').'-01-01');
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return $this->respond($this->reports->analytic($company, $from, $to), $request, $company, $pdf);
    }

    #[Route(path: '/budgets', name: 'budgets', methods: ['GET'])]
    public function budgets(Request $request, EntityManagerInterface $em, PdfRenderer $pdf): Response
    {
        $this->denyAccessUnlessGranted('view_budgets', 'accounting');
        $company = $this->resolveCompanyOrThrow($request, $em);
        $budget = (string) $request->query->get('budgetId', '');

        return $this->respond($this->reports->budgets($company, self::date($request, 'to') ?? new \DateTimeImmutable('today'), Uuid::isValid($budget) ? $budget : null), $request, $company, $pdf);
    }

    private function respond(Report $report, Request $request, Company $company, PdfRenderer $pdf): Response
    {
        if ('pdf' === $request->query->get('format')) {
            return $pdf->reportResponse($report->toArray(), $company);
        }

        return $this->json($report->toArray());
    }

    private static function date(Request $request, string $name): ?\DateTimeImmutable
    {
        $value = (string) $request->query->get($name, '');
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }
}
