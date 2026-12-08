<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Application\Report;

use App\Core\Localization\Localization;
use App\Entity\Company;
use Doctrine\DBAL\Connection;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * États analytiques : résultat par compte analytique (produits, charges,
 * marge) et budgets comparés au réalisé. Lisent les écritures validées,
 * à-nouveaux et clôtures exclus, comme les autres états.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class AnalyticReports
{
    public function __construct(
        private readonly Connection $connection,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /** Produits, charges et marge par compte analytique, regroupés par axe. */
    public function analytic(Company $company, \DateTimeImmutable $from, \DateTimeImmutable $to): Report
    {
        $report = new Report('analytic', $this->t('analytic.title'), $this->t('period.range', ['%from%' => $this->date($from), '%to%' => $this->date($to)]), Localization::currency($company));
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT p.name AS plan, aa.code, aa.name,
                   COALESCE(SUM(CASE WHEN a.type = 'income' THEN l.credit - l.debit ELSE 0 END), 0) AS income,
                   COALESCE(SUM(CASE WHEN a.type = 'expense' THEN l.debit - l.credit ELSE 0 END), 0) AS expense
            FROM acc_journal_entry_lines l
            JOIN acc_journal_entries e ON e.id = l.entry_id
            JOIN acc_accounts a ON a.id = l.account_id
            LEFT JOIN acc_analytic_accounts aa ON aa.id = l.analytic_account_id
            LEFT JOIN acc_analytic_plans p ON p.id = aa.plan_id
            WHERE e.status = 'posted' AND e.company_id = :company AND (e.kind IS NULL OR e.kind NOT IN ('opening', 'closing'))
              AND e.entry_date >= :from AND e.entry_date <= :to AND a.type IN ('income', 'expense')
            GROUP BY p.name, aa.code, aa.name
            ORDER BY p.name, aa.code
            SQL, ['company' => $company->getId(), 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]);

        $columns = [
            ['key' => 'code', 'label' => $this->t('analytic.col.code'), 'type' => 'text'],
            ['key' => 'label', 'label' => $this->t('analytic.col.account'), 'type' => 'text'],
            ['key' => 'income', 'label' => $this->t('analytic.col.income'), 'type' => 'currency'],
            ['key' => 'expense', 'label' => $this->t('analytic.col.expense'), 'type' => 'currency'],
            ['key' => 'margin', 'label' => $this->t('analytic.col.margin'), 'type' => 'currency'],
        ];
        $totals = ['income' => 0.0, 'expense' => 0.0];
        $allocated = ['income' => 0.0, 'expense' => 0.0];
        $plans = [];
        foreach ($rows as $row) {
            $income = round((float) $row['income'], 2);
            $expense = round((float) $row['expense'], 2);
            $totals['income'] += $income;
            $totals['expense'] += $expense;
            if (null === $row['code']) {
                $plans['']['rows'][] = ['code' => '', 'label' => $this->t('analytic.unallocated'), 'income' => $income, 'expense' => $expense, 'margin' => round($income - $expense, 2)];
                continue;
            }
            $allocated['income'] += $income;
            $allocated['expense'] += $expense;
            $plans[(string) $row['plan']]['rows'][] = ['code' => (string) $row['code'], 'label' => (string) $row['name'], 'income' => $income, 'expense' => $expense, 'margin' => round($income - $expense, 2)];
        }
        foreach ($plans as $plan => $data) {
            $section = $report->section('' === $plan ? $this->t('analytic.unallocated_section') : $plan, $columns);
            $sum = ['income' => 0.0, 'expense' => 0.0];
            foreach ($data['rows'] as $cells) {
                $report->row($section, 'line', $cells);
                $sum['income'] += $cells['income'];
                $sum['expense'] += $cells['expense'];
            }
            if ('' !== $plan) {
                $report->row($section, 'total', ['code' => '', 'label' => $this->t('analytic.total'), 'income' => round($sum['income'], 2), 'expense' => round($sum['expense'], 2), 'margin' => round($sum['income'] - $sum['expense'], 2)]);
            }
        }
        if ([] === $plans) {
            $report->section($this->t('analytic.title'), $columns);
        }

        $report->figure($this->t('analytic.figure.income'), $totals['income']);
        $report->figure($this->t('analytic.figure.expense'), $totals['expense']);
        $report->figure($this->t('analytic.figure.margin'), $totals['income'] - $totals['expense'], $totals['income'] >= $totals['expense'] ? 'success' : 'danger');
        $base = abs($totals['income']) + abs($totals['expense']);
        $share = $base > 0 ? (abs($allocated['income']) + abs($allocated['expense'])) / $base * 100 : 100.0;
        $report->check($this->t('analytic.check.allocated'), $share >= 99.995, $this->t('analytic.check.share', ['%share%' => number_format($share, 1, ',', ' ')]));

        return $report;
    }

    /**
     * Budgets en cours à la date donnée (ou un seul budget) : prévu, réalisé
     * depuis le début du budget jusqu'à la date, reste, taux de consommation.
     */
    public function budgets(Company $company, \DateTimeImmutable $at, ?string $budgetId = null): Report
    {
        $report = new Report('budgets', $this->t('budget.title'), $this->t('period.at', ['%date%' => $this->date($at)]), Localization::currency($company));
        $params = ['company' => $company->getId(), 'at' => $at->format('Y-m-d')];
        $where = 'b.company_id = :company AND b.date_from <= :at AND b.date_to >= :at';
        if (null !== $budgetId) {
            $where = 'b.company_id = :company AND b.id = :budget';
            $params = ['company' => $company->getId(), 'budget' => $budgetId];
        }
        $budgets = $this->connection->fetchAllAssociative("SELECT b.id, b.name, b.date_from, b.date_to, b.analytic_account_id, aa.code AS analytic_code, aa.name AS analytic_name FROM acc_budgets b LEFT JOIN acc_analytic_accounts aa ON aa.id = b.analytic_account_id WHERE {$where} ORDER BY b.date_from, b.name", $params);

        $columns = [
            ['key' => 'code', 'label' => $this->t('budget.col.account'), 'type' => 'text'],
            ['key' => 'label', 'label' => $this->t('budget.col.label'), 'type' => 'text'],
            ['key' => 'planned', 'label' => $this->t('budget.col.planned'), 'type' => 'currency'],
            ['key' => 'actual', 'label' => $this->t('budget.col.actual'), 'type' => 'currency'],
            ['key' => 'remaining', 'label' => $this->t('budget.col.remaining'), 'type' => 'currency'],
            ['key' => 'rate', 'label' => $this->t('budget.col.rate'), 'type' => 'percent'],
        ];
        $grand = ['planned' => 0.0, 'actual' => 0.0];
        $over = [];
        foreach ($budgets as $budget) {
            $until = min($at->format('Y-m-d'), (string) $budget['date_to']);
            $title = $budget['name'].(null !== $budget['analytic_code'] ? ' · '.$budget['analytic_code'].' '.$budget['analytic_name'] : '');
            $section = $report->section($title.' — '.$this->t('budget.period', ['%from%' => $this->date(new \DateTimeImmutable((string) $budget['date_from'])), '%to%' => $this->date(new \DateTimeImmutable((string) $budget['date_to']))]), $columns);
            $lines = $this->connection->fetchAllAssociative(<<<'SQL'
                SELECT a.id AS account_id, a.code, a.name, a.type, bl.amount
                FROM acc_budget_lines bl JOIN acc_accounts a ON a.id = bl.account_id
                WHERE bl.budget_id = :budget ORDER BY a.code
                SQL, ['budget' => $budget['id']]);
            $analytic = null === $budget['analytic_account_id'] ? '' : ' AND l.analytic_account_id = :analytic';
            $sum = ['planned' => 0.0, 'actual' => 0.0];
            foreach ($lines as $line) {
                $actualParams = ['company' => $company->getId(), 'account' => $line['account_id'], 'from' => $budget['date_from'], 'to' => $until];
                if ('' !== $analytic) {
                    $actualParams['analytic'] = $budget['analytic_account_id'];
                }
                $movement = $this->connection->fetchAssociative(<<<SQL
                    SELECT COALESCE(SUM(l.debit), 0) AS debit, COALESCE(SUM(l.credit), 0) AS credit
                    FROM acc_journal_entry_lines l JOIN acc_journal_entries e ON e.id = l.entry_id
                    WHERE e.status = 'posted' AND e.company_id = :company AND (e.kind IS NULL OR e.kind NOT IN ('opening', 'closing'))
                      AND l.account_id = :account AND e.entry_date >= :from AND e.entry_date <= :to{$analytic}
                    SQL, $actualParams) ?: ['debit' => 0, 'credit' => 0];
                // Produit : crédit − débit ; charge (et autres comptes) : débit − crédit.
                $actual = round('income' === $line['type'] ? (float) $movement['credit'] - (float) $movement['debit'] : (float) $movement['debit'] - (float) $movement['credit'], 2);
                $planned = round((float) $line['amount'], 2);
                $rate = $planned > 0 ? round($actual / $planned * 100, 1) : null;
                $report->row($section, 'line', ['code' => (string) $line['code'], 'label' => (string) $line['name'], 'planned' => $planned, 'actual' => $actual, 'remaining' => round($planned - $actual, 2), 'rate' => $rate]);
                if ('income' !== $line['type'] && $actual > $planned) {
                    $over[] = $line['code'].' '.$line['name'].' ('.$budget['name'].')';
                }
                $sum['planned'] += $planned;
                $sum['actual'] += $actual;
            }
            $report->row($section, 'total', ['code' => '', 'label' => $this->t('budget.total'), 'planned' => round($sum['planned'], 2), 'actual' => round($sum['actual'], 2), 'remaining' => round($sum['planned'] - $sum['actual'], 2), 'rate' => $sum['planned'] > 0 ? round($sum['actual'] / $sum['planned'] * 100, 1) : null]);
            $grand['planned'] += $sum['planned'];
            $grand['actual'] += $sum['actual'];
        }
        if ([] === $budgets) {
            $report->section($this->t('budget.none'), $columns);
        }
        $report->figure($this->t('budget.figure.planned'), $grand['planned']);
        $report->figure($this->t('budget.figure.actual'), $grand['actual']);
        $report->figure($this->t('budget.figure.remaining'), $grand['planned'] - $grand['actual'], $grand['planned'] >= $grand['actual'] ? 'success' : 'danger');
        $report->check($this->t('budget.check.within'), [] === $over, [] === $over ? null : implode(', ', $over));

        return $report;
    }

    private function date(\DateTimeInterface $date): string
    {
        return $date->format('d/m/Y');
    }

    /** @param array<string, string> $params */
    private function t(string $key, array $params = []): string
    {
        return $this->translator->trans($key, $params, 'reports');
    }
}
