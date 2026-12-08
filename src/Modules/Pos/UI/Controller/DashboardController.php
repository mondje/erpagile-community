<?php

declare(strict_types=1);

namespace App\Modules\Pos\UI\Controller;

use App\Core\Dashboard\AbstractDashboardController;
use App\Core\View\EnumLabelResolver;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Tableau de bord de la caisse : ventes du jour et du mois (remboursements
 * déduits), ticket moyen, sessions ouvertes, écarts de caisse du mois, ventes
 * par jour, par mois, par heure, par mode d'encaissement, par origine et par
 * caisse. Montants dans la devise de la société (celle des sessions).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/pos/dashboard', name: 'pos_dashboard', methods: ['GET'])]
class DashboardController extends AbstractDashboardController
{
    private const SIGNED = "CASE WHEN p.kind = 'refund' THEN -p.amount ELSE p.amount END";

    public function __invoke(Request $request, EntityManagerInterface $em, EnumLabelResolver $labels): Response
    {
        $this->denyAccessUnlessGranted('view_pos_payments', 'pos');
        $this->boot($request, $em);
        $s = $this->scope('p');
        $signed = self::SIGNED;
        $today = new \DateTimeImmutable('today');
        $tomorrow = $today->modify('+1 day');
        $month = $today->modify('first day of this month');
        $since30 = $today->modify('-29 days');
        $range = fn (\DateTimeImmutable $from, \DateTimeImmutable $to): float => $this->scalar("SELECT COALESCE(SUM({$signed}), 0) FROM pos_payments p WHERE {$s} AND p.paid_at >= :from AND p.paid_at < :to", ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]);
        $countToday = $this->scalar("SELECT COUNT(p.id) FROM pos_payments p WHERE {$s} AND p.kind = 'sale' AND p.paid_at >= :from AND p.paid_at < :to", ['from' => $today->format('Y-m-d'), 'to' => $tomorrow->format('Y-m-d')]);
        $grossToday = $this->scalar("SELECT COALESCE(SUM(p.amount), 0) FROM pos_payments p WHERE {$s} AND p.kind = 'sale' AND p.paid_at >= :from AND p.paid_at < :to", ['from' => $today->format('Y-m-d'), 'to' => $tomorrow->format('Y-m-d')]);
        $ss = $this->scope('cs');

        return $this->json([
            'salesToday' => $range($today, $tomorrow),
            'paymentsToday' => $countToday,
            'averageTicketToday' => $countToday > 0 ? round($grossToday / $countToday, 2) : 0.0,
            'salesMonth' => $range($month, $tomorrow),
            'openSessions' => $this->scalar("SELECT COUNT(cs.id) FROM pos_sessions cs WHERE {$ss} AND cs.status = 'open'"),
            'refundsMonth' => $this->scalar("SELECT COALESCE(SUM(p.amount), 0) FROM pos_payments p WHERE {$s} AND p.kind = 'refund' AND p.paid_at >= :from", ['from' => $month->format('Y-m-d')]),
            'cashDifferenceMonth' => $this->scalar("SELECT COALESCE(SUM(cs.difference), 0) FROM pos_sessions cs WHERE {$ss} AND cs.status <> 'open' AND cs.closed_at >= :from", ['from' => $month->format('Y-m-d')]),
            'toPost' => $this->scalar("SELECT COUNT(cs.id) FROM pos_sessions cs WHERE {$ss} AND cs.status = 'closed'"),
            'daily' => $this->daily($today, $request),
            'monthly' => $this->monthly("SELECT to_char(p.paid_at, 'YYYY-MM') AS m, SUM({$signed}) AS value FROM pos_payments p WHERE {$s} AND p.paid_at >= :since GROUP BY m", $request),
            'byHour' => $this->byHour($since30),
            'byMethod' => $this->enumSeries($labels, 'pos_payment_method', "SELECT p.method AS k, SUM({$signed}) AS value FROM pos_payments p WHERE {$s} AND p.paid_at >= :since GROUP BY p.method", $request, ['since' => $since30->format('Y-m-d')]),
            'bySource' => $this->enumSeries($labels, 'pos_payment_source', "SELECT p.source AS k, SUM({$signed}) AS value FROM pos_payments p WHERE {$s} AND p.paid_at >= :since GROUP BY p.source", $request, ['since' => $since30->format('Y-m-d')]),
            'byRegister' => $this->series("SELECT r.name AS label, SUM({$signed}) AS value FROM pos_payments p JOIN pos_sessions cs ON cs.id = p.session_id JOIN pos_registers r ON r.id = cs.register_id WHERE {$s} AND p.paid_at >= :since GROUP BY r.name ORDER BY value DESC LIMIT 8", ['since' => $since30->format('Y-m-d')]),
            'currency' => $this->currencyInfo(),
        ]);
    }

    /** @return list<array{label: string, value: float}> ventes des 14 derniers jours */
    private function daily(\DateTimeImmutable $today, Request $request): array
    {
        $s = $this->scope('p');
        $since = $today->modify('-13 days');
        $values = [];
        foreach ($this->series("SELECT to_char(p.paid_at, 'YYYY-MM-DD') AS label, SUM(".self::SIGNED.") AS value FROM pos_payments p WHERE {$s} AND p.paid_at >= :since GROUP BY 1", ['since' => $since->format('Y-m-d')]) as $row) {
            $values[$row['label']] = $row['value'];
        }
        $format = class_exists(\IntlDateFormatter::class) ? new \IntlDateFormatter($request->getLocale(), \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, null, null, 'EEE d') : null;
        $out = [];
        for ($i = 0; $i < 14; ++$i) {
            $day = $since->modify("+{$i} days");
            $out[] = ['label' => $format ? (string) $format->format($day) : $day->format('d/m'), 'value' => $values[$day->format('Y-m-d')] ?? 0.0];
        }

        return $out;
    }

    /** @return list<array{label: string, value: float}> ventes par heure sur 30 jours, heures d'ouverture seulement */
    private function byHour(\DateTimeImmutable $since): array
    {
        $s = $this->scope('p');
        $values = [];
        foreach ($this->series('SELECT CAST(EXTRACT(HOUR FROM p.paid_at) AS INTEGER) AS label, SUM('.self::SIGNED.") AS value FROM pos_payments p WHERE {$s} AND p.paid_at >= :since GROUP BY 1", ['since' => $since->format('Y-m-d')]) as $row) {
            $values[(int) $row['label']] = $row['value'];
        }
        if ([] === $values) {
            return [];
        }
        $out = [];
        for ($h = min(array_keys($values)); $h <= max(array_keys($values)); ++$h) {
            $out[] = ['label' => sprintf('%02dh', $h), 'value' => $values[$h] ?? 0.0];
        }

        return $out;
    }
}
