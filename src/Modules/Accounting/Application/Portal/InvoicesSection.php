<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Application\Portal;

use App\Core\Document\PdfRenderer;
use App\Modules\Accounting\Domain\Entity\Invoice;
use App\Modules\Accounting\Domain\Enum\InvoiceStatus;
use App\Modules\Accounting\Domain\Enum\InvoiceType;
use App\Modules\Accounting\Infrastructure\Document\InvoiceDocument;
use App\Modules\CRM\Application\Portal\AbstractPortalSection;
use App\Modules\CRM\Domain\Entity\Customer;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Factures et avoirs du client, comptabilisés : reste à régler, échéance
 * (en retard signalé), PDF. Les brouillons et les annulations restent internes.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class InvoicesSection extends AbstractPortalSection
{
    public function __construct(EntityManagerInterface $em, TranslatorInterface $translator, private readonly PdfRenderer $renderer)
    {
        parent::__construct($em, $translator);
    }

    public function code(): string
    {
        return 'invoices';
    }

    public function module(): string
    {
        return 'accounting';
    }

    public function position(): int
    {
        return 30;
    }

    public function count(Customer $customer): int
    {
        return (int) $this->query($customer)->select('COUNT(e.id)')->getQuery()->getSingleScalarResult();
    }

    public function pending(Customer $customer): int
    {
        return (int) $this->query($customer)->select('COUNT(e.id)')->andWhere('e.status = :posted AND e.type = :invoice')
            ->setParameter('posted', InvoiceStatus::POSTED)->setParameter('invoice', InvoiceType::CUSTOMER_INVOICE)
            ->getQuery()->getSingleScalarResult();
    }

    public function list(Customer $customer, int $page, int $limit, string $locale): array
    {
        $page = $this->paginate($this->query($customer)->orderBy('e.invoiceDate', 'DESC')->addOrderBy('e.number', 'DESC'), $page, $limit);
        $today = date('Y-m-d');

        return ['total' => $page['total'], 'items' => array_map(function (Invoice $i) use ($locale, $today) {
            $overdue = InvoiceStatus::POSTED === $i->getStatus() && null !== $i->getDueDate() && $i->getDueDate()->format('Y-m-d') < $today && $i->getAmountDue() > 0;
            $refund = InvoiceType::CUSTOMER_REFUND === $i->getType();

            return [
                'id' => (string) $i->getId(),
                'number' => $i->getNumber(),
                'title' => $refund ? $this->enum('accounting_invoice_type', $i->getType()->value, $locale) : $i->getReference(),
                'date' => self::date($i->getInvoiceDate()),
                'dueDate' => self::date($i->getDueDate()),
                'dueLabel' => $this->label('field.due', $locale),
                'amount' => self::money($i->getTotal(), $i->getCurrency()),
                'amountDue' => $refund ? null : self::money($i->getAmountDue(), $i->getCurrency()),
                'currency' => $i->getCurrency(),
                'status' => $overdue ? 'overdue' : $i->getStatus()->value,
                'statusLabel' => $overdue ? $this->label('status.overdue', $locale) : $this->enum('accounting_invoice_status', $i->getStatus()->value, $locale),
                'tone' => $overdue ? 'danger' : (InvoiceStatus::PAID === $i->getStatus() ? 'success' : 'info'),
                'pdf' => true,
                'actions' => [],
            ];
        }, $page['items'])];
    }

    public function pdf(Customer $customer, string $id, string $locale): ?Response
    {
        $invoice = $this->own(Invoice::class, $id, $customer);
        if (!$invoice instanceof Invoice || !in_array($invoice->getStatus(), [InvoiceStatus::POSTED, InvoiceStatus::PAID], true) || $invoice->isSupplierSide()) {
            return null;
        }

        return $this->renderer->response(InvoiceDocument::from($invoice), $invoice->getCompany());
    }

    private function query(Customer $customer): QueryBuilder
    {
        return $this->em->createQueryBuilder()->select('e')->from(Invoice::class, 'e')
            ->where('e.customer = :customer AND e.type IN (:types) AND e.status IN (:statuses)')
            ->setParameter('customer', $customer)
            ->setParameter('types', [InvoiceType::CUSTOMER_INVOICE, InvoiceType::CUSTOMER_REFUND])
            ->setParameter('statuses', [InvoiceStatus::POSTED, InvoiceStatus::PAID]);
    }
}
