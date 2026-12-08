<?php

declare(strict_types=1);

namespace App\Modules\CRM\Infrastructure\Document;

use App\Core\Document\PrintableDocument;
use App\Core\Localization\Localization;
use App\Modules\CRM\Domain\Entity\Quote;
use App\Modules\CRM\Domain\Entity\QuoteItem;
use App\Modules\CRM\Domain\Entity\SalesOrder;
use App\Modules\CRM\Domain\Entity\SalesOrderItem;

/**
 * Devis et commandes clients → documents imprimables.
 *
 * La TVA y est portée par le document (un taux unique), pas par ligne.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class SalesDocument
{
    public static function fromQuote(Quote $quote): PrintableDocument
    {
        // Les totaux enregistrés peuvent dater d'avant une modification de ligne :
        // le document imprimé se fonde toujours sur les lignes (aucune écriture en base).
        foreach ($quote->getItems() as $item) {
            $item->recalculateTotals();
        }
        $quote->recalculateTotals();

        $doc = new PrintableDocument('quote', (string) $quote->getQuoteNumber(), $quote->getCurrency() ?: Localization::currency($quote->getCompany()));
        $doc->amountSentence = 'quote';
        $doc->addMeta('meta.date', $quote->getIssueDate())->addMeta('meta.valid_until', $quote->getExpiryDate());
        self::partner($doc, $quote->getCustomer(), $quote->getContact());

        /** @var QuoteItem $item */
        foreach ($quote->getItems() as $item) {
            $doc->addLine((string) $item->getDescription(), $item->getQuantity(), $item->getUnitPrice(), $item->getTotal(), $item->getDiscount());
        }

        return self::finish($doc, $quote->getSubject(), $quote->getDescription(), $quote->getSubtotal(), $quote->getTaxRate(), $quote->getTaxAmount(), $quote->getTotal(), $quote->getStatus());
    }

    public static function fromOrder(SalesOrder $order): PrintableDocument
    {
        foreach ($order->getItems() as $item) {
            $item->recalculateTotals();
        }
        $order->recalculateTotals();

        $doc = new PrintableDocument('sales_order', (string) $order->getOrderNumber(), $order->getCurrency() ?: Localization::currency($order->getCompany()));
        $doc->amountSentence = 'order';
        $doc->addMeta('meta.date', $order->getOrderDate())->addMeta('meta.delivery_date', $order->getDeliveryDate());
        self::partner($doc, $order->getCustomer(), $order->getContact());

        /** @var SalesOrderItem $item */
        foreach ($order->getItems() as $item) {
            $doc->addLine((string) $item->getDescription(), $item->getQuantity(), $item->getUnitPrice(), $item->getTotal(), $item->getDiscount());
        }

        return self::finish($doc, $order->getSubject(), $order->getDescription(), $order->getSubtotal(), $order->getTaxRate(), $order->getTaxAmount(), $order->getTotal(), $order->getStatus());
    }

    private static function partner(PrintableDocument $doc, ?object $customer, ?object $contact): void
    {
        $doc->setPartner('partner.customer', $customer?->getName() ?? $contact?->getFullName(), [
            $customer && $contact ? $contact->getFullName() : null,
            $customer?->getAddress(),
            $customer?->getEmail() ?? $contact?->getEmail(),
            $customer?->getPhone() ?? $contact?->getPhone(),
        ]);
    }

    private static function finish(PrintableDocument $doc, ?string $subject, ?string $notes, float $subtotal, float $rate, float $tax, float $total, string $status): PrintableDocument
    {
        $doc->subject = $subject;
        $doc->notes = $notes;
        $doc->globalTaxRate = $rate;
        $doc->setTotals($subtotal, $tax, $total);
        $doc->stamp = match ($status) {
            'draft' => 'draft',
            'cancelled', 'rejected' => 'cancelled',
            default => null,
        };

        return $doc;
    }
}
