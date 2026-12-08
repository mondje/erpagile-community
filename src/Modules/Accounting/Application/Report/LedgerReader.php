<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Application\Report;

use App\Entity\Company;
use Doctrine\DBAL\Connection;

/**
 * Lecture des écritures comptabilisées d'une société : soldes par compte et
 * lignes du grand livre. Seules les écritures `posted` comptent.
 *
 * L'historique est complet en base : les à-nouveaux, qui le résument, sont
 * toujours ignorés. L'écriture de clôture compte pour le bilan (elle porte le
 * résultat au compte de résultat), pas pour un compte de résultat
 * (`$withClosing = false`), qu'elle mettrait à zéro.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class LedgerReader
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * Mouvements par compte sur la période (bornes incluses ; null = sans borne).
     *
     * @return array<string, array{code: string, name: string, debit: float, credit: float}> indexé par code
     */
    public function movements(Company $company, ?\DateTimeInterface $from, ?\DateTimeInterface $to, ?string $prefix = null, bool $withClosing = true): array
    {
        [$where, $params] = $this->where($company, $from, $to, $prefix, $withClosing);

        $rows = $this->connection->fetchAllAssociative(<<<SQL
            SELECT a.code, a.name, COALESCE(SUM(l.debit), 0) AS debit, COALESCE(SUM(l.credit), 0) AS credit
            FROM acc_journal_entry_lines l
            JOIN acc_journal_entries e ON e.id = l.entry_id
            JOIN acc_accounts a ON a.id = l.account_id
            WHERE {$where}
            GROUP BY a.code, a.name
            ORDER BY a.code
            SQL, $params);

        $out = [];
        foreach ($rows as $row) {
            $out[(string) $row['code']] = [
                'code' => (string) $row['code'],
                'name' => (string) $row['name'],
                'debit' => round((float) $row['debit'], 2),
                'credit' => round((float) $row['credit'], 2),
            ];
        }

        return $out;
    }

    /**
     * Lignes du grand livre, triées par compte puis par date.
     *
     * @return list<array{code: string, name: string, date: string, journal: string, reference: ?string, label: ?string, partner: ?string, debit: float, credit: float}>
     */
    public function lines(Company $company, \DateTimeInterface $from, \DateTimeInterface $to, ?string $prefix = null, int $limit = 5000): array
    {
        [$where, $params] = $this->where($company, $from, $to, $prefix);

        $rows = $this->connection->fetchAllAssociative(<<<SQL
            SELECT a.code, a.name, e.entry_date AS date, j.code AS journal, e.reference,
                   COALESCE(NULLIF(l.label, ''), e.label) AS label, l.partner, l.debit, l.credit
            FROM acc_journal_entry_lines l
            JOIN acc_journal_entries e ON e.id = l.entry_id
            JOIN acc_accounts a ON a.id = l.account_id
            LEFT JOIN acc_journals j ON j.id = e.journal_id
            WHERE {$where}
            ORDER BY a.code, e.entry_date, e.reference, l.position
            LIMIT {$limit}
            SQL, $params);

        return array_map(static fn (array $r) => [
            'code' => (string) $r['code'],
            'name' => (string) $r['name'],
            'date' => substr((string) $r['date'], 0, 10),
            'journal' => (string) ($r['journal'] ?? ''),
            'reference' => $r['reference'],
            'label' => $r['label'],
            'partner' => $r['partner'],
            'debit' => round((float) $r['debit'], 2),
            'credit' => round((float) $r['credit'], 2),
        ], $rows);
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function where(Company $company, ?\DateTimeInterface $from, ?\DateTimeInterface $to, ?string $prefix, bool $withClosing = true): array
    {
        $where = "e.status = 'posted' AND e.company_id = :company AND (e.kind IS NULL OR e.kind <> 'opening')";
        if (!$withClosing) {
            $where .= " AND (e.kind IS NULL OR e.kind <> 'closing')";
        }
        $params = ['company' => $company->getId()];

        if ($from) {
            $where .= ' AND e.entry_date >= :from';
            $params['from'] = $from->format('Y-m-d');
        }
        if ($to) {
            $where .= ' AND e.entry_date <= :to';
            $params['to'] = $to->format('Y-m-d');
        }
        if (null !== $prefix && '' !== $prefix) {
            $where .= ' AND a.code LIKE :prefix';
            $params['prefix'] = addcslashes($prefix, '%_').'%';
        }

        return [$where, $params];
    }
}
