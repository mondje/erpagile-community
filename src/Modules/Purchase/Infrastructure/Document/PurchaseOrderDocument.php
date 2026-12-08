<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Infrastructure\Document;

use App\Core\Document\PrintableDocument;
use App\Core\Localization\Localization;
use App\Modules\Purchase\Domain\Entity\PurchaseOrder;
use App\Modules\Purchase\Domain\Entity\PurchaseOrderLine;
use App\Modules\Purchase\Domain\Enum\PurchaseOrderStatus;

/**
 * Bon de commande fournisseur → document imprimable.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class PurchaseOrderDocument
{
    public static function from(PurchaseOrder $order): PrintableDocument
    {
        $doc = new PrintableDocument('purchase_order', (string) $order->getReference(), $order->getCurrency());
        $doc->amountSentence = 'order';
        $doc->addMeta('meta.date', $order->getOrderDate())
            ->addMeta('meta.expected_date', $order->getExpectedDate())
            ->addMeta('meta.supplier_reference', $order->getSupplierReference());

        $supplier = $order->getSupplier();
        $doc->setPartner('partner.supplier', $supplier?->getName(), [
            $supplier?->getContactName(),
            $supplier?->getAddress(),
            implode(', ', array_filter([$supplier?->getCity(), $supplier?->getCountry()])),
            $supplier?->getEmail(),
            $supplier?->getPhone(),
            $supplier?->getTaxId() ? trim((Localization::legal($order->getCompany(), 'taxId', Localization::language($order->getCompany()), 'short') ?? '').' '.$supplier->getTaxId()) : null,
        ]);

        /** @var PurchaseOrderLine $line */
        foreach ($order->getLines() as $line) {
            $doc->addLine((string) $line->getDescription(), $line->getQuantity(), $line->getUnitPrice(), $line->getSubtotal(), 0.0, $line->getTaxRate());
        }

        $doc->setTotals($order->getSubtotal(), $order->getTaxAmount(), $order->getTotal());
        $doc->notes = $order->getNotes();
        $doc->stamp = match ($order->getStatus()) {
            PurchaseOrderStatus::DRAFT => 'draft',
            PurchaseOrderStatus::CANCELLED => 'cancelled',
            default => null,
        };

        return $doc;
    }
}
