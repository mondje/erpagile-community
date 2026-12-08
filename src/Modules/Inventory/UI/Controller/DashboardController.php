<?php

declare(strict_types=1);

namespace App\Modules\Inventory\UI\Controller;

use App\Core\Dashboard\AbstractDashboardController;
use App\Core\View\EnumLabelResolver;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Tableau de bord du stock : valeur, articles en rupture, mouvements à
 * valider, entrées et sorties du mois, valeur par entrepôt.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/inventory/dashboard', name: 'inventory_dashboard', methods: ['GET'])]
class DashboardController extends AbstractDashboardController
{
    /** Quantité signée d'un mouvement : une sortie retire, un transfert interne ne change pas le total. */
    private const SIGNED = "CASE m.type WHEN 'delivery' THEN -m.quantity WHEN 'internal' THEN 0 ELSE m.quantity END";

    public function __invoke(Request $request, EntityManagerInterface $em, EnumLabelResolver $labels): Response
    {
        $this->denyAccessUnlessGranted('view_stock_moves', 'inventory');
        $this->boot($request, $em);
        $s = $this->scope('m');
        $month = (new \DateTimeImmutable('first day of this month'))->format('Y-m-d');
        $signed = self::SIGNED;
        $onHand = "SELECT m.product_id, SUM({$signed}) AS qty FROM inv_stock_moves m WHERE {$s} AND m.status = 'done' AND m.product_id IS NOT NULL GROUP BY m.product_id";

        return $this->json([
            'stockValue' => $this->scalar("SELECT COALESCE(SUM({$signed} * COALESCE(m.unit_cost, 0)), 0) FROM inv_stock_moves m WHERE {$s} AND m.status = 'done'"),
            'productsInStock' => $this->scalar("SELECT COUNT(*) FROM ({$onHand}) t WHERE t.qty > 0"),
            'outOfStock' => $this->scalar("SELECT COUNT(*) FROM ({$onHand}) t WHERE t.qty <= 0"),
            'toValidate' => $this->scalar("SELECT COUNT(m.id) FROM inv_stock_moves m WHERE {$s} AND m.status = 'draft'"),
            'receiptsMonth' => $this->scalar("SELECT COUNT(m.id) FROM inv_stock_moves m WHERE {$s} AND m.status = 'done' AND m.type = 'receipt' AND m.move_date >= :m", ['m' => $month]),
            'deliveriesMonth' => $this->scalar("SELECT COUNT(m.id) FROM inv_stock_moves m WHERE {$s} AND m.status = 'done' AND m.type = 'delivery' AND m.move_date >= :m", ['m' => $month]),
            'inByMonth' => $this->monthly("SELECT to_char(m.move_date, 'YYYY-MM') AS m, SUM(m.quantity * COALESCE(m.unit_cost, 0)) AS value FROM inv_stock_moves m WHERE {$s} AND m.status = 'done' AND m.type = 'receipt' AND m.move_date >= :since GROUP BY 1", $request),
            'outByMonth' => $this->monthly("SELECT to_char(m.move_date, 'YYYY-MM') AS m, SUM(m.quantity * COALESCE(m.unit_cost, 0)) AS value FROM inv_stock_moves m WHERE {$s} AND m.status = 'done' AND m.type = 'delivery' AND m.move_date >= :since GROUP BY 1", $request),
            'valueByWarehouse' => $this->series("SELECT w.name AS label, SUM({$signed} * COALESCE(m.unit_cost, 0)) AS value FROM inv_stock_moves m JOIN inv_warehouses w ON w.id = m.warehouse_id WHERE {$s} AND m.status = 'done' GROUP BY w.name HAVING SUM({$signed} * COALESCE(m.unit_cost, 0)) <> 0 ORDER BY value DESC LIMIT 8"),
            'movesByType' => $this->enumSeries($labels, 'inventory_move_type', "SELECT m.type AS k, COUNT(m.id) AS value FROM inv_stock_moves m WHERE {$s} AND m.move_date >= :since GROUP BY m.type", $request, ['since' => (new \DateTimeImmutable('first day of this month -5 months'))->format('Y-m-d')]),
            'currency' => $this->currencyInfo(),
        ]);
    }
}
