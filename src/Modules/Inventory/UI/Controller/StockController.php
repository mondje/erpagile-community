<?php

declare(strict_types=1);

namespace App\Modules\Inventory\UI\Controller;

use App\Controller\AbstractController;
use App\Modules\Inventory\Service\StockLedger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * État du stock : quantité disponible par article et par entrepôt, calculée
 * depuis les mouvements validés. Lecture seule.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/inventory/stock', name: 'inventory_stock_')]
class StockController extends AbstractController
{
    public function __construct(private readonly StockLedger $ledger)
    {
    }

    #[Route(name: 'list', methods: ['GET'])]
    public function list(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('view_stock_moves', 'inventory');

        $company = null;
        try {
            $company = $this->resolveCompanyOrThrow($request, $em);
        } catch (BadRequestHttpException) {
            $company = $this->getUserOrThrow()->isAdmin() ? null : $this->getUserOrThrow()->getDefaultCompany();
        }

        $rows = $this->ledger->levels(
            $em,
            $company,
            $request->query->get('warehouseId') ?: null,
            $request->query->get('productId') ?: null,
            trim((string) ($request->query->get('q') ?? $request->query->get('search') ?? '')),
        );

        if ('true' === $request->query->get('positive')) {
            $rows = array_values(array_filter($rows, static fn (array $r) => $r['quantity'] > 0));
        }

        ['page' => $page, 'limit' => $limit, 'offset' => $offset] = $this->getPaginationParams($request, 500);

        return $this->jsonPaginated(array_slice($rows, $offset, $limit), count($rows), $page, $limit, extraData: [
            'totals' => [
                'products' => count(array_unique(array_column($rows, 'productId'))),
                'quantity' => array_sum(array_column($rows, 'quantity')),
                'value' => round(array_sum(array_column($rows, 'value')), 2),
                'lowStock' => count(array_filter($rows, static fn (array $r) => $r['quantity'] <= 0)),
            ],
        ]);
    }

    /** Chiffres clés, pour la bande au-dessus des listes du module. */
    #[Route(path: '/summary', name: 'summary', methods: ['GET'])]
    public function summary(Request $request, EntityManagerInterface $em): Response
    {
        $response = $this->list($request, $em);
        $payload = json_decode((string) $response->getContent(), true);

        return $this->json($payload['totals'] ?? []);
    }
}
