<?php

declare(strict_types=1);

namespace App\Modules\Accounting\UI\Controller;

use App\Controller\AbstractController;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Balance générale : cumul débit / crédit et solde par compte, sur les
 * écritures validées d'une période, avant écriture de clôture.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/accounting/balance', name: 'accounting_balance_')]
class ReportController extends AbstractController
{
    #[Route(name: 'list', methods: ['GET'])]
    public function balance(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('view_journal_entries', 'accounting');

        try {
            $company = $this->resolveCompanyOrThrow($request, $em);
        } catch (BadRequestHttpException) {
            $company = $this->getUserOrThrow()->getDefaultCompany();
        }

        $params = ['company' => $company?->getId()];
        $where = 'e.status = \'posted\' AND e.company_id = :company';
        foreach (['from' => '>=', 'to' => '<='] as $key => $op) {
            if ($value = $request->query->get($key)) {
                $where .= sprintf(' AND e.entry_date %s :%s', $op, $key);
                $params[$key] = (string) $value;
            }
        }

        // Balance avant clôture : l'écriture de clôture solderait les comptes
        // de résultat. Les à-nouveaux ne comptent que pour une balance qui
        // commence le jour où ils sont passés (ouverture de l'exercice).
        $where .= " AND (e.kind IS NULL OR e.kind <> 'closing')";
        $where .= isset($params['from']) ? " AND (e.kind IS NULL OR e.kind <> 'opening' OR e.entry_date = :from)" : " AND (e.kind IS NULL OR e.kind <> 'opening')";

        $search = trim((string) ($request->query->get('q') ?? ''));
        if ('' !== $search) {
            $where .= ' AND (a.code LIKE :q OR LOWER(a.name) LIKE :q)';
            $params['q'] = '%'.mb_strtolower($search).'%';
        }

        $rows = $em->getConnection()->fetchAllAssociative(<<<SQL
            SELECT a.id, a.code, a.name, a.type, SUM(l.debit) AS debit, SUM(l.credit) AS credit
            FROM acc_journal_entry_lines l
            JOIN acc_journal_entries e ON e.id = l.entry_id
            JOIN acc_accounts a ON a.id = l.account_id
            WHERE {$where}
            GROUP BY a.id, a.code, a.name, a.type
            ORDER BY a.code
            SQL, $params);

        $data = array_map(static fn (array $r) => [
            'id' => $r['id'],
            'code' => $r['code'],
            'name' => $r['name'],
            'type' => $r['type'],
            'debit' => round((float) $r['debit'], 2),
            'credit' => round((float) $r['credit'], 2),
            'balance' => round((float) $r['debit'] - (float) $r['credit'], 2),
        ], $rows);

        return $this->json([
            'data' => $data,
            'meta' => ['total' => count($data), 'page' => 1, 'limit' => max(1, count($data)), 'pages' => 1],
            'totals' => [
                'debit' => round(array_sum(array_column($data, 'debit')), 2),
                'credit' => round(array_sum(array_column($data, 'credit')), 2),
                'accounts' => count($data),
            ],
        ]);
    }
}
