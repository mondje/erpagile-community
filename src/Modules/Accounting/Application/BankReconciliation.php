<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Application;

use App\Modules\Accounting\Domain\Entity\Account;
use App\Modules\Accounting\Domain\Entity\BankAccount;
use App\Modules\Accounting\Domain\Entity\BankStatement;
use App\Modules\Accounting\Domain\Entity\BankStatementLine;
use App\Modules\Accounting\Domain\Entity\JournalEntryLine;
use App\Modules\Accounting\Domain\Enum\BankLineStatus;
use App\Modules\Accounting\Domain\Enum\BankStatementStatus;
use App\Modules\Accounting\Domain\Enum\EntryStatus;
use App\Modules\Accounting\Service\Poster;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Rapprochement bancaire : chaque mouvement d'un relevé est relié aux lignes
 * d'écriture du compte de la banque dont la somme est égale (un règlement,
 * plusieurs règlements remis ensemble…). Ce qui manque en comptabilité (frais
 * bancaires, agios, virement non saisi) s'enregistre depuis le relevé même.
 *
 * Les refus reviennent en clés de traduction (domaine validators).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class BankReconciliation
{
    private const EPSILON = 0.005;
    /** Écart de dates accepté pour un rapprochement automatique. */
    private const AUTO_DAYS = 10;
    /** Fenêtre des propositions de rapprochement manuel. */
    private const CANDIDATE_DAYS = 90;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Poster $poster,
    ) {
    }

    /** Solde comptable du compte bancaire (écritures validées, à-nouveaux et clôtures exclus comme dans le grand livre). */
    public function bookBalance(BankAccount $account, ?\DateTimeInterface $at = null): float
    {
        $ledger = $account->getLedgerAccount();
        if (null === $ledger) {
            return 0.0;
        }
        $qb = $this->em->createQueryBuilder()
            ->select('COALESCE(SUM(l.debit - l.credit), 0)')
            ->from(JournalEntryLine::class, 'l')->join('l.entry', 'e')
            ->where('l.account = :account AND e.status = :posted AND e.company = :company')
            ->andWhere("e.kind IS NULL OR e.kind NOT IN ('opening', 'closing')")
            ->setParameter('account', $ledger)->setParameter('posted', EntryStatus::POSTED)->setParameter('company', $account->getCompany());
        if (null !== $at) {
            $qb->andWhere('e.entryDate <= :at')->setParameter('at', $at->format('Y-m-d'));
        }

        return round((float) $qb->getQuery()->getSingleScalarResult(), 2);
    }

    /** Lignes d'écriture du compte bancaire pas encore rapprochées. */
    public function unreconciledCount(BankAccount $account): int
    {
        $ledger = $account->getLedgerAccount();
        if (null === $ledger) {
            return 0;
        }

        return (int) $this->openLines($account)->select('COUNT(l.id)')->getQuery()->getSingleScalarResult();
    }

    /**
     * Propositions pour une ligne de relevé : écritures non rapprochées du même
     * sens, montant égal d'abord, puis dates les plus proches.
     *
     * @return list<array<string, mixed>>
     */
    public function candidates(BankStatementLine $line, ?string $search = null): array
    {
        $account = $line->getStatement()?->getBankAccount();
        if (null === $account?->getLedgerAccount() || null === $line->getLineDate()) {
            return [];
        }
        $date = \DateTimeImmutable::createFromInterface($line->getLineDate());
        $qb = $this->openLines($account)->select('l', 'e')
            ->andWhere('e.entryDate BETWEEN :from AND :to')
            ->setParameter('from', $date->modify('-'.self::CANDIDATE_DAYS.' days')->format('Y-m-d'))
            ->setParameter('to', $date->modify('+'.self::CANDIDATE_DAYS.' days')->format('Y-m-d'));
        $qb->andWhere($line->getAmount() > 0 ? 'l.debit > 0' : 'l.credit > 0');
        if (null !== $search && '' !== trim($search)) {
            $qb->andWhere('LOWER(e.label) LIKE :q OR LOWER(l.label) LIKE :q OR LOWER(e.reference) LIKE :q OR LOWER(e.sourceDocument) LIKE :q OR LOWER(l.partner) LIKE :q')
                ->setParameter('q', '%'.mb_strtolower(trim($search)).'%');
        }

        $out = [];
        /** @var JournalEntryLine $entryLine */
        foreach ($qb->setMaxResults(300)->getQuery()->getResult() as $entryLine) {
            $amount = round($entryLine->getDebit() - $entryLine->getCredit(), 2);
            $days = (int) abs($date->diff(\DateTimeImmutable::createFromInterface($entryLine->getEntry()->getEntryDate()))->days);
            $out[] = [
                'id' => $entryLine->getId(),
                'entryId' => $entryLine->getEntry()->getId(),
                'reference' => $entryLine->getEntry()->getReference(),
                'sourceDocument' => $entryLine->getEntry()->getSourceDocument(),
                'date' => $entryLine->getEntry()->getEntryDate()->format('Y-m-d'),
                'label' => $entryLine->getLabel() ?: $entryLine->getEntry()->getLabel(),
                'partner' => $entryLine->getPartner(),
                'amount' => $amount,
                'exact' => abs($amount - $line->getAmount()) < self::EPSILON,
                'days' => $days,
                'mentioned' => self::mentions($line, $entryLine),
            ];
        }
        usort($out, static fn (array $a, array $b) => [!$a['exact'], !$a['mentioned'], $a['days'], abs($a['amount'])] <=> [!$b['exact'], !$b['mentioned'], $b['days'], abs($b['amount'])]);

        return array_slice($out, 0, 60);
    }

    /**
     * Rapprochement automatique : une seule écriture du même montant à moins de
     * dix jours, ou celle dont la référence figure dans le libellé de la banque.
     *
     * @return int lignes rapprochées
     */
    public function autoMatch(BankStatement $statement): int
    {
        if ($statement->isClosed()) {
            return 0;
        }
        $used = [];
        $matched = 0;
        foreach ($statement->getLines() as $line) {
            if (BankLineStatus::UNMATCHED !== $line->getStatus()) {
                continue;
            }
            $exact = array_values(array_filter(
                $this->candidates($line),
                static fn (array $c) => $c['exact'] && $c['days'] <= self::AUTO_DAYS && !isset($used[$c['id']]),
            ));
            $mentioned = array_values(array_filter($exact, static fn (array $c) => $c['mentioned']));
            $pick = 1 === count($mentioned) ? $mentioned[0] : (1 === count($exact) ? $exact[0] : null);
            if (null === $pick) {
                continue;
            }
            $entryLine = $this->em->getRepository(JournalEntryLine::class)->find($pick['id']);
            if (null !== $entryLine && null === $this->match($line, [$entryLine])) {
                $used[$pick['id']] = true;
                ++$matched;
            }
        }

        return $matched;
    }

    /**
     * @param list<JournalEntryLine> $entryLines
     */
    public function match(BankStatementLine $line, array $entryLines): ?string
    {
        $statement = $line->getStatement();
        $ledger = $statement?->getBankAccount()?->getLedgerAccount();
        if (null === $statement || $statement->isClosed()) {
            return 'accounting.bank.statement.closed';
        }
        if (BankLineStatus::UNMATCHED !== $line->getStatus()) {
            return 'accounting.bank.line.already_matched';
        }
        if ([] === $entryLines) {
            return 'accounting.bank.match.empty';
        }
        if (null === $ledger) {
            return 'accounting.bank.account.no_ledger';
        }
        $total = 0.0;
        foreach ($entryLines as $entryLine) {
            $entry = $entryLine->getEntry();
            if ($entryLine->getAccount()?->getId() !== $ledger->getId() || null === $entry || $entry->getCompany()?->getId() !== $statement->getCompany()?->getId()) {
                return 'accounting.bank.match.wrong_account';
            }
            if (EntryStatus::POSTED !== $entry->getStatus()) {
                return 'accounting.bank.match.not_posted';
            }
            if ($this->isMatched($entryLine)) {
                return 'accounting.bank.match.taken';
            }
            $total += $entryLine->getDebit() - $entryLine->getCredit();
        }
        if (abs(round($total, 2) - $line->getAmount()) >= self::EPSILON) {
            return 'accounting.bank.match.amount';
        }
        foreach ($entryLines as $entryLine) {
            $line->getMatchedLines()->add($entryLine);
        }
        $line->setStatus(BankLineStatus::MATCHED)->setMatchedAt(new \DateTime());

        return null;
    }

    public function unmatch(BankStatementLine $line): ?string
    {
        if ($line->getStatement()?->isClosed()) {
            return 'accounting.bank.statement.closed';
        }
        $line->getMatchedLines()->clear();
        $line->setStatus(BankLineStatus::UNMATCHED)->setMatchedAt(null);

        return null;
    }

    public function ignore(BankStatementLine $line, bool $ignored): ?string
    {
        if ($line->getStatement()?->isClosed()) {
            return 'accounting.bank.statement.closed';
        }
        if ($ignored && BankLineStatus::MATCHED === $line->getStatus()) {
            return 'accounting.bank.line.already_matched';
        }
        $line->setStatus($ignored ? BankLineStatus::IGNORED : BankLineStatus::UNMATCHED);

        return null;
    }

    /**
     * Enregistre en comptabilité un mouvement absent des écritures (frais,
     * agios, virement reçu non saisi) : écriture validée au journal de la
     * banque, aussitôt rapprochée.
     */
    public function createEntry(BankStatementLine $line, Account $counterpart, ?string $label = null): ?string
    {
        $statement = $line->getStatement();
        $bank = $statement?->getBankAccount();
        $ledger = $bank?->getLedgerAccount();
        if (null === $statement || $statement->isClosed()) {
            return 'accounting.bank.statement.closed';
        }
        if (BankLineStatus::UNMATCHED !== $line->getStatus()) {
            return 'accounting.bank.line.already_matched';
        }
        if (null === $ledger || null === $bank->getJournal()) {
            return 'accounting.bank.account.no_ledger';
        }
        if ($counterpart->getId() === $ledger->getId() || $counterpart->getCompany()?->getId() !== $statement->getCompany()?->getId()) {
            return 'accounting.bank.entry.counterpart';
        }

        $text = mb_substr(trim($label ?? '') ?: $line->getLabel(), 0, 255);
        $entry = $this->poster->newEntry($this->em, $statement->getCompany(), $bank->getJournal(), $line->getLineDate(), $text, $statement->getReference());
        $amount = abs($line->getAmount());
        $bankLine = (new JournalEntryLine())->setAccount($ledger)->setLabel($text)->setPartner($line->getPartner())
            ->setDebit($line->getAmount() > 0 ? $amount : 0.0)->setCredit($line->getAmount() < 0 ? $amount : 0.0);
        $other = (new JournalEntryLine())->setAccount($counterpart)->setLabel($text)->setPartner($line->getPartner())
            ->setDebit($line->getAmount() < 0 ? $amount : 0.0)->setCredit($line->getAmount() > 0 ? $amount : 0.0);
        $entry->addLine($bankLine)->addLine($other);
        if (null !== ($error = $this->poster->postEntry($entry))) {
            return $error;
        }
        $this->em->persist($entry);

        return $this->match($line, [$bankLine]);
    }

    public function close(BankStatement $statement): ?string
    {
        if ($statement->isClosed()) {
            return 'resource.invalid_transition';
        }
        if (0 === $statement->getLinesCount()) {
            return 'accounting.bank.statement.empty';
        }
        if ($statement->getUnmatchedCount() > 0) {
            return 'accounting.bank.statement.unmatched';
        }
        if (!$statement->isBalanced()) {
            return 'accounting.bank.statement.unbalanced';
        }
        $statement->setStatus(BankStatementStatus::CLOSED)->setClosedAt(new \DateTime());

        return null;
    }

    public function reopen(BankStatement $statement): ?string
    {
        if (!$statement->isClosed()) {
            return 'resource.invalid_transition';
        }
        $statement->setStatus(BankStatementStatus::OPEN)->setClosedAt(null);

        return null;
    }

    /** Solde de fin du dernier relevé du compte (départ du suivant). */
    public function lastClosing(BankAccount $account, ?BankStatement $except = null): ?float
    {
        $qb = $this->em->createQueryBuilder()->select('s')->from(BankStatement::class, 's')
            ->where('s.bankAccount = :account')->setParameter('account', $account)
            ->orderBy('s.statementDate', 'DESC')->addOrderBy('s.createdAt', 'DESC')->setMaxResults(1);
        if (null !== $except?->getId()) {
            $qb->andWhere('s.id <> :except')->setParameter('except', $except->getId());
        }
        $last = $qb->getQuery()->getOneOrNullResult();

        return $last instanceof BankStatement ? $last->getClosingBalance() : null;
    }

    private function isMatched(JournalEntryLine $entryLine): bool
    {
        return (int) $this->em->createQueryBuilder()->select('COUNT(b.id)')->from(BankStatementLine::class, 'b')
            ->join('b.matchedLines', 'm')->where('m.id = :id')->setParameter('id', $entryLine->getId())
            ->getQuery()->getSingleScalarResult() > 0;
    }

    private function openLines(BankAccount $account): \Doctrine\ORM\QueryBuilder
    {
        return $this->em->createQueryBuilder()->from(JournalEntryLine::class, 'l')->join('l.entry', 'e')
            ->where('l.account = :account AND e.status = :posted AND e.company = :company')
            ->andWhere("e.kind IS NULL OR e.kind NOT IN ('opening', 'closing')")
            ->andWhere('l.id NOT IN (SELECT m2.id FROM '.BankStatementLine::class.' b2 JOIN b2.matchedLines m2)')
            ->setParameter('account', $account->getLedgerAccount())->setParameter('posted', EntryStatus::POSTED)->setParameter('company', $account->getCompany());
    }

    /** La référence de l'écriture (pièce, numéro) figure-t-elle dans le libellé ou la référence de la banque ? */
    private static function mentions(BankStatementLine $line, JournalEntryLine $entryLine): bool
    {
        $haystack = mb_strtolower($line->getLabel().' '.$line->getReference());
        foreach ([$entryLine->getEntry()?->getReference(), $entryLine->getEntry()?->getSourceDocument(), $line->getReference()] as $i => $needle) {
            $needle = mb_strtolower(trim((string) $needle));
            if (2 === $i) {
                // Référence de la banque citée par l'écriture.
                if ('' !== $needle && mb_strlen($needle) >= 4 && str_contains(mb_strtolower($entryLine->getEntry()?->getLabel().' '.$entryLine->getLabel().' '.$entryLine->getEntry()?->getSourceDocument()), $needle)) {
                    return true;
                }
                continue;
            }
            if ('' !== $needle && mb_strlen($needle) >= 4 && str_contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }
}
