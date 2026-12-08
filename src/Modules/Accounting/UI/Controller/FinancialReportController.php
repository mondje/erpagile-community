<?php

declare(strict_types=1);

namespace App\Modules\Accounting\UI\Controller;

use App\Controller\AbstractController;
use App\Core\Document\PdfRenderer;
use App\Entity\Company;
use App\Modules\Accounting\Application\Report\FinancialStatements;
use App\Modules\Accounting\Application\Report\Report;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * États financiers SYSCOHADA : grand livre, bilan, compte de résultat, TVA.
 *
 * Paramètres communs : `from`, `to` (AAAA-MM-JJ), `format=pdf` pour l'impression.
 * Sans période : exercice en cours (TVA : mois en cours ; bilan : aujourd'hui).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/accounting/reports', name: 'accounting_reports_')]
final class FinancialReportController extends AbstractController
{
    public function __construct(private readonly FinancialStatements $statements)
    {
    }

    #[Route(path: '/general-ledger', name: 'general_ledger', methods: ['GET'])]
    public function generalLedger(Request $request, EntityManagerInterface $em, PdfRenderer $pdf): Response
    {
        [$company, $from, $to] = $this->context($request, $em, 'year');
        $prefix = preg_replace('/\D/', '', (string) $request->query->get('account', '')) ?: null;

        return $this->respond($this->statements->generalLedger($company, $from, $to, $prefix), $request, $company, $pdf);
    }

    #[Route(path: '/balance-sheet', name: 'balance_sheet', methods: ['GET'])]
    public function balanceSheet(Request $request, EntityManagerInterface $em, PdfRenderer $pdf): Response
    {
        [$company, , $to] = $this->context($request, $em, 'year');

        return $this->respond($this->statements->balanceSheet($company, $to), $request, $company, $pdf);
    }

    #[Route(path: '/income-statement', name: 'income_statement', methods: ['GET'])]
    public function incomeStatement(Request $request, EntityManagerInterface $em, PdfRenderer $pdf): Response
    {
        [$company, $from, $to] = $this->context($request, $em, 'year');

        return $this->respond($this->statements->incomeStatement($company, $from, $to), $request, $company, $pdf);
    }

    #[Route(path: '/vat', name: 'vat', methods: ['GET'])]
    public function vat(Request $request, EntityManagerInterface $em, PdfRenderer $pdf): Response
    {
        [$company, $from, $to] = $this->context($request, $em, 'month');

        return $this->respond($this->statements->vatReturn($company, $from, $to), $request, $company, $pdf);
    }

    private function respond(Report $report, Request $request, Company $company, PdfRenderer $pdf): Response
    {
        if ('pdf' === $request->query->get('format')) {
            return $pdf->reportResponse($report->toArray(), $company);
        }

        return $this->json($report->toArray());
    }

    /** @return array{0: Company, 1: \DateTimeImmutable, 2: \DateTimeImmutable} */
    private function context(Request $request, EntityManagerInterface $em, string $defaultPeriod): array
    {
        $this->denyAccessUnlessGranted('view_journal_entries', 'accounting');

        try {
            $company = $this->resolveCompanyOrThrow($request, $em);
        } catch (BadRequestHttpException) {
            $company = $this->getUserOrThrow()->getDefaultCompany();
        }
        if (!$company instanceof Company) {
            throw new BadRequestHttpException($this->getTranslator()->trans('http_error.company_required', [], 'errors'));
        }

        $today = new \DateTimeImmutable('today');
        $to = $this->dateParam($request, 'to') ?? $today;
        $from = $this->dateParam($request, 'from')
            ?? ('month' === $defaultPeriod ? $to->modify('first day of this month') : new \DateTimeImmutable($to->format('Y').'-01-01'));

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [$company, $from, $to];
    }

    private function dateParam(Request $request, string $name): ?\DateTimeImmutable
    {
        $value = (string) $request->query->get($name, '');
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }
}
