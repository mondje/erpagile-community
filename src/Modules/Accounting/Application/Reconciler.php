<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Application;

use App\Core\Localization\Localization;
use App\Entity\Company;
use App\Modules\Accounting\Domain\Entity\Account;
use App\Modules\Accounting\Domain\Entity\Invoice;
use App\Modules\Accounting\Domain\Entity\JournalEntryLine;
use App\Modules\Accounting\Domain\Enum\EntryStatus;
use App\Modules\Accounting\Domain\Enum\InvoiceStatus;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Lettrage : rapprocher, sur un compte de tiers, les lignes qui se soldent
 * (une facture et ses règlements). Les lignes lettrées partagent un code ;
 * les lignes non lettrées sont les pièces encore ouvertes.
 *
 * Une facture entièrement réglée est lettrée automatiquement ; le reste se
 * fait à l'écran de lettrage.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Reconciler
{
    public const TOO_FEW = 'accounting.reconcile.too_few';
    public const NOT_POSTED = 'accounting.reconcile.not_posted';
    public const NOT_RECONCILABLE = 'accounting.reconcile.not_reconcilable';
    public const MIXED_ACCOUNTS = 'accounting.reconcile.mixed_accounts';
    public const ALREADY = 'accounting.reconcile.already';
    public const UNBALANCED = 'accounting.reconcile.unbalanced';

    /** Pourquoi ces lignes ne peuvent pas être lettrées ensemble, ou null. */
    public static function violation(array $lines): ?string
    {
        if (count($lines) < 2) {
            return self::TOO_FEW;
        }

        $account = null;
        $company = null;
        $balance = 0.0;
        foreach ($lines as $line) {
            /** @var JournalEntryLine $line */
            if (EntryStatus::POSTED !== $line->getEntry()?->getStatus()) {
                return self::NOT_POSTED;
            }
            if (!$line->getAccount()?->isReconcilable()) {
                return self::NOT_RECONCILABLE;
            }
            if ((null !== $account && $line->getAccount() !== $account) || (null !== $company && $line->getEntry()->getCompany() !== $company)) {
                return self::MIXED_ACCOUNTS;
            }
            if (null !== $line->getReconcileCode()) {
                return self::ALREADY;
            }
            $account = $line->getAccount();
            $company = $line->getEntry()->getCompany();
            $balance += $line->getDebit() - $line->getCredit();
        }

        return abs($balance) < 0.005 ? null : self::UNBALANCED;
    }

    /**
     * Lettre les lignes et renvoie le code attribué.
     *
     * @param list<JournalEntryLine> $lines
     */
    public static function reconcile(EntityManagerInterface $em, array $lines): string
    {
        $code = self::nextCode($em, $lines[0]->getEntry()?->getCompany());
        foreach ($lines as $line) {
            $line->setReconcileCode($code);
        }

        return $code;
    }

    /** Délettre toutes les lignes d'un code. Renvoie le nombre de lignes rouvertes. */
    public static function unreconcile(EntityManagerInterface $em, ?Company $company, string $code): int
    {
        $lines = self::linesOf($em, $company, $code);
        foreach ($lines as $line) {
            $line->setReconcileCode(null);
        }

        return count($lines);
    }

    /** @return list<JournalEntryLine> */
    public static function linesOf(EntityManagerInterface $em, ?Company $company, string $code): array
    {
        $found = $em->createQueryBuilder()->select('l')->from(JournalEntryLine::class, 'l')->join('l.entry', 'e')
            ->where('l.reconcileCode = :code AND e.company = :company')
            ->setParameter('code', $code)->setParameter('company', $company)
            ->getQuery()->getResult();

        // Lignes en mémoire (écriture pas encore enregistrée) portant le même code.
        foreach ($em->getUnitOfWork()->getScheduledEntityInsertions() as $pending) {
            if ($pending instanceof JournalEntryLine && $pending->getReconcileCode() === $code && !in_array($pending, $found, true)) {
                $found[] = $pending;
            }
        }

        return $found;
    }

    /**
     * Lignes ouvertes d'un compte de tiers rattachées à une pièce (une facture
     * et ses règlements partagent son numéro), écritures en mémoire comprises.
     *
     * @param list<JournalEntryLine> $pending lignes pas encore enregistrées
     *
     * @return list<JournalEntryLine>
     */
    public static function openLinesOfDocument(EntityManagerInterface $em, ?Company $company, Account $account, string $document, array $pending = []): array
    {
        $lines = $em->createQueryBuilder()->select('l')->from(JournalEntryLine::class, 'l')->join('l.entry', 'e')
            ->where('l.account = :account AND l.reconcileCode IS NULL AND e.company = :company AND e.sourceDocument = :doc AND e.status = :posted')
            ->setParameter('account', $account)->setParameter('company', $company)->setParameter('doc', $document)->setParameter('posted', EntryStatus::POSTED)
            ->getQuery()->getResult();

        foreach ($pending as $line) {
            if ($line->getAccount() === $account && null === $line->getReconcileCode() && !in_array($line, $lines, true)) {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    /**
     * Lettre les factures soldées qui ne le sont pas encore (factures réglées
     * avant l'arrivée du lettrage). Idempotent. Renvoie le nombre de factures lettrées.
     */
    public static function backfill(EntityManagerInterface $em, Company $company): int
    {
        $count = 0;
        $invoices = $em->getRepository(Invoice::class)->findBy(['company' => $company, 'status' => InvoiceStatus::PAID]);
        foreach ($invoices as $invoice) {
            $role = $invoice->isSupplierSide() ? 'payable' : 'receivable';
            $account = $em->getRepository(Account::class)->findOneBy(['company' => $company, 'code' => Localization::account($company, $role)]);
            if ($account && $invoice->getNumber()) {
                $count += null === self::reconcileIfBalanced($em, self::openLinesOfDocument($em, $company, $account, $invoice->getNumber())) ? 0 : 1;
            }
        }

        return $count;
    }

    /** Lettre les lignes si elles se soldent ; renvoie le code, ou null. */
    public static function reconcileIfBalanced(EntityManagerInterface $em, array $lines): ?string
    {
        return null === self::violation($lines) ? self::reconcile($em, $lines) : null;
    }

    /** Codes A, B… Z, AA, AB… : courts, comme sur un grand livre papier. */
    private static function nextCode(EntityManagerInterface $em, ?Company $company): string
    {
        $count = (int) $em->getConnection()->fetchOne(
            'SELECT COUNT(DISTINCT l.reconcile_code) FROM acc_journal_entry_lines l JOIN acc_journal_entries e ON e.id = l.entry_id WHERE e.company_id = :company AND l.reconcile_code IS NOT NULL',
            ['company' => $company?->getId()],
        );

        // Codes déjà attribués dans cette unité de travail (non encore en base).
        $pending = [];
        foreach ($em->getUnitOfWork()->getIdentityMap()[JournalEntryLine::class] ?? [] as $line) {
            if ($line->getReconcileCode()) {
                $pending[$line->getReconcileCode()] = true;
            }
        }
        foreach ($em->getUnitOfWork()->getScheduledEntityInsertions() as $line) {
            if ($line instanceof JournalEntryLine && $line->getReconcileCode()) {
                $pending[$line->getReconcileCode()] = true;
            }
        }

        $existing = fn (string $code): bool => isset($pending[$code]) || (bool) $em->getConnection()->fetchOne(
            'SELECT 1 FROM acc_journal_entry_lines l JOIN acc_journal_entries e ON e.id = l.entry_id WHERE e.company_id = :company AND l.reconcile_code = :code LIMIT 1',
            ['company' => $company?->getId(), 'code' => $code],
        );

        $n = $count;
        do {
            $code = self::letters($n++);
        } while ($existing($code));

        return $code;
    }

    private static function letters(int $n): string
    {
        $code = '';
        do {
            $code = chr(65 + $n % 26).$code;
            $n = intdiv($n, 26) - 1;
        } while ($n >= 0);

        return $code;
    }
}
