<?php

declare(strict_types=1);

namespace App\Modules\Accounting\UI\Controller;

use App\Controller\AbstractController;
use App\Modules\Accounting\Application\Reconciler;
use App\Modules\Accounting\Domain\Entity\JournalEntryLine;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * Écran de lettrage des comptes de tiers.
 *
 *   GET  /api/accounting/reconciliation/accounts   comptes lettrables, pièces ouvertes
 *   GET  /api/accounting/reconciliation?accountId=&partner=&state=open|reconciled|all
 *   POST /api/accounting/reconciliation            { lineIds: [...] } → { code }
 *   POST /api/accounting/reconciliation/{code}/undo
 *
 * Les à-nouveaux ne se lettrent pas : ils résument des lignes déjà en base,
 * qui restent les pièces à lettrer.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/accounting/reconciliation', name: 'accounting_reconciliation_')]
class ReconciliationController extends AbstractController
{
    private const LIMIT = 500;

    #[Route(path: '/accounts', name: 'accounts', methods: ['GET'])]
    public function accounts(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('view_journal_entries', 'accounting');
        $company = $this->company($request, $em);

        $rows = $em->getConnection()->fetchAllAssociative(<<<'SQL'
            SELECT a.id, a.code, a.name,
                   COUNT(l.id) FILTER (WHERE l.reconcile_code IS NULL) AS open_lines,
                   COALESCE(SUM(l.debit - l.credit) FILTER (WHERE l.reconcile_code IS NULL), 0) AS open_balance
            FROM acc_accounts a
            LEFT JOIN acc_journal_entry_lines l ON l.account_id = a.id
                AND EXISTS (SELECT 1 FROM acc_journal_entries e WHERE e.id = l.entry_id AND e.status = 'posted' AND (e.kind IS NULL OR e.kind <> 'opening'))
            WHERE a.company_id = :company AND a.reconcilable = true AND a.active = true
            GROUP BY a.id, a.code, a.name
            ORDER BY a.code
            SQL, ['company' => $company->getId()]);

        return $this->json(['data' => array_map(static fn (array $r) => [
            'id' => $r['id'],
            'code' => $r['code'],
            'name' => $r['name'],
            'label' => $r['code'].' — '.$r['name'],
            'openLines' => (int) $r['open_lines'],
            'openBalance' => round((float) $r['open_balance'], 2),
        ], $rows)]);
    }

    #[Route(name: 'lines', methods: ['GET'])]
    public function lines(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('view_journal_entries', 'accounting');
        $company = $this->company($request, $em);

        $accountId = (string) $request->query->get('accountId', '');
        if (!Uuid::isValid($accountId)) {
            throw new BadRequestHttpException($this->getTranslator()->trans('http_error.bad_request', [], 'errors'));
        }

        $params = ['company' => $company->getId(), 'account' => $accountId];
        $where = "e.company_id = :company AND l.account_id = :account AND e.status = 'posted' AND (e.kind IS NULL OR e.kind <> 'opening')";

        $state = (string) $request->query->get('state', 'open');
        if ('open' === $state) {
            $where .= ' AND l.reconcile_code IS NULL';
        } elseif ('reconciled' === $state) {
            $where .= ' AND l.reconcile_code IS NOT NULL';
        }
        $partner = trim((string) $request->query->get('partner', ''));
        if ('' !== $partner) {
            $where .= ' AND LOWER(l.partner) LIKE :partner';
            $params['partner'] = '%'.mb_strtolower(addcslashes($partner, '%_')).'%';
        }

        $limit = self::LIMIT;
        $rows = $em->getConnection()->fetchAllAssociative(<<<SQL
            SELECT l.id, e.entry_date AS date, e.reference, e.source_document, j.code AS journal,
                   COALESCE(NULLIF(l.label, ''), e.label) AS label, l.partner, l.debit, l.credit, l.reconcile_code
            FROM acc_journal_entry_lines l
            JOIN acc_journal_entries e ON e.id = l.entry_id
            LEFT JOIN acc_journals j ON j.id = e.journal_id
            WHERE {$where}
            ORDER BY l.partner NULLS LAST, e.entry_date, e.reference, l.position
            LIMIT {$limit}
            SQL, $params);

        $debit = 0.0;
        $credit = 0.0;
        $data = array_map(static function (array $r) use (&$debit, &$credit) {
            $debit += (float) $r['debit'];
            $credit += (float) $r['credit'];

            return [
                'id' => $r['id'],
                'date' => substr((string) $r['date'], 0, 10),
                'reference' => $r['reference'],
                'document' => $r['source_document'],
                'journal' => $r['journal'],
                'label' => $r['label'],
                'partner' => $r['partner'],
                'debit' => round((float) $r['debit'], 2),
                'credit' => round((float) $r['credit'], 2),
                'reconcileCode' => $r['reconcile_code'],
            ];
        }, $rows);

        return $this->json(['data' => $data, 'meta' => [
            'total' => count($data),
            'limit' => self::LIMIT,
            'debit' => round($debit, 2),
            'credit' => round($credit, 2),
            'balance' => round($debit - $credit, 2),
        ]]);
    }

    #[Route(name: 'reconcile', methods: ['POST'])]
    public function reconcile(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_reconciliation', 'accounting');
        $company = $this->company($request, $em);

        $data = json_decode((string) $request->getContent(), true) ?: [];
        $ids = array_values(array_unique(array_filter((array) ($data['lineIds'] ?? []), static fn ($id) => is_string($id) && Uuid::isValid($id))));

        $lines = [] === $ids ? [] : $em->createQueryBuilder()->select('l')->from(JournalEntryLine::class, 'l')->join('l.entry', 'e')
            ->where('l.id IN (:ids) AND e.company = :company AND (e.kind IS NULL OR e.kind <> :opening)')
            ->setParameter('ids', $ids)->setParameter('company', $company)->setParameter('opening', 'opening')
            ->getQuery()->getResult();

        if (count($lines) !== count($ids)) {
            return $this->refuse('accounting.reconcile.not_found');
        }
        if ($error = Reconciler::violation($lines)) {
            return $this->refuse($error);
        }

        $code = Reconciler::reconcile($em, $lines);
        $em->flush();

        return $this->json(['code' => $code, 'lines' => count($lines)]);
    }

    #[Route(path: '/{code}/undo', name: 'undo', requirements: ['code' => '[A-Z]{1,20}'], methods: ['POST'])]
    public function undo(string $code, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_reconciliation', 'accounting');

        $count = Reconciler::unreconcile($em, $this->company($request, $em), $code);
        if (0 === $count) {
            throw $this->createNotFoundException($this->getTranslator()->trans('http_error.not_found', ['%id%' => $code], 'errors'));
        }
        $em->flush();

        return $this->json(['code' => $code, 'lines' => $count]);
    }

    private function company(Request $request, EntityManagerInterface $em): \App\Entity\Company
    {
        try {
            return $this->resolveCompanyOrThrow($request, $em);
        } catch (BadRequestHttpException $e) {
            return $this->getUserOrThrow()->getDefaultCompany() ?? throw $e;
        }
    }

    private function refuse(string $key): Response
    {
        $message = $this->getTranslator()->trans($key, [], 'validators');

        return $this->json(['title' => $message, 'violations' => ['lineIds' => [$message]]], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
