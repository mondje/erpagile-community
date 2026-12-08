<?php

declare(strict_types=1);

namespace App\Modules\Accounting\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Modules\Accounting\Application\BankReconciliation;
use App\Modules\Accounting\Domain\Entity\BankAccount;
use App\Modules\Accounting\Domain\Entity\BankStatement;
use App\Modules\Accounting\Domain\Entity\Journal;
use App\Modules\Accounting\Domain\Enum\JournalType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Comptes bancaires et de monnaie électronique ; trésorerie (solde comptable,
 * solde du dernier relevé, ce qui reste à rapprocher).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/accounting/bank-accounts', name: 'accounting_bank_accounts_')]
class BankAccountController extends ResourceController
{
    public function __construct(private readonly BankReconciliation $bank)
    {
    }

    protected static function entityClass(): string
    {
        return BankAccount::class;
    }

    protected static function moduleCode(): string
    {
        return 'accounting';
    }

    protected static function permissionResource(): string
    {
        return 'bank_accounts';
    }

    protected static function relations(): array
    {
        return ['journal' => Journal::class];
    }

    protected static function searchFields(): array
    {
        return ['name', 'bankName', 'accountNumber'];
    }

    protected static function sortFields(): array
    {
        return ['name', 'bankName', 'createdAt'];
    }

    protected static function filters(): array
    {
        return ['active' => ['active']];
    }

    protected static function defaultSort(): array
    {
        return ['name', 'ASC'];
    }

    protected function check(object $entity, EntityManagerInterface $em, bool $creating): array
    {
        /** @var BankAccount $entity */
        $journal = $entity->getJournal();
        if (null !== $journal && !in_array($journal->getType(), [JournalType::BANK, JournalType::CASH], true)) {
            return ['journalId' => ['accounting.bank.account.journal_type']];
        }
        if (null !== $journal && null === $journal->getDefaultAccount()) {
            return ['journalId' => ['accounting.bank.account.no_ledger']];
        }

        return [];
    }

    /**
     * Trésorerie : par compte actif, solde comptable, solde et date du dernier
     * relevé, lignes de relevé et écritures restant à rapprocher.
     */
    #[Route(path: '/treasury', name: 'treasury', methods: ['GET'], priority: 10)]
    public function treasury(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('view_bank_accounts', 'accounting');
        $company = $this->currentCompany($request, $em);
        $accounts = $em->getRepository(BankAccount::class)->findBy(['company' => $company, 'active' => true], ['name' => 'ASC']);

        $rows = [];
        $total = 0.0;
        foreach ($accounts as $account) {
            /** @var BankStatement|null $last */
            $last = $em->createQueryBuilder()->select('s')->from(BankStatement::class, 's')->where('s.bankAccount = :a')->setParameter('a', $account)
                ->orderBy('s.statementDate', 'DESC')->addOrderBy('s.createdAt', 'DESC')->setMaxResults(1)->getQuery()->getOneOrNullResult();
            $unmatched = (int) $em->createQuery('SELECT COUNT(l.id) FROM '.\App\Modules\Accounting\Domain\Entity\BankStatementLine::class." l JOIN l.statement s WHERE s.bankAccount = :a AND l.status = 'unmatched'")
                ->setParameter('a', $account)->getSingleScalarResult();
            $book = $this->bank->bookBalance($account);
            $total += $book;
            $rows[] = [
                'id' => $account->getId(),
                'name' => $account->getName(),
                'bankName' => $account->getBankName(),
                'currency' => $account->getCurrency(),
                'ledgerAccount' => $account->getLedgerAccountLabel(),
                'bookBalance' => $book,
                'statementBalance' => $last?->getClosingBalance(),
                'statementDate' => $last?->getStatementDate()?->format('Y-m-d'),
                'statementId' => $last?->getId(),
                'bookAtStatement' => null !== $last ? $this->bank->bookBalance($account, $last->getStatementDate()) : null,
                'unmatchedLines' => $unmatched,
                'unreconciledEntries' => $this->bank->unreconciledCount($account),
            ];
        }

        return $this->json(['data' => $rows, 'total' => round($total, 2), 'currency' => $company?->getCurrency()]);
    }
}
