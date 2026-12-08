<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Application;

use App\Core\Localization\Localization;
use App\Entity\Company;
use App\Modules\Accounting\Domain\Entity\Account;
use App\Modules\Accounting\Domain\Entity\FiscalYear;
use App\Modules\Accounting\Domain\Entity\Journal;
use App\Modules\Accounting\Domain\Entity\JournalEntry;
use App\Modules\Accounting\Domain\Entity\JournalEntryLine;
use App\Modules\Accounting\Domain\Enum\EntryStatus;
use App\Modules\Accounting\Domain\Enum\FiscalYearStatus;
use App\Modules\Accounting\Domain\Enum\JournalType;
use App\Modules\Accounting\Service\Poster;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Clôture d'un exercice.
 *
 * 1. Contrôles : exercice terminé, exercices antérieurs clôturés, aucune
 *    écriture en brouillon sur la période.
 * 2. Écriture de clôture, datée du dernier jour : les comptes de résultat sont
 *    soldés ; le résultat de l'exercice va au compte de résultat (bénéfice ou
 *    perte), celui d'un historique antérieur au premier exercice déclaré au
 *    report à nouveau.
 * 3. À-nouveaux, datés du premier jour de l'exercice suivant : les soldes des
 *    comptes de bilan, par tiers pour les comptes lettrables.
 * 4. L'exercice est figé et l'exercice suivant ouvert s'il n'existe pas.
 *
 * Les états financiers lisent tout l'historique : ils ignorent les à-nouveaux
 * (qui le résument), et le compte de résultat ignore l'écriture de clôture.
 *
 * Les comptes et journaux viennent du référentiel du pays (rôles
 * `result_profit`, `result_loss`, `retained_earnings`, `retained_losses` ;
 * clé `year_end`).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class YearEndClosing
{
    public const ALREADY_CLOSED = 'accounting.fiscal_year.already_closed';
    public const NOT_ENDED = 'accounting.fiscal_year.not_ended';
    public const PREVIOUS_OPEN = 'accounting.fiscal_year.previous_open';
    public const DRAFTS = 'accounting.fiscal_year.drafts';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Poster $poster,
    ) {
    }

    /** Pourquoi l'exercice ne peut pas être clôturé, ou null. */
    public function violation(FiscalYear $year): ?string
    {
        if ($year->isClosed()) {
            return self::ALREADY_CLOSED;
        }
        if ($year->getEndDate()->format('Y-m-d') >= (new \DateTimeImmutable('today'))->format('Y-m-d')) {
            return self::NOT_ENDED;
        }

        $earlierOpen = $this->em->createQueryBuilder()->select('COUNT(f.id)')->from(FiscalYear::class, 'f')
            ->where('f.company = :company AND f.status = :open AND f.endDate < :start')
            ->setParameter('company', $year->getCompany())->setParameter('open', FiscalYearStatus::OPEN)->setParameter('start', $year->getStartDate()->format('Y-m-d'))
            ->getQuery()->getSingleScalarResult();
        if ((int) $earlierOpen > 0) {
            return self::PREVIOUS_OPEN;
        }

        $drafts = $this->em->createQueryBuilder()->select('COUNT(e.id)')->from(JournalEntry::class, 'e')
            ->where('e.company = :company AND e.status = :draft AND e.entryDate <= :end')
            ->setParameter('company', $year->getCompany())->setParameter('draft', EntryStatus::DRAFT)->setParameter('end', $year->getEndDate()->format('Y-m-d'))
            ->getQuery()->getSingleScalarResult();

        return (int) $drafts > 0 ? self::DRAFTS : null;
    }

    /** Clôture l'exercice. Renvoie une clé d'erreur, ou null. Ne flushe pas. */
    public function close(FiscalYear $year): ?string
    {
        if ($error = $this->violation($year)) {
            return $error;
        }

        $company = $year->getCompany();
        $start = $year->getStartDate()->format('Y-m-d');
        $end = $year->getEndDate()->format('Y-m-d');
        $language = Localization::language($company);
        [$closingJournal, $openingJournal] = $this->journals($company);

        $balances = $this->balances($company, $start, $end);

        // ── Écriture de clôture ─────────────────────────────────────────
        $closing = $this->poster->newEntry($this->em, $company, $closingJournal, $year->getEndDate(),
            (string) Localization::text(['fr' => 'Clôture de l\'exercice '.$year->getName(), 'en' => 'Closing of fiscal year '.$year->getName()], $language));
        $closing->setKind(JournalEntry::KIND_CLOSING);

        $current = 0.0;   // résultat de l'exercice (produits − charges)
        $prior = 0.0;     // résultat d'un historique non clôturé
        foreach ($balances as $row) {
            if (!$row['result']) {
                continue;
            }
            $current -= $row['current'];
            $prior -= $row['prior'];
            if (abs($row['total']) >= 0.005) {
                $closing->addLine($this->line($row['account'], -$row['total'], null));
            }
        }

        foreach ([[round($current, 2), 'result_profit', 'result_loss'], [round($prior, 2), 'retained_earnings', 'retained_losses']] as [$amount, $profitRole, $lossRole]) {
            if (abs($amount) >= 0.005) {
                $account = ChartOfAccounts::ensure($this->em, $company, $amount > 0 ? $profitRole : $lossRole);
                $closing->addLine($this->line($account, -$amount, null));
            }
        }

        if (!$closing->getLines()->isEmpty()) {
            if ($error = $this->poster->postEntry($closing, yearEnd: true)) {
                return $error;
            }
            $this->em->persist($closing);
            $year->setClosingEntry($closing);
        }

        // ── À-nouveaux ──────────────────────────────────────────────────
        $carried = [];
        foreach ($balances as $row) {
            if ($row['result']) {
                continue;
            }
            if ($row['account']->isReconcilable()) {
                foreach ($row['partners'] as $partner => $amount) {
                    $carried[] = [$row['account'], $amount, '' === $partner ? null : $partner];
                }
            } else {
                $carried[] = [$row['account'], $row['total'], null];
            }
        }
        // Lignes de bilan de l'écriture de clôture (résultat, report à nouveau).
        foreach ($closing->getLines() as $line) {
            if (!$this->isResult($line->getAccount())) {
                $carried[] = [$line->getAccount(), $line->getDebit() - $line->getCredit(), null];
            }
        }
        $carried = $this->merge($carried);

        if ([] !== $carried) {
            $nextStart = (new \DateTime($end))->modify('+1 day');
            $opening = $this->poster->newEntry($this->em, $company, $openingJournal, $nextStart,
                (string) Localization::text(['fr' => 'À-nouveaux de l\'exercice '.$year->getName(), 'en' => 'Opening balances from fiscal year '.$year->getName()], $language));
            $opening->setKind(JournalEntry::KIND_OPENING);
            foreach ($carried as [$account, $amount, $partner]) {
                $opening->addLine($this->line($account, $amount, $partner));
            }
            if ($error = $this->poster->postEntry($opening, yearEnd: true)) {
                return $error;
            }
            $this->em->persist($opening);
            $year->setOpeningEntry($opening);
        }

        $year->setStatus(FiscalYearStatus::CLOSED)->setClosedAt(new \DateTime())->setLockedUntil($year->getEndDate());
        FiscalYears::ensure($this->em, $company, (new \DateTimeImmutable($end))->modify('+1 day'));

        return null;
    }

    /**
     * Soldes (débit − crédit) cumulés jusqu'à la fin de l'exercice, à-nouveaux
     * exclus, par compte : avant l'exercice, pendant, total, et par tiers.
     *
     * @return list<array{account: Account, result: bool, prior: float, current: float, total: float, partners: array<string, float>}>
     */
    private function balances(?Company $company, string $start, string $end): array
    {
        $rows = $this->em->getConnection()->fetchAllAssociative(<<<'SQL'
            SELECT l.account_id, COALESCE(l.partner, '') AS partner,
                   SUM(CASE WHEN e.entry_date < :start THEN l.debit - l.credit ELSE 0 END) AS prior,
                   SUM(CASE WHEN e.entry_date >= :start THEN l.debit - l.credit ELSE 0 END) AS current
            FROM acc_journal_entry_lines l
            JOIN acc_journal_entries e ON e.id = l.entry_id
            WHERE e.company_id = :company AND e.status = 'posted' AND e.entry_date <= :end
              AND (e.kind IS NULL OR e.kind <> 'opening')
            GROUP BY l.account_id, COALESCE(l.partner, '')
            SQL, ['company' => $company?->getId(), 'start' => $start, 'end' => $end]);

        $out = [];
        foreach ($rows as $row) {
            $id = (string) $row['account_id'];
            if (!isset($out[$id])) {
                $account = $this->em->getRepository(Account::class)->find($id);
                $out[$id] = ['account' => $account, 'result' => $this->isResult($account), 'prior' => 0.0, 'current' => 0.0, 'total' => 0.0, 'partners' => []];
            }
            $prior = (float) $row['prior'];
            $current = (float) $row['current'];
            $out[$id]['prior'] += $prior;
            $out[$id]['current'] += $current;
            $out[$id]['total'] += $prior + $current;
            $out[$id]['partners'][(string) $row['partner']] = ($out[$id]['partners'][(string) $row['partner']] ?? 0.0) + $prior + $current;
        }

        foreach ($out as &$row) {
            $row['prior'] = round($row['prior'], 2);
            $row['current'] = round($row['current'], 2);
            $row['total'] = round($row['total'], 2);
            $row['partners'] = array_map(static fn (float $v) => round($v, 2), $row['partners']);
        }

        usort($out, static fn (array $a, array $b) => strcmp($a['account']->getCode(), $b['account']->getCode()));

        return $out;
    }

    /**
     * Regroupe par compte et tiers, sans les soldes nuls.
     *
     * @param list<array{0: Account, 1: float, 2: ?string}> $carried
     *
     * @return list<array{0: Account, 1: float, 2: ?string}>
     */
    private function merge(array $carried): array
    {
        $merged = [];
        foreach ($carried as [$account, $amount, $partner]) {
            $key = $account->getCode()."\0".($partner ?? '');
            $merged[$key] ??= [$account, 0.0, $partner];
            $merged[$key][1] += $amount;
        }
        ksort($merged);

        return array_values(array_filter(
            array_map(static fn (array $c) => [$c[0], round($c[1], 2), $c[2]], $merged),
            static fn (array $c) => abs($c[1]) >= 0.005,
        ));
    }

    private function isResult(?Account $account): bool
    {
        return null !== $account && in_array($account->getType()->value, ['income', 'expense'], true);
    }

    /** Ligne au débit si le montant est positif, au crédit sinon. */
    private function line(Account $account, float $amount, ?string $partner): JournalEntryLine
    {
        return (new JournalEntryLine())
            ->setAccount($account)
            ->setPartner($partner)
            ->setDebit($amount > 0 ? round($amount, 2) : 0.0)
            ->setCredit($amount < 0 ? round(-$amount, 2) : 0.0);
    }

    /** @return array{0: Journal, 1: Journal} */
    private function journals(?Company $company): array
    {
        $framework = Localization::frameworkFor($company);
        $codes = ($framework['year_end'] ?? []) + ['closing_journal' => 'OD', 'opening_journal' => 'AN'];
        $language = Localization::language($company);

        $journals = [];
        foreach (['closing_journal', 'opening_journal'] as $key) {
            $code = (string) $codes[$key];
            $journal = $this->em->getRepository(Journal::class)->findOneBy(['company' => $company, 'code' => $code]);
            if (!$journal) {
                $name = $framework['journals'][$code][0] ?? $code;
                $journal = (new Journal())->setCode($code)->setName((string) (Localization::text($name, $language) ?? $code))->setType(JournalType::GENERAL);
                $journal->setCompany($company);
                $this->em->persist($journal);
            }
            $journals[] = $journal;
        }

        return $journals;
    }
}
