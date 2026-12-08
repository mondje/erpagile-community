<?php

declare(strict_types=1);

namespace App\Modules\Purchase\UI\Controller;

use App\Core\Dashboard\AbstractDashboardController;
use App\Core\View\EnumLabelResolver;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Indicateurs du tableau de bord Achats, en une seule réponse.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/purchase/dashboard', name: 'purchase_dashboard', methods: ['GET'])]
class DashboardController extends AbstractDashboardController
{
    public function __invoke(Request $request, EntityManagerInterface $em, EnumLabelResolver $labels): Response
    {
        $this->denyAccessUnlessGranted('view_purchase_orders', 'purchase');
        $this->boot($request, $em);
        $s = $this->scope();
        $month = (new \DateTimeImmutable('first day of this month'))->format('Y-m-d');
        $net = $this->money('subtotal', 'currency', 'pur_orders');
        $gross = $this->money('total', 'currency', 'pur_orders');
        $netO = $this->money('o.subtotal', 'o.currency', 'pur_orders');

        return $this->json([
            'toReceive' => $this->scalar("SELECT COUNT(id) FROM pur_orders WHERE {$s} AND status = 'confirmed'"),
            'late' => $this->scalar("SELECT COUNT(id) FROM pur_orders WHERE {$s} AND status IN ('sent', 'confirmed') AND expected_date < :today", ['today' => $this->today()]),
            'spendMonth' => $this->scalar("SELECT COALESCE(SUM({$net}), 0) FROM pur_orders WHERE {$s} AND status IN ('confirmed', 'received') AND order_date >= :m", ['m' => $month]),
            'committed' => $this->scalar("SELECT COALESCE(SUM({$gross}), 0) FROM pur_orders WHERE {$s} AND status IN ('sent', 'confirmed')"),
            'stockValue' => $this->scalar("SELECT COALESCE(SUM(CASE type WHEN 'delivery' THEN -quantity WHEN 'internal' THEN 0 ELSE quantity END * COALESCE(unit_cost, 0)), 0) FROM inv_stock_moves WHERE {$s} AND status = 'done'"),
            'suppliers' => $this->scalar("SELECT COUNT(id) FROM pur_suppliers WHERE {$s} AND active = true"),
            'spendByMonth' => $this->monthly("SELECT to_char(order_date, 'YYYY-MM') AS m, SUM({$net}) AS value FROM pur_orders WHERE {$s} AND status IN ('confirmed', 'received') AND order_date >= :since GROUP BY m", $request),
            'ordersByStatus' => $this->enumSeries($labels, 'purchase_order_status', "SELECT status AS k, COUNT(id) AS value FROM pur_orders WHERE {$s} GROUP BY status", $request, [], ['cancelled']),
            'topSuppliers' => $this->series("SELECT f.name AS label, SUM({$netO}) AS value FROM pur_orders o JOIN pur_suppliers f ON f.id = o.supplier_id WHERE {$this->scope('o')} AND o.status IN ('confirmed', 'received') GROUP BY f.name ORDER BY value DESC LIMIT 6"),
            'currency' => $this->currencyInfo(),
        ]);
    }
}
