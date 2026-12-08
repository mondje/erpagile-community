<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Infrastructure\Document;

use App\Core\Document\PrintableDocument;
use App\Core\Localization\Localization;
use App\Modules\Accounting\Domain\Entity\Invoice;
use App\Modules\Accounting\Domain\Entity\InvoiceLine;
use App\Modules\Accounting\Domain\Enum\InvoiceStatus;
use App\Modules\Accounting\Domain\Enum\InvoiceType;

/**
 * Facture ou avoir (client comme fournisseur) → document imprimable.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class InvoiceDocument
{
    public static function from(Invoice $invoice): PrintableDocument
    {
        $type = $invoice->getType();
        $kind = match ($type) {
            InvoiceType::CUSTOMER_REFUND => 'refund',
            InvoiceType::SUPPLIER_BILL => 'supplier_bill',
            InvoiceType::SUPPLIER_REFUND => 'supplier_refund',
            default => 'invoice',
        };

        $doc = new PrintableDocument($kind, $invoice->getNumber() ?? substr((string) $invoice->getId(), 0, 8), $invoice->getCurrency());
        $doc->amountSentence = in_array($type, [InvoiceType::CUSTOMER_REFUND, InvoiceType::SUPPLIER_REFUND], true) ? 'refund' : 'invoice';
        $doc->addMeta('meta.date', $invoice->getInvoiceDate())
            ->addMeta('meta.due_date', $invoice->getDueDate())
            ->addMeta('meta.reference', $invoice->getReference());

        if ($invoice->isSupplierSide()) {
            $supplier = $invoice->getSupplier();
            $doc->setPartner('partner.supplier', $supplier?->getName(), [
                $supplier?->getAddress(),
                implode(', ', array_filter([$supplier?->getCity(), $supplier?->getCountry()])),
                $supplier?->getEmail(),
                $supplier?->getPhone(),
                $supplier?->getTaxId() ? trim((Localization::legal($invoice->getCompany(), 'taxId', Localization::language($invoice->getCompany()), 'short') ?? '').' '.$supplier->getTaxId()) : null,
            ]);
        } else {
            $customer = $invoice->getCustomer();
            $doc->setPartner('partner.bill_to', $customer?->getName(), [$customer?->getAddress(), $customer?->getEmail(), $customer?->getPhone()]);
        }

        /** @var InvoiceLine $line */
        foreach ($invoice->getLines() as $line) {
            $doc->addLine((string) $line->getDescription(), $line->getQuantity(), $line->getUnitPrice(), $line->getSubtotal(), $line->getDiscount(), $line->getTaxRate());
        }

        $posted = in_array($invoice->getStatus(), [InvoiceStatus::POSTED, InvoiceStatus::PAID], true);
        $doc->setTotals($invoice->getSubtotal(), $invoice->getTaxAmount(), $invoice->getTotal(), $posted ? $invoice->getAmountPaid() : null);
        $doc->notes = $invoice->getNotes();
        if ($invoice->isCertified()) {
            $token = $invoice->getCertificationToken();
            $doc->certification = [
                'provider' => strtoupper((string) (Localization::einvoice($invoice->getCompany())['provider'] ?? '')),
                'reference' => (string) $invoice->getCertificationReference(),
                'date' => $invoice->getCertifiedAt(),
                'qr' => null === $token ? null : \App\Core\Document\QrCode::encode($token, \App\Core\Document\QrCode::ECC_MEDIUM)->toDataUri(2),
            ];
        }
        $doc->stamp = match ($invoice->getStatus()) {
            InvoiceStatus::DRAFT => 'draft',
            InvoiceStatus::CANCELLED => 'cancelled',
            InvoiceStatus::PAID => 'paid',
            default => null,
        };

        return $doc;
    }
}
