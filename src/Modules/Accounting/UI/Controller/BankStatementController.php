<?php

declare(strict_types=1);

namespace App\Modules\Accounting\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Core\Crud\Sequence;
use App\Modules\Accounting\Application\BankReconciliation;
use App\Modules\Accounting\Application\StatementImport;
use App\Modules\Accounting\Domain\Entity\Account;
use App\Modules\Accounting\Domain\Entity\BankAccount;
use App\Modules\Accounting\Domain\Entity\BankStatement;
use App\Modules\Accounting\Domain\Entity\BankStatementLine;
use App\Modules\Accounting\Domain\Entity\JournalEntryLine;
use App\Modules\Accounting\Domain\Enum\BankLineStatus;
use App\Modules\Accounting\Domain\Enum\BankStatementStatus;
use App\Routing\RouteRequirements;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Relevés bancaires : saisie ou import (OFX, CSV, Excel), rapprochement avec
 * les écritures du compte de la banque, clôture quand tout est rapproché.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/accounting/bank-statements', name: 'accounting_bank_statements_')]
class BankStatementController extends ResourceController
{
    private bool $openingGiven = false;

    public function __construct(private readonly BankReconciliation $bank)
    {
    }

    protected static function entityClass(): string
    {
        return BankStatement::class;
    }

    protected static function moduleCode(): string
    {
        return 'accounting';
    }

    protected static function permissionResource(): string
    {
        return 'bank_statements';
    }

    protected static function relations(): array
    {
        return ['bankAccount' => BankAccount::class];
    }

    protected static function enums(): array
    {
        return [];
    }

    protected static function dates(): array
    {
        return ['periodStart', 'statementDate'];
    }

    protected static function readOnlyFields(): array
    {
        return ['reference', 'status', 'closedAt', 'movements', 'computedClosing', 'difference', 'linesCount', 'unmatchedCount', 'progress', 'lineList'];
    }

    protected static function searchFields(): array
    {
        return ['reference'];
    }

    protected static function sortFields(): array
    {
        return ['statementDate', 'reference', 'createdAt'];
    }

    protected static function filters(): array
    {
        return [
            'status' => ['status'],
            'bankAccountId' => ['bankAccount', 'ref'],
            'from' => ['statementDate', 'gte'],
            'to' => ['statementDate', 'lte'],
        ];
    }

    protected static function defaultSort(): array
    {
        return ['statementDate', 'DESC'];
    }

    protected static function lineSpec(): ?array
    {
        return ['class' => BankStatementLine::class, 'parent' => 'statement', 'collection' => 'lines', 'dates' => ['lineDate'], 'readOnly' => ['status', 'matchedAt', 'matches', 'externalId', 'statementId']];
    }

    protected function lineLock(object $parent): ?string
    {
        /* @var BankStatement $parent */
        return $parent->isClosed() ? 'accounting.bank.statement.closed' : null;
    }

    protected function customizeList(QueryBuilder $qb, Request $request): void
    {
        if ($request->query->getBoolean('open')) {
            $qb->andWhere($qb->getRootAliases()[0].'.status = :openStatus')->setParameter('openStatus', BankStatementStatus::OPEN);
        }
    }

    protected function prepare(object $entity, array $data, EntityManagerInterface $em, bool $creating): void
    {
        /* @var BankStatement $entity */
        if ($creating) {
            $entity->setReference(Sequence::next($em, BankStatement::class, 'reference', $entity->getCompany(), 'RB'));
            // Solde de départ = solde de fin du relevé précédent, sauf s'il est saisi.
            if (!array_key_exists('openingBalance', $data) && null !== $entity->getBankAccount()) {
                $entity->setOpeningBalance($this->bank->lastClosing($entity->getBankAccount()) ?? 0.0);
            }
        }
    }

    protected function check(object $entity, EntityManagerInterface $em, bool $creating): array
    {
        /** @var BankStatement $entity */
        if (!$creating && $entity->isClosed()) {
            return ['status' => ['accounting.bank.statement.closed']];
        }
        if (null !== $entity->getPeriodStart() && null !== $entity->getStatementDate() && $entity->getPeriodStart() > $entity->getStatementDate()) {
            return ['periodStart' => ['accounting.bank.statement.period']];
        }

        return [];
    }

    #[Route(path: '/{id}', name: 'delete', requirements: ['id' => RouteRequirements::UUID], methods: ['DELETE'])]
    public function delete(string $id, Request $request, EntityManagerInterface $em): Response
    {
        /** @var BankStatement $statement */
        $statement = $this->findOr404($id, $request, $em);
        if ($statement->isClosed() || $statement->getLines()->exists(static fn ($i, BankStatementLine $l) => BankLineStatus::MATCHED === $l->getStatus())) {
            $message = $this->getTranslator()->trans('accounting.bank.statement.delete_matched', [], 'validators');

            return $this->json(['title' => $message, 'violations' => ['status' => [$message]]], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return parent::delete($id, $request, $em);
    }

    /** Écran de rapprochement : relevé, lignes et leurs rapprochements, solde comptable. */
    #[Route(path: '/{id}/reconciliation', name: 'reconciliation', requirements: ['id' => RouteRequirements::UUID], methods: ['GET'])]
    public function reconciliation(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('view_bank_statements', 'accounting');
        /** @var BankStatement $statement */
        $statement = $this->findOr404($id, $request, $em);
        $account = $statement->getBankAccount();

        return $this->json([
            'statement' => $statement,
            'bookBalance' => null !== $account ? $this->bank->bookBalance($account, $statement->getStatementDate()) : null,
            'unreconciledEntries' => null !== $account ? $this->bank->unreconciledCount($account) : 0,
            'canEdit' => $this->isGranted('edit_bank_statements', 'accounting'),
            'canPost' => $this->isGranted('post_journal_entries', 'accounting'),
            'canClose' => $this->isGranted('validate_bank_statements', 'accounting'),
        ], context: ['groups' => ['summary', 'details']]);
    }

    /** Import d'un relevé téléchargé : OFX, CSV ou Excel ; les lignes déjà présentes sur ce compte ne sont pas reprises. */
    #[Route(path: '/{id}/import', name: 'import', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function importFile(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_bank_statements', 'accounting');
        /** @var BankStatement $statement */
        $statement = $this->findOr404($id, $request, $em);
        if ($statement->isClosed()) {
            return $this->refuse('accounting.bank.statement.closed');
        }
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile || !$file->isValid()) {
            return $this->refuse('import.file.missing');
        }
        try {
            $read = StatementImport::read($file->getPathname(), $file->getClientOriginalName());
        } catch (\InvalidArgumentException $e) {
            return $this->refuse($e->getMessage(), ['%max%' => \App\Core\Import\SpreadsheetReader::MAX_ROWS]);
        }

        // Lignes déjà importées sur ce compte (tous relevés confondus).
        $known = array_flip(array_column($em->createQuery('SELECT l.externalId FROM '.BankStatementLine::class.' l JOIN l.statement s WHERE s.bankAccount = :a AND l.externalId IS NOT NULL')
            ->setParameter('a', $statement->getBankAccount())->getScalarResult(), 'externalId'));
        $added = 0;
        $skipped = 0;
        $first = null;
        $lastDate = null;
        foreach ($read['lines'] as $data) {
            if (isset($known[$data['externalId']])) {
                ++$skipped;
                continue;
            }
            $line = (new BankStatementLine())->setLineDate(new \DateTime($data['date']))->setLabel($data['label'])
                ->setReference($data['reference'])->setPartner($data['partner'])->setAmount($data['amount'])->setExternalId($data['externalId']);
            $statement->addLine($line);
            $em->persist($line);
            $known[$data['externalId']] = true;
            ++$added;
            $first = null === $first || $data['date'] < $first ? $data['date'] : $first;
            $lastDate = null === $lastDate || $data['date'] > $lastDate ? $data['date'] : $lastDate;
        }
        // Période et solde de fin repris du fichier quand le relevé ne les a pas encore.
        if (null !== $first && null === $statement->getPeriodStart()) {
            $statement->setPeriodStart(new \DateTime($first));
        }
        if (null !== $lastDate && (null === $statement->getStatementDate() || $statement->getStatementDate()->format('Y-m-d') < $lastDate)) {
            $statement->setStatementDate(new \DateTime($lastDate));
        }
        if (null !== $read['closingBalance'] && abs($statement->getClosingBalance()) < 0.005) {
            $statement->setClosingBalance($read['closingBalance']);
        } elseif (abs($statement->getClosingBalance()) < 0.005 && $added > 0) {
            $statement->setClosingBalance($statement->getComputedClosing());
        }
        $em->flush();
        $matched = $request->query->getBoolean('match', true) ? $this->bank->autoMatch($statement) : 0;
        $em->flush();

        $translator = $this->getTranslator();
        $errors = array_map(static fn (array $e) => ['row' => $e['row'], 'message' => $translator->trans($e['message'], ['%value%' => $e['value'] ?? ''], 'validators')], $read['errors']);

        return $this->json([
            'added' => $added,
            'skipped' => $skipped,
            'matched' => $matched,
            'errors' => $errors,
            'message' => $translator->trans('accounting.bank.import.done', ['%added%' => $added, '%skipped%' => $skipped, '%matched%' => $matched], 'validators'),
            'statement' => $statement,
        ], context: ['groups' => ['summary', 'details']]);
    }

    #[Route(path: '/{id}/auto-match', name: 'auto_match', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function autoMatch(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_bank_statements', 'accounting');
        /** @var BankStatement $statement */
        $statement = $this->findOr404($id, $request, $em);
        if ($statement->isClosed()) {
            return $this->refuse('accounting.bank.statement.closed');
        }
        $matched = $this->bank->autoMatch($statement);
        $em->flush();

        return $this->json([
            'matched' => $matched,
            'message' => $this->getTranslator()->trans('accounting.bank.auto.done', ['%count%' => $matched], 'validators'),
            'statement' => $statement,
        ], context: ['groups' => ['summary', 'details']]);
    }

    #[Route(path: '/{id}/close', name: 'close', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function close(string $id, Request $request, EntityManagerInterface $em): Response
    {
        return $this->transition($id, $request, $em, fn (BankStatement $s) => $this->bank->close($s), permission: 'validate_bank_statements');
    }

    #[Route(path: '/{id}/reopen', name: 'reopen', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function reopen(string $id, Request $request, EntityManagerInterface $em): Response
    {
        return $this->transition($id, $request, $em, fn (BankStatement $s) => $this->bank->reopen($s), permission: 'validate_bank_statements');
    }

    #[Route(path: '/lines/{lineId}/candidates', name: 'line_candidates', requirements: ['lineId' => RouteRequirements::UUID], methods: ['GET'])]
    public function candidates(string $lineId, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('view_bank_statements', 'accounting');
        $line = $this->line($lineId, $request, $em);

        return $this->json(['data' => $this->bank->candidates($line, $request->query->get('q'))]);
    }

    #[Route(path: '/lines/{lineId}/match', name: 'line_match', requirements: ['lineId' => RouteRequirements::UUID], methods: ['POST'])]
    public function match(string $lineId, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_bank_statements', 'accounting');
        $line = $this->line($lineId, $request, $em);
        $ids = array_values(array_filter((array) ($this->payload($request)['entryLineIds'] ?? []), 'is_string'));
        $entryLines = [];
        foreach (array_unique($ids) as $id) {
            $entryLine = \Symfony\Component\Uid\Uuid::isValid($id) ? $em->getRepository(JournalEntryLine::class)->find($id) : null;
            if (null === $entryLine) {
                return $this->refuse('accounting.bank.match.wrong_account');
            }
            $entryLines[] = $entryLine;
        }

        return $this->apply($line, $this->bank->match($line, $entryLines), $em);
    }

    #[Route(path: '/lines/{lineId}/unmatch', name: 'line_unmatch', requirements: ['lineId' => RouteRequirements::UUID], methods: ['POST'])]
    public function unmatch(string $lineId, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_bank_statements', 'accounting');
        $line = $this->line($lineId, $request, $em);

        return $this->apply($line, $this->bank->unmatch($line), $em);
    }

    #[Route(path: '/lines/{lineId}/ignore', name: 'line_ignore', requirements: ['lineId' => RouteRequirements::UUID], methods: ['POST'])]
    public function ignore(string $lineId, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_bank_statements', 'accounting');
        $line = $this->line($lineId, $request, $em);
        $ignored = (bool) ($this->payload($request)['ignored'] ?? true);

        return $this->apply($line, $this->bank->ignore($line, $ignored), $em);
    }

    /** Écriture du mouvement (frais, agios, virement non saisi), validée et rapprochée. */
    #[Route(path: '/lines/{lineId}/create-entry', name: 'line_create_entry', requirements: ['lineId' => RouteRequirements::UUID], methods: ['POST'])]
    public function createEntry(string $lineId, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_bank_statements', 'accounting');
        $this->denyAccessUnlessGranted('post_journal_entries', 'accounting');
        $line = $this->line($lineId, $request, $em);
        $data = $this->payload($request);
        $accountId = $data['accountId'] ?? null;
        $account = is_string($accountId) && \Symfony\Component\Uid\Uuid::isValid($accountId) ? $em->getRepository(Account::class)->find($accountId) : null;
        if (null === $account) {
            return $this->refuse('accounting.bank.entry.counterpart');
        }

        return $this->apply($line, $this->bank->createEntry($line, $account, is_string($data['label'] ?? null) ? $data['label'] : null), $em);
    }

    private function line(string $lineId, Request $request, EntityManagerInterface $em): BankStatementLine
    {
        $line = $em->getRepository(BankStatementLine::class)->find($lineId);
        if (!$line instanceof BankStatementLine || null === $line->getStatement()) {
            throw $this->createNotFoundException($this->getTranslator()->trans('http_error.not_found', ['%id%' => $lineId], 'errors'));
        }
        // Contrôle de société par le relevé.
        $this->findOr404((string) $line->getStatement()->getId(), $request, $em);

        return $line;
    }

    private function apply(BankStatementLine $line, ?string $error, EntityManagerInterface $em): Response
    {
        if (null !== $error) {
            return $this->refuse($error);
        }
        $em->flush();

        return $this->json(['line' => $line, 'statement' => $line->getStatement()], context: ['groups' => ['summary', 'details']]);
    }

    private function refuse(string $key, array $parameters = []): Response
    {
        $message = $this->getTranslator()->trans($key, $parameters, 'validators');

        return $this->json(['title' => $message, 'violations' => ['status' => [$message]]], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
