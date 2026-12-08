<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Service;

use App\Entity\Company;
use App\Modules\Inventory\Domain\Entity\StockMove;
use App\Modules\Inventory\Domain\Enum\MoveStatus;
use App\Modules\Inventory\Domain\Enum\MoveType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Calcul et validation des mouvements de stock.
 *
 * Le stock n'est pas une colonne mise à jour au fil de l'eau : c'est la somme
 * des mouvements validés. Il ne peut donc pas diverger de son historique, et
 * l'état à une date passée reste calculable.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class StockLedger
{
    /** Quantité disponible d'un article dans un entrepôt (mouvements validés). */
    public function available(EntityManagerInterface $em, string $productId, string $warehouseId): float
    {
        $sql = <<<'SQL'
            SELECT COALESCE(SUM(CASE
                WHEN type IN ('receipt', 'adjustment') AND warehouse_id = :w THEN quantity
                WHEN type = 'delivery' AND warehouse_id = :w THEN -quantity
                WHEN type = 'internal' AND destination_warehouse_id = :w THEN quantity
                WHEN type = 'internal' AND warehouse_id = :w THEN -quantity
                ELSE 0 END), 0)
            FROM inv_stock_moves
            WHERE status = 'done' AND product_id = :p
            SQL;

        return (float) $em->getConnection()->fetchOne($sql, ['w' => $warehouseId, 'p' => $productId]);
    }

    /**
     * Valide un mouvement brouillon. Retourne une clé d'erreur si la sortie
     * dépasse le disponible.
     */
    public function validate(StockMove $move, EntityManagerInterface $em): ?string
    {
        if (MoveStatus::DRAFT !== $move->getStatus()) {
            return 'resource.invalid_transition';
        }

        $outgoing = in_array($move->getType(), [MoveType::DELIVERY, MoveType::INTERNAL], true)
            || (MoveType::ADJUSTMENT === $move->getType() && $move->getQuantity() < 0);

        if ($outgoing) {
            $available = $this->available($em, (string) $move->getProduct()?->getId(), (string) $move->getWarehouse()?->getId());

            if ($available + 1e-9 < abs($move->getQuantity())) {
                return 'inventory.move.insufficient_stock';
            }
        }

        $move->setStatus(MoveStatus::DONE)->setDoneAt(new \DateTime());

        return null;
    }

    /**
     * Niveaux de stock par article et entrepôt.
     *
     * @return list<array<string, mixed>>
     */
    public function levels(EntityManagerInterface $em, ?Company $company, ?string $warehouseId = null, ?string $productId = null, string $search = ''): array
    {
        $sql = <<<'SQL'
            WITH flows AS (
                SELECT product_id, warehouse_id AS wh, company_id,
                       CASE WHEN type IN ('receipt', 'adjustment') THEN quantity ELSE -quantity END AS qty,
                       CASE WHEN type IN ('receipt', 'adjustment') AND unit_cost IS NOT NULL THEN quantity * unit_cost ELSE 0 END AS cost_in,
                       CASE WHEN type IN ('receipt', 'adjustment') AND unit_cost IS NOT NULL THEN quantity ELSE 0 END AS qty_in
                FROM inv_stock_moves WHERE status = 'done'
                UNION ALL
                SELECT product_id, destination_warehouse_id, company_id, quantity, 0, 0
                FROM inv_stock_moves WHERE status = 'done' AND type = 'internal'
            )
            SELECT f.product_id, f.wh AS warehouse_id, p.name AS product_name, p.sku, p.price,
                   w.name AS warehouse_name, w.code AS warehouse_code,
                   SUM(f.qty) AS quantity,
                   CASE WHEN SUM(f.qty_in) > 0 THEN SUM(f.cost_in) / SUM(f.qty_in) ELSE NULL END AS avg_cost
            FROM flows f
            JOIN crm_products p ON p.id = f.product_id
            JOIN inv_warehouses w ON w.id = f.wh
            WHERE 1 = 1 %s
            GROUP BY f.product_id, f.wh, p.name, p.sku, p.price, w.name, w.code
            ORDER BY p.name, w.name
            SQL;

        $where = '';
        $params = [];

        if ($company) {
            $where .= ' AND f.company_id = :company';
            $params['company'] = $company->getId();
        }
        if ($warehouseId && \Symfony\Component\Uid\Uuid::isValid($warehouseId)) {
            $where .= ' AND f.wh = :warehouse';
            $params['warehouse'] = $warehouseId;
        }
        if ($productId && \Symfony\Component\Uid\Uuid::isValid($productId)) {
            $where .= ' AND f.product_id = :product';
            $params['product'] = $productId;
        }
        if ('' !== $search) {
            $where .= ' AND (LOWER(p.name) LIKE :q OR LOWER(p.sku) LIKE :q)';
            $params['q'] = '%'.mb_strtolower($search).'%';
        }

        $rows = $em->getConnection()->fetchAllAssociative(sprintf($sql, $where), $params);

        return array_map(static function (array $r): array {
            $quantity = round((float) $r['quantity'], 3);
            $cost = null !== $r['avg_cost'] ? round((float) $r['avg_cost'], 2) : null;

            return [
                'id' => $r['product_id'].':'.$r['warehouse_id'],
                'productId' => $r['product_id'],
                'warehouseId' => $r['warehouse_id'],
                'product' => ['id' => $r['product_id'], 'name' => $r['product_name'], 'sku' => $r['sku']],
                'warehouse' => ['id' => $r['warehouse_id'], 'name' => $r['warehouse_name'], 'code' => $r['warehouse_code']],
                'quantity' => $quantity,
                'averageCost' => $cost,
                'salePrice' => (float) $r['price'],
                'value' => round($quantity * ($cost ?? 0), 2),
            ];
        }, $rows);
    }
}
