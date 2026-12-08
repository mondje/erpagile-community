<?php

declare(strict_types=1);

namespace App\Modules\HR\UI\Controller;

use App\Controller\AbstractController;
use App\Core\Dashboard\CompanyCurrency;
use App\Core\View\EnumLabelResolver;
use App\Entity\Company;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Indicateurs du tableau de bord RH, servis en une seule réponse : effectif,
 * absences, recrutement, masse salariale et répartitions. Le descripteur de la
 * vue « dashboard » désigne chaque chiffre par son chemin dans cette réponse.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/hr/dashboard', name: 'hr_dashboard', methods: ['GET'])]
class DashboardController extends AbstractController
{
    public function __invoke(Request $request, EntityManagerInterface $em, EnumLabelResolver $labels): Response
    {
        $this->denyAccessUnlessGranted('view_employees', 'hr');

        $db = $em->getConnection();
        $companyEntity = $this->company($request, $em);
        $company = $companyEntity ? (string) $companyEntity->getId() : null;
        $where = static fn (string $alias = '') => null === $company ? '1 = 1' : ($alias ? $alias.'.' : '').'company_id = :company';
        $params = null === $company ? [] : ['company' => $company];
        $scalar = static fn (string $sql, array $extra = []) => $db->fetchOne($sql, $params + $extra);
        $today = (new \DateTimeImmutable('today'))->format('Y-m-d');
        $locale = $request->getLocale();
        // Masse salariale et notes de frais dans la devise de la société.
        $money = new CompanyCurrency($db, $companyEntity);
        $salary = $money->sql('salary', 'currency', 'hr_employees', $where(), $params);
        $expense = $money->sql('amount', 'currency', 'hr_expenses', $where(), $params);

        $byDepartment = $db->fetchAllAssociative(
            "SELECT COALESCE(d.name, '') AS label, COUNT(e.id) AS value
               FROM hr_employees e LEFT JOIN departments d ON d.id = e.department_id
              WHERE {$where('e')} AND e.status <> 'terminated'
              GROUP BY d.name ORDER BY value DESC",
            $params
        );

        $contracts = $labels->labels('hr_contract_type', $locale);
        $byContract = [];
        foreach ($db->fetchAllAssociative(
            "SELECT contract_type AS k, COUNT(id) AS value FROM hr_employees WHERE {$where()} AND status <> 'terminated' GROUP BY contract_type ORDER BY value DESC",
            $params
        ) as $row) {
            $byContract[] = ['key' => $row['k'], 'label' => $contracts[$row['k']] ?? $row['k'], 'value' => (int) $row['value']];
        }

        $stages = $labels->labels('hr_applicant_stage', $locale);
        $counts = [];
        foreach ($db->fetchAllAssociative("SELECT stage AS k, COUNT(id) AS value FROM hr_applicants WHERE {$where()} GROUP BY stage", $params) as $row) {
            $counts[$row['k']] = (int) $row['value'];
        }
        $recruitment = [];
        foreach ($stages as $key => $label) {
            $recruitment[] = ['key' => $key, 'label' => $label, 'value' => $counts[$key] ?? 0];
        }

        return $this->json([
            'headcount' => (int) $scalar("SELECT COUNT(id) FROM hr_employees WHERE {$where()} AND status IN ('active', 'on_leave')"),
            'hiresThisMonth' => (int) $scalar("SELECT COUNT(id) FROM hr_employees WHERE {$where()} AND hire_date >= :since", ['since' => (new \DateTimeImmutable('first day of this month'))->format('Y-m-d')]),
            'absentToday' => (int) $scalar("SELECT COUNT(id) FROM hr_leave_requests WHERE {$where()} AND status = 'approved' AND start_date <= :today AND end_date >= :today", ['today' => $today]),
            'leavesPending' => (int) $scalar("SELECT COUNT(id) FROM hr_leave_requests WHERE {$where()} AND status = 'submitted'"),
            'openJobs' => (int) $scalar("SELECT COUNT(id) FROM hr_job_positions WHERE {$where()} AND status = 'open'"),
            'applicantsActive' => (int) $scalar("SELECT COUNT(id) FROM hr_applicants WHERE {$where()} AND stage NOT IN ('hired', 'refused')"),
            'payroll' => (float) $scalar("SELECT COALESCE(SUM({$salary}), 0) FROM hr_employees WHERE {$where()} AND status IN ('active', 'on_leave')"),
            'expensesPending' => (float) $scalar("SELECT COALESCE(SUM({$expense}), 0) FROM hr_expenses WHERE {$where()} AND status = 'submitted'"),
            'byDepartment' => array_map(static fn (array $r) => ['label' => $r['label'], 'value' => (int) $r['value']], $byDepartment),
            'byContract' => $byContract,
            'recruitment' => $recruitment,
            'currency' => ['code' => $money->home(), 'missingRates' => $money->missing()],
        ]);
    }

    /** Société active ; un administrateur sans société choisie voit l'ensemble. */
    private function company(Request $request, EntityManagerInterface $em): ?Company
    {
        try {
            return $this->resolveCompanyOrThrow($request, $em);
        } catch (BadRequestHttpException) {
            return null;
        }
    }
}
