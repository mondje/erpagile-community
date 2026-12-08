<?php

declare(strict_types=1);

namespace App\Modules\Inventory\UI\Controller;

use App\Controller\AbstractController;
use App\Core\Crud\Sequence;
use App\Modules\CRM\Domain\Entity\SalesOrder;
use App\Modules\CRM\Domain\Entity\SalesOrderItem;
use App\Modules\Inventory\Domain\Entity\StockMove;
use App\Modules\Inventory\Domain\Entity\Warehouse;
use App\Modules\Inventory\Domain\Enum\MoveStatus;
use App\Modules\Inventory\Domain\Enum\MoveType;
use App\Modules\Inventory\Service\StockLedger;
use App\Routing\RouteRequirements;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Expédition d'une commande client : chaque ligne portant un article sort du
 * stock (mouvement de livraison validé) et la commande passe « expédiée ».
 *
 * Tout ou rien : si un seul article manque, rien ne sort et la réponse dit
 * lequel, combien il en reste et combien il en faut.
 *
 * Remplace, dans la fiche commande du CRM, l'action « Expédier » qui ne
 * changeait que le statut (voir InventoryViewSeeder).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/inventory/sales-orders', name: 'inventory_sales_delivery_')]
final class SalesDeliveryController extends AbstractController
{
    private const SHIPPABLE = ['confirmed', 'processing'];

    public function __construct(private readonly StockLedger $ledger)
    {
    }

    #[Route(path: '/{id}/ship', name: 'ship', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function ship(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('create_stock_moves', 'inventory');
        $this->denyAccessUnlessGranted('edit_sales_orders', 'crm');

        /** @var SalesOrder $order */
        $order = $this->getEntityOr404AndCheckCompany($em, SalesOrder::class, $id, $request);
        $t = $this->getTranslator();

        if (!in_array($order->getStatus(), self::SHIPPABLE, true)) {
            return $this->refuse($t->trans('inventory.delivery.invalid_status', [], 'validators'));
        }

        $company = $order->getCompany();
        $warehouse = $em->getRepository(Warehouse::class)->findOneBy(['company' => $company, 'isDefault' => true])
            ?? $em->getRepository(Warehouse::class)->findOneBy(['company' => $company, 'active' => true], ['createdAt' => 'ASC']);

        // Quantité à sortir par article (plusieurs lignes peuvent porter le même).
        $needs = [];
        foreach ($order->getItems() as $item) {
            /** @var SalesOrderItem $item */
            $product = $item->getProduct();
            if (null !== $product && $item->getQuantity() > 0) {
                $key = (string) $product->getId();
                $needs[$key] ??= ['product' => $product, 'quantity' => 0.0];
                $needs[$key]['quantity'] += $item->getQuantity();
            }
        }

        if ([] !== $needs && null === $warehouse) {
            return $this->refuse($t->trans('inventory.delivery.no_warehouse', [], 'validators'));
        }

        foreach ($needs as $productId => $need) {
            $available = $this->ledger->available($em, $productId, (string) $warehouse->getId());
            if ($available + 1e-9 < $need['quantity']) {
                return $this->refuse($t->trans('inventory.delivery.insufficient', [
                    '%product%' => $need['product']->getName(),
                    '%available%' => self::number($available),
                    '%required%' => self::number($need['quantity']),
                ], 'validators'));
            }
        }

        $moves = [];
        foreach ($needs as $need) {
            $move = (new StockMove())
                ->setType(MoveType::DELIVERY)
                ->setProduct($need['product'])
                ->setWarehouse($warehouse)
                ->setQuantity($need['quantity'])
                ->setMoveDate(new \DateTime('today'))
                ->setOrigin($order->getOrderNumber())
                ->setStatus(MoveStatus::DONE)
                ->setDoneAt(new \DateTime())
                ->setReference(Sequence::next($em, StockMove::class, 'reference', $company, 'MV'));
            $move->setCompany($company);
            $em->persist($move);
            // Numéro suivant calculé sur la base : chaque mouvement est écrit avant le prochain.
            $em->flush();
            $moves[] = $move->getReference();
        }

        $order->setStatus('shipped');
        $em->flush();

        return $this->json(['id' => (string) $order->getId(), 'status' => $order->getStatus(), 'moves' => $moves]);
    }

    private function refuse(string $message): Response
    {
        return $this->json(['title' => $message, 'violations' => ['status' => [$message]]], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, ',', ' '), '0'), ',');
    }
}
