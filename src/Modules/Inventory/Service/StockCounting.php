<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Service;

use App\Core\Crud\Sequence;
use App\Modules\CRM\Domain\Entity\Product;
use App\Modules\Inventory\Domain\Entity\StockCount;
use App\Modules\Inventory\Domain\Entity\StockCountLine;
use App\Modules\Inventory\Domain\Entity\StockMove;
use App\Modules\Inventory\Domain\Enum\CountStatus;
use App\Modules\Inventory\Domain\Enum\MoveStatus;
use App\Modules\Inventory\Domain\Enum\MoveType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Inventaire physique : préparation des lignes depuis le stock de l'entrepôt,
 * puis validation, qui écrit un ajustement validé par écart.
 *
 * Les médicaments de la Pharmacie ne s'inventorient pas ici : leur stock est
 * tenu lot par lot (réception, retrait d'un lot), qu'un ajustement global
 * désaccorderait.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class StockCounting
{
    public function __construct(private readonly StockLedger $ledger)
    {
    }

    /**
     * Ajoute une ligne par article présent dans l'entrepôt (stock non nul),
     * sans toucher aux lignes déjà là. Retourne le nombre de lignes ajoutées.
     */
    public function fill(EntityManagerInterface $em, StockCount $count): int
    {
        $warehouse = $count->getWarehouse();
        if (null === $warehouse) {
            return 0;
        }
        $known = [];
        foreach ($count->getLines() as $line) {
            $known[(string) $line->getProduct()?->getId()] = true;
        }
        $excluded = $this->lotTracked($em);
        $added = 0;
        foreach ($this->ledger->levels($em, $count->getCompany(), (string) $warehouse->getId()) as $level) {
            $productId = (string) $level['productId'];
            if (isset($known[$productId]) || isset($excluded[$productId]) || abs((float) $level['quantity']) < 1e-9) {
                continue;
            }
            $product = $em->getRepository(Product::class)->find($productId);
            if (!$product instanceof Product) {
                continue;
            }
            $line = (new StockCountLine())
                ->setProduct($product)
                ->setExpected((float) $level['quantity'])
                ->setUnitCost((float) ($level['averageCost'] ?? 0.0));
            $count->addLine($line);
            $em->persist($line);
            ++$added;
        }

        return $added;
    }

    /** Stock attendu et coût moyen d'une ligne, relus (ajout ou modification d'une ligne). */
    public function refresh(EntityManagerInterface $em, StockCountLine $line): void
    {
        $count = $line->getCount();
        if (null === $count?->getWarehouse() || null === $line->getProduct()) {
            return;
        }
        $line->setExpected($this->ledger->available($em, (string) $line->getProduct()->getId(), (string) $count->getWarehouse()->getId()));
        foreach ($this->ledger->levels($em, $count->getCompany(), (string) $count->getWarehouse()->getId(), (string) $line->getProduct()->getId()) as $level) {
            $line->setUnitCost((float) ($level['averageCost'] ?? 0.0));
        }
    }

    /** Clé d'erreur si l'article ne s'inventorie pas ici (médicament tenu par lots). */
    public function refuse(EntityManagerInterface $em, Product $product): ?string
    {
        return isset($this->lotTracked($em)[(string) $product->getId()]) ? 'inventory.count.lot_tracked' : null;
    }

    /**
     * Valide l'inventaire : l'écart de chaque article compté est relu contre le
     * stock du moment (les ventes faites pendant le comptage comptent) et
     * devient un ajustement validé. Retourne une clé d'erreur ou null.
     */
    public function validate(EntityManagerInterface $em, StockCount $count): ?string
    {
        if (CountStatus::DRAFT !== $count->getStatus()) {
            return 'resource.invalid_transition';
        }
        if (0 === $count->getCountedCount()) {
            return 'inventory.count.nothing_counted';
        }
        $warehouse = $count->getWarehouse();
        $date = $count->getCountDate() ?? new \DateTime('today');
        $gapValue = 0.0;
        foreach ($count->getLines() as $line) {
            if (null === $line->getCounted() || null === $line->getProduct()) {
                continue;
            }
            $this->refresh($em, $line);
            $difference = (float) $line->getDifference();
            if (abs($difference) < 1e-9) {
                continue;
            }
            $move = (new StockMove())
                ->setType(MoveType::ADJUSTMENT)
                ->setProduct($line->getProduct())
                ->setWarehouse($warehouse)
                ->setQuantity($difference)
                ->setUnitCost($line->getUnitCost() > 0 ? $line->getUnitCost() : null)
                ->setMoveDate(\DateTime::createFromInterface($date))
                ->setOrigin(mb_substr('Inventaire '.$count->getReference(), 0, 100))
                ->setStatus(MoveStatus::DONE)
                ->setDoneAt(new \DateTime());
            $move->setCompany($count->getCompany());
            $move->setReference(Sequence::next($em, StockMove::class, 'reference', $count->getCompany(), 'MV'));
            $em->persist($move);
            // Référence suivante : le mouvement doit être vu par la séquence.
            $em->flush();
            $gapValue += (float) $line->getGapValue();
        }
        $count->setGapValue($gapValue)->setStatus(CountStatus::VALIDATED)->setValidatedAt(new \DateTime());

        return null;
    }

    /** @return array<string, true> articles suivis par lots (Pharmacie installée) */
    private function lotTracked(EntityManagerInterface $em): array
    {
        $connection = $em->getConnection();
        if (!$connection->createSchemaManager()->tablesExist(['pha_medicines'])) {
            return [];
        }

        return array_fill_keys(array_map('strval', $connection->fetchFirstColumn('SELECT product_id FROM pha_medicines WHERE product_id IS NOT NULL')), true);
    }
}
