<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Application\Report;

use App\Core\Localization\Localization;
use App\Entity\Company;
use App\Modules\Accounting\Application\FiscalYears;
use Doctrine\DBAL\Connection;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * États financiers : compte de résultat, bilan, grand livre et déclaration
 * de TVA.
 *
 * La structure du bilan et du compte de résultat (postes, correspondance avec
 * les comptes, soldes intermédiaires, libellés) appartient au référentiel
 * comptable du pays de la société : localization/_frameworks/{ref}.statements.php.
 * Ce moteur l'exécute sans rien savoir du SYSCOHADA ou d'un autre plan.
 *
 * Les comptes sont rattachés aux postes par préfixe, la correspondance la plus
 * longue l'emportant. Un compte de bilan peut changer de poste selon le sens
 * de son solde (clients créditeurs, banque à découvert) ; le côté du poste
 * (actif ou passif) donne le signe.
 *
 * Exercice = année civile. Tant qu'un exercice n'est pas clôturé (comptes de
 * résultat non soldés), son résultat figure en report à nouveau au bilan
 * suivant : le bilan reste équilibré sans écriture de clôture.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class FinancialStatements
{
    private const PRODUCT = 'product';

    /** @var array<string, mixed> structure des états du référentiel de la société en cours */
    private array $structure = [];

    public function __construct(
        private readonly LedgerReader $ledger,
        private readonly Connection $connection,
        private readonly TranslatorInterface $translator,
    ) {
    }

    // ── Compte de résultat ───────────────────────────────────────────────

    public function incomeStatement(Company $company, \DateTimeInterface $from, \DateTimeInterface $to): Report
    {
        $report = new Report('income_statement', $this->t('income_statement.title'), $this->t('period.range', ['%from%' => $this->date($from), '%to%' => $this->date($to)]), Localization::currency($company));
        $income = $this->load($company)['income_statement'] ?? null;
        if (!is_array($income)) {
            return $this->unsupported($report, $company);
        }

        $current = $this->incomeValues($company, $from, $to);
        [$pFrom, $pTo] = $this->previousPeriod($from, $to);
        $previous = $this->incomeValues($company, $pFrom, $pTo);

        $section = $report->section($this->t('income_statement.title'), $this->comparativeColumns());
        foreach ($income['layout'] as $entry) {
            $ref = is_array($entry) ? $entry[0] : $entry;
            $kind = is_array($entry) ? (in_array($ref, $income['totals'] ?? [], true) ? 'total' : 'subtotal') : 'line';
            $report->row($section, $kind, [
                'ref' => $ref,
                'label' => $this->label($ref),
                'current' => $current[$ref] ?? 0.0,
                'previous' => $previous[$ref] ?? 0.0,
            ], 'line' === $kind ? 1 : 0);
        }

        $result = (string) $income['result'];
        foreach ($income['figures'] ?? [] as $key => $ref) {
            $tone = $ref === $result ? ($current[$ref] >= 0 ? 'success' : 'danger') : null;
            $report->figure($this->t('income_statement.'.$key), $current[$ref] ?? 0.0, $tone);
        }

        // Contrôle : le résultat net doit égaler produits − charges des comptes de résultat.
        $raw = $this->resultOf($company, $from, $to, withClosing: false);
        $report->check($this->t('check.result_matches'), abs($raw - ($current[$result] ?? 0.0)) < 0.01, $this->money($raw));

        return $report;
    }

    /** @return array<string, float> valeurs par poste, soldes intermédiaires compris */
    private function incomeValues(Company $company, \DateTimeInterface $from, \DateTimeInterface $to): array
    {
        $income = $this->structure['income_statement'];
        $values = array_fill_keys(array_keys($income['lines']), 0.0);

        foreach ($this->ledger->movements($company, $from, $to, withClosing: false) as $m) {
            $code = (string) $m['code'];
            if (!$this->isResultAccount($code) || null === ($ref = $this->longestMatch($code, $income['lines']))) {
                continue;
            }
            $nature = $income['lines'][$ref][1];
            $values[$ref] += self::PRODUCT === $nature ? $m['credit'] - $m['debit'] : $m['debit'] - $m['credit'];
        }

        foreach ($income['layout'] as $entry) {
            if (is_array($entry)) {
                [$ref, $terms] = $entry;
                $values[$ref] = 0.0;
                foreach ($terms as $term) {
                    $values[$ref] += ('-' === $term[0] ? -1 : 1) * ($values[ltrim($term, '+-')] ?? 0.0);
                }
            }
        }

        return array_map(static fn (float $v) => round($v, 2), $values);
    }

    // ── Bilan ────────────────────────────────────────────────────────────

    public function balanceSheet(Company $company, \DateTimeInterface $at): Report
    {
        $report = new Report('balance_sheet', $this->t('balance_sheet.title'), $this->t('period.at', ['%date%' => $this->date($at)]), Localization::currency($company), 'columns');
        $sheet = $this->load($company)['balance_sheet'] ?? null;
        if (!is_array($sheet)) {
            return $this->unsupported($report, $company);
        }

        $current = $this->balanceValues($company, $at);
        $previous = $this->balanceValues($company, (clone \DateTime::createFromInterface($at))->modify('-1 year'));

        foreach (['assets', 'liabilities'] as $side) {
            $section = $report->section($this->t('balance_sheet.'.$side), $this->comparativeColumns());
            foreach ($sheet[$side] as $entry) {
                if ($this->isHeading($entry)) {
                    $report->row($section, 'heading', ['label' => (string) Localization::text($entry[1], $this->locale())]);
                    continue;
                }
                $ref = is_array($entry) ? $entry[0] : $entry;
                $kind = is_array($entry) ? (in_array($ref, $sheet['totals'] ?? [], true) ? 'total' : 'subtotal') : 'line';
                $report->row($section, $kind, [
                    'ref' => $ref,
                    'label' => $this->label($ref),
                    'current' => $current['values'][$ref] ?? 0.0,
                    'previous' => $previous['values'][$ref] ?? 0.0,
                ], 'line' === $kind ? 1 : 0);
            }
        }

        $v = $current['values'];
        $assets = $v[$sheet['total_assets']] ?? 0.0;
        $liabilities = $v[$sheet['total_liabilities']] ?? 0.0;
        $result = $v[$sheet['result']] ?? 0.0;
        [$cashAssets, $cashLiabilities] = $sheet['cash'] ?? [null, null];

        $report->figure($this->t('balance_sheet.total'), $assets);
        if (isset($sheet['equity'])) {
            $report->figure($this->label($sheet['equity']), $v[$sheet['equity']] ?? 0.0);
        }
        $report->figure($this->label($sheet['result']), $result, $result >= 0 ? 'success' : 'danger');
        if (null !== $cashAssets) {
            $report->figure($this->t('balance_sheet.net_cash'), ($v[$cashAssets] ?? 0.0) - ($v[$cashLiabilities] ?? 0.0));
        }

        $report->check($this->t('check.balanced'), abs($assets - $liabilities) < 0.01, $this->money($assets - $liabilities));
        $report->check($this->t('check.all_classified'), [] === $current['unclassified'], implode(', ', $current['unclassified']));

        return $report;
    }

    /** @return array{values: array<string, float>, unclassified: list<string>} */
    private function balanceValues(Company $company, \DateTimeInterface $at): array
    {
        $sheet = $this->structure['balance_sheet'];

        // Côté de chaque poste : +1 à l'actif (solde débiteur), −1 au passif.
        $sides = [];
        foreach (['assets' => 1, 'liabilities' => -1] as $side => $sign) {
            foreach ($sheet[$side] as $entry) {
                if (!$this->isHeading($entry)) {
                    $sides[is_array($entry) ? $entry[0] : $entry] = $sign;
                }
            }
        }
        $values = array_fill_keys(array_keys($sides), 0.0);
        $unclassified = [];
        [$otherReceivables, $otherPayables] = $sheet['unclassified'];

        // Début de l'exercice qui contient la date (pack pays, 1er janvier par défaut).
        [$yearStart] = FiscalYears::bounds($company, $at);
        $beforeYear = $yearStart->modify('-1 day');

        foreach ($this->ledger->movements($company, null, $at) as $m) {
            $code = (string) $m['code'];
            if ($this->isResultAccount($code)) {
                continue;
            }
            $balance = $m['debit'] - $m['credit'];
            $ref = $this->balanceRef($code, $balance, $sheet['accounts']);
            if (null === $ref || !isset($sides[$ref])) {
                $unclassified[] = $code;
                $ref = $balance >= 0 ? $otherReceivables : $otherPayables;
            }
            $values[$ref] += $sides[$ref] * $balance;
        }

        // Résultat : exercices antérieurs non clôturés → report à nouveau ; exercice en cours → résultat.
        $values[$sheet['retained_earnings']] += $this->resultOf($company, null, $beforeYear);
        $values[$sheet['result']] += $this->resultOf($company, $yearStart, $at);

        foreach (['assets', 'liabilities'] as $side) {
            foreach ($sheet[$side] as $entry) {
                if (is_array($entry) && !$this->isHeading($entry)) {
                    $values[$entry[0]] = array_sum(array_map(static fn (string $r) => $values[$r] ?? 0.0, $entry[1]));
                }
            }
        }

        return ['values' => array_map(static fn (float $v) => round($v, 2), $values), 'unclassified' => $unclassified];
    }

    /**
     * Poste d'un compte de bilan : la règle au préfixe le plus long, puis le
     * poste du sens de son solde (débiteur, créditeur).
     *
     * @param list<array{0: list<string>, 1: string, 2?: string}> $rules
     */
    private function balanceRef(string $code, float $balance, array $rules): ?string
    {
        $best = null;
        $bestLength = 0;
        foreach ($rules as $rule) {
            foreach ($rule[0] as $prefix) {
                if (str_starts_with($code, (string) $prefix) && strlen((string) $prefix) > $bestLength) {
                    $best = $rule;
                    $bestLength = strlen((string) $prefix);
                }
            }
        }

        if (null === $best) {
            return null;
        }

        return $balance >= 0 || !isset($best[2]) ? $best[1] : $best[2];
    }

    /** Résultat (produits − charges des comptes de résultat) sur une période. */
    private function resultOf(Company $company, ?\DateTimeInterface $from, \DateTimeInterface $to, bool $withClosing = true): float
    {
        $result = 0.0;
        foreach ($this->ledger->movements($company, $from, $to, withClosing: $withClosing) as $m) {
            if ($this->isResultAccount((string) $m['code'])) {
                $result += $m['credit'] - $m['debit'];
            }
        }

        return $result;
    }

    // ── Grand livre ──────────────────────────────────────────────────────

    public function generalLedger(Company $company, \DateTimeInterface $from, \DateTimeInterface $to, ?string $prefix = null): Report
    {
        $subtitle = $this->t('period.range', ['%from%' => $this->date($from), '%to%' => $this->date($to)]);
        if ($prefix) {
            $subtitle .= ' · '.$this->t('ledger.accounts', ['%prefix%' => $prefix]);
        }
        $report = new Report('general_ledger', $this->t('ledger.title'), $subtitle, Localization::currency($company));
        $section = $report->section($this->t('ledger.title'), [
            ['key' => 'date', 'label' => $this->t('col.date'), 'type' => 'date'],
            ['key' => 'journal', 'label' => $this->t('col.journal'), 'type' => 'text'],
            ['key' => 'reference', 'label' => $this->t('col.reference'), 'type' => 'text'],
            ['key' => 'label', 'label' => $this->t('col.label'), 'type' => 'text'],
            ['key' => 'debit', 'label' => $this->t('col.debit'), 'type' => 'currency'],
            ['key' => 'credit', 'label' => $this->t('col.credit'), 'type' => 'currency'],
            ['key' => 'balance', 'label' => $this->t('col.balance'), 'type' => 'currency'],
        ]);

        $opening = $this->ledger->movements($company, null, \DateTimeImmutable::createFromInterface($from)->modify('-1 day'), $prefix);
        $lines = $this->ledger->lines($company, $from, $to, $prefix);

        $byAccount = [];
        foreach ($opening as $m) {
            $code = $m['code'];
            if (abs($m['debit'] - $m['credit']) >= 0.01) {
                $byAccount[$code] = ['name' => $m['name'], 'lines' => []];
            }
        }
        foreach ($lines as $line) {
            $byAccount[$line['code']] ??= ['name' => $line['name'], 'lines' => []];
            $byAccount[$line['code']]['lines'][] = $line;
        }
        ksort($byAccount, SORT_STRING);

        $totalDebit = $totalCredit = 0.0;
        foreach ($byAccount as $code => $account) {
            $code = (string) $code;
            $open = isset($opening[$code]) ? $opening[$code]['debit'] - $opening[$code]['credit'] : 0.0;
            $report->row($section, 'heading', ['label' => $code.' — '.$account['name']]);
            $report->row($section, 'line', ['label' => $this->t('ledger.opening'), 'balance' => round($open, 2)], 1);

            $balance = $open;
            $debit = $credit = 0.0;
            foreach ($account['lines'] as $line) {
                $balance += $line['debit'] - $line['credit'];
                $debit += $line['debit'];
                $credit += $line['credit'];
                $report->row($section, 'line', [
                    'date' => $line['date'],
                    'journal' => $line['journal'],
                    'reference' => $line['reference'],
                    'label' => trim(($line['label'] ?? '').($line['partner'] ? ' · '.$line['partner'] : '')),
                    'debit' => $line['debit'] ?: null,
                    'credit' => $line['credit'] ?: null,
                    'balance' => round($balance, 2),
                ], 1);
            }
            $report->row($section, 'subtotal', ['label' => $this->t('ledger.account_total', ['%code%' => $code]), 'debit' => round($debit, 2), 'credit' => round($credit, 2), 'balance' => round($balance, 2)]);
            $totalDebit += $debit;
            $totalCredit += $credit;
        }

        $report->row($section, 'total', ['label' => $this->t('ledger.total'), 'debit' => round($totalDebit, 2), 'credit' => round($totalCredit, 2)]);
        $report->figure($this->t('ledger.accounts_count'), (float) count($byAccount))
            ->figure($this->t('col.debit'), $totalDebit)
            ->figure($this->t('col.credit'), $totalCredit);
        if (null === $prefix || '' === $prefix) {
            $report->check($this->t('check.debit_credit'), abs($totalDebit - $totalCredit) < 0.01, $this->money($totalDebit - $totalCredit));
        }

        return $report;
    }

    // ── Déclaration de TVA ───────────────────────────────────────────────

    public function vatReturn(Company $company, \DateTimeInterface $from, \DateTimeInterface $to): Report
    {
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT i.type, l.tax_rate AS rate, SUM(l.subtotal) AS base, SUM(l.tax_amount) AS tax
            FROM acc_invoice_lines l
            JOIN acc_invoices i ON i.id = l.invoice_id
            WHERE i.company_id = :company AND i.status IN ('posted', 'paid')
              AND i.invoice_date BETWEEN :from AND :to
            GROUP BY i.type, l.tax_rate
            ORDER BY l.tax_rate DESC
            SQL, ['company' => $company->getId(), 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]);

        // Avoirs en négatif : ils réduisent la base et la taxe de leur côté.
        $sides = ['collected' => [], 'deductible' => []];
        foreach ($rows as $row) {
            $type = (string) $row['type'];
            $side = str_starts_with($type, 'supplier') ? 'deductible' : 'collected';
            $sign = str_ends_with($type, 'refund') ? -1 : 1;
            $rate = (string) round((float) $row['rate'], 2);
            $sides[$side][$rate] ??= ['base' => 0.0, 'tax' => 0.0];
            $sides[$side][$rate]['base'] += $sign * (float) $row['base'];
            $sides[$side][$rate]['tax'] += $sign * (float) $row['tax'];
        }

        // Ventes et achats écrits hors factures (sessions de caisse, tiers payants…) :
        // TVA des comptes de TVA du référentiel, base = produits (classe 7) ou charges
        // (classe 6) de la même écriture, regroupées par taux apparent.
        $vat = $this->load($company)['vat'] ?? ['collected' => [], 'deductible' => []];
        $other = ['collected' => [], 'deductible' => []];
        $entries = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT e.id, a.code, SUM(l.debit) AS debit, SUM(l.credit) AS credit
            FROM acc_journal_entry_lines l
            JOIN acc_journal_entries e ON e.id = l.entry_id
            JOIN acc_accounts a ON a.id = l.account_id
            WHERE e.company_id = :company AND e.status = 'posted' AND e.entry_date BETWEEN :from AND :to
              AND COALESCE(e.kind, 'standard') NOT IN ('opening', 'closing')
              AND (e.source_document IS NULL OR e.source_document NOT IN (
                    SELECT i.number FROM acc_invoices i WHERE i.company_id = :company AND i.number IS NOT NULL))
            GROUP BY e.id, a.code
            SQL, ['company' => $company->getId(), 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]);
        $byEntry = [];
        foreach ($entries as $row) {
            $byEntry[(string) $row['id']][] = $row;
        }
        $starts = static fn (string $code, array $prefixes): bool => [] !== array_filter($prefixes, static fn ($p) => str_starts_with($code, (string) $p));
        foreach ($byEntry as $rows) {
            $amounts = ['collected' => ['tax' => 0.0, 'base' => 0.0], 'deductible' => ['tax' => 0.0, 'base' => 0.0]];
            foreach ($rows as $row) {
                $code = (string) $row['code'];
                $net = (float) $row['credit'] - (float) $row['debit'];
                if ($starts($code, $vat['collected'])) {
                    $amounts['collected']['tax'] += $net;
                } elseif ($starts($code, $vat['deductible'])) {
                    $amounts['deductible']['tax'] -= $net;
                } elseif (str_starts_with($code, '7')) {
                    $amounts['collected']['base'] += $net;
                } elseif (str_starts_with($code, '6')) {
                    $amounts['deductible']['base'] -= $net;
                }
            }
            foreach ($amounts as $side => $a) {
                if (abs($a['tax']) < 0.005) {
                    continue;
                }
                $rate = abs($a['base']) >= 0.005 ? (string) round(100 * $a['tax'] / $a['base'], 1) : '0';
                $other[$side][$rate] ??= ['base' => 0.0, 'tax' => 0.0];
                $other[$side][$rate]['base'] += $a['base'];
                $other[$side][$rate]['tax'] += $a['tax'];
            }
        }

        $report = new Report('vat_return', $this->t('vat.title'), $this->t('period.range', ['%from%' => $this->date($from), '%to%' => $this->date($to)]), Localization::currency($company));
        $columns = [
            ['key' => 'label', 'label' => $this->t('col.label'), 'type' => 'text'],
            ['key' => 'base', 'label' => $this->t('vat.base'), 'type' => 'currency'],
            ['key' => 'tax', 'label' => $this->t('vat.tax'), 'type' => 'currency'],
        ];

        $totals = [];
        foreach ($sides as $side => $rates) {
            $section = $report->section($this->t('vat.'.$side), $columns);
            krsort($rates, SORT_NUMERIC);
            $base = $tax = 0.0;
            foreach ($rates as $rate => $amounts) {
                $report->row($section, 'line', ['label' => $this->t((float) $rate > 0 ? 'vat.rate' : 'vat.exempt', ['%rate%' => $rate]), 'base' => round($amounts['base'], 2), 'tax' => round($amounts['tax'], 2)], 1);
                $base += $amounts['base'];
                $tax += $amounts['tax'];
            }
            krsort($other[$side], SORT_NUMERIC);
            foreach ($other[$side] as $rate => $amounts) {
                $report->row($section, 'line', ['label' => $this->t('vat.other', ['%rate%' => $rate]), 'base' => round($amounts['base'], 2), 'tax' => round($amounts['tax'], 2)], 1);
                $base += $amounts['base'];
                $tax += $amounts['tax'];
            }
            if ([] === $rates && [] === $other[$side]) {
                $report->row($section, 'line', ['label' => $this->t('vat.none')], 1);
            }
            $report->row($section, 'subtotal', ['label' => $this->t('vat.total_'.$side), 'base' => round($base, 2), 'tax' => round($tax, 2)]);
            $totals[$side] = round($tax, 2);
        }

        $net = $totals['collected'] - $totals['deductible'];
        $section = $report->section($this->t('vat.summary'), [
            ['key' => 'label', 'label' => $this->t('col.label'), 'type' => 'text'],
            ['key' => 'amount', 'label' => $this->t('vat.amount'), 'type' => 'currency'],
        ]);
        $report->row($section, 'line', ['label' => $this->t('vat.total_collected'), 'amount' => $totals['collected']], 1)
            ->row($section, 'line', ['label' => $this->t('vat.total_deductible'), 'amount' => -$totals['deductible']], 1)
            ->row($section, 'total', ['label' => $this->t($net >= 0 ? 'vat.payable' : 'vat.credit'), 'amount' => round(abs($net), 2)]);

        $report->figure($this->t('vat.total_collected'), $totals['collected'])
            ->figure($this->t('vat.total_deductible'), $totals['deductible'])
            ->figure($this->t($net >= 0 ? 'vat.payable' : 'vat.credit'), abs($net), $net >= 0 ? 'warning' : 'success');

        // Rapprochement avec la comptabilité : mouvements des comptes de TVA
        // facturée et récupérable du référentiel (443 et 445 en SYSCOHADA).
        $ledgerCollected = $ledgerDeductible = 0.0;
        foreach ($this->ledger->movements($company, $from, $to) as $m) {
            $code = (string) $m['code'];
            if ($starts($code, $vat['collected'])) {
                $ledgerCollected += $m['credit'] - $m['debit'];
            } elseif ($starts($code, $vat['deductible'])) {
                $ledgerDeductible += $m['debit'] - $m['credit'];
            }
        }
        $report->check($this->t('check.vat_collected'), abs($ledgerCollected - $totals['collected']) < 0.01, $this->money($ledgerCollected));
        $report->check($this->t('check.vat_deductible'), abs($ledgerDeductible - $totals['deductible']) < 0.01, $this->money($ledgerDeductible));

        return $report;
    }

    // ── Outils ───────────────────────────────────────────────────────────

    /** @return list<array{key: string, label: string, type: string}> */
    private function comparativeColumns(): array
    {
        return [
            ['key' => 'ref', 'label' => $this->t('col.ref'), 'type' => 'text'],
            ['key' => 'label', 'label' => $this->t('col.label'), 'type' => 'text'],
            ['key' => 'current', 'label' => $this->t('col.current'), 'type' => 'currency'],
            ['key' => 'previous', 'label' => $this->t('col.previous'), 'type' => 'currency'],
        ];
    }

    /** @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable} même période, un an plus tôt */
    private function previousPeriod(\DateTimeInterface $from, \DateTimeInterface $to): array
    {
        return [
            \DateTimeImmutable::createFromInterface($from)->modify('-1 year'),
            \DateTimeImmutable::createFromInterface($to)->modify('-1 year'),
        ];
    }

    /**
     * Poste dont un préfixe est le plus long début du numéro de compte.
     *
     * @param array<string, array{0: list<string>, 1: string}> $lines
     */
    private function longestMatch(string $code, array $lines): ?string
    {
        $best = null;
        $bestLength = 0;
        foreach ($lines as $ref => [$prefixes]) {
            foreach ($prefixes as $prefix) {
                if (str_starts_with($code, (string) $prefix) && strlen((string) $prefix) > $bestLength) {
                    $best = (string) $ref;
                    $bestLength = strlen((string) $prefix);
                }
            }
        }

        return $best;
    }

    /** @return array<string, mixed> structure des états du référentiel de la société ([] s'il n'en décrit pas) */
    private function load(Company $company): array
    {
        return $this->structure = Localization::statementsFor($company);
    }

    private function unsupported(Report $report, Company $company): Report
    {
        $framework = (string) (Localization::forCompany($company)['framework'] ?? '—');
        $report->check($this->t('check.no_statements', ['%framework%' => $framework]), false, $framework);

        return $report;
    }

    private function isResultAccount(string $code): bool
    {
        return in_array($code[0] ?? '', $this->structure['result_classes'] ?? ['6', '7', '8'], true);
    }

    private function isHeading(mixed $entry): bool
    {
        return is_array($entry) && 'heading' === ($entry[0] ?? null);
    }

    private function label(string $ref): string
    {
        return (string) (Localization::text($this->structure['labels'][$ref] ?? null, $this->locale()) ?? $ref);
    }

    private function locale(): string
    {
        return $this->translator instanceof \Symfony\Contracts\Translation\LocaleAwareInterface ? $this->translator->getLocale() : 'fr';
    }

    private function t(string $key, array $params = []): string
    {
        return $this->translator->trans($key, $params, 'reports');
    }

    private function date(\DateTimeInterface $date): string
    {
        $locale = $this->translator instanceof \Symfony\Contracts\Translation\LocaleAwareInterface ? $this->translator->getLocale() : 'fr';
        if (class_exists(\IntlDateFormatter::class)) {
            $formatted = (new \IntlDateFormatter($locale, \IntlDateFormatter::LONG, \IntlDateFormatter::NONE))->format($date);
            if (false !== $formatted) {
                return $formatted;
            }
        }

        return $date->format('d/m/Y');
    }

    private function money(float $amount): string
    {
        return number_format($amount, 0, ',', ' ');
    }
}
